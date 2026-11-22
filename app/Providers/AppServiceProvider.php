<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $rateLimitResponse = static function (string $actionLabel, string $message): \Closure {
            return static function (Request $request, array $headers) use ($actionLabel, $message): Response {
                $retryAfter = (int) ($headers['Retry-After'] ?? 15);

                return response()->json([
                    'success' => false,
                    'message' => "{$message} Coba lagi dalam {$retryAfter} detik.",
                    'retry_after' => $retryAfter,
                    'meta' => [
                        'action' => 'RATE_LIMITED',
                        'status_code' => 429,
                        'duration_ms' => 0.1,
                        'detail' => "{$actionLabel} rate limit aktif untuk IP {$request->ip()} (retry {$retryAfter}s)",
                    ],
                ], 429, $headers);
            };
        };

        RateLimiter::for('kanban-move', function (Request $request) use ($rateLimitResponse): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute((int) config('kanban.rate_limits.move_per_minute', 90))
                    ->by("kanban:move:min:{$ip}")
                    ->response($rateLimitResponse('MOVE', 'Terlalu banyak perpindahan kartu dalam waktu singkat.')),
            ];
        });

        RateLimiter::for('kanban-write', function (Request $request) use ($rateLimitResponse): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute((int) config('kanban.rate_limits.write_per_minute', 30))
                    ->by("kanban:write:min:{$ip}")
                    ->response($rateLimitResponse('WRITE', 'Terlalu banyak perubahan tiket dalam waktu singkat.')),
            ];
        });

        RateLimiter::for('kanban-reset', function (Request $request) use ($rateLimitResponse): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute((int) config('kanban.rate_limits.reset_per_minute', 5))
                    ->by("kanban:reset:min:{$ip}")
                    ->response($rateLimitResponse('RESET', 'Permintaan Reset Demo terlalu sering.')),
                Limit::perHour((int) config('kanban.rate_limits.reset_per_hour', 25))
                    ->by("kanban:reset:hour:{$ip}")
                    ->response($rateLimitResponse('RESET', 'Batas Reset Demo per jam tercapai.')),
            ];
        });
    }
}
