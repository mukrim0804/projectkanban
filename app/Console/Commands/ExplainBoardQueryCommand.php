<?php

namespace App\Console\Commands;

use App\Models\Column;
use App\Models\Issue;
use App\Services\KanbanSandboxService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExplainBoardQueryCommand extends Command
{
    protected $signature = 'kanban:explain-board
        {--sandbox=EXPLAIN-DEMO : Sandbox token used for the board query}
        {--seed-noise=0 : Temporarily insert extra noise sandboxes inside a rolled-back transaction so the planner evaluates index selectivity}';

    protected $description = 'Run EXPLAIN ANALYZE on the core Kanban board hydration query against the active database driver';

    public function handle(KanbanSandboxService $sandboxService): int
    {
        $sandboxToken = (string) $this->option('sandbox');
        $noiseSandboxes = max(0, (int) $this->option('seed-noise'));
        $driver = DB::getDriverName();

        $sandboxService->ensureSandboxSeeded($sandboxToken);
        $columnIds = Column::query()->orderBy('sort_order')->pluck('id')->all();

        if (empty($columnIds)) {
            $this->error('No columns found in database.');

            return self::FAILURE;
        }

        $query = Issue::query()
            ->where('sandbox_token', $sandboxToken)
            ->whereIn('column_id', $columnIds)
            ->orderBy('position')
            ->orderBy('id');

        $sql = $query->toSql();
        $bindings = $query->getBindings();

        $explainSql = match ($driver) {
            'pgsql' => 'EXPLAIN (ANALYZE, BUFFERS) '.$sql,
            'mysql', 'mariadb' => 'EXPLAIN ANALYZE '.$sql,
            'sqlite' => 'EXPLAIN QUERY PLAN '.$sql,
            default => 'EXPLAIN '.$sql,
        };

        $rows = [];
        $runExplain = function () use ($driver, $explainSql, $bindings, $noiseSandboxes, $columnIds, &$rows): void {
            if ($noiseSandboxes > 0) {
                $now = now()->toDateTimeString();
                $batch = [];
                for ($s = 1; $s <= $noiseSandboxes; $s++) {
                    $token = sprintf('NOISE-%05d', $s);
                    foreach ($columnIds as $colIdx => $colId) {
                        for ($i = 1; $i <= 3; $i++) {
                            $batch[] = [
                                'sandbox_token' => $token,
                                'column_id' => $colId,
                                'assignee_id' => null,
                                'ticket_code' => sprintf('DEV-%d%02d', $colIdx + 1, $i),
                                'title' => "Noise issue {$s}-{$colIdx}-{$i}",
                                'description' => null,
                                'type' => 'feature',
                                'priority' => 'medium',
                                'position' => sprintf('%d.0000000000', $i * 1000),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    if (count($batch) >= 300) {
                        Issue::query()->insert($batch);
                        $batch = [];
                    }
                }
                if (! empty($batch)) {
                    Issue::query()->insert($batch);
                }

                if ($driver === 'pgsql') {
                    DB::statement('ANALYZE issues');
                } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                    DB::statement('ANALYZE TABLE issues');
                }
            }

            $rows = DB::select($explainSql, $bindings);
        };

        if ($noiseSandboxes > 0) {
            DB::beginTransaction();
            try {
                $runExplain();
            } finally {
                DB::rollBack();
            }
        } else {
            $runExplain();
        }

        $this->info("Driver: {$driver}");
        $this->line("SQL: {$sql}");
        $this->line('Bindings: '.json_encode($bindings));
        if ($noiseSandboxes > 0) {
            $this->line("Noise sandboxes (rolled back): {$noiseSandboxes} (".($noiseSandboxes * count($columnIds) * 3).' rows)');
        }
        $this->newLine();
        $this->info('=== QUERY PLAN ===');

        foreach ($rows as $row) {
            $values = array_values((array) $row);
            $this->line(implode(' | ', array_map(static fn ($v) => (string) $v, $values)));
        }

        return self::SUCCESS;
    }
}
