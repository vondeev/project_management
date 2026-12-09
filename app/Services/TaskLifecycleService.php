<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskLifecycleService
{
    public function save(Task $task, array $values, User $actor, ?string $reason = null): Task
    {
        return DB::transaction(function () use ($task, $values, $actor, $reason): Task {
            $creating = ! $task->exists;
            if (! $creating) {
                $task = Task::query()->manageableBy($actor)->lockForUpdate()->findOrFail($task->id);
            }
            $before = $creating ? [] : $task->getRawOriginal();
            $reason = trim((string) $reason);
            $task->fill(collect($values)->only([
                'title', 'description', 'status', 'project_id', 'sub_project_id',
                'category', 'priority', 'assignee_id', 'due_date', 'start_date',
                'completion_notes', 'blocked_reason',
            ])->all());
            abort_unless(DB::table('projects')->where('id', $task->project_id)
                ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->exists(), 404);
            if ($task->sub_project_id !== null && ! DB::table('sub_projects')
                ->where('id', $task->sub_project_id)->where('project_id', $task->project_id)->exists()) {
                throw ValidationException::withMessages(['sub_project_id' => 'Sub-project tidak sesuai project.']);
            }
            if (! $creating && ($task->isDirty('project_id') || $task->isDirty('sub_project_id'))) {
                $invalidMilestone = DB::table('milestone_task')->join('milestones', 'milestones.id', '=', 'milestone_task.milestone_id')
                    ->where('milestone_task.task_id', $task->id)
                    ->where(function ($query) use ($task): void {
                        $query->where('milestones.project_id', '!=', $task->project_id)
                            ->orWhere(function ($query) use ($task): void {
                                $query->whereNotNull('milestones.sub_project_id');
                                if ($task->sub_project_id !== null) {
                                    $query->where('milestones.sub_project_id', '!=', $task->sub_project_id);
                                }
                            });
                    })->exists();
                if ($invalidMilestone) {
                    throw ValidationException::withMessages(['project_id' => 'Task masih terhubung ke milestone pada lingkup sebelumnya.']);
                }
                $invalidUat = DB::table('uat_cases')->join('uat_sessions', 'uat_sessions.id', '=', 'uat_cases.uat_id')
                    ->where('uat_cases.linked_task_id', $task->id)->where(function ($query) use ($task): void {
                        $query->where('uat_sessions.project_id', '!=', $task->project_id)
                            ->orWhere(function ($query) use ($task): void {
                                $query->whereNotNull('uat_sessions.sub_project_id');
                                if ($task->sub_project_id !== null) {
                                    $query->where('uat_sessions.sub_project_id', '!=', $task->sub_project_id);
                                }
                            });
                    })->exists();
                if ($invalidUat) {
                    throw ValidationException::withMessages(['project_id' => 'Task masih terhubung ke sesi UAT / Trial pada lingkup sebelumnya.']);
                }
            }
            $dueChanged = $creating || $task->isDirty('due_date');
            if (! $creating && $dueChanged && $reason === '') {
                throw ValidationException::withMessages(['deadline_change_reason' => 'Alasan perubahan deadline wajib diisi.']);
            }
            if ($task->start_date && $task->due_date && $task->start_date->gt($task->due_date)) {
                throw ValidationException::withMessages(['start_date' => 'Tanggal mulai tidak boleh melewati deadline.']);
            }
            $now = CarbonImmutable::now('UTC');
            if ($creating || $task->isDirty('status')) {
                if ($task->status === 'in_progress' && $task->started_at === null) {
                    $task->started_at = $now;
                }
                $task->completed_at = $task->status === 'done' ? $now : null;
            }
            // Existing deadlines may already have been revised before auditing began.
            if (($creating || ! ($before['due_date'] ?? null)) && $task->original_due_date === null && $task->due_date) {
                $previousDeadline = $creating ? false : DB::table('task_histories')->where('task_id', $task->id)
                    ->where('changed_field', 'due_date')
                    ->where(fn ($query) => $query->whereNotNull('old_value')->orWhereNotNull('new_value'))->exists();
                if (! $previousDeadline) {
                    $task->original_due_date = $task->due_date;
                }
            }
            if ($creating) {
                $task->created_at = $now;
            }
            $task->updated_at = $now;
            $task->save();
            foreach (['status', 'start_date', 'started_at', 'due_date', 'original_due_date', 'completed_at',
                'assignee_id', 'project_id', 'sub_project_id', 'completion_notes', 'blocked_reason'] as $field) {
                $old = isset($before[$field]) ? (string) $before[$field] : null;
                $new = $task->getRawOriginal($field);
                $new = $new === null ? null : (string) $new;
                if ($old !== $new) {
                    DB::table('task_histories')->insert([
                        'task_id' => $task->id, 'changed_by' => $actor->id, 'changed_field' => $field,
                        'old_value' => $old, 'new_value' => $new,
                        'reason' => $dueChanged && $reason !== '' ? $reason : null,
                        'changed_at' => $now,
                    ]);
                }
            }

            if (! $creating) {
                app(MilestoneService::class)->syncForTask($task->id, $actor);
            }

            return $task;
        }, 3);
    }
}
