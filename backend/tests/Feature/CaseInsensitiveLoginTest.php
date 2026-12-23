<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class CaseInsensitiveLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_uppercase_stored_student_emails_accept_case_insensitive_login(): void
    {
        $password = 'test-only-password-42';
        $accounts = [
            ['email' => 'STUDENT.ONE@EXAMPLE.TEST', 'input' => 'student.one@example.test'],
            ['email' => 'STUDENT.TWO@EXAMPLE.TEST', 'input' => 'Student.Two@Example.Test'],
        ];

        foreach ($accounts as $index => $account) {
            $user = User::create([
                'name' => 'Test Student '.($index + 1),
                'email' => $account['email'],
                'password' => Hash::make($password),
                'role' => 'student',
                'roles' => ['student'],
                'is_active' => true,
            ]);

            $this->postJson('/api/login', [
                'email' => $account['input'],
                'password' => $password,
            ])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('user.id', $user->id)
                ->assertJsonPath('user.roles.0', 'student')
                ->assertJsonStructure(['token']);
        }
    }

    public function test_wrong_password_still_returns_the_standard_credentials_error(): void
    {
        Log::spy();
        User::create([
            'name' => 'Test Student',
            'email' => 'STUDENT@EXAMPLE.TEST',
            'password' => Hash::make('correct-test-password'),
            'role' => 'student',
            'roles' => ['student'],
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => 'student@example.test',
            'password' => 'incorrect-test-password',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Failed API login attempt.');
    }

    public function test_non_student_roles_can_still_authenticate(): void
    {
        $user = User::create([
            'name' => 'Test Supervisor',
            'email' => 'SUPERVISOR@EXAMPLE.TEST',
            'password' => Hash::make('supervisor-test-password'),
            'role' => 'supervisor',
            'roles' => ['supervisor'],
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => 'supervisor@example.test',
            'password' => 'supervisor-test-password',
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.roles.0', 'supervisor');
    }
}
