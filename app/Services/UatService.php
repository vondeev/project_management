<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UatService
{
    public function visibleQuery(User $actor, bool $includeArchived = false): Builder
    {
        $workspace = $this->workspace($actor);
        $query = DB::table('uat_sessions')->whereIn('uat_sessions.project_id', DB::table('projects')->where('workspace', $workspace)->select('id'));
        if (! $includeArchived) {
            $query->whereNull('uat_sessions.archived_at');
        }
        if ($actor->canManageItflow()) {
            return $query;
        }

        return $query->whereIn('uat_sessions.tester_id', $this->ownerIds($actor))
            ->whereNotExists(function (Builder $cases) use ($actor): void {
                $cases->selectRaw('1')->from('uat_cases')->whereColumn('uat_cases.uat_id', 'uat_sessions.id')
                    ->where(function (Builder $hidden) use ($actor): void {
                        $hidden->whereNotIn('uat_cases.tester_id', $this->ownerIds($actor))
                            ->orWhere(function (Builder $tasks) use ($actor): void {
                                $tasks->whereNotNull('uat_cases.linked_task_id')->whereNotIn('uat_cases.linked_task_id', Task::query()->visibleTo($actor)
                                    ->whereIn('tasks.project_id', DB::table('projects')->where('workspace', $this->workspace($actor))->select('id'))->select('tasks.id'));
                            });
                    });
            })->where(function (Builder $milestones) use ($actor): void {
                $milestones->whereNull('uat_sessions.milestone_id')->orWhereIn('uat_sessions.milestone_id', app(MilestoneService::class)->visibleQuery($actor, true)->select('milestones.id'));
            });
    }

    private function ownerIds(User $actor): \Illuminate\Database\Eloquent\Builder
    {
        $query = User::query()->select('users.id')->whereIn('users.id', DB::table('workspace_memberships')->where('workspace', $this->workspace($actor))->select('user_id'));
        if ($actor->canManageItflow()) {
            return $query;
        }
        if ($actor->role === 'tl') {
            return $query->where(fn ($users) => $users->whereKey($actor->id)->orWhereIn('users.id', DB::table('tl_staff')->where('tl_id', $actor->id)->select('staff_id')));
        }

        return $actor->role === 'it_staff' ? $query->whereKey($actor->id) : $query->whereRaw('1 = 0');
    }

    public function listing(array $filters, User $actor): array
    {
        $filters = Validator::make($filters, [
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where('workspace', $this->workspace($actor))],
            'sub_project_id' => ['nullable', 'integer', 'exists:sub_projects,id'],
            'milestone_id' => ['nullable', 'integer', 'exists:milestones,id'],
            'include_archived' => ['sometimes', 'boolean'],
        ])->validate();
        $this->assertParents($filters, $actor);
        $query = $this->visibleQuery($actor, (bool) ($filters['include_archived'] ?? false));
        foreach (['project_id', 'sub_project_id', 'milestone_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where('uat_sessions.'.$field, $filters[$field]);
            }
        }

        return ['sessions' => $query->orderBy('uat_sessions.id')->pluck('uat_sessions.id')->map(fn ($id) => $this->detail((int) $id, $actor))->all(), 'scope' => $this->scope($actor)];
    }

    public function detail(int $id, User $actor): array
    {
        $row = $this->visibleQuery($actor, true)->where('uat_sessions.id', $id)->first();
        abort_unless($row, 404);
        $cases = DB::table('uat_cases')->where('uat_id', $id)->orderBy('id')->get();
        $active = $cases->whereNull('archived_at');
        $executed = $active->whereIn('status', ['passed', 'failed'])->count();
        $passed = $active->where('status', 'passed')->count();
        $result = $this->serialize($row);
        $result['tester'] = $this->person($row->tester_id, $actor);
        $result['approver'] = $this->person($row->approver_id, $actor);
        $result['recorder'] = $this->person($row->approved_by, $actor);
        $result['cases'] = $cases->map(function ($case) use ($actor, $row): array {
            $value = $this->serialize($case);
            $value['required'] = (bool) $case->required;
            $value['tester'] = $this->person($case->tester_id, $actor);
            $value['can_execute'] = $row->archived_at === null && $case->archived_at === null && $row->status !== 'cancelled' && $this->permittedPerson($case->tester_id, $actor);
            $value['linked_task'] = $case->linked_task_id ? Task::query()->visibleTo($actor)->whereKey($case->linked_task_id)
                ->whereIn('tasks.project_id', DB::table('projects')->where('workspace', $this->workspace($actor))->select('id'))
                ->first(['id', 'code', 'title', 'status', 'assignee_id'])?->toArray() : null;

            return $value;
        })->all();
        $result['metrics'] = ['total' => $active->count(), 'executed' => $executed, 'passed' => $passed,
            'execution_completion_percent' => $active->isEmpty() ? null : $executed / $active->count() * 100,
            'pass_rate' => $executed === 0 ? null : $passed / $executed * 100];
        $result['can_manage'] = $this->canManage($row, $actor);
        $result['can_sign_off'] = $result['can_manage'] && $row->status === 'ready_for_sign_off';
        $result['can_archive'] = $result['can_manage'];
        $result['history'] = DB::table('uat_histories')->leftJoin('users', function ($join) use ($actor): void {
            $join->on('users.id', '=', 'uat_histories.actor_id')->whereIn('users.id', DB::table('workspace_memberships')
                ->where('workspace', $this->workspace($actor))->select('user_id'));
        })->where('uat_id', $id)->orderBy('uat_histories.id')->get(['uat_histories.*', 'users.name as actor_name'])->map(fn ($history) => $this->serialize($history))->all();
        $result['results'] = DB::table('uat_results')->where('uat_id', $id)->orderBy('id')->get()->map(fn ($execution) => $this->serialize($execution))->all();
        $result['scope'] = $this->scope($actor);
        $result['attachments'] = DB::table('uat_evidence')->where('uat_id', $id)
            ->where(fn (Builder $query) => $query->whereNull('case_id')->orWhereIn('case_id', DB::table('uat_cases')->where('uat_id', $id)->select('id')))
            ->get(['id', 'case_id', 'original_name', 'mime', 'size', 'uploaded_by', 'created_at'])
            ->map(fn ($file) => array_merge((array) $file, ['download_url' => url(($this->workspace($actor) === 'finance' ? '/finance' : '').'/board/api/uat-evidence/'.$file->id)]))->all();

        return $result;
    }

    public function canManage(object $session, User $actor): bool
    {
        return $session->archived_at === null && ($actor->canManageItflow() || ($actor->role === 'tl' && $this->visibleQuery($actor, true)->where('uat_sessions.id', $session->id)->exists()));
    }

    public function saveSession(?int $id, array $data, User $actor): array
    {
        abort_unless($actor->canManageItflow() || $actor->role === 'tl', 403);
        $creating = $id === null;
        $rules = [
            'project_id' => [$creating ? 'required' : 'sometimes', 'integer', Rule::exists('projects', 'id')->where('workspace', $this->workspace($actor))],
            'sub_project_id' => ['nullable', 'integer', 'exists:sub_projects,id'],
            'milestone_id' => ['nullable', 'integer', 'exists:milestones,id'],
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(['user_acceptance_test', 'operational_trial'])],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'tester_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:users,id'],
            'description' => ['nullable', 'string'], 'notes' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date_format:Y-m-d'], 'due_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['planned', 'in_progress', 'ready_for_sign_off', 'cancelled'])],
            'evaluation_criteria' => ['nullable', 'string'], 'trial_duration_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'change_reason' => ['nullable', 'string'], 'deadline_change_reason' => ['nullable', 'string'],
        ];
        foreach (['original_due_date', 'completed_at', 'approved_by', 'approved_at', 'approver_id', 'external_approver_name', 'approval_evidence', 'exception_reason', 'exception_by', 'archived_at', 'created_at', 'updated_at'] as $field) {
            $rules[$field] = ['prohibited'];
        }
        $data = Validator::make($data, $rules)->validate();
        $id = DB::transaction(function () use ($id, $data, $actor, $creating): int {
            $before = $creating ? [] : (array) $this->locked($id, $actor);
            if (! $creating) {
                abort_unless($this->canManage((object) $before, $actor), 403);
            }
            $fields = ['project_id', 'sub_project_id', 'milestone_id', 'type', 'name', 'tester_id', 'description', 'notes', 'start_date', 'due_date', 'status', 'evaluation_criteria', 'trial_duration_days'];
            $values = array_replace(['sub_project_id' => null, 'milestone_id' => null, 'description' => null, 'notes' => null, 'start_date' => null, 'due_date' => null, 'original_due_date' => null, 'status' => 'planned', 'evaluation_criteria' => null, 'trial_duration_days' => null, 'archived_at' => null, 'completed_at' => null, 'approver_id' => null, 'external_approver_name' => null, 'approved_by' => null, 'approved_at' => null, 'approval_evidence' => null, 'exception_reason' => null, 'exception_by' => null], $before, array_intersect_key($data, array_flip($fields)));
            unset($values['id'], $values['created_at'], $values['updated_at']);
            if (! $creating) {
                if ($values['type'] !== $before['type']) {
                    $this->invalid('type', 'Session type cannot change after creation.');
                }
                if (DB::table('uat_cases')->where('uat_id', $id)->exists()) {
                    foreach (['project_id', 'sub_project_id', 'milestone_id'] as $field) {
                        if (($values[$field] === null ? null : (int) $values[$field]) !== ($before[$field] === null ? null : (int) $before[$field])) {
                            $this->invalid($field, 'Session parent scope cannot change once cases exist.');
                        }
                    }
                }
            }
            $this->assertPerson((int) $values['tester_id'], $actor, 'tester_id');
            $this->assertParents($values, $actor, true);
            if ($values['start_date'] && $values['due_date'] && $values['start_date'] > $values['due_date']) {
                $this->invalid('due_date', 'Due date cannot precede start date.');
            }
            if (! $creating && $values['due_date'] !== $before['due_date']) {
                $this->requireReason($data['deadline_change_reason'] ?? '', 'deadline_change_reason');
            }
            if ($values['original_due_date'] === null && ! empty($data['due_date'])) {
                $values['original_due_date'] = $data['due_date'];
            }
            if (! $creating && in_array($before['status'], ['approved', 'rejected', 'cancelled'], true)) {
                $this->requireReason($data['change_reason'] ?? '');
                if (! in_array($data['status'] ?? null, ['planned', 'in_progress'], true)) {
                    $this->invalid('status', 'Explicitly reopen this session before editing.');
                }
            }
            if (! $creating && in_array($before['status'], ['ready_for_sign_off', 'approved'], true)) {
                $this->clearApproval($values);
                $values['status'] = $data['status'] ?? 'in_progress';
            }
            if ($values['status'] === 'cancelled') {
                $this->requireReason($data['change_reason'] ?? '');
                $this->clearApproval($values);
            }
            if ($values['status'] === 'ready_for_sign_off') {
                $this->assertTrialReady((object) $values);
            }
            if (! $creating) {
                foreach (DB::table('uat_cases')->where('uat_id', $id)->lockForUpdate()->get() as $case) {
                    $this->assertLinkedTask($case->linked_task_id, $values, $actor);
                }
            }
            $values['updated_at'] = $this->now();
            if ($creating) {
                $values['created_at'] = $this->now();
                $id = DB::table('uat_sessions')->insertGetId($values);
            } else {
                DB::table('uat_sessions')->where('id', $id)->update($values);
            }
            $this->audit($id, null, $before, $values, $actor, $data['change_reason'] ?? ($creating ? 'Initial UAT plan' : null), $data['deadline_change_reason'] ?? null);

            return $id;
        }, 3);

        return $this->detail($id, $actor);
    }

    public function saveCase(int $uat, ?int $case, array $data, User $actor): array
    {
        $creating = $case === null;
        $data = Validator::make($data, [
            'scenario' => [$creating ? 'required' : 'sometimes', 'string'],
            'expected_result' => [$creating ? 'required' : 'sometimes', 'string'],
            'tester_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:users,id'],
            'linked_task_id' => ['nullable', 'integer', 'exists:tasks,id'], 'required' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string'], 'change_reason' => ['nullable', 'string'],
            'status' => ['prohibited'], 'actual_result' => ['prohibited'], 'tested_at' => ['prohibited'],
            'evidence' => ['prohibited'], 'archived_at' => ['prohibited'],
        ])->validate();
        DB::transaction(function () use ($uat, $case, $data, $actor, $creating): void {
            $session = $this->locked($uat, $actor);
            abort_unless($this->canManage($session, $actor), 403);
            $before = $creating ? [] : (array) $this->caseRow($uat, $case);
            $values = array_replace(['uat_id' => $uat, 'actual_result' => null, 'status' => 'not_tested', 'tested_at' => null, 'evidence' => null, 'notes' => null, 'linked_task_id' => null, 'required' => true, 'archived_at' => null], $before, array_intersect_key($data, array_flip(['scenario', 'expected_result', 'tester_id', 'linked_task_id', 'required', 'notes'])));
            unset($values['id'], $values['created_at'], $values['updated_at']);
            $this->assertPerson((int) $values['tester_id'], $actor, 'tester_id');
            $this->assertLinkedTask($values['linked_task_id'], (array) $session, $actor);
            if (! $creating && $before['linked_task_id'] !== null && (int) ($values['linked_task_id'] ?? 0) !== (int) $before['linked_task_id']) {
                $this->invalid('linked_task_id', 'An existing linked task cannot be removed or replaced.');
            }
            if (! $creating && (bool) $before['required'] && ! (bool) $values['required']) {
                $this->invalid('required', 'Required acceptance commitments cannot be downgraded; use a manager sign-off exception.');
            }
            if (! $creating && array_intersect_key($values, array_flip(['scenario', 'expected_result', 'tester_id'])) !== array_intersect_key($before, array_flip(['scenario', 'expected_result', 'tester_id']))) {
                $values = array_replace($values, ['status' => 'not_tested', 'actual_result' => null, 'tested_at' => null, 'evidence' => null]);
            }
            $this->invalidate($session, $actor, $data['change_reason'] ?? null);
            $values['updated_at'] = $this->now();
            if ($creating) {
                $values['created_at'] = $this->now();
                $case = DB::table('uat_cases')->insertGetId($values);
            } else {
                DB::table('uat_cases')->where('id', $case)->update($values);
            }
            $this->audit($uat, $case, $before, $values, $actor, $data['change_reason'] ?? ($creating ? 'Case added' : null));
        }, 3);

        return $this->detail($uat, $actor);
    }

    public function assertExecutableCase(int $uat, int $case, User $actor): object
    {
        $session = $this->visibleQuery($actor)->where('uat_sessions.id', $uat)->first();
        abort_unless($session, 404);
        $row = $this->caseRow($uat, $case);
        abort_unless($this->permittedPerson($row->tester_id, $actor), 403);
        if ($session->status === 'cancelled') {
            $this->invalid('status', 'Reopen the cancelled session before executing cases.');
        }

        return $row;
    }

    public function recordResult(int $uat, int $case, array $data, User $actor): array
    {
        $data = Validator::make($data, [
            'status' => ['required', Rule::in(['not_tested', 'passed', 'failed', 'blocked'])],
            'actual_result' => ['required_if:status,passed,failed', 'nullable', 'string'],
            'tested_at' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', 'before_or_equal:now'],
            'evidence' => ['nullable', 'string'], 'notes' => ['nullable', 'string'], 'change_reason' => ['nullable', 'string'],
        ])->validate();
        DB::transaction(function () use ($uat, $case, $data, $actor): void {
            $session = $this->locked($uat, $actor);
            $before = (array) $this->assertExecutableCase($uat, $case, $actor);
            $this->invalidate($session, $actor, $data['change_reason'] ?? null);
            $values = ['status' => $data['status'], 'actual_result' => $data['actual_result'] ?? null,
                'tested_at' => ! empty($data['tested_at']) ? CarbonImmutable::parse($data['tested_at'], config('app.timezone'))->utc()->format('Y-m-d H:i:s') : $this->now(),
                'evidence' => $data['evidence'] ?? null, 'notes' => $data['notes'] ?? null];
            DB::table('uat_results')->insert($values + ['uat_id' => $uat, 'case_id' => $case, 'actor_id' => $actor->id, 'tester_id' => $before['tester_id']]);
            DB::table('uat_cases')->where('id', $case)->update($values + ['updated_at' => $this->now()]);
            $this->audit($uat, $case, $before, $values, $actor, $data['change_reason'] ?? 'Case execution');
        }, 3);

        return $this->detail($uat, $actor);
    }

    public function signOff(int $uat, array $data, User $actor): array
    {
        $data = Validator::make($data, [
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'approver_id' => ['nullable', 'integer', 'exists:users,id'],
            'external_approver_name' => ['nullable', 'string', 'max:255'],
            'approval_evidence' => ['required', 'string'], 'reason' => ['nullable', 'string'],
            'exception_reason' => ['nullable', 'string'],
        ])->validate();
        DB::transaction(function () use ($uat, $data, $actor): void {
            $session = $this->locked($uat, $actor);
            abort_unless($this->canManage($session, $actor), 403);
            if ($session->status !== 'ready_for_sign_off') {
                $this->invalid('status', 'Only ready sessions can be signed off.');
            }
            $this->requireReason($data['approval_evidence'], 'approval_evidence');
            $internal = ! empty($data['approver_id']);
            $external = trim($data['external_approver_name'] ?? '') !== '';
            if ($internal === $external) {
                $this->invalid('approver_id', 'Supply either an internal business approver or an external approver name.');
            }
            if ($internal) {
                $this->assertPerson((int) $data['approver_id'], $actor, 'approver_id');
            }
            $values = [];
            $this->clearApproval($values);
            $values['status'] = $data['decision'];
            if ($data['decision'] === 'rejected') {
                $this->requireReason($data['reason'] ?? '', 'reason');
            } else {
                $this->assertTrialReady($session);
                if ($session->type === 'operational_trial' && CarbonImmutable::now(config('app.timezone'))->startOfDay()->lt(CarbonImmutable::parse($session->start_date, config('app.timezone'))->addDays((int) $session->trial_duration_days)->startOfDay())) {
                    $this->invalid('trial_duration_days', 'The full local-calendar trial duration has not elapsed.');
                }
                $required = DB::table('uat_cases')->where('uat_id', $uat)->where('required', true)->lockForUpdate()->get();
                if ($required->whereNull('archived_at')->isEmpty() || $required->contains(fn ($case) => $case->status !== 'passed')) {
                    abort_unless($actor->canManageItflow(), 403);
                    $this->requireReason($data['exception_reason'] ?? '', 'exception_reason');
                    $values['exception_reason'] = $data['exception_reason'];
                    $values['exception_by'] = $actor->id;
                }
                $values['approver_id'] = $data['approver_id'] ?? null;
                $values['external_approver_name'] = $external ? trim($data['external_approver_name']) : null;
                $values['approved_by'] = $actor->id;
                $values['approved_at'] = $this->now();
                $values['completed_at'] = $this->now();
                $values['approval_evidence'] = $data['approval_evidence'];
            }
            $values['updated_at'] = $this->now();
            DB::table('uat_sessions')->where('id', $uat)->update($values);
            $this->audit($uat, null, (array) $session, $values, $actor, $data['reason'] ?? 'Business sign-off recorded');
            if ($data['decision'] === 'rejected') {
                $this->audit($uat, null, [], ['rejection_evidence' => $data['approval_evidence'], 'rejection_approver' => $internal ? 'user:'.$data['approver_id'] : $data['external_approver_name']], $actor, $data['reason']);
            }
        }, 3);

        return $this->detail($uat, $actor);
    }

    public function archiveSession(int $uat, User $actor, string $reason): void
    {
        $this->requireReason($reason);
        DB::transaction(function () use ($uat, $actor, $reason): void {
            $row = $this->locked($uat, $actor);
            abort_unless($this->canManage($row, $actor), 403);
            $values = ['archived_at' => $this->now(), 'updated_at' => $this->now()];
            DB::table('uat_sessions')->where('id', $uat)->update($values);
            $this->audit($uat, null, (array) $row, $values, $actor, $reason);
        }, 3);
    }

    public function archiveCase(int $uat, int $case, User $actor, string $reason): void
    {
        $this->requireReason($reason);
        DB::transaction(function () use ($uat, $case, $actor, $reason): void {
            $session = $this->locked($uat, $actor);
            abort_unless($this->canManage($session, $actor), 403);
            $row = $this->caseRow($uat, $case);
            $this->invalidate($session, $actor, $reason);
            $values = ['archived_at' => $this->now(), 'updated_at' => $this->now()];
            DB::table('uat_cases')->where('id', $case)->update($values);
            $this->audit($uat, $case, (array) $row, $values, $actor, $reason);
        }, 3);
    }

    private function locked(int $id, User $actor): object
    {
        $row = $this->visibleQuery($actor)->where('uat_sessions.id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function caseRow(int $uat, int $case): object
    {
        $row = DB::table('uat_cases')->where('uat_id', $uat)->where('id', $case)->whereNull('archived_at')->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function assertParents(array $values, User $actor, bool $active = false): void
    {
        if (! DB::table('projects')->where('id', $values['project_id'])->where('workspace', $this->workspace($actor))->exists()) {
            $this->invalid('project_id', 'Project must belong to the current workspace.');
        }
        if (! empty($values['sub_project_id']) && ! DB::table('sub_projects')->where('id', $values['sub_project_id'])->where('project_id', $values['project_id'])->exists()) {
            $this->invalid('sub_project_id', 'Sub-project must belong to the selected project.');
        }
        if (! empty($values['milestone_id'])) {
            $query = app(MilestoneService::class)->visibleQuery($actor, ! $active)->where('milestones.id', $values['milestone_id'])->where('milestones.project_id', $values['project_id']);
            if (! empty($values['sub_project_id'])) {
                $query->where('milestones.sub_project_id', $values['sub_project_id']);
            } elseif ($active) {
                $query->whereNull('milestones.sub_project_id');
            }
            if (! $query->exists()) {
                $this->invalid('milestone_id', 'Milestone must be visible and match the selected project and sub-project.');
            }
        }
    }

    private function assertPerson(int $id, User $actor, string $field): void
    {
        if (! $this->permittedPerson($id, $actor)) {
            $this->invalid($field, 'Person must be active and within your permitted scope.');
        }
    }

    private function assertLinkedTask(?int $id, array $session, User $actor): void
    {
        if ($id === null) {
            return;
        }
        $query = Task::query()->visibleTo($actor)->whereKey($id)->where('project_id', $session['project_id'])
            ->whereIn('tasks.project_id', DB::table('projects')->where('workspace', $this->workspace($actor))->select('id'));
        if ($session['sub_project_id'] !== null) {
            $query->where('sub_project_id', $session['sub_project_id']);
        }
        if (! $query->lockForUpdate()->exists()) {
            $this->invalid('linked_task_id', 'Linked task must be visible and match the session parent.');
        }
    }

    private function assertTrialReady(object $session): void
    {
        if ($session->type === 'operational_trial' && (! $session->start_date || ! $session->trial_duration_days || trim($session->evaluation_criteria ?? '') === '')) {
            $this->invalid('evaluation_criteria', 'Operational trials require a start date, positive duration and evaluation criteria before readiness.');
        }
    }

    private function clearApproval(array &$values): void
    {
        foreach (['completed_at', 'approver_id', 'external_approver_name', 'approved_by', 'approved_at', 'approval_evidence', 'exception_reason', 'exception_by'] as $field) {
            $values[$field] = null;
        }
    }

    private function invalidate(object $session, User $actor, ?string $reason): void
    {
        if ($session->status === 'cancelled') {
            $this->invalid('status', 'Reopen the cancelled session before changing cases.');
        }
        if (! in_array($session->status, ['ready_for_sign_off', 'approved', 'rejected'], true)) {
            return;
        }
        if ($session->status === 'approved') {
            $this->requireReason($reason ?? '');
        }
        $values = ['status' => 'in_progress', 'updated_at' => $this->now()];
        $this->clearApproval($values);
        DB::table('uat_sessions')->where('id', $session->id)->update($values);
        $this->audit($session->id, null, (array) $session, $values, $actor, $reason ?? 'Case changed; sign-off invalidated');
    }

    private function audit(int $uat, ?int $case, array $before, array $values, User $actor, ?string $reason, ?string $deadlineReason = null): void
    {
        foreach ($values as $field => $value) {
            if (in_array($field, ['id', 'created_at', 'updated_at'], true) || (isset($before[$field]) ? (string) $before[$field] : null) === ($value === null ? null : (string) $value)) {
                continue;
            }
            DB::table('uat_histories')->insert(['uat_id' => $uat, 'case_id' => $case, 'actor_id' => $actor->id, 'changed_field' => $field,
                'old_value' => $before[$field] ?? null, 'new_value' => $value, 'reason' => $field === 'due_date' ? ($deadlineReason ?? $reason) : $reason, 'changed_at' => $this->now()]);
        }
    }

    private function serialize(object $row): array
    {
        $value = (array) $row;
        foreach (['completed_at', 'approved_at', 'archived_at', 'created_at', 'updated_at', 'tested_at', 'changed_at'] as $field) {
            if (array_key_exists($field, $value)) {
                $value[$field] = $value[$field] === null ? null : CarbonImmutable::parse($value[$field], 'UTC')->toIso8601String();
            }
        }

        return $value;
    }

    private function person(?int $id, User $actor): ?array
    {
        return $id ? User::query()->whereKey($id)->whereIn('users.id', DB::table('workspace_memberships')
            ->where('workspace', $this->workspace($actor))->select('user_id'))->first(['id', 'name', 'nip'])?->toArray() : null;
    }

    private function scope(User $actor): string
    {
        return $actor->canManageItflow() ? 'all_sessions' : 'visible_sessions';
    }

    private function permittedPerson(int $id, User $actor): bool
    {
        return Task::allowedAssignees($actor)->whereKey($id)->whereIn('users.id', DB::table('workspace_memberships')
            ->where('workspace', $this->workspace($actor))->select('user_id'))->exists();
    }

    private function workspace(User $actor): string
    {
        $workspace = request()->attributes->get('itflow_workspace');
        abort_unless(in_array($workspace, ['it', 'finance'], true) && $actor->belongsToWorkspace($workspace), 403);

        return $workspace;
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
    }

    private function requireReason(string $reason, string $field = 'change_reason'): void
    {
        if (trim($reason) === '') {
            $this->invalid($field, 'A nonblank reason is required.');
        }
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
