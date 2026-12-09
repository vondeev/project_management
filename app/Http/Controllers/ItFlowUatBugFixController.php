<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\TaskLifecycleService;
use App\Services\UatService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ItFlowUatBugFixController extends Controller
{
    public function store(Request $request, int $uat, int $case, UatService $uatService, TaskLifecycleService $lifecycle): JsonResponse
    {
        $actor = $request->user();
        $workspace = $request->attributes->get('itflow_workspace');
        abort_unless(in_array($workspace, ['it', 'finance'], true) && $actor?->belongsToWorkspace($workspace), 403);
        $data = $request->validate([
            'assignee_id' => ['required', 'integer'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        [$taskId, $created] = DB::transaction(function () use ($uat, $case, $actor, $data, $uatService, $lifecycle, $workspace): array {
            $session = $uatService->visibleQuery($actor, true)->where('uat_sessions.id', $uat)->lockForUpdate()->first();
            abort_unless($session, 404);
            $item = DB::table('uat_cases')->where('uat_id', $uat)->where('id', $case)->lockForUpdate()->first();
            abort_unless($item, 404);
            $uatService->assertExecutableCase($uat, $case, $actor);
            abort_if($session->archived_at || $item->archived_at || in_array($session->status, ['approved', 'cancelled'], true), 409, 'Reopen the session before creating a fix.');
            abort_unless($item->status === 'failed', 422, 'Only failed test cases can create a Bug Fix task.');
            if ($item->linked_task_id !== null) {
                abort_unless(Task::query()->visibleTo($actor)->whereKey($item->linked_task_id)
                    ->where('project_id', $session->project_id)
                    ->whereIn('tasks.project_id', DB::table('projects')->where('workspace', $workspace)->select('id'))
                    ->when($session->sub_project_id !== null, fn ($query) => $query->where('sub_project_id', $session->sub_project_id))->exists(), 404);

                return [$item->linked_task_id, false];
            }
            if (! $actor->canManageItflow() && $actor->role === 'it_staff') {
                abort_unless((int) $data['assignee_id'] === (int) $actor->id, 403);
            }
            abort_unless(Task::allowedAssignees($actor)->whereKey($data['assignee_id'])->whereIn('users.id', DB::table('workspace_memberships')
                ->where('workspace', $workspace)->select('user_id'))->exists(), 403);
            $project = DB::table('projects')->where('id', $session->project_id)->where('workspace', $workspace)->lockForUpdate()->first();
            abort_unless($project, 404);
            $number = $project->next_task_number;
            DB::table('projects')->where('id', $project->id)->update(['next_task_number' => $number + 1, 'updated_at' => CarbonImmutable::now('UTC')]);
            $task = new Task(['reporter_id' => $actor->id, 'code' => $project->prefix.'-'.$number]);
            $task = $lifecycle->save($task, [
                'project_id' => $session->project_id, 'sub_project_id' => $session->sub_project_id,
                'assignee_id' => $data['assignee_id'], 'title' => mb_substr('Bug Fix: '.$item->scenario, 0, 255),
                'description' => "UAT / Trial #{$uat}, case #{$case}\nExpected: {$item->expected_result}\nActual: {$item->actual_result}",
                'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'due_date' => $data['due_date'] ?? null,
            ], $actor);
            DB::table('uat_cases')->where('id', $case)->update(['linked_task_id' => $task->id, 'updated_at' => CarbonImmutable::now('UTC')]);
            DB::table('uat_histories')->insert([
                'uat_id' => $uat, 'case_id' => $case, 'actor_id' => $actor->id,
                'changed_field' => 'linked_task_id', 'old_value' => null, 'new_value' => (string) $task->id,
                'reason' => 'Bug Fix created from failed test case', 'changed_at' => CarbonImmutable::now('UTC'),
            ]);

            return [$task->id, true];
        }, 3);

        return response()->json(['task_id' => $taskId, 'created' => $created, 'session' => $uatService->detail($uat, $actor)], $created ? 201 : 200);
    }
}
