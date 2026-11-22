<?php

namespace App\Services;

use App\Models\Issue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class IssuePositionService
{
    private const SCALE = 10;

    /**
     * Calculate fractional position between two neighbors using arbitrary-precision BigDecimal.
     *
     * @return array{position: string, needs_rebalance: bool}
     */
    public function calculatePosition(?string $prevPosition, ?string $nextPosition): array
    {
        $step = BigDecimal::of((string) config('kanban.position_step', '1000.0000000000'));
        $threshold = BigDecimal::of((string) config('kanban.rebalance_threshold', '0.0000100000'));
        $zero = BigDecimal::zero();

        $prev = $prevPosition !== null && $prevPosition !== '' ? BigDecimal::of($prevPosition) : null;
        $next = $nextPosition !== null && $nextPosition !== '' ? BigDecimal::of($nextPosition) : null;

        // Dropped into an empty column
        if ($prev === null && $next === null) {
            return [
                'position' => $this->formatDecimal($step),
                'needs_rebalance' => false,
            ];
        }

        // Dropped at the bottom of a column
        if ($prev !== null && $next === null) {
            $newPos = $prev->plus($step);

            return [
                'position' => $this->formatDecimal($newPos),
                'needs_rebalance' => false,
            ];
        }

        // Dropped at the very top of a column
        if ($prev === null && $next !== null) {
            if ($next->isLessThanOrEqualTo($threshold)) {
                return [
                    'position' => $this->formatDecimal($step),
                    'needs_rebalance' => true,
                ];
            }

            $newPos = $next->dividedBy(2, self::SCALE, RoundingMode::HalfUp);
            $gapToZero = $newPos->minus($zero);
            $gapToNext = $next->minus($newPos);

            if ($gapToZero->isLessThan($threshold) || $gapToNext->isLessThan($threshold)) {
                return [
                    'position' => $this->formatDecimal($newPos),
                    'needs_rebalance' => true,
                ];
            }

            return [
                'position' => $this->formatDecimal($newPos),
                'needs_rebalance' => false,
            ];
        }

        // Dropped between prev and next
        $gap = $next->minus($prev);
        if ($gap->isLessThanOrEqualTo($zero) || $gap->isLessThan($threshold)) {
            return [
                'position' => $this->formatDecimal($prev),
                'needs_rebalance' => true,
            ];
        }

        $mid = $prev->plus($next)->dividedBy(2, self::SCALE, RoundingMode::HalfUp);
        $leftGap = $mid->minus($prev);
        $rightGap = $next->minus($mid);

        if ($leftGap->isLessThan($threshold) || $rightGap->isLessThan($threshold)) {
            return [
                'position' => $this->formatDecimal($mid),
                'needs_rebalance' => true,
            ];
        }

        return [
            'position' => $this->formatDecimal($mid),
            'needs_rebalance' => false,
        ];
    }

    /**
     * Move an issue to target column & fractional index, automatically rebalancing
     * the target column inside a single DB transaction when precision gap narrows below threshold.
     *
     * @return array{
     *   issue: Issue,
     *   rebalanced: bool,
     *   queries_executed: int,
     *   rebalanced_positions: array<int, string>|null
     * }
     */
    public function moveIssue(
        Issue $issue,
        int $targetColumnId,
        ?string $prevPosition,
        ?string $nextPosition,
        ?int $prevIssueId = null,
        ?int $nextIssueId = null,
    ): array {
        return DB::transaction(function () use (
            $issue,
            $targetColumnId,
            $prevPosition,
            $nextPosition,
            $prevIssueId,
            $nextIssueId,
        ): array {
            $calc = $this->calculatePosition($prevPosition, $nextPosition);

            if (! $calc['needs_rebalance']) {
                $issue->column_id = $targetColumnId;
                $issue->position = $calc['position'];
                $issue->save();

                return [
                    'issue' => $issue->fresh(['assignee']),
                    'rebalanced' => false,
                    'queries_executed' => 1,
                    'rebalanced_positions' => null,
                ];
            }

            // Rebalance target column atomically while preserving exact drop slot
            $siblings = Issue::query()
                ->forSandbox($issue->sandbox_token)
                ->where('column_id', $targetColumnId)
                ->where('id', '!=', $issue->id)
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $ordered = [];
            $inserted = false;

            if ($prevIssueId === null && $nextIssueId !== null) {
                // Inserted right before nextIssueId (or at top)
                foreach ($siblings as $sibling) {
                    if (! $inserted && $sibling->id === $nextIssueId) {
                        $ordered[] = $issue;
                        $inserted = true;
                    }
                    $ordered[] = $sibling;
                }
            } elseif ($prevIssueId !== null) {
                // Inserted right after prevIssueId
                foreach ($siblings as $sibling) {
                    $ordered[] = $sibling;
                    if (! $inserted && $sibling->id === $prevIssueId) {
                        $ordered[] = $issue;
                        $inserted = true;
                    }
                }
            } else {
                // Fallback: insert by comparing decimal position
                $targetPos = BigDecimal::of($calc['position']);
                foreach ($siblings as $sibling) {
                    $siblingPos = BigDecimal::of((string) $sibling->position);
                    if (! $inserted && $siblingPos->isGreaterThan($targetPos)) {
                        $ordered[] = $issue;
                        $inserted = true;
                    }
                    $ordered[] = $sibling;
                }
            }

            if (! $inserted) {
                if ($prevPosition === null && $nextPosition !== null) {
                    array_unshift($ordered, $issue);
                } else {
                    $ordered[] = $issue;
                }
            }

            $step = BigDecimal::of((string) config('kanban.position_step', '1000.0000000000'));
            $rebalancedMap = [];
            $queries = 0;

            foreach ($ordered as $index => $item) {
                $newPosition = $this->formatDecimal($step->multipliedBy($index + 1));
                $item->column_id = $targetColumnId;
                $item->position = $newPosition;
                $item->save();
                $rebalancedMap[$item->id] = $newPosition;
                $queries++;
            }

            return [
                'issue' => $issue->fresh(['assignee']),
                'rebalanced' => true,
                'queries_executed' => $queries,
                'rebalanced_positions' => $rebalancedMap,
            ];
        });
    }

    /**
     * Compute the append position at the bottom of a column.
     */
    public function nextAppendPosition(string $sandboxToken, int $columnId): string
    {
        $step = BigDecimal::of((string) config('kanban.position_step', '1000.0000000000'));
        $max = Issue::query()
            ->forSandbox($sandboxToken)
            ->where('column_id', $columnId)
            ->max('position');

        if ($max === null) {
            return $this->formatDecimal($step);
        }

        return $this->formatDecimal(BigDecimal::of((string) $max)->plus($step));
    }

    private function formatDecimal(BigDecimal $value): string
    {
        return (string) $value->toScale(self::SCALE, RoundingMode::HalfUp);
    }
}
