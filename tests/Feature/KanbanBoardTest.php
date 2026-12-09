<?php

namespace Tests\Feature;

use App\Models\Column;
use App\Models\Issue;
use App\Models\Member;
use App\Services\IssuePositionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KanbanBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_route_hydrates_inertia_kanban_board_with_four_columns_and_seeded_issues(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Kanban/Index')
            ->has('initialColumns', 4)
            ->has('members', 5)
            ->has('sandbox.token')
            ->where('initialTelemetry.status', 'HYDRATED')
            ->where('initialColumns.0.slug', 'backlog')
            ->where('initialColumns.1.slug', 'in-progress')
            ->where('initialColumns.2.slug', 'review')
            ->where('initialColumns.3.slug', 'done')
        );

        $this->assertSame(10, Issue::query()->count());
        $this->assertTrue(
            Issue::query()
                ->where('ticket_code', 'DEV-102')
                ->whereHas('column', fn ($q) => $q->where('slug', 'in-progress'))
                ->exists()
        );
    }

    public function test_kanban_alias_route_renders_same_inertia_page(): void
    {
        $this->get('/kanban')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Kanban/Index')->has('initialColumns', 4));
    }

    public function test_create_issue_validates_and_generates_sequential_ticket_code(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-CREATE'];
        $this->get('/', $headers)->assertOk();

        $backlog = Column::query()->where('slug', 'backlog')->firstOrFail();
        $member = Member::query()->firstOrFail();

        // Validation failure (title too short & invalid type)
        $this->postJson('/kanban/issues', [
            'column_id' => $backlog->id,
            'title' => 'ab',
            'type' => 'invalid_type',
            'priority' => 'medium',
        ], $headers)->assertStatus(422)->assertJsonValidationErrors(['title', 'type']);

        // Valid creation
        $res = $this->postJson('/kanban/issues', [
            'column_id' => $backlog->id,
            'title' => 'Tambahkan rate limiter pada endpoint webhook',
            'description' => 'Proteksi endpoint dari burst traffic.',
            'type' => 'feature',
            'priority' => 'high',
            'assignee_id' => $member->id,
        ], $headers);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('issue.ticket_code', 'DEV-111')
            ->assertJsonPath('issue.position_display', '4000.00000');
    }

    public function test_move_issue_computes_fractional_midpoint_with_single_update_query(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-FRAC'];
        $this->get('/', $headers)->assertOk();

        $dev102 = Issue::query()->forSandbox('SBX-FRAC')->where('ticket_code', 'DEV-102')->firstOrFail();
        $review = Column::query()->where('slug', 'review')->firstOrFail();

        // Insert between 1000.0000000000 and 2000.0000000000 -> expects 1500.0000000000
        $res = $this->patchJson("/kanban/issues/{$dev102->id}/move", [
            'target_column_id' => $review->id,
            'prev_position' => '1000.0000000000',
            'next_position' => '2000.0000000000',
        ], $headers);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('rebalanced', false)
            ->assertJsonPath('meta.queries_executed', 1)
            ->assertJsonPath('issue.column_id', $review->id)
            ->assertJsonPath('issue.position_display', '1500.00000');

        $dev102->refresh();
        $this->assertSame($review->id, $dev102->column_id);
        $this->assertSame('1500.0000000000', (string) $dev102->position);
    }

    public function test_move_issue_triggers_automatic_rebalancing_when_gap_below_threshold(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-REBAL'];
        $this->get('/', $headers)->assertOk();

        $review = Column::query()->where('slug', 'review')->firstOrFail();
        $reviewIssues = Issue::query()
            ->forSandbox('SBX-REBAL')
            ->where('column_id', $review->id)
            ->orderBy('position')
            ->get();

        // Force two adjacent issues in Review to have a tiny gap (< 0.00001)
        $first = $reviewIssues[0];
        $second = $reviewIssues[1];
        $first->update(['position' => '1000.0000000000']);
        $second->update(['position' => '1000.0000050000']);

        $moving = Issue::query()->forSandbox('SBX-REBAL')->where('ticket_code', 'DEV-102')->firstOrFail();

        $res = $this->patchJson("/kanban/issues/{$moving->id}/move", [
            'target_column_id' => $review->id,
            'prev_position' => '1000.0000000000',
            'next_position' => '1000.0000050000',
            'prev_issue_id' => $first->id,
            'next_issue_id' => $second->id,
        ], $headers);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('rebalanced', true)
            ->assertJsonPath('meta.action', 'REBALANCED');

        $ordered = Issue::query()
            ->forSandbox('SBX-REBAL')
            ->where('column_id', $review->id)
            ->orderBy('position')
            ->get();

        $this->assertCount(3, $ordered);
        $this->assertSame([$first->id, $moving->id, $second->id], $ordered->pluck('id')->all());
        $this->assertSame('1000.0000000000', (string) $ordered[0]->position);
        $this->assertSame('2000.0000000000', (string) $ordered[1]->position);
        $this->assertSame('3000.0000000000', (string) $ordered[2]->position);
    }

    public function test_simulate_api_failure_returns_500_without_mutating_database(): void
    {
        $headers = ['X-Sandbox-Token' => 'SBX-FAIL'];
        $this->get('/', $headers)->assertOk();

        $dev102 = Issue::query()->forSandbox('SBX-FAIL')->where('ticket_code', 'DEV-102')->firstOrFail();
        $originalColId = $dev102->column_id;
        $originalPos = (string) $dev102->position;
        $done = Column::query()->where('slug', 'done')->firstOrFail();

        $this->patchJson("/kanban/issues/{$dev102->id}/move", [
            'target_column_id' => $done->id,
            'prev_position' => null,
            'next_position' => '1000.0000000000',
            'simulate_failure' => true,
        ], $headers)
            ->assertStatus(500)
            ->assertJsonPath('simulated', true)
            ->assertJsonPath('meta.action', 'ROLLBACK_TRIGGERED');

        $dev102->refresh();
        $this->assertSame($originalColId, $dev102->column_id);
        $this->assertSame($originalPos, (string) $dev102->position);
    }

    public function test_update_delete_and_sandbox_isolation(): void
    {
        $headersA = ['X-Sandbox-Token' => 'SBX-ALPHA'];
        $headersB = ['X-Sandbox-Token' => 'SBX-BETA'];

        $this->get('/', $headersA)->assertOk();
        $this->get('/', $headersB)->assertOk();

        $issueA = Issue::query()->forSandbox('SBX-ALPHA')->firstOrFail();

        // Sandbox B cannot mutate Sandbox A's issue
        $this->patchJson("/kanban/issues/{$issueA->id}", [
            'title' => 'Unauthorized cross-sandbox edit',
            'type' => 'bug',
            'priority' => 'urgent',
        ], $headersB)->assertStatus(404);

        // Sandbox A can update and delete its own issue
        $this->patchJson("/kanban/issues/{$issueA->id}", [
            'title' => 'Updated engineering title',
            'description' => 'Detailed technical notes',
            'type' => 'refactor',
            'priority' => 'high',
            'assignee_id' => null,
        ], $headersA)
            ->assertOk()
            ->assertJsonPath('issue.title', 'Updated engineering title')
            ->assertJsonPath('issue.type', 'refactor');

        $this->deleteJson("/kanban/issues/{$issueA->id}", [], $headersA)
            ->assertOk()
            ->assertJsonPath('deleted_id', $issueA->id);

        $this->assertDatabaseMissing('issues', ['id' => $issueA->id]);
    }

    public function test_reset_demo_restores_initial_state_and_enforces_cooldown(): void
    {
        config(['kanban.reset_cooldown_seconds' => 10]);
        $headers = ['X-Sandbox-Token' => 'SBX-RESET'];

        $this->get('/', $headers)->assertOk();
        Issue::query()->forSandbox('SBX-RESET')->limit(4)->delete();
        $this->assertSame(6, Issue::query()->forSandbox('SBX-RESET')->count());

        $this->postJson('/kanban/reset', [], $headers)
            ->assertOk()
            ->assertJsonPath('meta.seeded', 10);

        $this->assertSame(10, Issue::query()->forSandbox('SBX-RESET')->count());

        // Immediate repeat reset triggers anti-spam HTTP 429 cooldown
        $this->postJson('/kanban/reset', [], $headers)
            ->assertStatus(429)
            ->assertJsonPath('meta.action', 'COOLDOWN_429');
    }

    public function test_position_service_handles_top_insertion_and_narrow_boundary(): void
    {
        $service = new IssuePositionService;

        $top = $service->calculatePosition(null, '1000.0000000000');
        $this->assertSame('500.0000000000', $top['position']);
        $this->assertFalse($top['needs_rebalance']);

        $tiny = $service->calculatePosition(null, '0.0000100000');
        $this->assertTrue($tiny['needs_rebalance']);
    }

    public function test_prune_stale_sandboxes_removes_expired_and_excess_sessions(): void
    {
        $this->get('/', ['X-Sandbox-Token' => 'SBX-STALE'])->assertOk();
        $this->get('/', ['X-Sandbox-Token' => 'SBX-FRESH'])->assertOk();

        // Backdate SBX-STALE beyond 24h TTL
        Issue::query()
            ->forSandbox('SBX-STALE')
            ->update(['updated_at' => now()->subHours(48)->toDateTimeString()]);

        $this->artisan('kanban:prune-sandboxes', ['--hours' => 24])
            ->assertExitCode(0);

        $this->assertSame(0, Issue::query()->forSandbox('SBX-STALE')->count());
        $this->assertSame(10, Issue::query()->forSandbox('SBX-FRESH')->count());
    }

    public function test_explain_board_command_runs_successfully(): void
    {
        $this->artisan('kanban:explain-board', ['--sandbox' => 'SBX-EXPLAIN'])
            ->expectsOutputToContain('=== QUERY PLAN ===')
            ->assertExitCode(0);
    }
}
