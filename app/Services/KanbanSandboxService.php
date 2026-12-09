<?php

namespace App\Services;

use App\Http\Resources\ColumnResource;
use App\Http\Resources\MemberResource;
use App\Models\Column;
use App\Models\Issue;
use App\Models\Member;
use Database\Seeders\KanbanMetadataSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KanbanSandboxService
{
    public const SESSION_KEY = 'kanban_sandbox_token';

    /**
     * Resolve Zero-Auth guest sandbox token safely with anti-bot flood guard.
     */
    public function resolveSandboxToken(Request $request): string
    {
        $allowHeaderToken = ! app()->isProduction() || (bool) config('kanban.allow_header_token', false);
        if ($allowHeaderToken) {
            $headerToken = trim((string) $request->header('X-Sandbox-Token', ''));
            if ($headerToken !== '') {
                return preg_replace('/[^A-Za-z0-9_-]/', '', substr($headerToken, 0, 32)) ?: 'default';
            }
        }

        $ipHash = substr(hash('sha256', (string) $request->ip()), 0, 12);

        if ($request->hasSession()) {
            $token = (string) $request->session()->get(self::SESSION_KEY, '');
            if ($token !== '') {
                return $token;
            }

            $maxPerIp = max(1, (int) config('kanban.max_new_sandboxes_per_ip', 3));
            $windowSeconds = max(60, (int) config('kanban.ip_sandbox_window_minutes', 30) * 60);
            $countKey = "kanban:ip-seed-count:{$ipHash}";
            $lastTokenKey = "kanban:ip-last-token:{$ipHash}";

            $issuedCount = (int) Cache::get($countKey, 0);
            $cachedLastToken = (string) Cache::get($lastTokenKey, '');

            if ($issuedCount >= $maxPerIp && $cachedLastToken !== '') {
                $request->session()->put(self::SESSION_KEY, $cachedLastToken);

                return $cachedLastToken;
            }

            $token = 'KBN-'.strtoupper(Str::random(6));
            $request->session()->put(self::SESSION_KEY, $token);
            Cache::put($countKey, $issuedCount + 1, $windowSeconds);
            Cache::put($lastTokenKey, $token, $windowSeconds);

            return $token;
        }

        return 'KBN-IP-'.strtoupper(substr($ipHash, 0, 8));
    }

    /**
     * Ensure global columns & members exist (auto-bootstrap on fresh DB).
     */
    public function ensureMetadataSeeded(): void
    {
        if (Column::query()->count() < 4 || Member::query()->count() < 5) {
            (new KanbanMetadataSeeder)->run();
        }
    }

    /**
     * Auto-seed a sandbox with 10 realistic engineering issues if empty.
     */
    public function ensureSandboxSeeded(string $sandboxToken): bool
    {
        $this->ensureMetadataSeeded();
        $this->pruneStaleSandboxes(force: false);

        if (Issue::query()->forSandbox($sandboxToken)->exists()) {
            return false;
        }

        DB::transaction(function () use ($sandboxToken): void {
            if (Issue::query()->forSandbox($sandboxToken)->exists()) {
                return;
            }

            $this->seedInitialIssues($sandboxToken);
        });

        return true;
    }

    /**
     * Reset sandbox back to pristine initial engineering sprint data.
     *
     * @return array{deleted: int, seeded: int}
     */
    public function resetSandbox(string $sandboxToken): array
    {
        $this->ensureMetadataSeeded();

        $cooldownSeconds = max(0, (int) config('kanban.reset_cooldown_seconds', 5));
        if ($cooldownSeconds > 0) {
            Cache::put("kanban:reset-cooldown:{$sandboxToken}", now()->timestamp + $cooldownSeconds, $cooldownSeconds);
        }

        return DB::transaction(function () use ($sandboxToken): array {
            $deleted = Issue::query()->forSandbox($sandboxToken)->delete();
            $seeded = $this->seedInitialIssues($sandboxToken);

            return [
                'deleted' => $deleted,
                'seeded' => $seeded,
            ];
        });
    }

    public function checkResetCooldown(string $sandboxToken): ?int
    {
        $unlockAt = (int) Cache::get("kanban:reset-cooldown:{$sandboxToken}", 0);
        if ($unlockAt <= now()->timestamp) {
            return null;
        }

        return max(1, $unlockAt - now()->timestamp);
    }

    public function isIssueQuotaExceeded(string $sandboxToken): bool
    {
        $maxIssues = max(10, (int) config('kanban.max_issues_per_sandbox', 40));

        return Issue::query()->forSandbox($sandboxToken)->count() >= $maxIssues;
    }

    public function nextTicketCode(string $sandboxToken): string
    {
        $codes = Issue::query()
            ->forSandbox($sandboxToken)
            ->pluck('ticket_code');

        $maxNumber = 100;
        foreach ($codes as $code) {
            if (preg_match('/DEV-(\d+)/', (string) $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        return 'DEV-'.($maxNumber + 1);
    }

    /**
     * Build complete board payload formatted via API Resources for Inertia Hydration or Reset.
     *
     * @return array{
     *   initialColumns: array<int, mixed>,
     *   members: array<int, mixed>,
     *   sandbox: array<string, mixed>
     * }
     */
    public function getHydrationPayload(string $sandboxToken): array
    {
        $this->ensureSandboxSeeded($sandboxToken);

        $columns = Column::query()
            ->orderBy('sort_order')
            ->with(['issues' => function ($query) use ($sandboxToken): void {
                $query->where('sandbox_token', $sandboxToken)
                    ->with('assignee')
                    ->reorder()
                    ->orderBy('position')
                    ->orderBy('id');
            }])
            ->get();

        $members = Member::query()->orderBy('id')->get();

        return [
            'initialColumns' => ColumnResource::collection($columns)->resolve(),
            'members' => MemberResource::collection($members)->resolve(),
            'sandbox' => [
                'token' => $sandboxToken,
                'maxIssues' => (int) config('kanban.max_issues_per_sandbox', 40),
                'rebalanceThreshold' => (string) config('kanban.rebalance_threshold', '0.0000100000'),
                'positionStep' => (string) config('kanban.position_step', '1000.0000000000'),
            ],
        ];
    }

    /**
     * Opportunistically remove stale or excess sandbox sessions to keep database storage compact.
     */
    public function pruneStaleSandboxes(bool $force = false, ?int $ttlHours = null): int
    {
        if (! $force) {
            if (! Cache::add('kanban:prune-lock', 1, 600)) {
                return 0;
            }
        }

        $hours = $ttlHours ?? max(1, (int) config('kanban.sandbox_ttl_hours', 24));
        $cutoff = now()->subHours($hours)->toDateTimeString();
        $deletedSandboxes = 0;

        $expiredTokens = Issue::query()
            ->select('sandbox_token', DB::raw('MAX(updated_at) as last_activity'))
            ->groupBy('sandbox_token')
            ->havingRaw('MAX(updated_at) < ?', [$cutoff])
            ->pluck('sandbox_token')
            ->all();

        if (! empty($expiredTokens)) {
            Issue::query()->whereIn('sandbox_token', $expiredTokens)->delete();
            $deletedSandboxes += count($expiredTokens);
        }

        $maxActive = max(10, (int) config('kanban.max_active_sandboxes', 60));
        $activeTokens = Issue::query()
            ->select('sandbox_token', DB::raw('MAX(updated_at) as last_activity'))
            ->groupBy('sandbox_token')
            ->orderByRaw('MAX(updated_at) DESC')
            ->pluck('sandbox_token')
            ->all();

        if (count($activeTokens) > $maxActive) {
            $overflowTokens = array_slice($activeTokens, $maxActive);
            Issue::query()->whereIn('sandbox_token', $overflowTokens)->delete();
            $deletedSandboxes += count($overflowTokens);
        }

        return $deletedSandboxes;
    }

    private function seedInitialIssues(string $sandboxToken): int
    {
        $columns = Column::query()->pluck('id', 'slug');
        $members = Member::query()->orderBy('id')->pluck('id')->values();

        $m = static fn (int $idx): ?int => $members->get($idx % max(1, $members->count()));

        $seedData = [
            // Backlog (3)
            [
                'column_id' => $columns['backlog'],
                'assignee_id' => $m(1),
                'ticket_code' => 'DEV-104',
                'title' => 'Implementasikan webhook signature HMAC-SHA256 untuk payment callback',
                'description' => 'Verifikasi header X-Signature-256 dengan hash_equals() sebelum memproses pembaruan status invoice agar mencegah spoofed callback.',
                'type' => 'feature',
                'priority' => 'high',
                'position' => '1000.0000000000',
            ],
            [
                'column_id' => $columns['backlog'],
                'assignee_id' => $m(3),
                'ticket_code' => 'DEV-107',
                'title' => 'Optimasi indeks komposit tabel audit_logs untuk query rentang tanggal',
                'description' => 'Tambahkan composite index (sandbox_token, created_at) dan periksa EXPLAIN plan untuk menurunkan waktu query di bawah 15ms.',
                'type' => 'refactor',
                'priority' => 'medium',
                'position' => '2000.0000000000',
            ],
            [
                'column_id' => $columns['backlog'],
                'assignee_id' => $m(4),
                'ticket_code' => 'DEV-109',
                'title' => 'Tambahkan skenario E2E test keyboard navigation pada Slide-Over Drawer',
                'description' => 'Pastikan tombol Escape menutup drawer dengan aman serta fokus input kembali ke kartu pemicu tanpa kebocoran event listener.',
                'type' => 'feature',
                'priority' => 'low',
                'position' => '3000.0000000000',
            ],

            // In Progress (3) — DEV-102 berada di sini sesuai Skenario Uji HR 35 Detik
            [
                'column_id' => $columns['in-progress'],
                'assignee_id' => $m(0),
                'ticket_code' => 'DEV-101',
                'title' => 'Rancang service Fractional Indexing dengan BigDecimal presisi 10 digit',
                'description' => 'Gunakan DECIMAL(20,10) agar drag-and-drop cukup mengeksekusi 1 query UPDATE per perpindahan kartu dan rebalance otomatis saat selisih < 0.00001.',
                'type' => 'feature',
                'priority' => 'urgent',
                'position' => '1000.0000000000',
            ],
            [
                'column_id' => $columns['in-progress'],
                'assignee_id' => $m(2),
                'ticket_code' => 'DEV-102',
                'title' => 'Integrasi Pinia Optimistic UI & snapshot rollback saat drag-and-drop',
                'description' => 'Simpan deep clone kolom sebelum mutasi 0ms; jika endpoint JSON mengembalikan HTTP 500/422, pulihkan posisi kartu seketika beserta log telemetri.',
                'type' => 'feature',
                'priority' => 'high',
                'position' => '2000.0000000000',
            ],
            [
                'column_id' => $columns['in-progress'],
                'assignee_id' => $m(1),
                'ticket_code' => 'DEV-105',
                'title' => 'Perbaiki race condition saat dua request reorder tiba berurutan cepat',
                'description' => 'Terapkan row-level lockForUpdate() pada cabang rebalancing transaksi database dan kembalikan peta posisi terbaru ke klien.',
                'type' => 'bug',
                'priority' => 'urgent',
                'position' => '3000.0000000000',
            ],

            // Review (2)
            [
                'column_id' => $columns['review'],
                'assignee_id' => $m(2),
                'ticket_code' => 'DEV-103',
                'title' => 'Perbaiki clipping badge prioritas pada layar mobile 375px',
                'description' => 'Sesuaikan wrapping metadata kartu dan tambahkan quick column tabs agar papan tetap presisi di viewport mobile tanpa horizontal overflow.',
                'type' => 'bug',
                'priority' => 'medium',
                'position' => '1000.0000000000',
            ],
            [
                'column_id' => $columns['review'],
                'assignee_id' => $m(0),
                'ticket_code' => 'DEV-106',
                'title' => 'Ekstrak validasi mutasi tiket ke Laravel FormRequest terpusat',
                'description' => 'Pisahkan aturan validasi StoreIssueRequest, UpdateIssueRequest, dan MoveIssueRequest agar controller tetap ramping dan mudah diuji.',
                'type' => 'refactor',
                'priority' => 'medium',
                'position' => '2000.0000000000',
            ],

            // Done (2)
            [
                'column_id' => $columns['done'],
                'assignee_id' => $m(3),
                'ticket_code' => 'DEV-108',
                'title' => 'Konfigurasi build statis Vite 8 + Tailwind v4 ramah cPanel tanpa SSR',
                'description' => 'Compile seluruh komponen Vue 3 SFC ke public/build/manifest.json secara lokal sehingga shared hosting cukup menjalankan PHP 8.3.',
                'type' => 'refactor',
                'priority' => 'high',
                'position' => '1000.0000000000',
            ],
            [
                'column_id' => $columns['done'],
                'assignee_id' => $m(4),
                'ticket_code' => 'DEV-110',
                'title' => 'Setup Zero-Auth Sandbox hydration via Inertia props (0 extra fetch)',
                'description' => 'Suntikkan initialColumns dan members langsung pada respons HTML pertama dilengkapi anti-spam rate limiter per IP dan tombol Reset Demo.',
                'type' => 'feature',
                'priority' => 'high',
                'position' => '2000.0000000000',
            ],
        ];

        $now = now();
        $rows = [];
        foreach ($seedData as $item) {
            $rows[] = array_merge($item, [
                'sandbox_token' => $sandboxToken,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Issue::query()->insert($rows);

        return count($rows);
    }
}
