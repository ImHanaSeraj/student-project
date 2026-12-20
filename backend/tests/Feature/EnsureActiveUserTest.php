<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureActiveUser;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class EnsureActiveUserTest extends TestCase
{
    public function test_inactive_authenticated_user_is_blocked_with_machine_readable_code(): void
    {
        $request = Request::create('/api/proposals', 'GET');
        $request->setUserResolver(fn () => new User(['is_active' => false]));

        $response = (new EnsureActiveUser())->handle(
            $request,
            fn () => response()->json(['success' => true]),
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('account_inactive', $response->getData(true)['code']);
    }

    public function test_active_authenticated_user_continues_to_the_next_middleware(): void
    {
        $request = Request::create('/api/proposals', 'GET');
        $request->setUserResolver(fn () => new User(['is_active' => true]));

        $response = (new EnsureActiveUser())->handle(
            $request,
            fn () => response()->json(['success' => true]),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['success']);
    }
}
