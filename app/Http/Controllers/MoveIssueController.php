<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoveIssueRequest;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Services\IssuePositionService;
use App\Services\KanbanSandboxService;
use Illuminate\Http\JsonResponse;

class MoveIssueController extends Controller
{
    public function __construct(
        private readonly KanbanSandboxService $sandboxService,
        private readonly IssuePositionService $positionService,
    ) {}

    public function __invoke(MoveIssueRequest $request, Issue $issue): JsonResponse
    {
        $startedAt = microtime(true);
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $isEn = app()->getLocale() === 'en';

        if ($issue->sandbox_token !== $sandboxToken) {
            return response()->json([
                'success' => false,
                'message' => $isEn
                    ? 'Issue not found in the active sandbox session.'
                    : 'Tiket tidak ditemukan pada sesi sandbox aktif.',
            ], 404);
        }

        if ($request->boolean('simulate_failure')) {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

            return response()->json([
                'success' => false,
                'simulated' => true,
                'message' => $isEn
                    ? "Simulated API Failure active: moving {$issue->ticket_code} was rejected by the server (HTTP 500). Pinia restored the initial position snapshot."
                    : "Simulasi API Failure aktif: perpindahan {$issue->ticket_code} ditolak server (HTTP 500). Pinia memulihkan snapshot posisi awal.",
                'meta' => [
                    'action' => 'ROLLBACK_TRIGGERED',
                    'status_code' => 500,
                    'duration_ms' => $durationMs,
                    'detail' => "PATCH /kanban/issues/{$issue->id}/move | ROLLBACK TRIGGERED (500) ({$durationMs}ms)",
                ],
            ], 500);
        }

        $validated = $request->validated();

        $result = $this->positionService->moveIssue(
            issue: $issue,
            targetColumnId: (int) $validated['target_column_id'],
            prevPosition: isset($validated['prev_position']) ? (string) $validated['prev_position'] : null,
            nextPosition: isset($validated['next_position']) ? (string) $validated['next_position'] : null,
            prevIssueId: isset($validated['prev_issue_id']) ? (int) $validated['prev_issue_id'] : null,
            nextIssueId: isset($validated['next_issue_id']) ? (int) $validated['next_issue_id'] : null,
        );

        $updatedIssue = $result['issue'];
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);
        $posDisplay = number_format((float) $updatedIssue->position, 5, '.', '');
        $rebalanceNote = $result['rebalanced']
            ? " | AUTO-REBALANCED ({$result['queries_executed']} rows in TX)"
            : ' | 1 UPDATE query (Fractional Index)';

        return response()->json([
            'success' => true,
            'issue' => (new IssueResource($updatedIssue))->resolve(),
            'rebalanced' => $result['rebalanced'],
            'rebalanced_positions' => $result['rebalanced_positions'],
            'meta' => [
                'action' => $result['rebalanced'] ? 'REBALANCED' : 'SYNCED',
                'status_code' => 200,
                'duration_ms' => $durationMs,
                'position' => $updatedIssue->position,
                'position_display' => $posDisplay,
                'queries_executed' => $result['queries_executed'],
                'detail' => "PATCH /kanban/issues/{$updatedIssue->id}/move | 200 OK ({$durationMs}ms) | New Position: {$posDisplay}{$rebalanceNote}",
            ],
        ]);
    }
}
