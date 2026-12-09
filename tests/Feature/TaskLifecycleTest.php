<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskLifecycleTest extends TestCase
{
    use DatabaseMigrations;

    private User $actor;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'UTC']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $this->actor = $this->user('atl', '0000000301');
        $project = $this->actingAs($this->actor)->postJson('/board/api/projects', [
            'name' => 'Lifecycle', 'prefix' => 'LFC', 'sub_projects' => ['Initial'],
        ])->assertCreated()->json();
        $this->payload = ['project_id' => $project['id'], 'sub_project_id' => null,
            'title' => 'Lifecycle task', 'status' => 'todo', 'category' => 'maintenance',
            'priority' => 'high', 'assignee_id' => $this->actor->id];
    }

    protected function tearDown(): void
    {
        // The nullable-subproject migration refuses rollback while general tasks exist.
        DB::table('tasks')->delete();
        $this->travelBack();
        parent::tearDown();
    }

    private function user(string $role, string $nip): User
    {
        $id = DB::table('users')->insertGetId(['nip' => $nip, 'name' => $role, 'role' => $role,
            'password' => bcrypt('unused'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_memberships')->insertOrIgnore(['user_id' => $id, 'workspace' => 'it']);

        return User::findOrFail($id);
    }

    private function createTask(array $values = []): array
    {
        return $this->postJson('/board/api/tasks', array_replace($this->payload, $values))
            ->assertCreated()->json();
    }

    private function history(int $taskId): array
    {
        return DB::table('task_histories')->where('task_id', $taskId)->orderBy('id')
            ->get()->map(fn ($row) => (array) $row)->all();
    }

    public function test_first_started_timestamp_is_preserved_across_repeated_transitions_and_edits(): void
    {
        foreach (['status', 'edit'] as $path) {
            $task = $this->createTask(['start_date' => '2026-11-30']);
            $this->assertNull($task['started_at']);
            $url = '/board/api/tasks/'.$task['id'].($path === 'status' ? '/status' : '');
            $base = $path === 'status' ? [] : $this->payload;
            $started = now('UTC')->toIso8601String();
            $this->patchJson($url, array_replace($base, ['status' => 'in_progress']))->assertOk()
                ->assertJsonPath('started_at', $started)->assertJsonPath('start_date', '2026-11-30');
            $history = $this->history($task['id']);
            $this->travel(1)->hours();
            $this->patchJson($url, array_replace($base, ['status' => 'in_progress']))->assertOk()
                ->assertJsonPath('started_at', $started);
            $this->assertSame($history, $this->history($task['id']));
            foreach (['todo', 'done', 'in_progress'] as $status) {
                $this->travel(1)->hours();
                $this->patchJson($url, array_replace($base, ['status' => $status]))->assertOk()
                    ->assertJsonPath('started_at', $started);
            }
            $this->assertSame(1, DB::table('task_histories')->where('task_id', $task['id'])
                ->where('changed_field', 'started_at')->count());
        }
    }

    public function test_creation_in_progress_or_done_sets_only_the_relevant_system_timestamp(): void
    {
        $started = $this->createTask(['status' => 'in_progress', 'due_date' => '2026-12-05']);
        $this->assertSame(now('UTC')->toIso8601String(), $started['started_at']);
        $this->assertNull($started['completed_at']);
        $done = $this->createTask(['status' => 'done', 'due_date' => '2026-12-05']);
        $this->assertNull($done['started_at']);
        $this->assertSame(now('UTC')->toIso8601String(), $done['completed_at']);
        $this->assertSame('2026-12-05', $done['original_due_date']);
        $this->assertSame('done_on_time', $done['delivery_status']);
    }

    public function test_done_repeat_reopen_and_recomplete_record_actual_completion_on_both_paths(): void
    {
        foreach (['status', 'edit'] as $path) {
            $task = $this->createTask();
            $url = '/board/api/tasks/'.$task['id'].($path === 'status' ? '/status' : '');
            $base = $path === 'status' ? [] : $this->payload;
            $first = now('UTC')->toIso8601String();
            $this->patchJson($url, array_replace($base, ['status' => 'done']))->assertOk()
                ->assertJsonPath('completed_at', $first)->assertJsonPath('started_at', null);
            $history = $this->history($task['id']);
            $this->travel(1)->hours();
            $this->patchJson($url, array_replace($base, ['status' => 'done']))->assertOk()
                ->assertJsonPath('completed_at', $first);
            $this->assertSame($history, $this->history($task['id']));
            $this->patchJson($url, array_replace($base, ['status' => 'todo']))->assertOk()
                ->assertJsonPath('completed_at', null);
            $this->travel(1)->hours();
            $this->patchJson($url, array_replace($base, ['status' => 'done']))->assertOk()
                ->assertJsonPath('completed_at', now('UTC')->toIso8601String());
            $completions = DB::table('task_histories')->where('task_id', $task['id'])
                ->where('changed_field', 'completed_at')->orderBy('id')->get();
            $this->assertCount(3, $completions);
            $this->assertNull($completions[0]->old_value);
            $this->assertSame($completions[0]->new_value, $completions[1]->old_value);
            $this->assertNull($completions[1]->new_value);
            $this->assertNull($completions[2]->old_value);
            $this->assertSame(now('UTC')->toDateTimeString(), $completions[2]->new_value);
        }
    }

    public function test_deadline_change_clear_and_set_require_nonblank_reasons_and_preserve_original(): void
    {
        $task = $this->createTask(['due_date' => '2026-12-05']);
        $url = '/board/api/tasks/'.$task['id'];
        $old = '2026-12-05';
        foreach (['2026-12-07', null, '2026-12-09'] as $due) {
            $before = $this->history($task['id']);
            foreach ([null, '', '   '] as $reason) {
                $this->patchJson($url, array_replace($this->payload, [
                    'due_date' => $due, 'deadline_change_reason' => $reason,
                ]))->assertUnprocessable()->assertJsonValidationErrors('deadline_change_reason');
                $this->assertSame($before, $this->history($task['id']));
                $this->assertSame($old, Task::findOrFail($task['id'])->due_date?->toDateString());
            }
            $this->patchJson($url, array_replace($this->payload, [
                'due_date' => $due, 'deadline_change_reason' => '  Customer approved  ',
            ]))->assertOk()->assertJsonPath('due_date', $due)->assertJsonPath('original_due_date', '2026-12-05');
            $row = DB::table('task_histories')->where('task_id', $task['id'])
                ->where('changed_field', 'due_date')->orderByDesc('id')->first();
            $this->assertSame($old === null ? null : $old.' 00:00:00', $row->old_value);
            $this->assertSame($due === null ? null : $due.' 00:00:00', $row->new_value);
            $this->assertSame('Customer approved', $row->reason);
            $old = $due;
        }
    }

    public function test_unchanged_or_omitted_deadline_needs_no_reason_and_adds_no_history(): void
    {
        foreach ([null, '2026-12-05'] as $due) {
            $task = $this->createTask(['due_date' => $due]);
            $before = $this->history($task['id']);
            foreach ([[], ['due_date' => $due], ['due_date' => $due, 'deadline_change_reason' => 'Not a change']] as $values) {
                $this->patchJson('/board/api/tasks/'.$task['id'], array_replace($this->payload, $values))
                    ->assertOk()->assertJsonPath('due_date', $due);
                $this->assertSame($before, $this->history($task['id']));
            }
        }
    }

    public function test_first_deadline_on_previously_undated_task_becomes_original(): void
    {
        $task = $this->createTask();
        $this->patchJson('/board/api/tasks/'.$task['id'], array_replace($this->payload, [
            'due_date' => '2026-12-05', 'deadline_change_reason' => 'First commitment',
        ]))->assertOk()->assertJsonPath('original_due_date', '2026-12-05');
        $this->assertDatabaseHas('task_histories', ['task_id' => $task['id'], 'changed_field' => 'original_due_date',
            'old_value' => null, 'new_value' => '2026-12-05 00:00:00', 'reason' => 'First commitment']);
    }

    public function test_create_and_edit_reject_client_supplied_system_timestamps(): void
    {
        $task = $this->createTask();
        $before = $this->history($task['id']);
        foreach (['started_at', 'completed_at', 'original_due_date'] as $field) {
            $value = $field === 'original_due_date' ? '2020-01-01' : '2020-01-01T00:00:00Z';
            $this->postJson('/board/api/tasks', $this->payload + [$field => $value])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson('/board/api/tasks/'.$task['id'], $this->payload + [$field => $value])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('tasks', 1);
        $this->assertSame($before, $this->history($task['id']));
    }

    public function test_status_endpoint_rejects_client_supplied_system_timestamps(): void
    {
        $task = $this->createTask();
        foreach (['started_at', 'completed_at', 'original_due_date'] as $field) {
            $this->patchJson('/board/api/tasks/'.$task['id'].'/status', [
                'status' => 'todo', $field => '2020-01-01',
            ])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_legacy_done_stays_unknown_and_unrelated_edits_do_not_invent_timestamps_or_original(): void
    {
        $task = $this->createTask();
        DB::table('task_histories')->where('task_id', $task['id'])->delete();
        DB::table('tasks')->where('id', $task['id'])->update([
            'status' => 'done', 'due_date' => '2026-11-30', 'original_due_date' => null,
            'started_at' => null, 'completed_at' => null,
        ]);
        $url = '/board/api/tasks/'.$task['id'];
        $this->getJson($url)->assertOk()->assertJsonPath('delivery_status', 'unknown');
        $this->patchJson($url, array_replace($this->payload, ['status' => 'done', 'title' => 'Legacy rename']))
            ->assertOk()->assertJsonPath('delivery_status', 'unknown')->assertJsonPath('completed_at', null)
            ->assertJsonPath('started_at', null)->assertJsonPath('original_due_date', null);
        $this->patchJson($url.'/status', ['status' => 'done'])->assertOk()->assertJsonPath('completed_at', null);
        $this->assertSame([], $this->history($task['id']));
        $this->patchJson($url, array_replace($this->payload, [
            'status' => 'done', 'due_date' => '2026-12-05', 'deadline_change_reason' => 'Legacy extension',
        ]))->assertOk()->assertJsonPath('original_due_date', null)->assertJsonPath('started_at', null)
            ->assertJsonPath('completed_at', null)->assertJsonPath('delivery_status', 'unknown');
    }

    public function test_clearing_then_resetting_known_legacy_deadline_does_not_fabricate_original(): void
    {
        $task = $this->createTask();
        DB::table('tasks')->where('id', $task['id'])->update(['due_date' => '2026-11-30']);
        foreach ([null, '2026-12-05'] as $due) {
            $this->patchJson('/board/api/tasks/'.$task['id'], array_replace($this->payload, [
                'due_date' => $due, 'deadline_change_reason' => 'Replan legacy deadline',
            ]))->assertOk()->assertJsonPath('original_due_date', null);
        }
    }

    public function test_utc_deadline_is_inclusive_through_end_of_day_for_done_and_open_tasks(): void
    {
        $open = $this->createTask(['due_date' => '2026-12-01']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:59:59', 'UTC'));
        $this->getJson('/board/api/tasks/'.$open['id'])->assertOk()->assertJsonPath('delivery_status', 'open');
        $onTime = $this->createTask(['status' => 'done', 'due_date' => '2026-12-01']);
        $this->assertSame('done_on_time', $onTime['delivery_status']);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->getJson('/board/api/tasks/'.$open['id'])->assertOk()->assertJsonPath('delivery_status', 'overdue');
        $this->getJson('/board/api/tasks/'.$onTime['id'])->assertOk()->assertJsonPath('delivery_status', 'done_on_time');
        $this->patchJson('/board/api/tasks/'.$open['id'].'/status', ['status' => 'done'])->assertOk()
            ->assertJsonPath('delivery_status', 'done_late')->assertJsonPath('completed_at', '2026-12-02T00:00:00+00:00');
        $this->createTask(['status' => 'done']);
        $undated = Task::query()->latest('id')->firstOrFail();
        $this->assertSame('unknown', $undated->deliveryStatus());
    }

    public function test_application_timezone_controls_deadline_boundary_but_completion_is_utc(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 16:59:59', 'UTC'));
        $open = $this->createTask(['due_date' => '2026-12-01']);
        $this->assertSame('open', $open['delivery_status']);
        $done = $this->createTask(['status' => 'done', 'due_date' => '2026-12-01']);
        $this->assertSame('done_on_time', $done['delivery_status']);
        $this->assertSame('2026-12-01T16:59:59+00:00', $done['completed_at']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 17:00:00', 'UTC'));
        $this->getJson('/board/api/tasks/'.$open['id'])->assertOk()->assertJsonPath('delivery_status', 'overdue');
        $this->patchJson('/board/api/tasks/'.$open['id'].'/status', ['status' => 'done'])->assertOk()
            ->assertJsonPath('delivery_status', 'done_late')->assertJsonPath('completed_at', '2026-12-01T17:00:00+00:00');
        $this->assertDatabaseHas('tasks', ['id' => $open['id'], 'completed_at' => '2026-12-01 17:00:00']);
    }

    public function test_history_audits_pic_project_subproject_and_notes_and_is_not_visible_to_unrelated_users(): void
    {
        $first = $this->user('it_staff', '0000000302');
        $second = $this->user('it_staff', '0000000303');
        $outsider = $this->user('it_staff', '0000000304');
        $tl = $this->user('tl', '0000000305');
        DB::table('tl_staff')->insert(['tl_id' => $tl->id, 'staff_id' => $second->id]);
        $initialSub = DB::table('sub_projects')->where('project_id', $this->payload['project_id'])->value('id');
        $task = $this->createTask(['assignee_id' => $first->id, 'sub_project_id' => $initialSub]);
        $project = $this->postJson('/board/api/projects', ['name' => 'Moved', 'prefix' => 'MOV',
            'sub_projects' => ['Destination']])->assertCreated()->json();
        $sub = DB::table('sub_projects')->where('project_id', $project['id'])->value('id');
        $this->travel(1)->hours();
        $response = $this->patchJson('/board/api/tasks/'.$task['id'], array_replace($this->payload, [
            'project_id' => $project['id'], 'sub_project_id' => $sub, 'assignee_id' => $second->id,
            'completion_notes' => 'Verified deployment', 'blocked_reason' => 'Awaiting approval',
        ]))->assertOk();
        foreach (['assignee_id' => [$first->id, $second->id], 'project_id' => [$this->payload['project_id'], $project['id']],
            'sub_project_id' => [$initialSub, $sub], 'completion_notes' => [null, 'Verified deployment'],
            'blocked_reason' => [null, 'Awaiting approval']] as $field => [$old, $new]) {
            $response->assertJsonFragment(['changed_field' => $field, 'old_value' => $old === null ? null : (string) $old,
                'new_value' => (string) $new, 'changed_by' => $this->actor->id, 'actor_name' => $this->actor->name,
                'changed_at' => now('UTC')->toDateTimeString(), 'reason' => null]);
        }
        $history = $response->json('history');
        $ids = array_column($history, 'id');
        $sorted = $ids;
        rsort($sorted);
        $this->assertSame($sorted, $ids);
        foreach ([$second, $tl] as $allowed) {
            $this->actingAs($allowed)->getJson('/board/api/tasks/'.$task['id'])->assertOk()
                ->assertJsonPath('history', $history);
        }
        foreach ([$first, $outsider] as $denied) {
            $this->actingAs($denied)->getJson('/board/api/tasks/'.$task['id'])->assertNotFound()
                ->assertJsonMissing(['changed_field' => 'assignee_id']);
        }
        $this->getJson('/board/api/tasks/999999')->assertNotFound();
    }

    public function test_hard_deletion_preserves_history_and_history_only_actor_cannot_be_deleted(): void
    {
        $staff = $this->user('it_staff', '0000000302');
        $task = $this->createTask(['assignee_id' => $staff->id]);
        $this->actingAs($staff)->patchJson('/board/api/tasks/'.$task['id'].'/status', ['status' => 'in_progress'])->assertOk();
        $history = $this->history($task['id']);
        $this->actingAs($this->actor)->deleteJson('/board/api/tasks/'.$task['id'])->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('tasks', ['id' => $task['id']]);
        $this->assertSame($history, $this->history($task['id']));
        $this->getJson('/board/api/tasks/'.$task['id'])->assertNotFound();
        $this->deleteJson('/board/api/users/'.$staff->id)->assertOk()->assertJsonPath('deactivated', true);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'is_active' => false]);
        $this->assertSame($history, $this->history($task['id']));
    }

    public function test_invalid_checklist_rolls_back_task_timestamps_deadline_history_and_checklist_changes(): void
    {
        $task = $this->createTask(['due_date' => '2026-12-05', 'subtasks' => ['Keep this']]);
        $other = $this->createTask(['subtasks' => ['Other task checklist']]);
        $beforeTask = (array) DB::table('tasks')->find($task['id']);
        $history = $this->history($task['id']);
        $subtasks = DB::table('subtasks')->orderBy('id')->get()->toJson();
        $this->travel(1)->hours();
        $this->patchJson('/board/api/tasks/'.$task['id'], array_replace($this->payload, [
            'title' => 'Must roll back', 'status' => 'done', 'due_date' => '2026-12-09',
            'deadline_change_reason' => 'Must roll back too', 'completion_notes' => 'Not committed',
            'comment' => 'Not committed', 'subtasks' => [
                ['id' => $task['subtasks'][0]['id'], 'title' => 'Changed first', 'done' => true],
                ['title' => 'Inserted before failure', 'done' => false],
                ['id' => $other['subtasks'][0]['id'], 'title' => 'Wrong owner', 'done' => true],
            ],
        ]))->assertUnprocessable();
        $this->assertSame($beforeTask, (array) DB::table('tasks')->find($task['id']));
        $this->assertSame($history, $this->history($task['id']));
        $this->assertSame($subtasks, DB::table('subtasks')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_planned_start_after_deadline_is_rejected_without_partial_writes(): void
    {
        $count = DB::table('projects')->where('id', $this->payload['project_id'])->value('next_task_number');
        $this->postJson('/board/api/tasks', $this->payload + ['start_date' => '2026-12-06', 'due_date' => '2026-12-05'])
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('task_histories', 0);
        $this->assertSame($count, DB::table('projects')->where('id', $this->payload['project_id'])->value('next_task_number'));
        $task = $this->createTask(['start_date' => '2026-12-03', 'due_date' => '2026-12-05']);
        $history = $this->history($task['id']);
        $this->patchJson('/board/api/tasks/'.$task['id'], array_replace($this->payload, [
            'status' => 'in_progress', 'due_date' => '2026-12-02', 'deadline_change_reason' => 'Invalid schedule',
        ]))->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->assertDatabaseHas('tasks', ['id' => $task['id'], 'status' => 'todo', 'started_at' => null, 'due_date' => '2026-12-05 00:00:00']);
        $this->assertSame($history, $this->history($task['id']));
    }
}
