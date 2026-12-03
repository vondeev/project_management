<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectPlanningTest extends TestCase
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
        $this->projectId = DB::table('projects')->insertGetId([
            'name' => 'Planning', 'prefix' => 'PLN', 'next_task_number' => 101,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->subProjectId = $this->subProject('Visible work');
    }

    protected function tearDown(): void
    {
        // General tasks otherwise trigger the existing nullable-subproject rollback guard.
        DB::table('tasks')->delete();
        $this->travelBack();
        parent::tearDown();
    }

    private function user(string $role = 'it_staff', bool $active = true): User
    {
        $number = DB::table('users')->count() + 1;
        $id = DB::table('users')->insertGetId([
            'nip' => sprintf('%010d', 4000 + $number), 'name' => $role.' '.$number,
            'role' => $role, 'password' => bcrypt('unused'), 'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function subProject(string $name): int
    {
        return DB::table('sub_projects')->insertGetId([
            'project_id' => $this->projectId, 'name' => $name,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function task(array $values = []): int
    {
        return DB::table('tasks')->insertGetId(array_replace([
            'project_id' => $this->projectId, 'sub_project_id' => $this->subProjectId,
            'assignee_id' => $this->manager->id, 'reporter_id' => $this->manager->id,
            'code' => 'PLN-'.(DB::table('tasks')->count() + 101), 'title' => 'Planning task',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
    }

    private function entities(): array
    {
        return [
            ['projects', 'project', $this->projectId],
            ['sub_projects', 'sub_project', $this->subProjectId],
        ];
    }

    private function url(string $table, int $id): string
    {
        return '/board/api/'.str_replace('_', '-', $table).'/'.$id;
    }

    private function schedule(string $table, int $id, array $values = []): void
    {
        $this->patchJson($this->url($table, $id), array_replace([
            'start_date' => '2026-12-01', 'target_end_date' => '2026-12-10',
            'deadline_change_reason' => 'Initial commitment', 'lifecycle_status' => 'in_progress',
        ], $values))->assertOk();
    }

    private function history(string $type, int $id): array
    {
        return DB::table('project_histories')->where('entity_type', $type)->where('entity_id', $id)
            ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    public function test_legacy_entities_remain_unscheduled_without_fabricated_baseline_or_progress(): void
    {
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonStructure([
                'entity' => ['id', 'name', 'owner', 'start_date', 'target_end_date', 'original_start_date',
                    'original_end_date', 'actual_end_date', 'owner_id', 'lifecycle_status', 'health_status', 'health_notes'],
                'progress' => ['planned', 'actual', 'variance', 'provisional'],
                'health' => ['calculated', 'effective'],
                'statistics' => ['total', 'todo', 'in_progress', 'done', 'overdue', 'blocked'],
                'blockers', 'history', 'scope', 'can_manage',
            ])->assertJsonPath('entity.original_start_date', null)->assertJsonPath('entity.original_end_date', null)
                ->assertJsonPath('entity.actual_end_date', null)->assertJsonPath('entity.lifecycle_status', null)
                ->assertJsonPath('progress.planned', null)->assertJsonPath('progress.actual', null)
                ->assertJsonPath('progress.variance', null)->assertJsonPath('progress.provisional', true)
                ->assertJsonPath('health.calculated', 'not_assessed')->assertJsonPath('history', [])
                ->assertJsonPath('scope', 'all_tasks')->assertJsonPath('can_manage', true);
            $this->patchJson($this->url($table, $id), ['owner_id' => $this->manager->id])->assertOk()
                ->assertJsonPath('entity.original_start_date', null)->assertJsonPath('entity.original_end_date', null);
        }
    }

    public function test_planned_progress_is_linear_inclusive_and_clamped_and_actual_counts_tasks(): void
    {
        $this->task(['status' => 'done']);
        $this->task(['status' => 'in_progress']);
        $this->task();
        $this->task();
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->schedule($table, $id);
            foreach (['2026-11-30' => 0, '2026-12-01' => 10, '2026-12-05' => 50,
                '2026-12-10' => 100, '2026-12-11' => 100] as $date => $planned) {
                $this->travelTo(CarbonImmutable::parse($date.' 12:00:00', 'UTC'));
                $data = $this->getJson($this->url($table, $id))->assertOk()->json();
                $this->assertEquals($planned, $data['progress']['planned']);
                $this->assertEquals(25, $data['progress']['actual']);
                $this->assertEquals(25 - $planned, $data['progress']['variance']);
                $this->assertTrue($data['progress']['provisional']);
                $this->assertSame(['total' => 4, 'todo' => 2, 'in_progress' => 1, 'done' => 1,
                    'overdue' => 0, 'blocked' => 0], $data['statistics']);
            }
        }
    }

    public function test_zero_tasks_have_null_actual_and_variance_even_with_a_schedule(): void
    {
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->schedule($table, $id);
            $response = $this->getJson($this->url($table, $id))->assertOk()
                ->assertJsonPath('statistics.total', 0)->assertJsonPath('progress.actual', null)
                ->assertJsonPath('progress.variance', null)->assertJsonPath('health.calculated', 'not_assessed');
            $this->assertEquals(50, $response->json('progress.planned'));
        }
    }

    public function test_health_variance_boundaries_and_expired_deadline_are_distinct_from_missing_baseline(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->task(['status' => $i < 40 ? 'done' : 'todo']);
        }
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('health.calculated', 'not_assessed');
            $this->schedule($table, $id);
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('health.calculated', 'at_risk');
        }
        DB::table('tasks')->where('id', DB::table('tasks')->where('status', 'done')->max('id'))->update(['status' => 'todo']);
        foreach ($this->entities() as [$table, $type, $id]) {
            $data = $this->getJson($this->url($table, $id))->assertOk()
                ->assertJsonPath('health.calculated', 'off_track')->json();
            $this->assertEquals(-11, $data['progress']['variance']);
        }
        DB::table('tasks')->update(['status' => 'done']);
        $this->getJson($this->url('projects', $this->projectId))->assertOk()->assertJsonPath('health.calculated', 'on_track');
        DB::table('tasks')->update(['status' => 'todo']);
        $this->travelTo(CarbonImmutable::parse('2026-12-11 00:00:00', 'UTC'));
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('health.calculated', 'off_track');
        }
    }

    public function test_baseline_is_immutable_and_deadline_revisions_are_reasoned_and_audited(): void
    {
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->schedule($table, $id);
            $url = $this->url($table, $id);
            $before = $this->history($type, $id);
            foreach ([null, '', '   '] as $reason) {
                $this->patchJson($url, ['target_end_date' => '2026-12-12', 'deadline_change_reason' => $reason])
                    ->assertUnprocessable()->assertJsonValidationErrors('deadline_change_reason');
                $this->assertSame($before, $this->history($type, $id));
            }
            $this->patchJson($url, ['start_date' => '2026-12-02', 'target_end_date' => '2026-12-12',
                'deadline_change_reason' => '  Approved extension  '])->assertOk()
                ->assertJsonPath('entity.original_start_date', '2026-12-01')
                ->assertJsonPath('entity.original_end_date', '2026-12-10');
            $this->assertDatabaseHas('project_histories', [
                'entity_type' => $type, 'entity_id' => $id, 'changed_by' => $this->manager->id,
                'changed_field' => 'target_end_date', 'old_value' => '2026-12-10',
                'new_value' => '2026-12-12', 'reason' => 'Approved extension',
                'changed_at' => now('UTC')->toDateTimeString(),
            ]);
            $before = $this->history($type, $id);
            $this->patchJson($url, ['target_end_date' => '2026-12-12'])->assertOk();
            $this->assertSame($before, $this->history($type, $id));
            $this->patchJson($url, ['target_end_date' => null])->assertUnprocessable()
                ->assertJsonValidationErrors('deadline_change_reason');
            $this->patchJson($url, ['target_end_date' => null, 'deadline_change_reason' => 'Withdraw commitment'])
                ->assertOk()->assertJsonPath('entity.target_end_date', null)
                ->assertJsonPath('entity.original_end_date', '2026-12-10');
        }
    }

    public function test_health_tolerance_is_configurable_and_cancelled_work_is_not_assessed_even_after_deadline(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->task(['status' => $i < 3 ? 'done' : 'todo']);
        }
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->schedule($table, $id);
        }
        config(['itflow.project_health_at_risk_threshold' => 20]);
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('health.calculated', 'at_risk');
        }
        config(['itflow.project_health_at_risk_threshold' => 19]);
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('health.calculated', 'off_track');
            $this->patchJson($this->url($table, $id), ['lifecycle_status' => 'cancelled'])->assertOk();
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00:00', 'UTC'));
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('health.calculated', 'not_assessed');
        }
    }

    public function test_split_new_schedule_captures_baseline_but_legacy_partial_schedule_does_not(): void
    {
        $this->patchJson($this->url('projects', $this->projectId), ['start_date' => '2026-12-01'])->assertOk()
            ->assertJsonPath('entity.original_start_date', null)->assertJsonPath('entity.original_end_date', null);
        $this->patchJson($this->url('projects', $this->projectId), ['target_end_date' => '2026-12-10'])
            ->assertUnprocessable()->assertJsonValidationErrors('deadline_change_reason');
        $this->patchJson($this->url('projects', $this->projectId), ['target_end_date' => '2026-12-10',
            'deadline_change_reason' => 'First commitment'])->assertOk()
            ->assertJsonPath('entity.original_start_date', '2026-12-01')->assertJsonPath('entity.original_end_date', '2026-12-10');
        DB::table('sub_projects')->where('id', $this->subProjectId)->update(['start_date' => '2026-12-01']);
        $this->patchJson($this->url('sub_projects', $this->subProjectId), ['target_end_date' => '2026-12-10',
            'deadline_change_reason' => 'Legacy commitment'])->assertOk()
            ->assertJsonPath('entity.original_start_date', null)->assertJsonPath('entity.original_end_date', '2026-12-10');
    }

    public function test_validation_rejects_invalid_dates_system_dates_and_inactive_or_missing_owners_atomically(): void
    {
        $inactive = $this->user('it_staff', false);
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->schedule($table, $id);
            $before = $this->history($type, $id);
            foreach ([['start_date' => '2026-12-11'], ['target_end_date' => '2026-11-30'],
                ['start_date' => 'not-a-date'], ['target_end_date' => '2026-02-30'],
                ['original_start_date' => '2026-12-01'], ['original_end_date' => '2026-12-10'],
                ['actual_end_date' => '2026-12-05'], ['owner_id' => $inactive->id], ['owner_id' => 999999],
                ['lifecycle_status' => 'invented'], ['health_status' => 'invented']] as $values) {
                $this->patchJson($this->url($table, $id), $values + ['deadline_change_reason' => 'Invalid change'])
                    ->assertUnprocessable();
                $this->assertSame($before, $this->history($type, $id));
                $this->assertDatabaseHas($table, ['id' => $id, 'start_date' => '2026-12-01', 'target_end_date' => '2026-12-10']);
            }
        }
    }

    public function test_target_only_commitment_preserves_original_through_revisions_without_inventing_start(): void
    {
        foreach ($this->entities() as [$table, $type, $id]) {
            $url = $this->url($table, $id);
            $this->patchJson($url, ['target_end_date' => '2026-12-10', 'deadline_change_reason' => 'First target'])
                ->assertOk()->assertJsonPath('entity.original_end_date', '2026-12-10')
                ->assertJsonPath('entity.original_start_date', null)->assertJsonPath('progress.planned', null);
            $this->patchJson($url, ['target_end_date' => '2026-12-15', 'deadline_change_reason' => 'Revised target'])
                ->assertOk()->assertJsonPath('entity.original_end_date', '2026-12-10')
                ->assertJsonPath('entity.original_start_date', null)->assertJsonPath('progress.planned', null);
            $this->patchJson($url, ['start_date' => '2026-12-01'])->assertOk()
                ->assertJsonPath('entity.original_start_date', '2026-12-01')->assertJsonPath('entity.original_end_date', '2026-12-10');
        }
    }

    public function test_completion_repeat_reopen_and_recompletion_preserve_history_without_inventing_legacy_actuals(): void
    {
        foreach ($this->entities() as [$table, $type, $id]) {
            $url = $this->url($table, $id);
            DB::table($table)->where('id', $id)->update(['lifecycle_status' => 'completed']);
            $this->patchJson($url, ['lifecycle_status' => 'completed'])->assertOk()->assertJsonPath('entity.actual_end_date', null);
            $this->patchJson($url, ['lifecycle_status' => 'in_progress'])->assertOk();
            $this->patchJson($url, ['lifecycle_status' => 'completed'])->assertOk()
                ->assertJsonPath('entity.actual_end_date', now()->toDateString());
            $before = $this->history($type, $id);
            $this->travel(1)->days();
            $this->patchJson($url, ['lifecycle_status' => 'completed'])->assertOk()
                ->assertJsonPath('entity.actual_end_date', CarbonImmutable::now()->subDay()->toDateString());
            $this->assertSame($before, $this->history($type, $id));
            $this->patchJson($url, ['lifecycle_status' => 'in_progress'])->assertOk()->assertJsonPath('entity.actual_end_date', null);
            $this->patchJson($url, ['lifecycle_status' => 'completed'])->assertOk()->assertJsonPath('entity.actual_end_date', now()->toDateString());
            $dates = DB::table('project_histories')->where('entity_type', $type)->where('entity_id', $id)
                ->where('changed_field', 'actual_end_date')->orderBy('id')->get();
            $this->assertCount(3, $dates);
            $this->assertNull($dates[0]->old_value);
            $this->assertSame($dates[0]->new_value, $dates[1]->old_value);
            $this->assertNull($dates[1]->new_value);
            $this->assertNull($dates[2]->old_value);
            $this->assertSame(now()->toDateString(), $dates[2]->new_value);
        }
    }

    public function test_health_override_and_reset_require_reason_and_do_not_replace_calculated_health(): void
    {
        foreach ($this->entities() as [$table, $type, $id]) {
            $url = $this->url($table, $id);
            foreach (['off_track', null] as $status) {
                $before = $this->history($type, $id);
                foreach ([null, '', '   '] as $reason) {
                    $this->patchJson($url, ['health_status' => $status, 'health_override_reason' => $reason])
                        ->assertUnprocessable()->assertJsonValidationErrors('health_override_reason');
                    $this->assertSame($before, $this->history($type, $id));
                }
                $this->patchJson($url, ['health_status' => $status, 'health_notes' => 'Management assessment',
                    'health_override_reason' => '  Reviewed risk  '])->assertOk()
                    ->assertJsonPath('entity.health_status', $status)
                    ->assertJsonPath('health.calculated', 'not_assessed')
                    ->assertJsonPath('health.effective', $status ?? 'not_assessed');
            }
            $this->assertDatabaseHas('project_histories', ['entity_type' => $type, 'entity_id' => $id,
                'changed_field' => 'health_status', 'old_value' => 'off_track', 'new_value' => null,
                'reason' => 'Reviewed risk', 'changed_by' => $this->manager->id]);
        }
    }

    public function test_staff_and_team_lead_counts_blockers_and_children_never_include_hidden_siblings_or_override_history(): void
    {
        $staff = $this->user();
        $linked = $this->user();
        $outsider = $this->user();
        $tl = $this->user('tl');
        DB::table('tl_staff')->insert(['tl_id' => $tl->id, 'staff_id' => $linked->id]);
        $hidden = $this->subProject('Secret sibling');
        $own = $this->task(['assignee_id' => $staff->id, 'blocked_reason' => 'Visible blocker', 'due_date' => '2026-12-04']);
        $team = $this->task(['assignee_id' => $linked->id, 'blocked_reason' => 'Team blocker', 'status' => 'in_progress']);
        $this->task(['assignee_id' => $outsider->id, 'blocked_reason' => 'SECRET BLOCKER', 'sub_project_id' => $hidden]);
        $this->task(['assignee_id' => $outsider->id, 'title' => 'SECRET SAME CHILD', 'status' => 'done']);
        $this->task(['assignee_id' => $tl->id, 'status' => 'done', 'sub_project_id' => null]);
        $this->patchJson($this->url('projects', $this->projectId), [
            'health_status' => 'off_track', 'health_notes' => 'SECRET NOTES', 'health_override_reason' => 'SECRET REASON',
        ])->assertOk();
        foreach ([[$staff, 1, 0, $own], [$tl, 2, 1, $team]] as [$actor, $total, $done, $blocker]) {
            $response = $this->actingAs($actor)->getJson($this->url('projects', $this->projectId))->assertOk()
                ->assertJsonPath('scope', 'visible_tasks')->assertJsonPath('can_manage', false)
                ->assertJsonPath('statistics.total', $total)->assertJsonPath('statistics.done', $done)
                ->assertJsonPath('statistics.blocked', 1)->assertJsonPath('history', [])
                ->assertJsonPath('health.effective', 'not_assessed');
            $data = $response->json();
            $this->assertArrayNotHasKey('health_status', $data['entity']);
            $this->assertArrayNotHasKey('health_notes', $data['entity']);
            $this->assertSame([$blocker], array_column($data['blockers'], 'id'));
            $this->assertSame([$this->subProjectId], array_column(array_column($data['sub_projects'], 'entity'), 'id'));
            $this->assertStringNotContainsString('SECRET', $response->getContent());
            $this->assertStringNotContainsString('Secret sibling', $response->getContent());
            $this->getJson($this->url('sub_projects', $this->subProjectId))->assertOk()
                ->assertJsonPath('statistics.total', 1)->assertJsonPath('history', []);
            $this->getJson($this->url('sub_projects', $hidden))->assertOk()
                ->assertJsonPath('statistics.total', 0)->assertJsonPath('blockers', []);
        }
    }

    public function test_manager_counts_include_general_tasks_and_all_child_tasks_and_blockers(): void
    {
        $this->task(['sub_project_id' => null, 'due_date' => '2026-12-04', 'blocked_reason' => 'Waiting']);
        $this->task(['status' => 'done', 'due_date' => '2026-12-01', 'blocked_reason' => null]);
        $this->task(['status' => 'in_progress', 'due_date' => '2026-12-05']);
        $this->getJson($this->url('projects', $this->projectId))->assertOk()
            ->assertJsonPath('statistics.total', 3)->assertJsonPath('statistics.overdue', 1)
            ->assertJsonPath('statistics.blocked', 1)->assertJsonCount(1, 'blockers');
        $this->getJson($this->url('sub_projects', $this->subProjectId))->assertOk()
            ->assertJsonPath('statistics.total', 2)->assertJsonPath('statistics.overdue', 0);
    }

    public function test_only_management_can_patch_schedules_and_overrides_but_plain_staff_creation_still_works(): void
    {
        foreach ([$this->user(), $this->user('tl')] as $actor) {
            $this->actingAs($actor);
            foreach ($this->entities() as [$table, $type, $id]) {
                foreach ([['start_date' => '2026-12-01'], ['owner_id' => $actor->id], ['lifecycle_status' => 'completed'],
                    ['health_status' => 'on_track', 'health_override_reason' => 'Unauthorized'],
                    ['health_status' => null, 'health_override_reason' => 'Unauthorized reset']] as $values) {
                    $this->patchJson($this->url($table, $id), $values)->assertForbidden();
                }
                $this->assertSame([], $this->history($type, $id));
            }
            $created = $this->postJson('/board/api/projects', ['name' => 'Plain '.$actor->id, 'prefix' => 'P'.$actor->id])
                ->assertCreated()->json();
            $child = $this->postJson('/board/api/sub-projects', ['project_id' => $created['id'], 'name' => 'Plain child'])
                ->assertCreated()->json();
            $this->deleteJson('/board/api/sub-projects/'.$child['id'])->assertOk();
            $this->deleteJson('/board/api/projects/'.$created['id'])->assertOk();
            $this->postJson('/board/api/projects', ['name' => 'Unauthorized', 'prefix' => 'X'.$actor->id,
                'start_date' => '2026-12-01'])->assertForbidden();
            $this->postJson('/board/api/sub-projects', ['project_id' => $this->projectId,
                'name' => 'Unauthorized '.$actor->id, 'owner_id' => $actor->id])->assertForbidden();
        }
    }

    public function test_manager_create_accepts_optional_schedule_fields_and_captures_baseline_for_both_entities(): void
    {
        $owner = $this->user();
        foreach ([$this->manager, $this->user('atl')] as $actor) {
            $this->actingAs($actor);
            $values = ['start_date' => '2026-12-01', 'target_end_date' => '2026-12-10',
                'owner_id' => $owner->id, 'lifecycle_status' => 'planned'];
            $project = $this->postJson('/board/api/projects', $values + ['name' => 'Scheduled '.$actor->id,
                'prefix' => 'S'.$actor->id])->assertCreated()->json();
            $child = $this->postJson('/board/api/sub-projects', $values + ['project_id' => $project['id'],
                'name' => 'Scheduled child'])->assertCreated()->json();
            foreach ([['projects', $project['id']], ['sub_projects', $child['id']]] as [$table, $id]) {
                $this->getJson($this->url($table, $id))->assertOk()
                    ->assertJsonPath('entity.start_date', '2026-12-01')->assertJsonPath('entity.target_end_date', '2026-12-10')
                    ->assertJsonPath('entity.original_start_date', '2026-12-01')->assertJsonPath('entity.original_end_date', '2026-12-10')
                    ->assertJsonPath('entity.owner.id', $owner->id)->assertJsonPath('entity.lifecycle_status', 'planned');
            }
        }
    }

    public function test_deactivating_referenced_owner_or_history_actor_preserves_audit_and_owner(): void
    {
        $owner = $this->user();
        $actor = $this->user();
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->patchJson($this->url($table, $id), ['owner_id' => $owner->id])->assertOk();
            DB::table('project_histories')->insert([
                'entity_type' => $type, 'entity_id' => $id, 'changed_by' => $actor->id,
                'changed_field' => 'lifecycle_status', 'old_value' => null, 'new_value' => 'planned',
                'reason' => 'Historical actor', 'changed_at' => now('UTC'),
            ]);
        }
        foreach ([$owner, $actor] as $user) {
            $this->deleteJson('/board/api/users/'.$user->id)->assertOk()->assertJsonPath('deactivated', true);
            $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
        }
        foreach ($this->entities() as [$table, $type, $id]) {
            $this->getJson($this->url($table, $id))->assertOk()->assertJsonPath('entity.owner.id', $owner->id);
            $this->assertDatabaseHas('project_histories', ['entity_type' => $type, 'entity_id' => $id,
                'changed_by' => $actor->id, 'reason' => 'Historical actor']);
        }
    }
}
