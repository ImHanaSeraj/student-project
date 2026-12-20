<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) config('admin.email')));
        $password = (string) config('admin.password');
        $groupName = trim((string) config('admin.academic_group'));

        // Never provision an admin without explicit deployment credentials
        // and a valid canonical academic group.
        if ($email === '' || $password === '' || $groupName === '') {
            $this->command?->warn('Admin bootstrap skipped: configure ADMIN_EMAIL, ADMIN_PASSWORD, and ADMIN_ACADEMIC_GROUP.');
            return;
        }

        $academicGroup = AcademicGroup::query()
            ->where('name', $groupName)
            ->where('is_active', true)
            ->first();

        if (!$academicGroup) {
            $this->command?->warn('Admin bootstrap skipped: ADMIN_ACADEMIC_GROUP must match an active canonical group.');
            return;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->warn('Admin bootstrap skipped: an account already exists for ADMIN_EMAIL; existing account data and roles were left unchanged.');
            return;
        }

        User::create([
            'name' => (string) config('admin.name', 'مدیر سامانه'),
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'admin',
            'roles' => ['admin'],
            'academic_group' => $academicGroup->name,
            'academic_group_id' => $academicGroup->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }
}
