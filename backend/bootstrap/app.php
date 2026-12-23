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
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof \Illuminate\Validation\ValidationException
                || $exception instanceof \Illuminate\Http\Exceptions\HttpResponseException
                || $exception instanceof \Illuminate\Auth\AuthenticationException
                || $exception instanceof \Illuminate\Auth\Access\AuthorizationException
                || $exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return false;
            }

            Log::error('Unhandled API exception.', ['exception' => $exception::class]);

            return false;
        });

        // Never expose exception details or stack traces in API responses, even when
        // APP_DEBUG is enabled. Validation responses and explicitly constructed API
        // responses retain their existing contracts; all other exceptions are reduced
        // to a safe status and message.
        $exceptions->render(function (\Throwable $exception, Request $request) {
            if (! $request->is('api/*') || $exception instanceof \Illuminate\Validation\ValidationException
                || $exception instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                return null;
            }

            $status = match (true) {
                $exception instanceof \Illuminate\Auth\AuthenticationException => 401,
                $exception instanceof \Illuminate\Auth\Access\AuthorizationException => 403,
                $exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 404,
                $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };

            $message = match ($status) {
                401 => 'Unauthenticated.',
                403 => 'شما اجازه دسترسی به این بخش را ندارید.',
                404 => 'منبع موردنظر یافت نشد.',
                409 => 'درخواست با وضعیت فعلی سازگار نیست.',
                429 => 'تعداد درخواست‌ها بیش از حد مجاز است.',
                default => $status >= 500 ? 'خطای داخلی سرور.' : 'درخواست قابل پردازش نیست.',
            };
            $headers = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getHeaders()
                : [];

            return response()->json(['message' => $message], $status, $headers);
        });
    })->create();
