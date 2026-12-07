<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UatTest extends TestCase
{
    use DatabaseMigrations;

    private User $manager;

    private int $projectId;

    private int $subProjectId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'UTC']);
        Storage::fake('uat_evidence');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00', 'UTC'));
        $this->manager = $this->user('manager_it');
        $this->actingAs($this->manager);
        $this->projectId = $this->project('Acceptance', 'UAT');
        $this->subProjectId = $this->subProject($this->projectId);
    }

    protected function tearDown(): void
    {
        // Keep restricted acceptance links out of the legacy task rollback cleanup.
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

    private function user(string $role = 'it_staff', bool $active = true): User
    {
        $number = DB::table('users')->count() + 1;
        $id = DB::table('users')->insertGetId([
            'nip' => sprintf('%010d', 8000 + $number), 'name' => $role.' '.$number,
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
            'project_id' => $projectId, 'name' => 'Acceptance child '.(DB::table('sub_projects')->count() + 1),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function task(array $values = []): int
    {
        return DB::table('tasks')->insertGetId(array_replace([
            'project_id' => $this->projectId, 'sub_project_id' => $this->subProjectId,
            'assignee_id' => $this->manager->id, 'reporter_id' => $this->manager->id,
            'code' => 'UAT-'.(DB::table('tasks')->count() + 201), 'title' => 'Implementation work',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
    }

    private function url(int $id): string
    {
        return '/board/api/uat-sessions/'.$id;
    }

    private function history(int $id): array
    {
        return DB::table('uat_histories')->where('uat_id', $id)->orderBy('id')
            ->get()->map(fn ($row) => (array) $row)->all();
    }

    private function payload(array $values = []): array
    {
        return array_replace(['project_id' => $this->projectId, 'sub_project_id' => null,
            'type' => 'user_acceptance_test', 'name' => 'Business acceptance', 'tester_id' => $this->manager->id,
            'start_date' => '2026-12-01', 'due_date' => '2026-12-10'], $values);
    }

    private function create(array $values = []): array
    {
        return $this->postJson('/board/api/uat-sessions', $this->payload($values))->assertCreated()->json('session');
    }

    private function createCase(int $id, array $values = []): array
    {
        $cases = $this->postJson($this->url($id).'/cases', array_replace([
            'scenario' => 'Submit business request', 'expected_result' => 'Request is accepted',
            'tester_id' => $this->manager->id, 'required' => true,
        ], $values))->assertCreated()->json('session.cases');

        return $cases[array_key_last($cases)];
    }

    private function executeCase(int $id, int $case, string $status, array $values = [])
    {
        return $this->postJson($this->url($id).'/cases/'.$case.'/results', array_replace([
            'status' => $status, 'actual_result' => 'Observed '.$status, 'evidence' => 'Recorded business check',
        ], $values))->assertOk();
    }

    private function ready(int $id): void
    {
        $this->patchJson($this->url($id), ['status' => 'ready_for_sign_off'])->assertOk();
    }

    private function signOff(int $id, array $values = [])
    {
        return $this->postJson($this->url($id).'/sign-off', array_replace([
            'decision' => 'approved', 'external_approver_name' => 'Business sponsor',
            'approval_evidence' => 'Signed business acceptance minutes',
        ], $values));
    }

    private function upload(int $id, UploadedFile $file, array $values = [])
    {
        return $this->withHeader('Accept', 'application/json')->post($this->url($id).'/evidence',
            array_replace(['evidence_file' => $file], $values));
    }

    public function test_collection_requires_project_and_rejects_unknown_parents(): void
    {
        $this->getJson('/board/api/uat-sessions')->assertUnprocessable()->assertJsonValidationErrors('project_id');
        $this->getJson('/board/api/uat-sessions?project_id=999999')->assertUnprocessable();
        $this->postJson('/board/api/uat-sessions', [])->assertUnprocessable();
    }

    public function test_bug_fix_is_failed_only_idempotent_numbered_and_audited_without_approving_acceptance(): void
    {
        $session = $this->create(['sub_project_id' => $this->subProjectId]);
        $case = $this->createCase($session['id']);
        $url = $this->url($session['id']).'/cases/'.$case['id'].'/bug-fix';
        $this->postJson($url, ['assignee_id' => $this->manager->id])->assertUnprocessable();
        $this->executeCase($session['id'], $case['id'], 'failed');
        $this->postJson($url, ['assignee_id' => 999999])->assertForbidden();
        $this->assertSame(101, DB::table('projects')->find($this->projectId)->next_task_number);
        $first = $this->postJson($url, ['assignee_id' => $this->manager->id, 'due_date' => '2026-12-10'])
            ->assertCreated()->assertJsonPath('created', true);
        $id = $first->json('task_id');
        $this->assertDatabaseHas('tasks', ['id' => $id, 'code' => 'UAT-101', 'project_id' => $this->projectId,
            'sub_project_id' => $this->subProjectId, 'status' => 'todo', 'category' => 'maintenance',
            'priority' => 'high', 'assignee_id' => $this->manager->id]);
        $this->assertDatabaseHas('uat_cases', ['id' => $case['id'], 'linked_task_id' => $id]);
        $this->assertDatabaseHas('uat_histories', ['uat_id' => $session['id'], 'case_id' => $case['id'],
            'changed_field' => 'linked_task_id', 'actor_id' => $this->manager->id]);
        $this->assertGreaterThan(0, DB::table('task_histories')->where('task_id', $id)->count());
        $this->postJson($url, ['assignee_id' => $this->manager->id])->assertOk()
            ->assertJsonPath('created', false)->assertJsonPath('task_id', $id);
        $this->assertSame(102, DB::table('projects')->find($this->projectId)->next_task_number);
        $this->assertDatabaseCount('tasks', 1);
        $this->patchJson('/board/api/tasks/'.$id.'/status', ['status' => 'done'])->assertOk();
        $this->getJson($this->url($session['id']))->assertOk()->assertJsonPath('session.approved_at', null);
        $this->assertDatabaseHas('uat_cases', ['id' => $case['id'], 'status' => 'failed']);
    }

    public function test_private_evidence_uses_multipart_validates_content_and_never_exposes_storage_paths(): void
    {
        $session = $this->create();
        $case = $this->createCase($session['id']);
        $this->upload($session['id'], UploadedFile::fake()->createWithContent('review.txt', 'Recorded review evidence.'),
            ['case_id' => $case['id']])->assertCreated()->assertJsonStructure([
                'evidence' => ['id', 'original_name', 'mime', 'size', 'download_url'],
            ])->assertJsonMissingPath('evidence.path')->assertJsonMissingPath('evidence.disk');
        $evidence = DB::table('uat_evidence')->first();
        $response = $this->get('/board/api/uat-evidence/'.$evidence->id)->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $before = DB::table('uat_evidence')->count();
        $spoof = UploadedFile::fake()->createWithContent('spoof.pdf', '<html>not a PDF</html>');
        foreach ([UploadedFile::fake()->create('review.txt', 10241, 'text/plain'),
            UploadedFile::fake()->create('script.html', 2, 'text/html'),
            new UploadedFile($spoof->getPathname(), 'spoof.pdf', null, null, true)] as $file) {
            $response = $this->upload($session['id'], $file);
            $this->assertSame(422, $response->status(), $file->getClientOriginalName().' must be rejected');
            $response->assertJsonValidationErrors('evidence_file');
            $this->assertDatabaseCount('uat_evidence', $before);
        }
        $this->upload($session['id'], UploadedFile::fake()->createWithContent('review.txt', 'Recorded review evidence.'),
            ['case_id' => 999999])->assertUnprocessable();
        $this->actingAs($this->user());
        $this->getJson('/board/api/uat-evidence/'.$evidence->id)->assertNotFound();
    }

    public function test_linked_tasks_and_parents_are_retained_and_cannot_move_out_of_acceptance_scope(): void
    {
        $session = $this->create(['sub_project_id' => $this->subProjectId]);
        $case = $this->createCase($session['id']);
        $this->executeCase($session['id'], $case['id'], 'failed');
        $id = $this->postJson($this->url($session['id']).'/cases/'.$case['id'].'/bug-fix',
            ['assignee_id' => $this->manager->id])->assertCreated()->json('task_id');
        $other = $this->project('Other', 'OTH');
        $values = ['project_id' => $other, 'sub_project_id' => null, 'title' => 'Move linked fix',
            'assignee_id' => $this->manager->id, 'category' => 'maintenance', 'priority' => 'high', 'status' => 'todo'];
        $this->patchJson('/board/api/tasks/'.$id, $values)->assertUnprocessable();
        $this->patchJson('/board/api/tasks/'.$id, array_replace($values, ['project_id' => $this->projectId]))
            ->assertUnprocessable();
        foreach ([false, true] as $archive) {
            if ($archive) {
                $this->deleteJson($this->url($session['id']), ['change_reason' => 'Retain acceptance record'])->assertOk();
            }
            $this->deleteJson('/board/api/tasks/'.$id)->assertConflict();
            $this->deleteJson('/board/api/projects/'.$this->projectId)->assertConflict();
            $this->deleteJson('/board/api/sub-projects/'.$this->subProjectId)->assertConflict();
        }
        $this->assertDatabaseHas('uat_cases', ['id' => $case['id'], 'linked_task_id' => $id]);
        $this->assertDatabaseHas('tasks', ['id' => $id, 'project_id' => $this->projectId, 'sub_project_id' => $this->subProjectId]);
    }

    public function test_case_and_session_archive_preserve_results_history_and_private_evidence(): void
    {
        $session = $this->create();
        $case = $this->createCase($session['id']);
        $this->executeCase($session['id'], $case['id'], 'failed');
        $evidence = $this->upload($session['id'], UploadedFile::fake()->createWithContent('review.txt', 'Recorded review evidence.'),
            ['case_id' => $case['id']])->assertCreated()->json('evidence');
        $before = $this->history($session['id']);
        $results = DB::table('uat_results')->orderBy('id')->get()->toJson();
        $this->deleteJson($this->url($session['id']).'/cases/'.$case['id'], ['change_reason' => ' '])->assertUnprocessable();
        $this->deleteJson($this->url($session['id']).'/cases/'.$case['id'], ['change_reason' => 'Retain failed scenario'])
            ->assertOk();
        $this->assertNotNull(DB::table('uat_cases')->find($case['id'])->archived_at);
        $this->deleteJson($this->url($session['id']), ['change_reason' => ' '])->assertUnprocessable();
        $this->deleteJson($this->url($session['id']), ['change_reason' => 'Replaced acceptance cycle'])->assertOk();
        $this->assertNotNull(DB::table('uat_sessions')->find($session['id'])->archived_at);
        $this->assertSame($before, array_slice($this->history($session['id']), 0, count($before)));
        $this->assertSame($results, DB::table('uat_results')->orderBy('id')->get()->toJson());
        $this->getJson('/board/api/uat-sessions?project_id='.$this->projectId)->assertOk()->assertJsonCount(0, 'sessions');
        $this->getJson('/board/api/uat-sessions?project_id='.$this->projectId.'&include_archived=1')
            ->assertOk()->assertJsonCount(1, 'sessions');
        $this->get('/board/api/uat-evidence/'.$evidence['id'])->assertOk();
        $this->upload($session['id'], UploadedFile::fake()->createWithContent('late.txt', 'Late evidence.'))->assertConflict();
        $this->patchJson($this->url($session['id']), ['name' => 'Silent archive edit'])->assertNotFound();
    }

    public function test_session_crud_filters_dates_active_testers_and_immutable_system_fields(): void
    {
        $session = $this->create();
        $child = $this->create(['sub_project_id' => $this->subProjectId]);
        $other = $this->project('Other', 'OTH');
        $this->create(['project_id' => $other]);
        $this->getJson('/board/api/uat-sessions?project_id='.$this->projectId)->assertOk()->assertJsonCount(2, 'sessions');
        $this->getJson('/board/api/uat-sessions?project_id='.$this->projectId.'&sub_project_id='.$this->subProjectId)
            ->assertOk()->assertJsonCount(1, 'sessions')->assertJsonPath('sessions.0.id', $child['id']);
        $inactive = $this->user('it_staff', false);
        foreach ([['name' => ''], ['type' => 'unknown'], ['tester_id' => $inactive->id],
            ['tester_id' => 999999], ['start_date' => '2026-12-11'], ['due_date' => 'invalid'],
            ['status' => 'approved'], ['trial_duration_days' => 0]] as $invalid) {
            $this->patchJson($this->url($session['id']), $invalid)->assertUnprocessable();
        }
        foreach (['approved_at', 'approved_by', 'completed_at', 'original_due_date', 'archived_at'] as $field) {
            $this->patchJson($this->url($session['id']), [$field => '2026-12-04'])->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }
        $this->patchJson($this->url($session['id']), ['due_date' => '2026-12-12'])->assertUnprocessable();
        $this->patchJson($this->url($session['id']), ['name' => 'Revised review', 'due_date' => '2026-12-12',
            'deadline_change_reason' => 'Business rescheduled review'])->assertOk()
            ->assertJsonPath('session.name', 'Revised review')->assertJsonPath('session.original_due_date', '2026-12-10');
        $this->assertDatabaseHas('uat_histories', ['uat_id' => $session['id'], 'changed_field' => 'due_date',
            'reason' => 'Business rescheduled review']);
    }

    public function test_parent_milestone_and_linked_task_scope_are_validated(): void
    {
        $other = $this->project('Other', 'OTH');
        $otherSub = $this->subProject($other);
        $milestone = $this->postJson('/board/api/milestones', ['project_id' => $this->projectId,
            'sub_project_id' => $this->subProjectId, 'name' => 'Acceptance checkpoint', 'owner_id' => $this->manager->id])
            ->assertCreated()->json('milestone');
        $this->postJson('/board/api/uat-sessions', $this->payload(['sub_project_id' => $otherSub]))->assertUnprocessable();
        $this->postJson('/board/api/uat-sessions', $this->payload(['milestone_id' => $milestone['id']]))->assertUnprocessable();
        $this->postJson('/board/api/uat-sessions', $this->payload(['project_id' => $other, 'milestone_id' => $milestone['id']]))
            ->assertUnprocessable();
        $session = $this->create(['sub_project_id' => $this->subProjectId, 'milestone_id' => $milestone['id']]);
        foreach ([$this->task(['project_id' => $other, 'sub_project_id' => $otherSub]),
            $this->task(['sub_project_id' => null]), $this->task(['sub_project_id' => $this->subProject($this->projectId)])] as $task) {
            $this->postJson($this->url($session['id']).'/cases', ['scenario' => 'Check scope', 'expected_result' => 'Same parent',
                'tester_id' => $this->manager->id, 'linked_task_id' => $task])->assertUnprocessable();
        }
        $task = $this->task();
        $case = $this->createCase($session['id'], ['linked_task_id' => $task]);
        $this->patchJson($this->url($session['id']).'/cases/'.$case['id'], ['linked_task_id' => null])->assertUnprocessable();
        $this->patchJson($this->url($session['id']), ['sub_project_id' => null, 'milestone_id' => null])->assertUnprocessable();
        $this->patchJson($this->url($session['id']), ['project_id' => $other])->assertUnprocessable();
    }

    public function test_case_crud_validation_and_cross_session_identifiers_are_atomic(): void
    {
        $session = $this->create();
        $other = $this->create();
        $case = $this->createCase($session['id']);
        $inactive = $this->user('it_staff', false);
        foreach ([['scenario' => ''], ['expected_result' => ''], ['tester_id' => $inactive->id],
            ['required' => 'sometimes'], ['status' => 'passed'], ['tested_at' => '2026-12-04T10:00:00Z']] as $values) {
            $before = $this->history($session['id']);
            $this->patchJson($this->url($session['id']).'/cases/'.$case['id'], $values)->assertUnprocessable();
            $this->assertSame($before, $this->history($session['id']));
        }
        $this->patchJson($this->url($other['id']).'/cases/'.$case['id'], ['scenario' => 'Wrong parent'])->assertNotFound();
        $this->postJson($this->url($other['id']).'/cases/'.$case['id'].'/results', ['status' => 'passed', 'actual_result' => 'Wrong parent'])
            ->assertNotFound();
        $this->deleteJson($this->url($other['id']).'/cases/'.$case['id'], ['change_reason' => 'Wrong parent'])->assertNotFound();
        $this->patchJson($this->url($session['id']).'/cases/'.$case['id'], ['required' => false])->assertUnprocessable();
        $this->patchJson($this->url($session['id']).'/cases/'.$case['id'], ['scenario' => 'Updated scenario'])
            ->assertOk();
        $this->assertDatabaseHas('uat_cases', ['id' => $case['id'], 'scenario' => 'Updated scenario', 'required' => true]);
    }

    public function test_execution_and_pass_rate_have_distinct_denominators_and_blocked_is_pending(): void
    {
        $session = $this->create();
        $this->getJson($this->url($session['id']))->assertOk()->assertJsonPath('session.metrics.total', 0)
            ->assertJsonPath('session.metrics.execution_completion_percent', null)->assertJsonPath('session.metrics.pass_rate', null);
        $cases = [];
        foreach (range(1, 4) as $unused) {
            $cases[] = $this->createCase($session['id']);
        }
        $this->executeCase($session['id'], $cases[0]['id'], 'blocked');
        $this->getJson($this->url($session['id']))->assertOk()->assertJsonPath('session.metrics.executed', 0)
            ->assertJsonPath('session.metrics.pass_rate', null);
        $this->executeCase($session['id'], $cases[1]['id'], 'passed');
        $this->executeCase($session['id'], $cases[2]['id'], 'failed');
        $detail = $this->getJson($this->url($session['id']))->assertOk()->assertJsonPath('session.metrics.total', 4)
            ->assertJsonPath('session.metrics.executed', 2)->assertJsonPath('session.metrics.passed', 1);
        $this->assertEquals(50, $detail->json('session.metrics.execution_completion_percent'));
        $this->assertEquals(50, $detail->json('session.metrics.pass_rate'));
        $this->assertNull($detail->json('session.approved_at'));
    }

    public function test_retests_append_results_preserve_prior_evidence_and_invalidate_approval(): void
    {
        $session = $this->create();
        $case = $this->createCase($session['id']);
        $this->executeCase($session['id'], $case['id'], 'failed', ['evidence' => 'Original failure screenshot']);
        $before = DB::table('uat_results')->orderBy('id')->get()->toJson();
        $this->executeCase($session['id'], $case['id'], 'passed');
        $this->assertSame($before, DB::table('uat_results')->orderBy('id')->limit(1)->get()->toJson());
        $this->ready($session['id']);
        $this->signOff($session['id'])->assertOk()->assertJsonPath('session.status', 'approved');
        $history = $this->history($session['id']);
        $this->postJson($this->url($session['id']).'/cases/'.$case['id'].'/results',
            ['status' => 'failed', 'actual_result' => 'Regression'])->assertUnprocessable();
        $this->assertDatabaseCount('uat_results', 2);
        $this->executeCase($session['id'], $case['id'], 'failed', ['change_reason' => 'Regression found during retest'])
            ->assertJsonPath('session.status', 'in_progress')->assertJsonPath('session.approved_at', null)
            ->assertJsonPath('session.approved_by', null)->assertJsonPath('session.approval_evidence', null)
            ->assertJsonPath('session.completed_at', null);
        $this->assertDatabaseCount('uat_results', 3);
        $this->assertSame($history, array_slice($this->history($session['id']), 0, count($history)));
        $this->assertSame($before, DB::table('uat_results')->orderBy('id')->limit(1)->get()->toJson());
    }

    public function test_required_criteria_gate_external_signoff_and_manager_exception_are_explicit(): void
    {
        $session = $this->create();
        $required = $this->createCase($session['id']);
        $this->createCase($session['id'], ['required' => false]);
        $this->signOff($session['id'])->assertUnprocessable();
        $this->ready($session['id']);
        $this->signOff($session['id'])->assertUnprocessable()->assertJsonValidationErrors('exception_reason');
        $this->signOff($session['id'], ['exception_reason' => 'Business explicitly accepts open mandatory check'])
            ->assertOk()->assertJsonPath('session.status', 'approved')
            ->assertJsonPath('session.exception_by', $this->manager->id);
        $this->executeCase($session['id'], $required['id'], 'passed', ['change_reason' => 'Complete outstanding check']);
        $this->ready($session['id']);
        $this->signOff($session['id'], ['approval_evidence' => ' '])->assertUnprocessable();
        $this->signOff($session['id'], ['external_approver_name' => ' '])->assertUnprocessable();
        $this->signOff($session['id'], ['approver_id' => $this->manager->id])->assertUnprocessable();
        $approved = $this->signOff($session['id'], ['external_approver_name' => '  Finance business owner  '])->assertOk()
            ->assertJsonPath('session.status', 'approved')->assertJsonPath('session.external_approver_name', 'Finance business owner')
            ->assertJsonPath('session.approver_id', null)->assertJsonPath('session.approved_by', $this->manager->id)
            ->assertJsonPath('session.approval_evidence', 'Signed business acceptance minutes')
            ->assertJsonPath('session.exception_reason', null);
        $this->assertTrue(CarbonImmutable::parse($approved->json('session.approved_at'))->equalTo(now('UTC')));
        $this->upload($session['id'], UploadedFile::fake()->createWithContent('late.txt', 'Late evidence.'))->assertConflict();
    }

    public function test_internal_business_approver_is_recorded_separately_from_it_recorder_and_rejection_is_retained(): void
    {
        $approver = $this->user();
        $session = $this->create();
        $case = $this->createCase($session['id']);
        $this->executeCase($session['id'], $case['id'], 'passed');
        $this->ready($session['id']);
        $this->signOff($session['id'], ['approver_id' => $approver->id, 'external_approver_name' => null])->assertOk()
            ->assertJsonPath('session.approver_id', $approver->id)->assertJsonPath('session.approved_by', $this->manager->id)
            ->assertJsonPath('session.approver.id', $approver->id)->assertJsonPath('session.recorder.id', $this->manager->id);
        $this->patchJson($this->url($session['id']), ['status' => 'in_progress'])->assertUnprocessable();
        $this->patchJson($this->url($session['id']), ['status' => 'in_progress', 'change_reason' => 'Business requested review'])
            ->assertOk()->assertJsonPath('session.approved_at', null);
        $this->ready($session['id']);
        $this->signOff($session['id'], ['decision' => 'rejected'])->assertUnprocessable();
        $this->signOff($session['id'], ['decision' => 'rejected', 'reason' => 'Business declines release'])
            ->assertOk()->assertJsonPath('session.status', 'rejected')->assertJsonPath('session.approved_at', null);
        $this->assertDatabaseHas('uat_histories', ['uat_id' => $session['id'], 'changed_field' => 'rejection_evidence',
            'new_value' => 'Signed business acceptance minutes', 'reason' => 'Business declines release']);
    }

    public function test_operational_trial_requires_criteria_and_full_local_calendar_duration_before_approval(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $session = $this->create(['type' => 'operational_trial', 'start_date' => null]);
        $case = $this->createCase($session['id']);
        $this->executeCase($session['id'], $case['id'], 'passed');
        $this->patchJson($this->url($session['id']), ['status' => 'ready_for_sign_off'])->assertUnprocessable();
        $this->patchJson($this->url($session['id']), ['start_date' => '2026-12-04', 'trial_duration_days' => 2,
            'evaluation_criteria' => 'No lost transactions for two local calendar days'])->assertOk();
        $this->ready($session['id']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05T16:59:59Z'));
        $this->signOff($session['id'], ['exception_reason' => 'Cannot bypass elapsed time'])->assertUnprocessable()
            ->assertJsonValidationErrors('trial_duration_days');
        $this->travelTo(CarbonImmutable::parse('2026-12-05T17:00:00Z'));
        $this->signOff($session['id'])->assertOk()->assertJsonPath('session.status', 'approved');
    }

    public function test_staff_and_tl_scope_whole_sessions_execution_and_signoff_exceptions(): void
    {
        $tl = $this->user('tl');
        $staff = $this->user();
        $outsider = $this->user();
        DB::table('tl_staff')->insert(['tl_id' => $tl->id, 'staff_id' => $staff->id]);
        $session = $this->create(['tester_id' => $staff->id]);
        $case = $this->createCase($session['id'], ['tester_id' => $staff->id]);
        $hidden = $this->create(['tester_id' => $staff->id, 'name' => 'SECRET mixed acceptance']);
        $this->createCase($hidden['id'], ['tester_id' => $outsider->id]);
        $this->actingAs($staff);
        $this->postJson('/board/api/uat-sessions', $this->payload(['tester_id' => $staff->id]))->assertForbidden();
        $this->getJson($this->url($hidden['id']))->assertNotFound();
        $this->getJson('/board/api/uat-sessions?project_id='.$this->projectId)->assertOk()
            ->assertJsonCount(1, 'sessions')->assertDontSee('SECRET mixed acceptance');
        $this->patchJson($this->url($session['id']), ['name' => 'Staff management'])->assertForbidden();
        $this->executeCase($session['id'], $case['id'], 'failed');
        $this->postJson($this->url($session['id']).'/cases/'.$case['id'].'/bug-fix', ['assignee_id' => $outsider->id])->assertForbidden();
        $this->postJson($this->url($session['id']).'/cases/'.$case['id'].'/bug-fix', ['assignee_id' => $staff->id])->assertCreated();
        $this->upload($session['id'], UploadedFile::fake()->createWithContent('staff.txt', 'Staff evidence.'), ['case_id' => $case['id']])
            ->assertCreated();
        $this->upload($session['id'], UploadedFile::fake()->createWithContent('staff.txt', 'Staff evidence.'))->assertForbidden();
        $this->actingAs($tl);
        $this->getJson($this->url($hidden['id']))->assertNotFound();
        $this->ready($session['id']);
        $this->signOff($session['id'], ['exception_reason' => 'TL cannot waive criteria'])->assertForbidden();
        $this->executeCase($session['id'], $case['id'], 'passed');
        $this->ready($session['id']);
        $this->signOff($session['id'])->assertOk()->assertJsonPath('session.approved_by', $tl->id);
        $this->actingAs($staff);
        $this->signOff($session['id'])->assertForbidden();
        $this->actingAs($outsider);
        $this->getJson($this->url($session['id']))->assertNotFound();
        $this->postJson($this->url($session['id']).'/cases/'.$case['id'].'/results',
            ['status' => 'passed', 'actual_result' => 'Out of scope'])->assertNotFound();
    }

    public function test_archiving_failed_required_case_cannot_bypass_signoff_and_scope_cannot_reuse_passed_results(): void
    {
        $session = $this->create();
        $passed = $this->createCase($session['id']);
        $failed = $this->createCase($session['id']);
        $this->executeCase($session['id'], $passed['id'], 'passed');
        $this->executeCase($session['id'], $failed['id'], 'failed');
        $this->deleteJson($this->url($session['id']).'/cases/'.$failed['id'], ['change_reason' => 'Archive obsolete scenario'])->assertOk();
        $this->ready($session['id']);
        $this->signOff($session['id'])->assertUnprocessable()->assertJsonValidationErrors('exception_reason');
        $this->signOff($session['id'], ['exception_reason' => 'Business explicitly accepts archived failed criterion'])->assertOk();
        $this->patchJson($this->url($session['id']), ['status' => 'in_progress', 'change_reason' => 'Review new scope'])->assertOk();
        $other = $this->project('Other', 'OTH');
        foreach ([['project_id' => $other], ['sub_project_id' => $this->subProjectId], ['type' => 'operational_trial']] as $values) {
            $before = $this->history($session['id']);
            $this->patchJson($this->url($session['id']), $values)->assertUnprocessable();
            $this->assertSame($before, $this->history($session['id']));
        }
        $this->assertDatabaseHas('uat_cases', ['id' => $passed['id'], 'status' => 'passed']);
        $this->postJson($this->url($session['id']).'/cases/'.$failed['id'].'/results',
            ['status' => 'passed', 'actual_result' => 'Archived retest'])->assertNotFound();
    }

    public function test_result_validation_is_atomic_and_case_definition_change_requires_new_execution(): void
    {
        $session = $this->create();
        $case = $this->createCase($session['id']);
        foreach ([['status' => 'invalid'], ['status' => 'passed'],
            ['status' => 'failed', 'actual_result' => 'Failure', 'tested_at' => '2026-12-06T12:00:00Z']] as $values) {
            $this->postJson($this->url($session['id']).'/cases/'.$case['id'].'/results', $values)->assertUnprocessable();
            $this->assertDatabaseCount('uat_results', 0);
        }
        $this->executeCase($session['id'], $case['id'], 'passed');
        $before = DB::table('uat_results')->get()->toJson();
        $this->patchJson($this->url($session['id']).'/cases/'.$case['id'], ['expected_result' => 'New business criterion'])
            ->assertOk();
        $this->assertDatabaseHas('uat_cases', ['id' => $case['id'], 'status' => 'not_tested', 'tested_at' => null, 'actual_result' => null]);
        $this->assertSame($before, DB::table('uat_results')->get()->toJson());
    }

    public function test_utc_trial_gate_does_not_use_jakarta_midnight_and_type_is_immutable(): void
    {
        $session = $this->create(['type' => 'operational_trial', 'start_date' => '2026-12-04',
            'trial_duration_days' => 2, 'evaluation_criteria' => 'Two days without outage']);
        $this->patchJson($this->url($session['id']), ['type' => 'user_acceptance_test'])->assertUnprocessable();
        $case = $this->createCase($session['id']);
        $this->executeCase($session['id'], $case['id'], 'passed');
        $this->ready($session['id']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05T17:00:00Z'));
        $this->signOff($session['id'])->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2026-12-06T00:00:00Z'));
        $this->signOff($session['id'])->assertOk();
    }
}
