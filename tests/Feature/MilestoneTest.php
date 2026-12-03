<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MilestoneTest extends TestCase
{
    use DatabaseMigrations;

    private User $manager;

    private int $projectId;

    private int $subProjectId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'UTC']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00', 'UTC'));
        $this->manager = $this->user('manager_it');
        $this->actingAs($this->manager);
        $this->projectId = $this->project('Milestones', 'MLS');
        $this->subProjectId = $this->subProject($this->projectId);
    }

    protected function tearDown(): void
    {
        // Restricted milestone links must go before the nullable-subproject rollback cleanup.
        if (Schema::hasTable('milestone_task')) {
            DB::table('milestone_task')->delete();
        }
        DB::table('tasks')->delete();
        $this->travelBack();
        parent::tearDown();
    }

    private function user(string $role = 'it_staff', bool $active = true): User
    {
        $number = DB::table('users')->count() + 1;
        $id = DB::table('users')->insertGetId([
            'nip' => sprintf('%010d', 6000 + $number), 'name' => $role.' '.$number,
            'role' => $role, 'password' => bcrypt('unused'), 'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function project(string $name, string $prefix): int
    {
        return DB::table('projects')->insertGetId([
            'name' => $name, 'prefix' => $prefix, 'next_task_number' => 101,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function subProject(int $projectId): int
    {
        return DB::table('sub_projects')->insertGetId([
            'project_id' => $projectId, 'name' => 'Milestone child '.(DB::table('sub_projects')->count() + 1),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function task(array $values = []): int
    {
        return DB::table('tasks')->insertGetId(array_replace([
            'project_id' => $this->projectId, 'sub_project_id' => $this->subProjectId,
            'assignee_id' => $this->manager->id, 'reporter_id' => $this->manager->id,
            'code' => 'MLS-'.(DB::table('tasks')->count() + 101), 'title' => 'Supporting task',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
    }

    private function payload(array $values = []): array
    {
        return array_replace([
            'project_id' => $this->projectId, 'sub_project_id' => null,
            'name' => 'Release checkpoint', 'owner_id' => $this->manager->id,
            'start_date' => '2026-12-01', 'due_date' => '2026-12-10',
            'status' => 'pending', 'weight' => 1, 'tasks' => [],
        ], $values);
    }

    private function create(array $values = []): array
    {
        return $this->postJson('/board/api/milestones', $this->payload($values))
            ->assertCreated()->json('milestone');
    }

    private function url(int $id): string
    {
        return '/board/api/milestones/'.$id;
    }

    private function history(int $id): array
    {
        return DB::table('milestone_histories')->where('milestone_id', $id)->orderBy('id')
            ->get()->map(fn ($row) => (array) $row)->all();
    }

    private function assertTimestamp(string $expected, ?string $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertTrue(CarbonImmutable::parse($expected)->equalTo(CarbonImmutable::parse($actual)));
    }

    public function test_collection_requires_project_and_filters_optional_subproject(): void
    {
        $this->getJson('/board/api/milestones')->assertUnprocessable()->assertJsonValidationErrors('project_id');
        $general = $this->create();
        $child = $this->create(['sub_project_id' => $this->subProjectId]);
        $otherProject = $this->project('Other', 'OTH');
        $this->create(['project_id' => $otherProject]);
        $this->getJson('/board/api/milestones?project_id='.$this->projectId)->assertOk()
            ->assertJsonCount(2, 'milestones')->assertJsonPath('scope', 'all_tasks');
        $this->getJson('/board/api/milestones?project_id='.$this->projectId.'&sub_project_id='.$this->subProjectId)
            ->assertOk()->assertJsonCount(1, 'milestones')->assertJsonPath('milestones.0.id', $child['id']);
        $this->getJson($this->url($general['id']))->assertOk()->assertJsonStructure([
            'milestone' => ['id', 'name', 'owner', 'approver', 'supporting_tasks',
                'progress' => ['percent', 'unknown'], 'history', 'can_manage', 'can_approve',
                'delivery_status', 'baseline_delivery_status'],
        ]);
    }

    public function test_required_fields_dates_positive_weights_and_active_owner_are_validated_atomically(): void
    {
        $this->postJson('/board/api/milestones', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['project_id', 'name', 'owner_id']);
        $inactive = $this->user('it_staff', false);
        foreach ([
            ['name' => ''], ['weight' => 0], ['weight' => -0.1], ['weight' => 'heavy'],
            ['start_date' => '2026-12-11'], ['due_date' => 'not-a-date'],
            ['owner_id' => $inactive->id], ['owner_id' => 999999], ['project_id' => 999999],
        ] as $invalid) {
            $this->postJson('/board/api/milestones', $this->payload($invalid))->assertUnprocessable();
            $this->assertDatabaseCount('milestones', 0);
            $this->assertDatabaseCount('milestone_histories', 0);
        }
        $milestone = $this->create(['weight' => 0.25]);
        $before = $this->history($milestone['id']);
        $this->patchJson($this->url($milestone['id']), ['weight' => 0])->assertUnprocessable();
        $this->assertSame($before, $this->history($milestone['id']));
        $this->assertEquals(0.25, DB::table('milestones')->find($milestone['id'])->weight);
    }

    public function test_parent_integrity_and_linked_task_project_and_exact_subproject_are_enforced(): void
    {
        $otherProject = $this->project('Other', 'OTH');
        $otherSub = $this->subProject($otherProject);
        $sibling = $this->subProject($this->projectId);
        $wrongProject = $this->task(['project_id' => $otherProject, 'sub_project_id' => $otherSub]);
        $wrongSub = $this->task(['sub_project_id' => $sibling]);
        $general = $this->task(['sub_project_id' => null]);
        $matching = $this->task();
        $this->postJson('/board/api/milestones', $this->payload(['sub_project_id' => $otherSub]))
            ->assertUnprocessable();
        foreach ([$wrongProject, $wrongSub, $general, 999999] as $id) {
            $this->postJson('/board/api/milestones', $this->payload([
                'sub_project_id' => $this->subProjectId, 'tasks' => [['id' => $id, 'required' => true]],
            ]))->assertUnprocessable();
        }
        $this->create(['sub_project_id' => $this->subProjectId, 'tasks' => [['id' => $matching, 'required' => true]]]);
        $this->create(['tasks' => [['id' => $matching, 'required' => true], ['id' => $general, 'required' => false]]]);
        $this->assertDatabaseCount('milestone_task', 3);
    }

    public function test_task_required_flag_is_boolean_and_optional_work_does_not_block_achievement(): void
    {
        $required = $this->task(['status' => 'done', 'completed_at' => '2026-12-03 09:00:00']);
        $optional = $this->task();
        $this->postJson('/board/api/milestones', $this->payload([
            'tasks' => [['id' => $required, 'required' => 'sometimes']],
        ]))->assertUnprocessable()->assertJsonValidationErrors('tasks.0.required');
        $milestone = $this->create(['tasks' => [
            ['id' => $required, 'required' => true], ['id' => $optional, 'required' => false],
        ]]);
        $this->assertSame('ready_for_review', $milestone['status']);
        $this->assertTimestamp('2026-12-03T09:00:00Z', $milestone['completed_at']);
        $this->assertNull($milestone['approved_at']);
        $this->assertNull($milestone['approved_by']);
        $this->assertEquals(100, $milestone['progress']['percent']);
    }

    public function test_required_tasks_derive_ready_review_and_latest_known_actual_not_approval_time(): void
    {
        $first = $this->task(['status' => 'done', 'completed_at' => '2026-12-02 08:00:00']);
        $last = $this->task();
        $milestone = $this->create(['tasks' => [['id' => $first, 'required' => true], ['id' => $last, 'required' => true]]]);
        $this->assertNotSame('ready_for_review', $milestone['status']);
        $this->patchJson('/board/api/tasks/'.$last.'/status', ['status' => 'done'])->assertOk();
        $ready = $this->getJson($this->url($milestone['id']))->assertOk()
            ->assertJsonPath('milestone.status', 'ready_for_review')->assertJsonPath('milestone.approved_at', null);
        $this->assertTimestamp('2026-12-05T12:00:00Z', $ready->json('milestone.completed_at'));
        $this->travel(1)->days();
        $approved = $this->postJson($this->url($milestone['id']).'/approve')->assertOk()
            ->assertJsonPath('milestone.status', 'completed')->assertJsonPath('milestone.approved_by', $this->manager->id);
        $this->assertTimestamp('2026-12-05T12:00:00Z', $approved->json('milestone.completed_at'));
        $this->assertTimestamp('2026-12-06T12:00:00Z', $approved->json('milestone.approved_at'));
    }

    public function test_manual_achievement_requires_evidence_and_explicit_nonfuture_actual(): void
    {
        $milestone = $this->create();
        $url = $this->url($milestone['id']);
        foreach ([[], ['evidence' => 'Reviewed release'], ['completed_at' => '2026-12-04T08:00:00Z'],
            ['evidence' => '   ', 'completed_at' => '2026-12-04T08:00:00Z'],
            ['evidence' => 'Reviewed release', 'completed_at' => '2026-12-06T08:00:00Z']] as $values) {
            $this->patchJson($url, array_replace(['status' => 'ready_for_review'], $values))->assertUnprocessable();
            $this->postJson($url.'/approve', $values)->assertUnprocessable();
        }
        $ready = $this->patchJson($url, ['status' => 'ready_for_review', 'evidence' => 'Release review record',
            'completed_at' => '2026-12-04T08:00:00Z'])->assertOk()
            ->assertJsonPath('milestone.status', 'ready_for_review')->assertJsonPath('milestone.approved_at', null);
        $this->assertTimestamp('2026-12-04T08:00:00Z', $ready->json('milestone.completed_at'));
        $this->postJson($url.'/approve')->assertOk()->assertJsonPath('milestone.status', 'completed');
    }

    public function test_done_required_task_without_actual_is_unknown_until_explicit_evidenced_achievement(): void
    {
        $task = $this->task(['status' => 'done', 'completed_at' => null]);
        $milestone = $this->create(['tasks' => [['id' => $task, 'required' => true]]]);
        $this->assertNull($milestone['completed_at']);
        $this->assertTrue($milestone['progress']['unknown']);
        $this->postJson($this->url($milestone['id']).'/approve')->assertUnprocessable();
        $this->patchJson($this->url($milestone['id']), [
            'status' => 'ready_for_review', 'evidence' => 'Verified historical deployment record',
            'completed_at' => '2026-12-03T10:00:00Z',
        ])->assertOk();
        $approved = $this->postJson($this->url($milestone['id']).'/approve')
            ->assertOk()->assertJsonPath('milestone.status', 'completed');
        $this->assertTimestamp('2026-12-03T10:00:00Z', $approved->json('milestone.completed_at'));
        $this->assertDatabaseHas('tasks', ['id' => $task, 'completed_at' => null]);
    }

    public function test_clients_cannot_directly_complete_or_supply_approval_baseline_and_archive_fields(): void
    {
        $milestone = $this->create();
        foreach (['status' => 'completed', 'approved_at' => '2026-12-01T00:00:00Z',
            'approved_by' => $this->manager->id, 'original_due_date' => '2026-11-01',
            'original_start_date' => '2026-11-01', 'archived_at' => '2026-12-01T00:00:00Z'] as $key => $value) {
            $this->postJson('/board/api/milestones', $this->payload([$key => $value]))->assertUnprocessable();
            $this->patchJson($this->url($milestone['id']), [$key => $value])->assertUnprocessable();
        }
        $this->assertDatabaseCount('milestones', 1);
        $this->assertDatabaseHas('milestones', ['id' => $milestone['id'], 'status' => 'pending', 'approved_at' => null]);
    }

    public function test_deadline_revisions_require_reason_preserve_original_and_append_history(): void
    {
        $milestone = $this->create();
        $url = $this->url($milestone['id']);
        $before = $this->history($milestone['id']);
        foreach ([null, '', '   '] as $reason) {
            $this->patchJson($url, ['due_date' => '2026-12-12', 'deadline_change_reason' => $reason])
                ->assertUnprocessable()->assertJsonValidationErrors('deadline_change_reason');
            $this->assertSame($before, $this->history($milestone['id']));
        }
        $this->patchJson($url, ['due_date' => '2026-12-12', 'deadline_change_reason' => '  Approved extension  '])
            ->assertOk()->assertJsonPath('milestone.original_due_date', '2026-12-10')
            ->assertJsonPath('milestone.due_date', '2026-12-12');
        $this->assertDatabaseHas('milestone_histories', [
            'milestone_id' => $milestone['id'], 'changed_field' => 'due_date',
            'old_value' => '2026-12-10', 'new_value' => '2026-12-12',
            'reason' => 'Approved extension', 'changed_by' => $this->manager->id,
        ]);
        $this->patchJson($url, ['due_date' => null])->assertUnprocessable();
        $this->patchJson($url, ['due_date' => null, 'deadline_change_reason' => 'Withdraw current target'])
            ->assertOk()->assertJsonPath('milestone.original_due_date', '2026-12-10');
    }

    public function test_atl_and_manager_can_approve_but_staff_cannot_manage_or_approve(): void
    {
        foreach (['atl', 'manager_it'] as $role) {
            $actor = $this->user($role);
            $this->actingAs($actor);
            $task = $this->task(['assignee_id' => $actor->id, 'status' => 'done', 'completed_at' => '2026-12-03 09:00:00']);
            $milestone = $this->create(['owner_id' => $actor->id, 'tasks' => [['id' => $task, 'required' => true]]]);
            $this->postJson($this->url($milestone['id']).'/approve')->assertOk()
                ->assertJsonPath('milestone.approved_by', $actor->id);
        }
        $staff = $this->user();
        $this->actingAs($this->manager);
        $milestone = $this->create(['owner_id' => $staff->id]);
        $this->actingAs($staff);
        $this->getJson($this->url($milestone['id']))->assertOk()
            ->assertJsonPath('milestone.can_manage', false)->assertJsonPath('milestone.can_approve', false);
        $this->postJson('/board/api/milestones', $this->payload(['owner_id' => $staff->id]))->assertForbidden();
        $this->patchJson($this->url($milestone['id']), ['name' => 'Forbidden'])->assertForbidden();
        $this->postJson($this->url($milestone['id']).'/approve')->assertForbidden();
        $this->deleteJson($this->url($milestone['id']), ['change_reason' => 'Forbidden'])->assertForbidden();
    }

    public function test_tl_scope_requires_allowed_owner_and_every_supporting_task_visible(): void
    {
        $tl = $this->user('tl');
        $staff = $this->user();
        $outsider = $this->user();
        DB::table('tl_staff')->insert(['tl_id' => $tl->id, 'staff_id' => $staff->id]);
        $visible = $this->task(['assignee_id' => $staff->id, 'status' => 'done', 'completed_at' => '2026-12-03 09:00:00']);
        $hidden = $this->task(['assignee_id' => $outsider->id, 'title' => 'SECRET supporting work']);
        $partial = $this->create(['owner_id' => $staff->id, 'tasks' => [
            ['id' => $visible, 'required' => true], ['id' => $hidden, 'required' => false],
        ]]);
        $foreignOwner = $this->create(['owner_id' => $outsider->id, 'tasks' => [['id' => $visible, 'required' => true]]]);
        $this->actingAs($tl);
        $allowed = $this->create(['owner_id' => $staff->id, 'tasks' => [['id' => $visible, 'required' => true]]]);
        $this->postJson($this->url($allowed['id']).'/approve')->assertOk();
        foreach ([$partial, $foreignOwner] as $milestone) {
            $this->getJson($this->url($milestone['id']))->assertNotFound();
            $this->postJson($this->url($milestone['id']).'/approve')->assertNotFound();
        }
        $this->postJson('/board/api/milestones', $this->payload(['owner_id' => $outsider->id]))->assertForbidden();
        $this->postJson('/board/api/milestones', $this->payload(['owner_id' => $staff->id,
            'tasks' => [['id' => $hidden, 'required' => false]]]))->assertUnprocessable();
        $this->getJson('/board/api/milestones?project_id='.$this->projectId)->assertOk()
            ->assertJsonCount(1, 'milestones')->assertJsonPath('milestones.0.id', $allowed['id'])
            ->assertJsonPath('scope', 'visible_tasks')->assertDontSee('SECRET supporting work');
        $this->actingAs($staff);
        $this->getJson('/board/api/milestones?project_id='.$this->projectId)->assertOk()
            ->assertJsonCount(1, 'milestones')->assertJsonPath('milestones.0.history', [])
            ->assertDontSee('SECRET supporting work');
    }

    public function test_reopening_supporting_task_clears_current_achievement_and_approval_but_retains_history(): void
    {
        foreach (['/status', ''] as $suffix) {
            $task = $this->task(['status' => 'done', 'completed_at' => '2026-12-03 09:00:00']);
            $milestone = $this->create(['tasks' => [['id' => $task, 'required' => true]]]);
            $this->postJson($this->url($milestone['id']).'/approve')->assertOk();
            $before = $this->history($milestone['id']);
            $values = $suffix ? ['status' => 'in_progress'] : [
                'project_id' => $this->projectId, 'sub_project_id' => $this->subProjectId,
                'title' => 'Reopened work', 'assignee_id' => $this->manager->id,
                'category' => 'maintenance', 'priority' => 'high', 'status' => 'in_progress',
            ];
            $this->patchJson('/board/api/tasks/'.$task.$suffix, $values)->assertOk();
            $this->getJson($this->url($milestone['id']))->assertOk()
                ->assertJsonPath('milestone.status', 'in_progress')->assertJsonPath('milestone.completed_at', null)
                ->assertJsonPath('milestone.approved_at', null)->assertJsonPath('milestone.approved_by', null);
            $after = $this->history($milestone['id']);
            $this->assertGreaterThan(count($before), count($after));
            $this->assertSame($before, array_slice($after, 0, count($before)));
        }
    }

    public function test_approved_milestone_requires_explicit_reasoned_reopen_before_other_edits(): void
    {
        $milestone = $this->create();
        $url = $this->url($milestone['id']);
        $this->patchJson($url, ['status' => 'ready_for_review', 'evidence' => 'Signed review',
            'completed_at' => '2026-12-04T08:00:00Z'])->assertOk();
        $this->postJson($url.'/approve')->assertOk();
        $before = $this->history($milestone['id']);
        foreach ([['name' => 'Silent edit'], ['status' => 'in_progress'],
            ['status' => 'in_progress', 'change_reason' => '   '],
            ['status' => 'in_progress', 'change_reason' => 'Rework', 'weight' => 2]] as $values) {
            $this->patchJson($url, $values)->assertUnprocessable();
            $this->assertSame($before, $this->history($milestone['id']));
        }
        $this->patchJson($url, ['status' => 'in_progress', 'change_reason' => 'Further review required'])
            ->assertOk()->assertJsonPath('milestone.status', 'in_progress')
            ->assertJsonPath('milestone.completed_at', null)->assertJsonPath('milestone.approved_at', null)
            ->assertJsonPath('milestone.approved_by', null)->assertJsonPath('milestone.original_due_date', '2026-12-10');
        $this->assertSame($before, array_slice($this->history($milestone['id']), 0, count($before)));
        $this->patchJson($url, ['name' => 'Reopened checkpoint'])->assertOk();
    }

    public function test_staff_task_reopen_updates_hidden_archived_milestone_without_leaking_or_blocking_task(): void
    {
        $staff = $this->user();
        $task = $this->task(['assignee_id' => $staff->id, 'status' => 'done', 'completed_at' => '2026-12-03 09:00:00']);
        $milestone = $this->create(['name' => 'SECRET management checkpoint',
            'tasks' => [['id' => $task, 'required' => true]]]);
        $this->postJson($this->url($milestone['id']).'/approve')->assertOk();
        $this->deleteJson($this->url($milestone['id']), ['change_reason' => 'Retained achievement'])->assertNoContent();
        $this->actingAs($staff);
        $this->getJson($this->url($milestone['id']))->assertNotFound();
        $this->patchJson('/board/api/tasks/'.$task.'/status', ['status' => 'todo'])->assertOk()
            ->assertDontSee('SECRET management checkpoint');
        $this->assertDatabaseHas('milestones', ['id' => $milestone['id'], 'status' => 'in_progress',
            'completed_at' => null, 'approved_at' => null, 'approved_by' => null]);
        $this->assertNotNull(DB::table('milestones')->find($milestone['id'])->archived_at);
    }

    public function test_member_rollups_exclude_partially_visible_milestones_and_include_visible_taskless_children(): void
    {
        $staff = $this->user();
        $outsider = $this->user();
        $visible = $this->task(['assignee_id' => $staff->id, 'status' => 'done']);
        $hidden = $this->task(['assignee_id' => $outsider->id, 'title' => 'SECRET sibling work']);
        $this->create(['owner_id' => $staff->id, 'weight' => 100, 'tasks' => [
            ['id' => $visible, 'required' => true], ['id' => $hidden, 'required' => false],
        ]]);
        $this->actingAs($staff);
        $fallback = $this->getJson('/board/api/projects/'.$this->projectId)->assertOk()
            ->assertJsonPath('progress.method', 'task_count_provisional')->assertDontSee('SECRET sibling work');
        $this->assertEquals(100, $fallback->json('progress.actual'));
        $this->actingAs($this->manager);
        $emptySub = $this->subProject($this->projectId);
        $this->create(['sub_project_id' => $emptySub, 'owner_id' => $staff->id, 'weight' => 1]);
        $this->actingAs($staff);
        $response = $this->getJson('/board/api/projects/'.$this->projectId)->assertOk()
            ->assertJsonPath('progress.method', 'milestone_weights')->assertJsonPath('scope', 'visible_tasks')
            ->assertDontSee('SECRET sibling work');
        $this->assertEquals(0, $response->json('progress.actual'));
        $this->assertContains($emptySub, array_column(array_column($response->json('sub_projects'), 'entity'), 'id'));
    }

    public function test_linked_task_movement_and_deletion_and_parent_deletion_are_protected_even_after_archive(): void
    {
        $task = $this->task();
        $milestone = $this->create(['sub_project_id' => $this->subProjectId, 'tasks' => [['id' => $task, 'required' => true]]]);
        $other = $this->project('Other', 'OTH');
        $values = ['project_id' => $other, 'sub_project_id' => null, 'title' => 'Move',
            'assignee_id' => $this->manager->id, 'category' => 'maintenance', 'priority' => 'high', 'status' => 'todo'];
        $this->patchJson('/board/api/tasks/'.$task, $values)->assertUnprocessable();
        $this->patchJson('/board/api/tasks/'.$task, array_replace($values, ['project_id' => $this->projectId]))
            ->assertUnprocessable();
        foreach ([false, true] as $archived) {
            if ($archived) {
                $this->deleteJson($this->url($milestone['id']), ['change_reason' => 'Retain checkpoint'])->assertNoContent();
            }
            $this->deleteJson('/board/api/tasks/'.$task)->assertConflict();
            $this->deleteJson('/board/api/projects/'.$this->projectId)->assertConflict();
            $this->deleteJson('/board/api/sub-projects/'.$this->subProjectId)->assertConflict();
        }
        $this->assertDatabaseHas('tasks', ['id' => $task, 'project_id' => $this->projectId, 'sub_project_id' => $this->subProjectId]);
        $this->assertDatabaseHas('milestone_task', ['milestone_id' => $milestone['id'], 'task_id' => $task]);
    }

    public function test_delete_is_reasoned_archive_with_history_not_destructive_delete(): void
    {
        $milestone = $this->create();
        $before = $this->history($milestone['id']);
        foreach ([null, '', '   '] as $reason) {
            $this->deleteJson($this->url($milestone['id']), ['change_reason' => $reason])->assertUnprocessable();
        }
        $this->deleteJson($this->url($milestone['id']), ['change_reason' => '  Superseded checkpoint  '])->assertNoContent();
        $row = DB::table('milestones')->find($milestone['id']);
        $this->assertNotNull($row);
        $this->assertNotNull($row->archived_at);
        $after = $this->history($milestone['id']);
        $this->assertGreaterThan(count($before), count($after));
        $this->assertSame($before, array_slice($after, 0, count($before)));
        $this->assertDatabaseHas('milestone_histories', ['milestone_id' => $milestone['id'], 'reason' => 'Superseded checkpoint']);
        $this->getJson('/board/api/milestones?project_id='.$this->projectId)->assertOk()->assertJsonPath('milestones', []);
    }

    public function test_overdue_is_dynamic_at_application_timezone_midnight_and_delivery_uses_actual_not_approval(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $milestone = $this->create(['due_date' => '2026-12-05']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05T16:59:59Z'));
        $this->getJson($this->url($milestone['id']))->assertOk()->assertJsonPath('milestone.delivery_status', 'open');
        $this->travelTo(CarbonImmutable::parse('2026-12-05T17:00:00Z'));
        $this->getJson($this->url($milestone['id']))->assertOk()->assertJsonPath('milestone.delivery_status', 'overdue');
        $this->patchJson($this->url($milestone['id']), ['status' => 'ready_for_review', 'evidence' => 'Dated release record',
            'completed_at' => '2026-12-05T16:59:59Z'])->assertOk()
            ->assertJsonPath('milestone.delivery_status', 'done_on_time');
        $this->postJson($this->url($milestone['id']).'/approve')->assertOk()
            ->assertJsonPath('milestone.delivery_status', 'done_on_time');
        $late = $this->create(['due_date' => '2026-12-05']);
        $this->patchJson($this->url($late['id']), ['status' => 'ready_for_review', 'evidence' => 'Late release record',
            'completed_at' => '2026-12-05T17:00:00Z'])->assertOk()->assertJsonPath('milestone.delivery_status', 'done_late');
    }

    public function test_weighted_rollups_count_direct_and_child_milestones_once_and_retain_archived_exclude_cancelled(): void
    {
        $done = $this->task(['status' => 'done', 'completed_at' => '2026-12-03 09:00:00']);
        $achieved = $this->create(['weight' => 1, 'tasks' => [['id' => $done, 'required' => true]]]);
        $this->create(['weight' => 3, 'sub_project_id' => $this->subProjectId]);
        $this->create(['weight' => 100, 'status' => 'cancelled']);
        $this->task(['status' => 'done']);
        foreach ([false, true] as $archive) {
            if ($archive) {
                $this->deleteJson($this->url($achieved['id']), ['change_reason' => 'Archive achievement'])->assertNoContent();
            }
            $response = $this->getJson('/board/api/projects/'.$this->projectId)->assertOk()
                ->assertJsonPath('progress.method', 'milestone_weights')->assertJsonPath('progress.provisional', false);
            $this->assertEquals(25, $response->json('progress.actual'));
            $this->assertEquals(50, $response->json('progress.planned'));
            $this->assertEquals(-25, $response->json('progress.variance'));
            $child = $this->getJson('/board/api/sub-projects/'.$this->subProjectId)->assertOk()
                ->assertJsonPath('progress.method', 'milestone_weights');
            $this->assertEquals(0, $child->json('progress.actual'));
            $this->assertEquals(50, $child->json('progress.planned'));
        }
    }

    public function test_missing_milestone_baseline_is_unknown_and_tasks_are_fallback_only_without_milestones(): void
    {
        $this->task(['status' => 'done']);
        $this->task();
        $fallback = $this->getJson('/board/api/projects/'.$this->projectId)->assertOk()
            ->assertJsonPath('progress.method', 'task_count_provisional')->assertJsonPath('progress.provisional', true);
        $this->assertEquals(50, $fallback->json('progress.actual'));
        $milestone = $this->create(['start_date' => null, 'due_date' => null]);
        $weighted = $this->getJson('/board/api/projects/'.$this->projectId)->assertOk()
            ->assertJsonPath('progress.method', 'milestone_weights')->assertJsonPath('progress.provisional', false)
            ->assertJsonPath('progress.planned', null)->assertJsonPath('progress.variance', null);
        $this->assertEquals(0, $weighted->json('progress.actual'));
        $this->patchJson($this->url($milestone['id']), ['status' => 'cancelled'])->assertOk();
        $this->getJson('/board/api/projects/'.$this->projectId)->assertOk()
            ->assertJsonPath('progress.method', 'milestone_weights')->assertJsonPath('progress.actual', null)
            ->assertJsonPath('progress.planned', null)->assertJsonPath('progress.variance', null);
    }
}
