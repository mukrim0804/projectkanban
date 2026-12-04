<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetAppLocale;
use App\Services\KanbanSandboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BoardController extends Controller
{
    public function __construct(
        private readonly KanbanSandboxService $sandboxService,
    ) {}

    /**
     * Switch application locale and sync the plain shared cookie across subdomains.
     */
    public function switchLocale(Request $request, string $locale): JsonResponse|RedirectResponse
    {
        $resolved = SetAppLocale::persistLocale($request, $locale);
        App::setLocale($resolved);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'locale' => $resolved,
            ]);
        }

        $previous = url()->previous();
        $parsed = parse_url($previous);
        $target = route('kanban.home');

        $previousHost = isset($parsed['host']) ? strtolower((string) $parsed['host']) : null;
        $currentHost = strtolower((string) $request->getHost());
        $isSameHost = $previousHost === null || $previousHost === $currentHost;

        if ($isSameHost && ! empty($parsed['path']) && ! str_starts_with($parsed['path'], '/lang/')) {
            $queryParams = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $queryParams);
                unset($queryParams['lang']);
            }

            $base = (! empty($parsed['scheme']) && ! empty($parsed['host']))
                ? $parsed['scheme'].'://'.$parsed['host'].(! empty($parsed['port']) ? ':'.$parsed['port'] : '')
                : '';

            $queryString = http_build_query($queryParams);
            $target = $base.$parsed['path'].($queryString !== '' ? '?'.$queryString : '');
        }

        return redirect()->to($target);
    }

    /**
     * Render the Kanban Board with Zero-Spinner initial hydration via Inertia props.
     */
    public function index(Request $request): InertiaResponse
    {
        $startedAt = microtime(true);
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $payload = $this->sandboxService->getHydrationPayload($sandboxToken);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);
        $isEn = app()->getLocale() === 'en';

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
                'summary' => $isEn
                    ? 'HYDRATED VIA INERTIA PROPS (0 extra fetch)'
                    : 'HYDRATED VIA INERTIA PROPS (0 fetch tambahan)',
                'detail' => $isEn
                    ? "Sandbox {$sandboxToken} loaded directly from the first HTML response ({$durationMs}ms)."
                    : "Sandbox {$sandboxToken} dimuat penuh langsung dari respons HTML pertama ({$durationMs}ms).",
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
        $isEn = app()->getLocale() === 'en';

        $remainingCooldown = $this->sandboxService->checkResetCooldown($sandboxToken);
        if ($remainingCooldown !== null) {
            return response()->json([
                'success' => false,
                'message' => $isEn
                    ? "Anti-spam cooldown active. Please wait {$remainingCooldown} seconds before resetting again."
                    : "Cooldown anti-spam aktif. Tunggu {$remainingCooldown} detik sebelum Reset Demo lagi.",
                'retry_after' => $remainingCooldown,
                'meta' => [
                    'action' => 'COOLDOWN_429',
                    'status_code' => 429,
                    'duration_ms' => round((microtime(true) - $startedAt) * 1000, 1),
                    'detail' => $isEn
                        ? "Reset triggered too fast on {$sandboxToken} — cooldown {$remainingCooldown}s"
                        : "Reset terlalu cepat pada {$sandboxToken} — cooldown {$remainingCooldown}s",
                ],
            ], 429, ['Retry-After' => (string) $remainingCooldown]);
        }

        $stats = $this->sandboxService->resetSandbox($sandboxToken);
        $payload = $this->sandboxService->getHydrationPayload($sandboxToken);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return response()->json([
            'success' => true,
            'message' => $isEn
                ? 'Kanban demo reset back to the initial sprint state.'
                : 'Demo Kanban berhasil di-reset ke kondisi awal sprint.',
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
