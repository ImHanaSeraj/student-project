<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request): ?string {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            // Preserve Laravel's normal browser redirect target outside API requests.
            return route('login');
        });

        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'active' => \App\Http\Middleware\EnsureActiveUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Keep API exception logs useful without storing exception messages, request
        // data, or stack traces that may contain credentials or personal information.
        $exceptions->report(function (\Throwable $exception) {
            $request = request();

            if (! $request->is('api/*') || $exception instanceof \Illuminate\Validation\ValidationException
                || $exception instanceof \Illuminate\Http\Exceptions\HttpResponseException
                || $exception instanceof \Illuminate\Auth\AuthenticationException
                || $exception instanceof \Illuminate\Auth\Access\AuthorizationException
                || $exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return null;
            }

            Log::error('Unhandled API exception.', ['exception' => $exception::class]);

            return false;
        });

        // Never expose exception details or stack traces in API responses, even when
        // APP_DEBUG is enabled. Known client-facing exceptions keep Laravel's normal
        // responses; unexpected server errors receive a deliberately generic payload.
        $exceptions->render(function (\Throwable $exception, Request $request) {
            if (! $request->is('api/*') || $exception instanceof \Illuminate\Validation\ValidationException
                || $exception instanceof \Illuminate\Http\Exceptions\HttpResponseException
                || $exception instanceof \Illuminate\Auth\AuthenticationException
                || $exception instanceof \Illuminate\Auth\Access\AuthorizationException
                || $exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return null;
            }

            return response()->json(['message' => 'خطای داخلی سرور.'], 500);
        });
    })->create();
