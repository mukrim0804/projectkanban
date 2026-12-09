<?php

namespace App\Console\Commands;

use App\Services\KanbanSandboxService;
use Illuminate\Console\Command;

class PruneKanbanSandboxesCommand extends Command
{
    protected $signature = 'kanban:prune-sandboxes {--hours= : Override TTL hours before sandboxes are deleted}';

    protected $description = 'Prune expired or excess Zero-Auth Kanban sandbox rows to keep database storage compact';

    public function handle(KanbanSandboxService $sandboxService): int
    {
        $hours = $this->option('hours') !== null
            ? max(1, (int) $this->option('hours'))
            : (int) config('kanban.sandbox_ttl_hours', 24);

        $deleted = $sandboxService->pruneStaleSandboxes(force: true, ttlHours: $hours);

        $this->info("Pruned {$deleted} expired/excess kanban sandbox(es) (TTL {$hours}h).");

        return self::SUCCESS;
    }
}
