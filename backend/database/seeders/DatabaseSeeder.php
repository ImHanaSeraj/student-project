<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $defaultGroup = AcademicGroup::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($defaultGroup) {
            User::firstOrCreate(
                ['email' => 'test@example.com'],
                [
                    'name' => 'Test User',
                    'password' => 'password',
                    'role' => 'student',
                    'roles' => ['student'],
                    'academic_group' => $defaultGroup->name,
                    'academic_group_id' => $defaultGroup->id,
                    'is_active' => true,
                ],
            );
        } else {
            $this->command?->warn('Test user seed skipped: no active academic group is registered.');
        }

        $this->call(AdminUserSeeder::class);
    }
}
