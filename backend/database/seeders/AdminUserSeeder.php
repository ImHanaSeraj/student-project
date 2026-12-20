<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) config('admin.email')));
        $password = (string) config('admin.password');

        // Never provision a predictable/default password from source control.
        if ($email === '' || $password === '') {
            $this->command?->warn('Admin bootstrap skipped: set ADMIN_EMAIL and ADMIN_PASSWORD in the server environment.');
            return;
        }

        $admin = User::firstOrNew(['email' => $email]);
        $admin->name = (string) config('admin.name', 'مدیر سامانه');
        $admin->password = Hash::make($password);
        $admin->role = 'admin';
        $admin->roles = ['admin'];
        $admin->academic_group = null;
        $admin->is_active = true;
        $admin->email_verified_at ??= now();
        $admin->save();
    }
}
