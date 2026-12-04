<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIssueRequest;
use App\Http\Requests\UpdateIssueRequest;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Services\IssuePositionService;
use App\Services\KanbanSandboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IssueController extends Controller
{
    public function __construct(
        private readonly KanbanSandboxService $sandboxService,
        private readonly IssuePositionService $positionService,
    ) {}

    public function store(StoreIssueRequest $request): JsonResponse
    {
        $startedAt = microtime(true);
        $sandboxToken = $this->sandboxService->resolveSandboxToken($request);
        $this->sandboxService->ensureSandboxSeeded($sandboxToken);
        $isEn = app()->getLocale() === 'en';

        if ($request->boolean('simulate_failure')) {
            return $this->simulatedFailureResponse(
                'POST /kanban/issues',
                $startedAt,
                $isEn
                    ? 'Simulated failure while creating a new issue (HTTP 500).'
                    : 'Simulasi gagal membuat tiket baru (HTTP 500).'
            );
        }

        if ($this->sandboxService->isIssueQuotaExceeded($sandboxToken)) {
            $max = (int) config('kanban.max_issues_per_sandbox', 40);

            return response()->json([
                'success' => false,
                'message' => $isEn
                    ? "Maximum limit of {$max} issues per sandbox session reached. Delete an issue or click Reset Demo."
                    : "Batas maksimal {$max} tiket per sesi sandbox tercapai. Hapus tiket atau klik Reset Demo.",
                'meta' => [
                    'action' => 'QUOTA_GUARD',
                    'status_code' => 422,
                    'duration_ms' => round((microtime(true) - $startedAt) * 1000, 1),
                    'detail' => $isEn
                        ? "Sandbox {$sandboxToken} reached the {$max}-issue limit."
                        : "Sandbox {$sandboxToken} mencapai batas {$max} tiket.",
                ],
            ], 422);
        }

        $validated = $request->validated();
        $position = $this->positionService->nextAppendPosition($sandboxToken, (int) $validated['column_id']);
        $ticketCode = $this->sandboxService->nextTicketCode($sandboxToken);

        $issue = Issue::query()->create([
            'sandbox_token' => $sandboxToken,
            'column_id' => (int) $validated['column_id'],
            'assignee_id' => $validated['assignee_id'] ?? null,
            'ticket_code' => $ticketCode,
            'title' => trim((string) $validated['title']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'type' => $validated['type'],
            'priority' => $validated['priority'],
            'position' => $position,
        ]);

        $issue->load('assignee');
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return response()->json([
            'success' => true,
            'message' => $isEn
                ? "Issue {$issue->ticket_code} created successfully."
                : "Tiket {$issue->ticket_code} berhasil dibuat.",
            'issue' => (new IssueResource($issue))->resolve(),
            'meta' => [
                'action' => 'ISSUE_CREATED',
                'status_code' => 201,
                'duration_ms' => $durationMs,
                'position' => $issue->position,
                'detail' => "POST /kanban/issues | 201 Created ({$durationMs}ms) | {$issue->ticket_code} @ ".number_format((float) $issue->position, 5, '.', ''),
            ],
        ], 201);
    }

    public function update(UpdateIssueRequest $request, Issue $issue): JsonResponse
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
            return $this->simulatedFailureResponse(
                "PATCH /kanban/issues/{$issue->id}",
                $startedAt,
                $isEn
                    ? 'Simulated server failure while saving issue changes.'
                    : 'Simulasi kegagalan server saat menyimpan perubahan tiket.'
            );
        }

        $validated = $request->validated();
        $columnChanged = isset($validated['column_id']) && (int) $validated['column_id'] !== (int) $issue->column_id;

        $updatePayload = [
            'title' => trim((string) $validated['title']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'type' => $validated['type'],
            'priority' => $validated['priority'],
            'assignee_id' => $validated['assignee_id'] ?? null,
        ];

        if ($columnChanged) {
            $updatePayload['column_id'] = (int) $validated['column_id'];
            $updatePayload['position'] = $this->positionService->nextAppendPosition($sandboxToken, (int) $validated['column_id']);
        }

        $issue->fill($updatePayload);
        $issue->save();
        $issue->load('assignee');

        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return response()->json([
            'success' => true,
            'message' => $isEn
                ? "Issue {$issue->ticket_code} updated."
                : "Tiket {$issue->ticket_code} diperbarui.",
            'issue' => (new IssueResource($issue))->resolve(),
            'meta' => [
                'action' => 'ISSUE_UPDATED',
                'status_code' => 200,
                'duration_ms' => $durationMs,
                'position' => $issue->position,
                'detail' => "PATCH /kanban/issues/{$issue->id} | 200 OK ({$durationMs}ms) | {$issue->ticket_code} updated",
            ],
        ]);
    }

    public function destroy(Request $request, Issue $issue): JsonResponse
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
            return $this->simulatedFailureResponse(
                "DELETE /kanban/issues/{$issue->id}",
                $startedAt,
                $isEn
                    ? 'Simulated failure deleting issue — Pinia rollback triggered.'
                    : 'Simulasi gagal menghapus tiket — rollback Pinia dipicu.'
            );
        }

        $ticketCode = $issue->ticket_code;
        $issueId = $issue->id;
        $issue->delete();

        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return response()->json([
            'success' => true,
            'message' => $isEn
                ? "Issue {$ticketCode} deleted successfully."
                : "Tiket {$ticketCode} berhasil dihapus.",
            'deleted_id' => $issueId,
            'meta' => [
                'action' => 'ISSUE_DELETED',
                'status_code' => 200,
                'duration_ms' => $durationMs,
                'detail' => "DELETE /kanban/issues/{$issueId} | 200 OK ({$durationMs}ms) | {$ticketCode} removed",
            ],
        ]);
    }

    private function simulatedFailureResponse(string $endpoint, float $startedAt, string $message): JsonResponse
    {
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);

        return response()->json([
            'success' => false,
            'simulated' => true,
            'message' => $message,
            'meta' => [
                'action' => 'ROLLBACK_TRIGGERED',
                'status_code' => 500,
                'duration_ms' => $durationMs,
                'detail' => "{$endpoint} | 500 SIMULATED FAILURE ({$durationMs}ms) | ROLLBACK TRIGGERED",
            ],
        ], 500);
    }
}
