<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        ActivityLogger::record(
            $user,
            'user.logout',
            "{$user->name} از سامانه خارج شد.",
            'user',
            $user->id,
            $user->name,
        );
        $user->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout successful.',
        ]);
    }

    /**
     * Get authenticated user.
     */
    public function user(Request $request)
    {
        return response()->json([
            'success' => true,
            'user' => $this->formatUser($request->user()),
        ]);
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
