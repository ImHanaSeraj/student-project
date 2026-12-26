<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Messaging\AttachmentScanner;
use App\Services\Messaging\ClamAvAttachmentScanner;
use App\Services\Messaging\ClamdProtocol;
use App\Services\Messaging\TcpClamdProtocol;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ClamdProtocol::class, function (): ClamdProtocol {
            $config = config('attachment_scanning.clamd');

            return new TcpClamdProtocol(
                host: (string) $config['host'],
                port: (int) $config['port'],
                connectTimeoutSeconds: (float) $config['connect_timeout_seconds'],
                readTimeoutSeconds: (float) $config['read_timeout_seconds'],
                maxStreamBytes: (int) config('attachment_scanning.max_bytes'),
                chunkBytes: (int) $config['chunk_bytes'],
            );
        });

        $this->app->singleton(
            AttachmentScanner::class,
            fn ($app): AttachmentScanner => new ClamAvAttachmentScanner($app->make(ClamdProtocol::class)),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::createUrlUsing(static function (User $user, string $token): string {
            $query = http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986);

            return rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.$query;
        });
    }
}
