<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_revokes_the_bearer_token_and_protected_routes_reject_it(): void
    {
        $user = $this->makeUser();
        $issuedToken = $user->createToken('logout-test');
        $plainTextToken = $issuedToken->plainTextToken;

        $this->getAuthenticatedJson($plainTextToken, '/api/user')->assertOk();
        $this->postAuthenticatedJson($plainTextToken, '/api/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $issuedToken->accessToken->id]);
        $this->getAuthenticatedJson($plainTextToken, '/api/user')->assertUnauthorized();
    }

    public function test_inactive_account_cannot_start_a_new_authenticated_session(): void
    {
        $user = $this->makeUser(['is_active' => false]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Initial-Secure-Password-31!',
        ])->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_rate_limited_after_five_attempts_per_minute(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'unknown@example.test',
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'unknown@example.test',
            'password' => 'incorrect-password',
        ])->assertStatus(429);
    }

    public function test_inactive_account_can_still_revoke_its_token(): void
    {
        $user = $this->makeUser(['is_active' => false]);
        $issuedToken = $user->createToken('inactive-logout-test');

        $this->getAuthenticatedJson($issuedToken->plainTextToken, '/api/user')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_inactive');
        $this->postAuthenticatedJson($issuedToken->plainTextToken, '/api/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $issuedToken->accessToken->id]);
    }

    public function test_invalid_and_expired_sanctum_tokens_are_rejected(): void
    {
        $this->getAuthenticatedJson('not-a-real-sanctum-token', '/api/user')->assertUnauthorized();

        $user = $this->makeUser();
        $expired = $user->createToken('expired-test', ['*'], now()->subMinute());
        $this->getAuthenticatedJson($expired->plainTextToken, '/api/user')->assertUnauthorized();

        $aged = $user->createToken('aged-test');
        DB::table('personal_access_tokens')
            ->where('id', $aged->accessToken->id)
            ->update(['created_at' => now()->subDays(8), 'expires_at' => null]);
        $this->getAuthenticatedJson($aged->plainTextToken, '/api/user')->assertUnauthorized();
    }

    public function test_current_user_endpoint_returns_fresh_multi_role_account_data(): void
    {
        $user = $this->makeUser([
            'name' => 'Original Name',
            'roles' => ['student', 'supervisor'],
        ]);
        $token = $user->createToken('user-endpoint-test')->plainTextToken;

        $this->getAuthenticatedJson($token, '/api/user')
            ->assertOk()
            ->assertJsonPath('user.name', 'Original Name')
            ->assertJsonPath('user.email', 'auth-test@example.test')
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.roles', ['student', 'supervisor'])
            ->assertJsonPath('user.is_active', true)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');
        $this->getAuthenticatedJson($token, '/api/supervisor/proposals')->assertOk();

        $user->update(['name' => 'Updated Account Name', 'roles' => ['admin', 'department_head']]);

        $this->getAuthenticatedJson($token, '/api/user')
            ->assertOk()
            ->assertJsonPath('user.name', 'Updated Account Name')
            ->assertJsonPath('user.roles', ['admin', 'department_head']);
        $this->getAuthenticatedJson($token, '/api/supervisor/proposals')->assertForbidden();
    }

    public function test_changing_password_requires_current_password_and_revokes_all_tokens(): void
    {
        $user = $this->makeUser(['password' => 'Old-Secure-Password-41!']);
        $currentToken = $user->createToken('password-change-current');
        $otherToken = $user->createToken('password-change-other');

        $this->putAuthenticatedJson($currentToken->plainTextToken, '/api/change-password', [
            'current_password' => 'Old-Secure-Password-41!',
            'password' => 'weak',
            'password_confirmation' => 'different',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->putAuthenticatedJson($currentToken->plainTextToken, '/api/change-password', [
            'current_password' => 'not-the-current-password',
            'password' => 'New-Secure-Password-72!',
            'password_confirmation' => 'New-Secure-Password-72!',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->putAuthenticatedJson($currentToken->plainTextToken, '/api/change-password', [
            'current_password' => 'Old-Secure-Password-41!',
            'password' => 'New-Secure-Password-72!',
            'password_confirmation' => 'New-Secure-Password-72!',
        ])
            ->assertOk()
            ->assertJsonPath('reauthenticate', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
        $this->assertTrue(Hash::check('New-Secure-Password-72!', $user->fresh()->password));
        $this->getAuthenticatedJson($currentToken->plainTextToken, '/api/user')->assertUnauthorized();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Old-Secure-Password-41!',
        ])->assertUnprocessable();
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'New-Secure-Password-72!',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_password_reset_is_non_enumerating_and_success_revokes_old_tokens(): void
    {
        Notification::fake();
        $user = $this->makeUser(['email' => 'AUTH-TEST@EXAMPLE.TEST']);
        $oldToken = $user->createToken('password-reset-old-session');

        $existingResponse = $this->postJson('/api/forgot-password', ['email' => 'auth-test@example.test']);
        $missingResponse = $this->postJson('/api/forgot-password', ['email' => 'unknown@example.test']);

        $existingResponse->assertOk();
        $missingResponse->assertOk();
        $this->assertSame($existingResponse->json(), $missingResponse->json());
        Notification::assertSentTo($user, ResetPassword::class);

        $notification = Notification::sent($user, ResetPassword::class)->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('/reset-password?token=', $notification->toMail($user)->actionUrl);

        $this->postJson('/api/reset-password', [
            'email' => strtolower($user->email),
            'token' => $notification->token,
            'password' => 'Reset-Secure-Password-83!',
            'password_confirmation' => 'Reset-Secure-Password-83!',
        ])
            ->assertOk()
            ->assertJsonPath('reauthenticate', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldToken->accessToken->id]);
        $this->assertTrue(Hash::check('Reset-Secure-Password-83!', $user->fresh()->password));
        $this->getAuthenticatedJson($oldToken->plainTextToken, '/api/user')->assertUnauthorized();
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Reset-Secure-Password-83!',
        ])->assertOk();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $notification->token,
            'password' => 'Another-Secure-Password-94!',
            'password_confirmation' => 'Another-Secure-Password-94!',
        ])->assertUnprocessable();
    }

    public function test_invalid_and_expired_password_reset_tokens_are_rejected(): void
    {
        Notification::fake();
        $user = $this->makeUser();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $notification = Notification::sent($user, ResetPassword::class)->first();
        $this->assertNotNull($notification);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'New-Secure-Password-72!',
            'password_confirmation' => 'New-Secure-Password-72!',
        ])->assertUnprocessable();

        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subHours(2)]);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $notification->token,
            'password' => 'New-Secure-Password-72!',
            'password_confirmation' => 'New-Secure-Password-72!',
        ])->assertUnprocessable();

        $this->assertTrue(Hash::check('Initial-Secure-Password-31!', $user->fresh()->password));
    }

    /**
     * A Laravel feature test reuses one application container for many HTTP calls.
     * Flush auth guards before each authenticated call to model a new HTTP request,
     * where Sanctum must resolve the token and user again from persistent storage.
     */
    private function forgetAuthGuards(): void
    {
        $this->app['auth']->forgetGuards();
    }

    private function getAuthenticatedJson(string $token, string $uri)
    {
        $this->forgetAuthGuards();

        return $this->withToken($token)->getJson($uri);
    }

    private function postAuthenticatedJson(string $token, string $uri, array $data = [])
    {
        $this->forgetAuthGuards();

        return $this->withToken($token)->postJson($uri, $data);
    }

    private function putAuthenticatedJson(string $token, string $uri, array $data)
    {
        $this->forgetAuthGuards();

        return $this->withToken($token)->putJson($uri, $data);
    }

    private function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Auth Test User',
            'email' => 'auth-test@example.test',
            'password' => 'Initial-Secure-Password-31!',
            'role' => 'student',
            'roles' => ['student'],
            'is_active' => true,
        ], $overrides));
    }
}
