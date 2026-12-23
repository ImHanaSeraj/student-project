<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiExceptionConfidentialityTest extends TestCase
{
    public function test_unexpected_api_exception_is_generic_in_response_and_redacted_in_logs(): void
    {
        config(['app.debug' => true]);
        Log::spy();

        Route::get('/api/security-exception-test', function () {
            throw new RuntimeException('SECRET_DATABASE_DSN_AND_USER_DATA');
        });

        $this->getJson('/api/security-exception-test')
            ->assertStatus(500)
            ->assertExactJson(['message' => 'خطای داخلی سرور.'])
            ->assertDontSee('SECRET_DATABASE_DSN_AND_USER_DATA');

        Log::shouldHaveReceived('error')
            ->once()
            ->with('Unhandled API exception.', ['exception' => RuntimeException::class]);
    }

    public function test_http_api_exception_does_not_expose_its_message_or_debug_trace(): void
    {
        config(['app.debug' => true]);
        Log::spy();

        Route::get('/api/security-http-exception-test', function () {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                404,
                'SECRET_INTERNAL_PATH_AND_RECORD_DATA',
            );
        });

        $this->getJson('/api/security-http-exception-test')
            ->assertNotFound()
            ->assertExactJson(['message' => 'منبع موردنظر یافت نشد.'])
            ->assertDontSee('SECRET_INTERNAL_PATH_AND_RECORD_DATA')
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('trace')
            ->assertJsonMissingPath('file');

        Log::shouldNotHaveReceived('error');
    }

    public function test_protected_api_rejects_requests_without_a_bearer_token(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }
}
