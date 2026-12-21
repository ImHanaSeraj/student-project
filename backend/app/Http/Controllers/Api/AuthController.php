<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Register a new student account.
     */
    public function register(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'academic_group' => [
                'required',
                'string',
                Rule::exists('academic_groups', 'name')->where(fn ($query) => $query->where('is_active', true)),
            ],
        ]);

        $academicGroup = AcademicGroup::query()
            ->where('name', $validated['academic_group'])
            ->where('is_active', true)
            ->firstOrFail();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'student',
            'roles' => ['student'],
            'academic_group' => $academicGroup->name,
            'academic_group_id' => $academicGroup->id,
            'is_active' => true,
        ]);

        ActivityLogger::record(
            $user,
            'user.registered',
            "کاربر جدید {$user->name} ثبت‌نام کرد.",
            'user',
            $user->id,
            $user->name,
        );

        $token = $user->createToken('student-project-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registration completed successfully.',
            'user' => $this->formatUser($user),
            'token' => $token,
        ], 201);
    }

    /**
     * Login user.
     */
    public function login(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Match email addresses case-insensitively even when the database
        // column collation treats uppercase and lowercase as different.
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$credentials['email']])
            ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        Auth::login($user);

        if (!$user->is_active) {
            Auth::logout();

            return response()->json([
                'success' => false,
                'message' => 'Your account is inactive.',
            ], 403);
        }

        ActivityLogger::record(
            $user,
            'user.login',
            "{$user->name} وارد سامانه شد.",
            'user',
            $user->id,
            $user->name,
        );

        $token = $user->createToken('student-project-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'user' => $this->formatUser($user),
            'token' => $token,
        ]);
    }

    /**
     * Logout user.
     */
    public function logout(Request $request)
    {
        $user = $request->user();
        $accessToken = $user->currentAccessToken();
        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        try {
            ActivityLogger::record(
                $user,
                'user.logout',
                "{$user->name} از سامانه خارج شد.",
                'user',
                $user->id,
                $user->name,
            );
        } catch (\Throwable $exception) {
            Log::warning('Logout succeeded but its activity event could not be saved.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'با موفقیت از حساب خارج شدید.',
        ]);
    }

    /**
     * Update the signed-in user's password and revoke all existing API tokens.
     */
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'confirmed',
                'different:current_password',
                PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols(),
            ],
        ]);

        $user = $request->user();
        if (!Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['رمز عبور فعلی صحیح نیست.'],
            ]);
        }

        DB::transaction(function () use ($user, $validated) {
            $user->forceFill([
                'password' => $validated['password'],
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()->delete();
            ActivityLogger::record(
                $user,
                'user.password.changed',
                "رمز عبور {$user->name} تغییر کرد و نشست‌های قبلی باطل شدند.",
                'user',
                $user->id,
                $user->name,
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'رمز عبور تغییر کرد. برای ادامه، دوباره وارد شوید.',
            'reauthenticate' => true,
        ]);
    }

    /**
     * Send a short-lived password reset link without disclosing account existence.
     */
    public function sendPasswordResetLink(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $email = strtolower(trim($validated['email']));
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            Password::sendResetLink(['email' => $user?->getEmailForPasswordReset() ?? $email]);
        } catch (\Throwable $exception) {
            Log::error('Password reset email could not be sent.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'اگر حسابی با این ایمیل وجود داشته باشد، راهنمای بازیابی رمز عبور برای آن ارسال می‌شود.',
        ]);
    }

    /**
     * Consume a valid reset token, update the password and revoke every API token.
     */
    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => [
                'required',
                'string',
                'confirmed',
                PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols(),
            ],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        $canonicalEmail = $user?->getEmailForPasswordReset() ?? $email;

        $status = Password::reset(
            [
                'email' => $canonicalEmail,
                'token' => $validated['token'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password): void {
                DB::transaction(function () use ($user, $password) {
                    $user->forceFill([
                        'password' => $password,
                        'remember_token' => Str::random(60),
                    ])->save();

                    $user->tokens()->delete();
                    ActivityLogger::record(
                        $user,
                        'user.password.reset',
                        "رمز عبور {$user->name} از طریق پیوند بازیابی بازنشانی شد.",
                        'user',
                        $user->id,
                        $user->name,
                    );
                });
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['پیوند بازیابی معتبر نیست یا مهلت آن به پایان رسیده است. درخواست پیوند تازه کنید.'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'رمز عبور با موفقیت بازنشانی شد. اکنون با رمز جدید وارد شوید.',
            'reauthenticate' => true,
        ]);
    }

    /**
     * Get authenticated user.
     */
    public function user(Request $request)
    {
        $user = $request->user()?->fresh();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'نشست معتبر نیست. دوباره وارد شوید.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'user' => $this->formatUser($user),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Return user data with all assigned roles.
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'roles' => $user->roleNames(),
            'academic_group' => $user->academicGroupName(),
            'academic_group_id' => $user->academicGroupId(),
            'is_active' => (bool) $user->is_active,
        ];
    }
}
