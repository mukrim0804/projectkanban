<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $startedAt = hrtime(true);
        $databaseOk = false;

        try {
            DB::select('SELECT 1');
            $databaseOk = true;
        } catch (Throwable) {
            $databaseOk = false;
        }

        $latencyMs = round((hrtime(true) - $startedAt) / 1_000_000, 2);

        return response()->json([
            'status' => $databaseOk ? 'ok' : 'degraded',
            'timestamp' => now()->utc()->toIso8601String(),
            'checks' => [
                'database' => [
                    'ok' => $databaseOk,
                    'latency_ms' => $latencyMs,
                ],
            ],
        ], $databaseOk ? 200 : 503, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
