<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(
        Request $request,
        Closure $next,
        ...$roles
    ): Response {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'برای دسترسی به این بخش باید وارد حساب کاربری شوید.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'حساب کاربری شما غیرفعال است.',
                'code' => 'account_inactive',
            ], 403);
        }

        $academicDecisionRoles = ['supervisor', 'department_head'];
        if (
            $user->hasRole('industry_liaison')
            && array_intersect($roles, $academicDecisionRoles) !== []
        ) {
            return response()->json([
                'success' => false,
                'message' => 'حساب مسئول ارتباط با صنعت اجازه ثبت تصمیم آکادمیک را ندارد.',
            ], 403);
        }

        if (!$user->hasAnyRole(...$roles)) {
            return response()->json([
                'success' => false,
                'message' => 'شما اجازه دسترسی به این بخش را ندارید.',
            ], 403);
        }

        return $next($request);
    }
}
