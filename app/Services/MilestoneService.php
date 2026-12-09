<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MilestoneService
{
    public function visibleQuery(User $actor, bool $includeArchived = false): Builder
    {
        $workspace = $this->workspace($actor);
        $query = DB::table('milestones')->whereIn('milestones.project_id', DB::table('projects')
            ->where('workspace', $workspace)->select('id'));
        if (! $includeArchived) {
            $query->whereNull('milestones.archived_at');
        }
        if ($actor->canManageItflow()) {
            return $query;
        }

        return $query->whereIn('milestones.owner_id', $this->ownerIds($actor))
            ->whereNotExists(function (Builder $links) use ($actor): void {
                $links->selectRaw('1')->from('milestone_task')
                    ->whereColumn('milestone_task.milestone_id', 'milestones.id')
                    ->whereNotIn('milestone_task.task_id', Task::query()->visibleTo($actor)
                        ->whereIn('tasks.project_id', DB::table('projects')->where('workspace', $this->workspace($actor))->select('id'))->select('tasks.id'));
            });
    }

    private function ownerIds(User $actor): \Illuminate\Database\Eloquent\Builder
    {
        $query = User::query()->select('users.id')->whereIn('users.id', DB::table('workspace_memberships')
            ->where('workspace', $this->workspace($actor))->select('user_id'));
        if ($actor->canManageItflow()) {
            return $query;
        }
        if ($actor->role === 'tl') {
            return $query->where(fn ($users) => $users->where('users.id', $actor->id)
                ->orWhereIn('users.id', DB::table('tl_staff')->where('tl_id', $actor->id)->select('staff_id')));
        }

        return $actor->role === 'it_staff' ? $query->whereKey($actor->id) : $query->whereRaw('1 = 0');
    }

    public function listing(array $filters, User $actor): array
    {
        $filters = Validator::make($filters, [
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where('workspace', $this->workspace($actor))],
            'sub_project_id' => ['nullable', 'integer', 'exists:sub_projects,id'],
            'include_archived' => ['sometimes', 'boolean'],
        ])->validate();
        if (! empty($filters['project_id']) && ! empty($filters['sub_project_id']) && ! DB::table('sub_projects')
            ->where('id', $filters['sub_project_id'])->where('project_id', $filters['project_id'])->exists()) {
            $this->invalid('sub_project_id', 'Sub-project does not belong to project.');
        }
        $query = $this->visibleQuery($actor, (bool) ($filters['include_archived'] ?? false));
        foreach (['project_id', 'sub_project_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('milestones.'.$field, $filters[$field]);
            }
        }

        return ['milestones' => $query->orderBy('milestones.id')->pluck('milestones.id')
            ->map(fn ($id) => $this->detail((int) $id, $actor))->all(), 'scope' => $this->scope($actor)];
    }

    public function detail(int $id, User $actor): array
    {
        $row = $this->visibleQuery($actor, true)->where('milestones.id', $id)->first();
        abort_unless($row, 404);
        $tasks = $this->tasks($id);
        $required = $tasks->where('required', true);
        $canManage = $row->archived_at === null && ($actor->canManageItflow() || ($actor->role === 'tl'
            && $tasks->every(fn ($task) => Task::allowedAssignees($actor)->whereKey($task->assignee_id)->exists())));
        $result = (array) $row;
        foreach (['completed_at', 'approved_at', 'archived_at', 'created_at', 'updated_at'] as $field) {
            $result[$field] = $this->iso($row->$field);
        }
        $result['weight'] = (float) $row->weight;
        $result['owner'] = $this->person($row->owner_id, $actor);
        $result['approver'] = $this->person($row->approved_by, $actor);
        $result['supporting_tasks'] = $tasks->map(function ($task): array {
            return ['id' => $task->id, 'code' => $task->code, 'title' => $task->title, 'status' => $task->status,
                'assignee_id' => $task->assignee_id, 'project_id' => $task->project_id,
                'sub_project_id' => $task->sub_project_id, 'completed_at' => $this->iso($task->completed_at),
                'required' => (bool) $task->required];
        })->all();
        $percent = $required->isNotEmpty() ? $required->where('status', 'done')->count() / $required->count() * 100
            : ($row->completed_at ? 100 : null);
        $result['progress'] = ['percent' => $percent, 'unknown' => $percent === null || ($required->isNotEmpty()
            && $required->every(fn ($task) => $task->status === 'done') && $row->completed_at === null)];
        $result['delivery_status'] = $this->delivery($row, $row->due_date);
        $result['baseline_delivery_status'] = $this->delivery($row, $row->original_due_date);
        $result['can_manage'] = $canManage;
        $result['can_archive'] = $row->archived_at === null && $actor->canManageItflow();
        $result['can_approve'] = $canManage && $row->status === 'ready_for_review' && $row->completed_at !== null
            && ($required->isEmpty() || $required->every(fn ($task) => $task->status === 'done'));
        $result['history'] = ($actor->canManageItflow() || $actor->role === 'tl') ? DB::table('milestone_histories')->leftJoin('users', function ($join) use ($actor): void {
            $join->on('users.id', '=', 'milestone_histories.changed_by')->whereIn('users.id', DB::table('workspace_memberships')
                ->where('workspace', $this->workspace($actor))->select('user_id'));
        })
            ->where('milestone_id', $id)->orderBy('milestone_histories.id')
            ->get(['milestone_histories.*', 'users.name as changed_by_name'])->map(function ($history): array {
                $history->changed_at = $this->iso($history->changed_at);

                return (array) $history;
            })->all() : [];
        $result['scope'] = $this->scope($actor);
        $result['uat_sessions'] = app(UatService::class)->visibleQuery($actor)
            ->where('uat_sessions.milestone_id', $id)->get(['uat_sessions.id', 'uat_sessions.name', 'uat_sessions.type', 'uat_sessions.status'])->all();

        return $result;
    }

    public function save(?int $id, array $data, User $actor): array
    {
        abort_unless($actor->canManageItflow() || $actor->role === 'tl', 403);
        $creating = $id === null;
        $rules = [
            'project_id' => [$creating ? 'required' : 'sometimes', 'integer', Rule::exists('projects', 'id')->where('workspace', $this->workspace($actor))],
            'sub_project_id' => ['nullable', 'integer', 'exists:sub_projects,id'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'], 'owner_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:users,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'], 'due_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['pending', 'in_progress', 'ready_for_review', 'cancelled'])],
            'weight' => ['sometimes', 'numeric', 'gt:0', 'max:99999999.9999', 'decimal:0,4'],
            'notes' => ['nullable', 'string'], 'evidence' => ['nullable', 'string'],
            'completed_at' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', 'before_or_equal:now'],
            'tasks' => ['sometimes', 'array'], 'tasks.*.id' => ['required', 'integer', 'distinct'],
            'tasks.*.required' => ['required', 'boolean'],
            'change_reason' => ['nullable', 'string'], 'deadline_change_reason' => ['nullable', 'string'],
        ];
        foreach (['original_start_date', 'original_due_date', 'approved_by', 'approved_at', 'archived_at', 'created_at', 'updated_at'] as $field) {
            $rules[$field] = ['prohibited'];
        }
        $data = Validator::make($data, $rules)->validate();
        $id = DB::transaction(function () use ($id, $data, $actor, $creating): int {
            $before = $creating ? [] : (array) $this->locked($id, $actor);
            if (! $creating) {
                $this->assertManager((object) $before, $actor);
            }
            $now = $this->now();
            $values = array_replace([
                'sub_project_id' => null, 'description' => null, 'start_date' => null, 'due_date' => null,
                'original_start_date' => null, 'original_due_date' => null, 'completed_at' => null,
                'status' => 'pending', 'weight' => 1, 'approved_by' => null, 'approved_at' => null,
                'notes' => null, 'evidence' => null, 'archived_at' => null, 'created_at' => $now,
            ], $before, collect($data)->only(['project_id', 'sub_project_id', 'name', 'description', 'owner_id',
                'start_date', 'due_date', 'status', 'weight', 'notes', 'evidence'])->all());
            unset($values['id']);
            $reopen = ($before['status'] ?? null) === 'completed';
            if ($reopen) {
                if (! in_array($data['status'] ?? null, ['pending', 'in_progress'], true) || trim($data['change_reason'] ?? '') === '') {
                    $this->invalid('change_reason', 'Approved milestones must be explicitly reopened with a reason before editing.');
                }
                if (array_diff(array_keys($data), ['status', 'change_reason']) !== []) {
                    $this->invalid('status', 'Reopen the approved milestone before changing other fields.');
                }
            }
            if (! User::query()->whereKey($values['owner_id'])->where('is_active', true)
                ->whereIn('users.id', DB::table('workspace_memberships')->where('workspace', $this->workspace($actor))->select('user_id'))->lockForUpdate()->exists()) {
                $this->invalid('owner_id', 'Owner must be active.');
            }
            if (! $actor->canManageItflow() && ! $this->ownerIds($actor)->whereKey($values['owner_id'])->exists()) {
                abort(403);
            }
            if ($values['sub_project_id'] !== null && ! DB::table('sub_projects')->where('id', $values['sub_project_id'])
                ->where('project_id', $values['project_id'])->lockForUpdate()->exists()) {
                $this->invalid('sub_project_id', 'Sub-project does not belong to project.');
            }
            if (! $creating && DB::table('uat_sessions')->where('milestone_id', $id)
                ->where(function ($query) use ($values): void {
                    $query->where('project_id', '!=', $values['project_id']);
                    if ($values['sub_project_id'] !== null) {
                        $query->orWhereNull('sub_project_id')->orWhere('sub_project_id', '!=', $values['sub_project_id']);
                    } else {
                        $query->orWhereNotNull('sub_project_id');
                    }
                })->exists()) {
                $this->invalid('project_id', 'Milestone is referenced by a UAT / Trial session in its existing scope.');
            }
            if ($values['start_date'] && $values['due_date'] && $values['start_date'] > $values['due_date']) {
                $this->invalid('start_date', 'Start date cannot be after due date.');
            }
            if (! $creating && ($before['due_date'] ?? null) !== $values['due_date'] && trim($data['deadline_change_reason'] ?? '') === '') {
                $this->invalid('deadline_change_reason', 'A deadline change reason is required.');
            }
            foreach (['start_date' => 'original_start_date', 'due_date' => 'original_due_date'] as $current => $original) {
                if ($values[$original] === null && ! empty($data[$current])) {
                    $values[$original] = $data[$current];
                }
            }
            $oldLinks = $creating ? [] : $this->links($id);
            $links = array_key_exists('tasks', $data) ? collect($data['tasks'])->map(fn ($link) => ['id' => (int) $link['id'], 'required' => (bool) $link['required']])->sortBy('id')->values()->all() : $oldLinks;
            $tasks = Task::query()->whereIn('project_id', DB::table('projects')->where('workspace', $this->workspace($actor))->select('id'))
                ->whereIn('id', array_column($links, 'id'))->orderBy('id')->lockForUpdate()->get();
            $visibleIds = Task::query()->visibleTo($actor)->whereIn('project_id', DB::table('projects')->where('workspace', $this->workspace($actor))->select('id'))
                ->whereIn('id', array_column($links, 'id'))->pluck('id')->all();
            if ($tasks->count() !== count($links) || count($visibleIds) !== count($links)) {
                $this->invalid('tasks', 'All selected tasks must exist and be visible.');
            }
            foreach ($tasks as $task) {
                if ((int) $task->project_id !== (int) $values['project_id'] || ($values['sub_project_id'] !== null && (int) $task->sub_project_id !== (int) $values['sub_project_id'])) {
                    $this->invalid('tasks', 'Supporting tasks must match the milestone project and selected sub-project.');
                }
                if (! $actor->canManageItflow() && ! Task::allowedAssignees($actor)->whereKey($task->assignee_id)->exists()) {
                    $this->invalid('tasks', 'Supporting task PIC is not permitted.');
                }
            }
            $requiredIds = collect($links)->where('required', true)->pluck('id');
            $required = $tasks->whereIn('id', $requiredIds);
            $explicit = array_key_exists('completed_at', $data) && $data['completed_at'] !== null
                ? CarbonImmutable::parse($data['completed_at'], config('app.timezone'))->utc()->format('Y-m-d H:i:s') : null;
            if ($reopen || in_array($values['status'], ['pending', 'in_progress', 'cancelled'], true)) {
                $values['completed_at'] = null;
                $values['approved_at'] = null;
                $values['approved_by'] = null;
            }
            if (! $reopen && $values['status'] !== 'cancelled') {
                $achievement = $this->achievement($required, $explicit ?? ($links === $oldLinks ? $values['completed_at'] : null), $values['evidence']);
                if (($data['status'] ?? null) === 'ready_for_review' && $achievement === null) {
                    $this->invalid('completed_at', 'All required tasks must be done; unknown or manual achievement requires evidence and an explicit actual datetime.');
                }
                if ($achievement !== null && ($required->isNotEmpty() || ($data['status'] ?? null) === 'ready_for_review')) {
                    $values['completed_at'] = $achievement;
                    $values['status'] = 'ready_for_review';
                } elseif ($values['status'] === 'ready_for_review') {
                    $values['status'] = 'in_progress';
                    $values['completed_at'] = null;
                }
            }
            $values['updated_at'] = $now;
            if ($creating) {
                $id = DB::table('milestones')->insertGetId($values);
            } else {
                DB::table('milestones')->where('id', $id)->update($values);
            }
            if ($links !== $oldLinks) {
                DB::table('milestone_task')->where('milestone_id', $id)->delete();
                foreach ($links as $link) {
                    DB::table('milestone_task')->insert(['milestone_id' => $id, 'task_id' => $link['id'], 'required' => $link['required']]);
                }
                $this->audit($id, 'tasks', json_encode($oldLinks), json_encode($links), $actor, $data['change_reason'] ?? null);
            }
            $this->auditValues($id, $before, $values, $actor, $data['change_reason'] ?? ($creating ? 'Initial milestone plan' : null), $data['deadline_change_reason'] ?? null);

            return $id;
        }, 3);

        return $this->detail($id, $actor);
    }

    public function approve(int $id, User $actor): array
    {
        DB::transaction(function () use ($id, $actor): void {
            $row = $this->locked($id, $actor);
            $this->assertManager($row, $actor);
            $required = $this->tasks($id, true)->where('required', true);
            $achievement = $this->achievement($required, $row->completed_at, $row->evidence);
            if ($row->status !== 'ready_for_review' || $achievement === null || $row->completed_at === null) {
                $this->invalid('status', 'Only a ready milestone with verified achievement can be approved.');
            }
            $values = ['status' => 'completed', 'completed_at' => $achievement, 'approved_by' => $actor->id, 'approved_at' => $this->now(), 'updated_at' => $this->now()];
            DB::table('milestones')->where('id', $id)->update($values);
            $this->auditValues($id, (array) $row, $values, $actor, 'Milestone approved');
        }, 3);

        return $this->detail($id, $actor);
    }

    public function archive(int $id, User $actor, string $reason): void
    {
        if (trim($reason) === '') {
            $this->invalid('change_reason', 'An archive reason is required.');
        }
        DB::transaction(function () use ($id, $actor, $reason): void {
            $row = $this->locked($id, $actor);
            $this->assertManager($row, $actor);
            abort_unless($actor->canManageItflow(), 403);
            $this->tasks($id, true);
            $now = $this->now();
            DB::table('milestones')->where('id', $id)->update(['archived_at' => $now, 'updated_at' => $now]);
            $this->audit($id, 'archived_at', null, $now, $actor, trim($reason));
        }, 3);
    }

    public function syncForTask(int $taskId, User $actor): void
    {
        $workspace = $this->workspace($actor);
        DB::transaction(function () use ($taskId, $actor, $workspace): void {
            $ids = DB::table('milestone_task')->join('milestones', 'milestones.id', '=', 'milestone_task.milestone_id')
                ->where('milestone_task.task_id', $taskId)->whereIn('milestones.project_id', DB::table('projects')->where('workspace', $workspace)->select('id'))
                ->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('tasks')
                    ->join('projects', 'projects.id', '=', 'tasks.project_id')->where('projects.workspace', $workspace)
                    ->where('tasks.id', $taskId)->whereColumn('tasks.project_id', 'milestones.project_id'))
                ->orderBy('milestone_task.milestone_id')->pluck('milestone_task.milestone_id');
            foreach ($ids as $id) {
                $row = DB::table('milestones')->where('id', $id)->lockForUpdate()->first();
                if (! $row || $row->status === 'cancelled') {
                    continue;
                }
                $required = $this->tasks($id, true)->where('required', true);
                $achievement = $this->achievement($required, $row->completed_at, $row->evidence);
                $values = [];
                if (($achievement === null || ($row->status === 'completed' && $achievement !== $row->completed_at)) && in_array($row->status, ['completed', 'ready_for_review'], true)) {
                    $values = ['status' => 'in_progress', 'completed_at' => null, 'approved_at' => null, 'approved_by' => null];
                } elseif ($achievement !== null && $required->isNotEmpty() && $row->status !== 'completed') {
                    $values = ['status' => 'ready_for_review', 'completed_at' => $achievement];
                }
                if ($values !== []) {
                    DB::table('milestones')->where('id', $id)->update($values + ['updated_at' => $this->now()]);
                    $this->auditValues($id, (array) $row, $values, $actor, 'Supporting task lifecycle changed');
                }
            }
        }, 3);
    }

    private function achievement(Collection $required, ?string $manual, ?string $evidence): ?string
    {
        if ($required->contains(fn ($task) => $task->status !== 'done')) {
            return null;
        }
        if ($required->isNotEmpty() && $required->every(fn ($task) => $task->completed_at !== null)) {
            $actual = $required->map(fn ($task) => CarbonImmutable::parse($task->completed_at, 'UTC'))->sort()->last();

            return $actual->lte(CarbonImmutable::now('UTC')) ? $actual->format('Y-m-d H:i:s') : null;
        }
        if ($manual !== null && trim((string) $evidence) !== '' && CarbonImmutable::parse($manual, 'UTC')->lte(CarbonImmutable::now('UTC'))) {
            return $manual;
        }

        return null;
    }

    private function locked(int $id, User $actor): object
    {
        $row = $this->visibleQuery($actor)->where('milestones.id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function assertManager(object $row, User $actor): void
    {
        abort_unless($actor->canManageItflow() || $actor->role === 'tl', 403);
        if (! $actor->canManageItflow()) {
            abort_unless($this->ownerIds($actor)->whereKey($row->owner_id)->exists(), 403);
            foreach ($this->tasks($row->id, true) as $task) {
                abort_unless(Task::allowedAssignees($actor)->whereKey($task->assignee_id)->exists(), 403);
            }
        }
    }

    private function links(int $id): array
    {
        return DB::table('milestone_task')->where('milestone_id', $id)->orderBy('task_id')->get()
            ->map(fn ($link) => ['id' => (int) $link->task_id, 'required' => (bool) $link->required])->all();
    }

    private function tasks(int $id, bool $lock = false): Collection
    {
        $query = DB::table('tasks')->join('milestone_task', 'milestone_task.task_id', '=', 'tasks.id')
            ->join('milestones', 'milestones.id', '=', 'milestone_task.milestone_id')
            ->whereColumn('tasks.project_id', 'milestones.project_id')
            ->where('milestone_task.milestone_id', $id)->orderBy('tasks.id')->select('tasks.*', 'milestone_task.required');

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    private function auditValues(int $id, array $before, array $values, User $actor, ?string $reason, ?string $deadlineReason = null): void
    {
        foreach ($values as $field => $value) {
            if (in_array($field, ['created_at', 'updated_at'], true)) {
                continue;
            }
            $old = isset($before[$field]) ? (string) $before[$field] : null;
            $new = $value === null ? null : (string) $value;
            if ($old !== $new) {
                $this->audit($id, $field, $old, $new, $actor, $field === 'due_date' ? ($deadlineReason ?? $reason) : $reason);
            }
        }
    }

    private function audit(int $id, string $field, ?string $old, ?string $new, User $actor, ?string $reason): void
    {
        DB::table('milestone_histories')->insert(['milestone_id' => $id, 'changed_by' => $actor->id,
            'changed_field' => $field, 'old_value' => $old, 'new_value' => $new, 'reason' => $reason, 'changed_at' => $this->now()]);
    }

    private function delivery(object $row, ?string $due): string
    {
        if ($row->status === 'cancelled') {
            return 'cancelled';
        }
        if (in_array($row->status, ['ready_for_review', 'completed'], true)) {
            if (! $row->completed_at || ! $due) {
                return 'unknown';
            }

            return CarbonImmutable::parse($row->completed_at, 'UTC')->lt(CarbonImmutable::parse($due, config('app.timezone'))->addDay()) ? 'done_on_time' : 'done_late';
        }

        return $due && CarbonImmutable::now('UTC')->gte(CarbonImmutable::parse($due, config('app.timezone'))->addDay()) ? 'overdue' : 'open';
    }

    private function person(?int $id, User $actor): ?object
    {
        return $id === null ? null : DB::table('users')->where('id', $id)
            ->whereIn('id', DB::table('workspace_memberships')->where('workspace', $this->workspace($actor))->select('user_id'))
            ->first(['id', 'name', 'nip']);
    }

    private function iso(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601String();
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
    }

    private function scope(User $actor): string
    {
        return $actor->canManageItflow() ? 'all_tasks' : 'visible_tasks';
    }

    private function workspace(User $actor): string
    {
        $workspace = request()->attributes->get('itflow_workspace');
        abort_unless(in_array($workspace, ['it', 'finance'], true) && $actor->belongsToWorkspace($workspace), 403);

        return $workspace;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
