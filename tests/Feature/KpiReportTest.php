<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KpiSnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class KpiReportTest extends TestCase
{
    use DatabaseMigrations;

    private User $manager;

    private int $projectId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'UTC']);
        $this->at('2026-11-01 09:00:00');
        $this->manager = $this->user('manager_it');
        $this->actingAs($this->manager);
        $this->projectId = $this->project();
    }

    protected function tearDown(): void
    {
        // Preserve immutable snapshots; migration rollback drops their table first.
        if (Schema::hasTable('uat_cases')) {
            DB::table('uat_cases')->update(['linked_task_id' => null]);
        }
        if (Schema::hasTable('milestone_task')) {
            DB::table('milestone_task')->delete();
        }
        DB::table('tasks')->delete();
        $this->travelBack();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'UTC'));
    }

    private function user(string $role = 'it_staff', bool $active = true): User
    {
        $number = DB::table('users')->count() + 1;
        $id = DB::table('users')->insertGetId([
            'nip' => sprintf('%010d', 9000 + $number), 'name' => $role.' '.$number,
            'role' => $role, 'password' => bcrypt('unused'), 'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('workspace_memberships')->insertOrIgnore(['user_id' => $id, 'workspace' => 'it']);

        return User::findOrFail($id);
    }

    private function project(array $values = []): int
    {
        $number = DB::table('projects')->count() + 1;

        return $this->postJson('/board/api/projects', array_replace([
            'name' => 'KPI project '.$number, 'prefix' => 'KP'.$number,
            'sub_projects' => [], 'start_date' => '2026-11-01',
            'target_end_date' => '2026-12-31', 'owner_id' => $this->manager->id,
            'lifecycle_status' => 'in_progress',
        ], $values))->assertCreated()->json('id');
    }

    private function task(array $values = []): int
    {
        return $this->postJson('/board/api/tasks', array_replace([
            'project_id' => $this->projectId, 'sub_project_id' => null,
            'title' => 'Audited delivery '.(DB::table('tasks')->count() + 1),
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $this->manager->id, 'due_date' => '2026-12-10',
        ], $values))->assertCreated()->json('id');
    }

    private function milestone(array $values = []): int
    {
        return $this->postJson('/board/api/milestones', array_replace([
            'project_id' => $this->projectId, 'name' => 'Audited checkpoint',
            'owner_id' => $this->manager->id, 'start_date' => '2026-11-01',
            'due_date' => '2026-12-10', 'status' => 'pending', 'weight' => 1,
            'tasks' => [],
        ], $values))->assertCreated()->json('milestone.id');
    }

    private function editTask(int $id, array $values): void
    {
        $task = DB::table('tasks')->find($id);
        $this->patchJson('/board/api/tasks/'.$id, array_replace([
            'title' => $task->title, 'assignee_id' => $task->assignee_id,
            'sub_project_id' => $task->sub_project_id,
        ], $values))->assertOk();
    }

    private function uat(array $values = []): int
    {
        return $this->postJson('/board/api/uat-sessions', array_replace([
            'project_id' => $this->projectId, 'type' => 'user_acceptance_test',
            'name' => 'Audited business acceptance', 'tester_id' => $this->manager->id,
            'start_date' => '2026-11-01', 'due_date' => '2026-12-10',
        ], $values))->assertCreated()->json('session.id');
    }

    private function approveUat(int $id): void
    {
        $cases = $this->postJson('/board/api/uat-sessions/'.$id.'/cases', [
            'scenario' => 'Deliver expected behavior', 'expected_result' => 'Accepted',
            'tester_id' => $this->manager->id, 'required' => true,
        ])->assertCreated()->json('session.cases');
        $case = $cases[array_key_last($cases)]['id'];
        $this->postJson('/board/api/uat-sessions/'.$id.'/cases/'.$case.'/results', [
            'status' => 'passed', 'actual_result' => 'Expected behavior verified',
            'evidence' => 'Witnessed acceptance record',
        ])->assertOk();
        $this->patchJson('/board/api/uat-sessions/'.$id, ['status' => 'ready_for_sign_off'])->assertOk();
        $this->postJson('/board/api/uat-sessions/'.$id.'/sign-off', [
            'decision' => 'approved', 'external_approver_name' => 'Business owner',
            'approval_evidence' => 'Signed acceptance record',
        ])->assertOk();
    }

    private function assertRate(array $metric, int $numerator, int $denominator, ?float $rate): void
    {
        $this->assertSame($numerator, $metric['numerator']);
        $this->assertSame($denominator, $metric['denominator']);
        $this->assertCount($numerator, $metric['details']['numerator']);
        $this->assertCount($denominator, $metric['details']['denominator']);
        if ($rate === null) {
            $this->assertNull($metric['value']);
        } else {
            $this->assertEqualsWithDelta($rate, $metric['value'], 0.01);
        }
    }

    private function input(array $values = []): array
    {
        return array_replace(['start_date' => '2026-12-01', 'end_date' => '2026-12-31'], $values);
    }

    private function report(array $values = []): array
    {
        return $this->postJson('/board/api/kpi/reports', $this->input($values))->assertOk()->json('report');
    }

    public function test_all_six_kpis_have_hand_calculated_results_and_detail_denominators(): void
    {
        $this->patchJson('/board/api/projects/'.$this->projectId, ['health_status' => 'off_track',
            'health_override_reason' => 'Audited risk assessment'])->assertOk();
        $onTime = $this->task();
        $late = $this->task();
        $this->task();
        $achieved = $this->milestone();
        $this->milestone();
        $accepted = $this->uat();
        $this->uat();
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/tasks/'.$onTime.'/status', ['status' => 'done'])->assertOk();
        $this->patchJson('/board/api/milestones/'.$achieved, [
            'status' => 'ready_for_review', 'completed_at' => now()->toIso8601String(),
            'evidence' => 'Verified achievement',
        ])->assertOk();
        $this->postJson('/board/api/milestones/'.$achieved.'/approve')->assertOk();
        $this->approveUat($accepted);
        $this->at('2026-12-12 12:00:00');
        $this->patchJson('/board/api/tasks/'.$late.'/status', ['status' => 'done'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        $report = $this->report();
        $this->assertCount(6, $report['kpis']);
        $this->assertRate($report['kpis']['task_completion'], 2, 3, 200 / 3);
        $this->assertRate($report['kpis']['on_time_delivery'], 1, 2, 50);
        $this->assertRate($report['kpis']['overdue_task'], 1, 3, 100 / 3);
        $this->assertRate($report['kpis']['project_on_track'], 0, 1, 0);
        $this->assertRate($report['kpis']['milestone_on_time'], 1, 2, 50);
        $this->assertRate($report['kpis']['uat_completion'], 1, 2, 50);
    }

    public function test_carryover_and_reopened_work_are_reconstructed_before_start_and_at_cutoff(): void
    {
        $carry = $this->task(['due_date' => '2026-11-20']);
        $reopened = $this->task(['due_date' => '2026-11-25']);
        $finished = $this->task(['due_date' => '2026-11-25']);
        $this->at('2026-11-24 12:00:00');
        foreach ([$reopened, $finished] as $id) {
            $this->patchJson('/board/api/tasks/'.$id.'/status', ['status' => 'done'])->assertOk();
        }
        $this->at('2026-11-29 12:00:00');
        $this->patchJson('/board/api/tasks/'.$reopened.'/status', ['status' => 'todo'])->assertOk();
        $this->at('2026-12-05 12:00:00');
        $this->patchJson('/board/api/tasks/'.$carry.'/status', ['status' => 'done'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        $report = $this->report();
        $this->assertRate($report['kpis']['task_completion'], 1, 2, 50);
        $this->assertRate($report['kpis']['overdue_task'], 1, 2, 50);
        $this->assertRate($report['kpis']['on_time_delivery'], 0, 1, 0);
    }

    public function test_undated_and_future_dated_unfinished_start_carryover_is_not_lost(): void
    {
        $this->task(['due_date' => null]);
        $this->task(['due_date' => '2027-02-01']);
        $this->at('2027-01-01 12:00:00');
        $report = $this->report();
        $this->assertRate($report['kpis']['task_completion'], 0, 2, 0);
        $this->assertRate($report['kpis']['overdue_task'], 0, 2, 0);
        $this->assertSame('partial', $report['kpis']['overdue_task']['quality']['status']);
    }

    public function test_deadline_revisions_compare_original_without_using_post_completion_extensions(): void
    {
        $id = $this->task();
        $this->at('2026-12-08 12:00:00');
        $this->editTask($id, [
            'due_date' => '2026-12-20', 'deadline_change_reason' => 'Approved scope extension',
        ]);
        $this->at('2026-12-15 12:00:00');
        $this->patchJson('/board/api/tasks/'.$id.'/status', ['status' => 'done'])->assertOk();
        $this->at('2026-12-18 12:00:00');
        $this->editTask($id, [
            'due_date' => '2026-12-12', 'deadline_change_reason' => 'Later planning correction',
        ]);
        $this->at('2027-01-01 12:00:00');
        $metric = $this->report()['kpis']['on_time_delivery'];
        $this->assertRate($metric, 1, 1, 100);
        $this->assertRate($metric['variants']['original'], 0, 1, 0);
    }

    public function test_historical_cutoff_survives_later_reopen_reassignment_and_deadline_changes(): void
    {
        $originalPic = $this->user();
        $newPic = $this->user();
        $id = $this->task(['assignee_id' => $originalPic->id]);
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/tasks/'.$id.'/status', ['status' => 'done'])->assertOk();
        $this->at('2026-12-11 12:00:00');
        $filter = ['cutoff' => '2026-12-10T23:59:59Z', 'pic_ids' => [$originalPic->id]];
        $before = $this->report($filter);
        $this->at('2026-12-15 12:00:00');
        $this->editTask($id, ['status' => 'todo', 'assignee_id' => $newPic->id,
            'due_date' => '2027-01-10', 'deadline_change_reason' => 'Reassigned reopened work']);
        $after = $this->report($filter);
        $this->assertSame($before['kpis'], $after['kpis']);
        $this->assertRate($after['kpis']['task_completion'], 1, 1, 100);
        $this->assertRate($this->report(array_replace($filter, ['pic_ids' => [$newPic->id]]))['kpis']['task_completion'], 0, 0, null);
    }

    public function test_unapproved_achievement_and_late_uat_approval_do_not_count_as_success(): void
    {
        $milestone = $this->milestone();
        $uat = $this->uat();
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/milestones/'.$milestone, ['status' => 'ready_for_review',
            'completed_at' => now()->toIso8601String(), 'evidence' => 'Awaiting manager approval'])->assertOk();
        $this->at('2026-12-11 12:00:00');
        $this->approveUat($uat);
        $this->at('2027-01-01 12:00:00');
        $report = $this->report(['cutoff' => '2026-12-10T23:59:59Z']);
        $this->assertRate($report['kpis']['milestone_on_time'], 0, 1, 0);
        $this->assertRate($report['kpis']['uat_completion'], 0, 1, 0);
    }

    public function test_only_reasoned_cancellations_before_deadline_are_excluded(): void
    {
        $early = $this->milestone();
        $late = $this->milestone();
        $unreasoned = $this->milestone();
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/milestones/'.$early, ['status' => 'cancelled',
            'change_reason' => 'Business cancelled commitment before deadline'])->assertOk();
        $this->patchJson('/board/api/milestones/'.$unreasoned, ['status' => 'cancelled'])->assertOk();
        $this->at('2026-12-11 12:00:00');
        $this->patchJson('/board/api/milestones/'.$late, ['status' => 'cancelled',
            'change_reason' => 'Cancellation after missed commitment'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        $this->assertRate($this->report()['kpis']['milestone_on_time'], 0, 2, 0);
    }

    public function test_missing_deadlines_and_unaudited_legacy_data_report_quality_not_invented_evidence(): void
    {
        $this->task(['due_date' => null]);
        // Deliberately unaudited legacy import: present-day columns are not historical evidence.
        DB::table('tasks')->insert([
            'project_id' => $this->projectId, 'sub_project_id' => null,
            'assignee_id' => $this->manager->id, 'reporter_id' => $this->manager->id,
            'code' => 'LEGACY-1', 'title' => 'Unknown imported completion', 'status' => 'done',
            'category' => 'maintenance', 'priority' => 'high', 'due_date' => '2026-12-10',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->at('2027-01-01 12:00:00');
        $unknown = $this->report();
        $this->assertSame('unavailable', $unknown['kpis']['on_time_delivery']['quality']['status']);
        $this->assertNull($unknown['kpis']['on_time_delivery']['value']);
        $this->at('2026-12-05 12:00:00');
        $this->task(['status' => 'done']);
        $this->at('2027-01-01 12:00:00');
        $partial = $this->report();
        $this->assertSame('partial', $partial['kpis']['task_completion']['quality']['status']);
        $this->assertNotEmpty($partial['kpis']['task_completion']['quality']['reasons']);
    }

    public function test_empty_denominators_return_null_instead_of_perfect_scores(): void
    {
        $this->patchJson('/board/api/projects/'.$this->projectId, ['lifecycle_status' => 'planned'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        foreach ($this->report()['kpis'] as $metric) {
            $this->assertRate($metric, 0, 0, null);
        }
    }

    public function test_multi_pic_is_a_union_without_duplicating_tasks_and_invalid_ids_are_rejected(): void
    {
        $first = $this->user();
        $second = $this->user();
        $this->task(['assignee_id' => $first->id]);
        $this->task(['assignee_id' => $second->id]);
        $this->task();
        $this->at('2027-01-01 12:00:00');
        $report = $this->report(['pic_ids' => [$second->id, $first->id]]);
        $this->assertRate($report['kpis']['task_completion'], 0, 2, 0);
        $ids = array_column($report['kpis']['task_completion']['details']['denominator'], 'id');
        $this->assertCount(2, array_unique($ids));
        $this->postJson('/board/api/kpi/reports', $this->input(['pic_ids' => [999999]]))
            ->assertUnprocessable()->assertJsonValidationErrors('pic_ids');
        $this->postJson('/board/api/kpi/reports', $this->input(['pic_ids' => [$first->id, $first->id]]))
            ->assertUnprocessable();
    }

    public function test_project_and_subproject_filters_validate_membership_and_limit_task_cohorts(): void
    {
        $sub = $this->postJson('/board/api/sub-projects', ['project_id' => $this->projectId,
            'name' => 'Filtered child'])->assertCreated()->json('id');
        $other = $this->project();
        $this->task(['sub_project_id' => $sub]);
        $this->task();
        $this->task(['project_id' => $other]);
        $this->at('2027-01-01 12:00:00');
        $this->assertRate($this->report(['project_id' => $this->projectId])['kpis']['task_completion'], 0, 2, 0);
        $this->assertRate($this->report(['sub_project_id' => $sub])['kpis']['task_completion'], 0, 1, 0);
        foreach ([['project_id' => 999999], ['sub_project_id' => 999999],
            ['project_id' => $other, 'sub_project_id' => $sub]] as $invalid) {
            $this->postJson('/board/api/kpi/reports', $this->input($invalid))->assertUnprocessable();
        }
    }

    public function test_previous_period_uses_the_same_inclusive_calendar_day_span(): void
    {
        $this->at('2027-01-01 12:00:00');
        $report = $this->report(['start_date' => '2026-12-10', 'end_date' => '2026-12-20']);
        $this->assertSame('2026-11-29', $report['previous_period']['period']['start_date']);
        $this->assertSame('2026-12-09', $report['previous_period']['period']['end_date']);
        $this->assertSame('percentage_points', $report['change_unit']);
    }

    public function test_invalid_dates_cutoffs_and_report_row_budgets_are_rejected(): void
    {
        $this->at('2026-12-15 12:00:00');
        foreach ([['start_date' => 'bad'], ['end_date' => '2026-11-30'],
            ['cutoff' => '2026-12-16T00:00:00Z'], ['cutoff' => '2026-11-30T00:00:00Z'],
            ['cutoff' => '2026-12-10 12:00:00'], ['start_date' => '2000-01-01']] as $invalid) {
            $this->postJson('/board/api/kpi/reports', $this->input($invalid))->assertUnprocessable();
        }
        config(['itflow.kpi.max_rows' => 1]);
        $this->postJson('/board/api/kpi/reports', $this->input())->assertUnprocessable();
    }

    public function test_date_only_deadlines_use_application_timezone_at_midnight(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $onTime = $this->task();
        $late = $this->task();
        $this->at('2026-12-10 16:59:59');
        $this->patchJson('/board/api/tasks/'.$onTime.'/status', ['status' => 'done'])->assertOk();
        $this->at('2026-12-10 17:00:00');
        $this->patchJson('/board/api/tasks/'.$late.'/status', ['status' => 'done'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        $report = $this->report();
        $this->assertSame('Asia/Jakarta', $report['period']['timezone']);
        $this->assertRate($report['kpis']['on_time_delivery'], 1, 2, 50);
    }

    public function test_historical_details_use_audited_assignment_and_completion_values(): void
    {
        $id = $this->task();
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/tasks/'.$id.'/status', ['status' => 'done'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        $detail = $this->report()['kpis']['on_time_delivery']['details']['numerator'][0];
        $this->assertSame($id, $detail['id']);
        $this->assertSame($this->manager->id, (int) $detail['assignee_id']);
        $this->assertSame('2026-12-10', $detail['due_date']);
        $completion = DB::table('task_histories')->where('task_id', $id)
            ->where('changed_field', 'completed_at')->whereNotNull('new_value')->value('new_value');
        $this->assertTrue(CarbonImmutable::parse($completion, 'UTC')
            ->equalTo(CarbonImmutable::parse($detail['completed_at'], 'UTC')));
    }

    public function test_snapshot_filter_metadata_and_target_are_frozen_independently_of_new_reports(): void
    {
        $this->task();
        $this->at('2026-12-15 12:00:00');
        $snapshot = $this->postJson('/board/api/kpi/snapshots', $this->input(['project_id' => $this->projectId]))
            ->assertCreated()->json('snapshot');
        $other = $this->project();
        $this->report(['project_id' => $other, 'pic_ids' => [$this->manager->id]]);
        config(['itflow.kpi.targets.task_completion' => ['operator' => '>=', 'value' => 12]]);
        $fresh = $this->report(['project_id' => $this->projectId]);
        $this->assertNotEquals($snapshot['payload']['kpis']['task_completion']['target'], $fresh['kpis']['task_completion']['target']);
        $saved = $this->getJson('/board/api/kpi/snapshots/'.$snapshot['id'])->assertOk()->json('snapshot');
        $this->assertEquals($snapshot, $saved);
        $this->assertSame($this->projectId, $saved['filters']['project_id']);
    }

    public function test_fractional_cutoff_is_preserved_in_report_and_snapshot_metadata(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->at('2026-12-15 12:00:00');
        $cutoff = '2026-12-10T12:00:00.750000Z';
        $report = $this->report(['cutoff' => $cutoff]);
        $this->assertTrue(CarbonImmutable::parse($cutoff)->equalTo(CarbonImmutable::parse($report['period']['cutoff'])));
        $snapshot = $this->postJson('/board/api/kpi/snapshots', $this->input(['cutoff' => $cutoff]))
            ->assertCreated()->json('snapshot');
        $this->assertTrue(CarbonImmutable::parse($cutoff)->equalTo(CarbonImmutable::parse($snapshot['cutoff'])));
        $this->assertTrue(now('UTC')->equalTo(CarbonImmutable::parse($snapshot['generated_at'])));
        $saved = $this->getJson('/board/api/kpi/snapshots/'.$snapshot['id'])->assertOk()->json('snapshot');
        $this->assertEquals($snapshot, $saved);
    }

    public function test_known_active_project_with_unassessed_health_stays_in_denominator(): void
    {
        $this->patchJson('/board/api/projects/'.$this->projectId, ['health_status' => 'not_assessed',
            'health_override_reason' => 'No verified progress assessment yet'])->assertOk();
        $this->at('2026-12-15 12:00:00');
        $metric = $this->report()['kpis']['project_on_track'];
        $this->assertRate($metric, 0, 1, 0);
        $this->assertSame('partial', $metric['quality']['status']);
    }

    public function test_snapshot_payload_and_paginated_details_remain_frozen_after_live_changes(): void
    {
        $pic = $this->user();
        $first = $this->task(['assignee_id' => $pic->id]);
        $this->task(['assignee_id' => $pic->id]);
        $this->at('2026-12-15 12:00:00');
        $snapshot = $this->postJson('/board/api/kpi/snapshots', $this->input(['pic_ids' => [$pic->id]]))
            ->assertCreated()->json('snapshot');
        $url = '/board/api/kpi/snapshots/'.$snapshot['id'];
        $this->at('2026-12-16 12:00:00');
        $this->editTask($first, ['status' => 'done', 'assignee_id' => $this->manager->id]);
        DB::table('users')->where('id', $pic->id)->update(['name' => 'Renamed former PIC', 'is_active' => false]);
        config(['itflow.kpi.targets.task_completion' => ['operator' => '>=', 'value' => 1]]);
        $this->assertEquals($snapshot, $this->getJson($url)->assertOk()->json('snapshot'));
        $page = $this->getJson($url.'/details?metric=task_completion&bucket=denominator&per_page=1&page=1')
            ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('last_page', 2)
            ->assertJsonCount(1, 'data')->json();
        $next = $this->getJson($url.'/details?metric=task_completion&bucket=denominator&per_page=1&page=2')
            ->assertOk()->assertJsonCount(1, 'data')->json();
        $this->assertNotSame($page['data'][0]['id'], $next['data'][0]['id']);
        $this->getJson($url.'/details?metric=task_completion&bucket=denominator&per_page=101')->assertUnprocessable();
        $this->getJson($url.'/details?metric=invalid&bucket=denominator')->assertUnprocessable();
        $this->assertSnapshotRejectsDatabaseMutation($snapshot['id'], 'update');
        $this->assertSnapshotRejectsDatabaseMutation($snapshot['id'], 'delete');
        $this->assertEquals($snapshot, $this->getJson($url)->assertOk()->json('snapshot'));
    }

    public function test_snapshot_access_is_revoked_immediately_after_role_or_active_status_changes(): void
    {
        $this->at('2027-01-01 12:00:00');
        foreach (['atl', 'manager_it'] as $role) {
            $actor = $this->user($role);
            $this->actingAs($actor);
            $snapshot = $this->postJson('/board/api/kpi/snapshots', $this->input())->assertCreated()->json('snapshot');
            $url = '/board/api/kpi/snapshots/'.$snapshot['id'];
            DB::table('users')->where('id', $actor->id)->update(['role' => 'it_staff']);
            $this->getJson($url)->assertForbidden();
            $this->getJson($url.'/details?metric=task_completion&bucket=denominator')->assertForbidden();
            DB::table('users')->where('id', $actor->id)->update(['role' => $role, 'is_active' => false]);
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_staff_and_team_leads_cannot_generate_reports_or_snapshots(): void
    {
        foreach (['it_staff', 'tl'] as $role) {
            $this->actingAs($this->user($role));
            $this->postJson('/board/api/kpi/reports', [])->assertForbidden();
            $this->postJson('/board/api/kpi/snapshots', [])->assertForbidden();
            $this->getJson('/board/api/kpi/snapshots/999999')->assertForbidden();
            $this->getJson('/board/api/kpi/snapshots/999999/details')->assertForbidden();
        }
    }

    public function test_inactive_management_cannot_generate_reports(): void
    {
        foreach (['manager_it', 'atl'] as $role) {
            $actor = $this->user($role, false);
            $this->actingAs($actor)->postJson('/board/api/kpi/reports', [])->assertRedirect();
            $this->actingAs($actor)->postJson('/board/api/kpi/snapshots', [])->assertRedirect();
            try {
                app(KpiSnapshotService::class)->report($this->input(), $actor);
                $this->fail('Inactive management must not calculate reports.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }

    private function assertSnapshotRejectsDatabaseMutation(int $id, string $operation): void
    {
        try {
            $query = DB::table('kpi_report_snapshots')->where('id', $id);
            if ($operation === 'update') {
                $query->update(['calculation_version' => 'tampered']);
            } else {
                $query->delete();
            }
            $this->fail('Immutable snapshot '.$operation.' unexpectedly succeeded.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }
        $this->assertDatabaseHas('kpi_report_snapshots', ['id' => $id]);
    }
}
