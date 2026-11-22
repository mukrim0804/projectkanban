<?php

namespace App\Http\Controllers;

use App\Services\KanbanSandboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BoardController extends Controller
{
    public function __construct(
        private readonly KanbanSandboxService $sandboxService,
    ) {}

    /**
     * Render the Kanban Board with Zero-Spinner initial hydration via Inertia props.
     */
    public function index(Request $request): InertiaResponse
    {
        $startedAt = microtime(true);
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $payload = $this->sandboxService->getHydrationPayload($sandboxToken);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return Inertia::render('Kanban/Index', [
            'initialColumns' => $payload['initialColumns'],
            'members' => $payload['members'],
            'sandbox' => $payload['sandbox'],
            'initialTelemetry' => [
                'status' => 'HYDRATED',
                'method' => 'GET',
                'endpoint' => $request->getRequestUri(),
                'statusCode' => 200,
                'durationMs' => $durationMs,
                'summary' => 'HYDRATED VIA INERTIA PROPS (0 extra fetch)',
                'detail' => "Sandbox {$sandboxToken} dimuat penuh langsung dari respons HTML pertama ({$durationMs}ms).",
            ],
        ]);
    }

    /**
     * Reset sandbox board back to initial seeded state.
     */
    public function reset(Request $request): JsonResponse
    {
        $startedAt = microtime(true);
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);

        $remainingCooldown = $this->sandboxService->checkResetCooldown($sandboxToken);
        if ($remainingCooldown !== null) {
            return response()->json([
                'success' => false,
                'message' => "Cooldown anti-spam aktif. Tunggu {$remainingCooldown} detik sebelum Reset Demo lagi.",
                'retry_after' => $remainingCooldown,
                'meta' => [
                    'action' => 'COOLDOWN_429',
                    'status_code' => 429,
                    'duration_ms' => round((microtime(true) - $startedAt) * 1000, 1),
                    'detail' => "Reset terlalu cepat pada {$sandboxToken} — cooldown {$remainingCooldown}s",
                ],
            ], 429, ['Retry-After' => (string) $remainingCooldown]);
        }

        $stats = $this->sandboxService->resetSandbox($sandboxToken);
        $payload = $this->sandboxService->getHydrationPayload($sandboxToken);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return response()->json([
            'success' => true,
            'message' => 'Demo Kanban berhasil di-reset ke kondisi awal sprint.',
            'columns' => $payload['initialColumns'],
            'members' => $payload['members'],
            'sandbox' => $payload['sandbox'],
            'meta' => [
                'action' => 'RESET_DEMO',
                'status_code' => 200,
                'duration_ms' => $durationMs,
                'deleted' => $stats['deleted'],
                'seeded' => $stats['seeded'],
                'detail' => "POST /kanban/reset | 200 OK ({$durationMs}ms) | Seeded {$stats['seeded']} issues",
            ],
        ]);
    }
}
