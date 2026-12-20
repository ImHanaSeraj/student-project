<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserRolesTest extends TestCase
{
    public function test_role_helpers_support_multiple_roles(): void
    {
        $user = new User([
            'role' => 'supervisor',
            'roles' => ['supervisor', 'department_head'],
        ]);

        $this->assertSame(['supervisor', 'department_head'], $user->roleNames());
        $this->assertTrue($user->hasRole('department_head'));
        $this->assertTrue($user->hasAnyRole('admin', 'department_head'));
        $this->assertFalse($user->hasRole('admin'));
    }

    public function test_role_helpers_fall_back_to_legacy_role_column(): void
    {
        $user = new User([
            'role' => 'industry_liaison',
            'roles' => [],
        ]);

        $this->assertSame(['industry_liaison'], $user->roleNames());
        $this->assertTrue($user->hasRole('industry_liaison'));
    }

    public function test_role_helpers_ignore_roles_outside_the_supported_set(): void
    {
        $user = new User([
            'role' => 'student',
            'roles' => ['student', 'owner'],
        ]);

        $this->assertSame(['student'], $user->roleNames());
        $this->assertFalse($user->hasRole('owner'));
    }
}
