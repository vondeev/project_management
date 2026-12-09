<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectPlanningService
{
    public function rules(): array
    {
        return [
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'target_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'lifecycle_status' => ['sometimes', 'nullable', Rule::in(['planned', 'in_progress', 'on_hold', 'completed', 'cancelled'])],
            'health_status' => ['sometimes', 'nullable', Rule::in(['on_track', 'at_risk', 'off_track', 'not_assessed'])],
            'health_notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'deadline_change_reason' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'health_override_reason' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'original_start_date' => ['prohibited'],
            'original_end_date' => ['prohibited'],
            'actual_end_date' => ['prohibited'],
        ];
    }

    public function save(string $table, int $id, array $data, User $actor): object
    {
        $type = $this->entityType($table);
        $data = Validator::make($data, $this->rules())->validate();
        $fields = ['start_date', 'target_end_date', 'owner_id', 'lifecycle_status', 'health_status', 'health_notes'];
        $values = array_intersect_key($data, array_flip($fields));
        abort_if($values !== [] && ! $actor->canManageItflow(), 403);

        return DB::transaction(function () use ($table, $id, $type, $data, $values, $fields, $actor): object {
            $before = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_unless($before, 404);
            $projectId = $table === 'projects' ? $id : $before->project_id;
            abort_unless(DB::table('projects')->where('id', $projectId)
                ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->exists(), 404);
            if ($values === []) {
                return $before;
            }
            if (isset($values['owner_id']) && (int) $values['owner_id'] !== (int) $before->owner_id
                && ! Task::allowedAssignees($actor)->whereKey($values['owner_id'])->exists()) {
                throw ValidationException::withMessages(['owner_id' => 'Pemilik harus merupakan pengguna aktif yang diizinkan.']);
            }
            $after = array_replace((array) $before, $values);
            if ($after['start_date'] && $after['target_end_date'] && $after['start_date'] > $after['target_end_date']) {
                throw ValidationException::withMessages(['target_end_date' => 'Tanggal selesai tidak boleh mendahului tanggal mulai.']);
            }
            $deadlineChanged = $before->target_end_date !== $after['target_end_date'];
            $deadlineReason = trim((string) ($data['deadline_change_reason'] ?? ''));
            if ($deadlineChanged && $deadlineReason === '') {
                throw ValidationException::withMessages(['deadline_change_reason' => 'Alasan perubahan target selesai wajib diisi.']);
            }
            $override = array_key_exists('health_status', $values);
            $overrideReason = trim((string) ($data['health_override_reason'] ?? ''));
            if ($override && $overrideReason === '') {
                throw ValidationException::withMessages(['health_override_reason' => 'Alasan override atau reset kesehatan wajib diisi.']);
            }
            $now = CarbonImmutable::now('UTC');
            if (array_key_exists('lifecycle_status', $values) && $before->lifecycle_status !== $after['lifecycle_status']) {
                $after['actual_end_date'] = $after['lifecycle_status'] === 'completed'
                    ? $now->setTimezone(config('app.timezone'))->toDateString() : null;
            }
            // An omitted half of a schedule is reliable only if this service recorded it, not a legacy value.
            $intentionalSchedule = array_key_exists('start_date', $values) || array_key_exists('target_end_date', $values);
            foreach (['start_date', 'target_end_date'] as $field) {
                if (! array_key_exists($field, $values) && $after[$field] !== null) {
                    $intentionalSchedule = $intentionalSchedule && DB::table('project_histories')
                        ->where('entity_type', $type)->where('entity_id', $id)->where('changed_field', $field)
                        ->where('new_value', $after[$field])->exists();
                }
            }
            if ($before->original_end_date === null && $before->target_end_date === null
                && ! empty($values['target_end_date'])) {
                $previousDeadline = DB::table('project_histories')->where('entity_type', $type)->where('entity_id', $id)
                    ->where('changed_field', 'target_end_date')
                    ->where(fn ($query) => $query->whereNotNull('old_value')->orWhereNotNull('new_value'))->exists();
                if (! $previousDeadline) {
                    $after['original_end_date'] = $after['target_end_date'];
                }
            }
            if ($before->original_start_date === null && $intentionalSchedule
                && isset($after['start_date'], $after['target_end_date'])) {
                if ($after['original_end_date'] === null && array_key_exists('start_date', $values)
                    && array_key_exists('target_end_date', $values)) {
                    // This is an explicit new baseline, not a reconstruction of a legacy commitment.
                    $after['original_end_date'] = $after['target_end_date'];
                }
                if ($after['original_end_date'] !== null && $after['start_date'] <= $after['original_end_date']) {
                    $after['original_start_date'] = $after['start_date'];
                }
            }
            $changes = [];
            foreach ([...$fields, 'original_start_date', 'original_end_date', 'actual_end_date'] as $field) {
                $old = $before->{$field} === null ? null : (string) $before->{$field};
                $new = $after[$field] === null ? null : (string) $after[$field];
                if ($old !== $new || ($field === 'health_status' && $override)) {
                    $changes[$field] = $after[$field];
                    DB::table('project_histories')->insert([
                        'entity_type' => $type, 'entity_id' => $id, 'changed_by' => $actor->id,
                        'changed_field' => $field, 'old_value' => $old, 'new_value' => $new,
                        'reason' => in_array($field, ['health_status', 'health_notes'], true)
                            ? ($overrideReason !== '' ? $overrideReason : null)
                            : ($deadlineChanged ? $deadlineReason : null),
                        'changed_at' => $now,
                    ]);
                }
            }
            if ($changes !== []) {
                DB::table($table)->where('id', $id)->update([...$changes, 'updated_at' => $now]);
            }

            return DB::table($table)->where('id', $id)->first();
        });
    }

    public function detail(string $table, int $id, User $actor): array
    {
        $type = $this->entityType($table);
        $row = DB::table($table)->where('id', $id)->first();
        abort_unless($row, 404);
        abort_unless(DB::table('projects')->where('id', $table === 'projects' ? $id : $row->project_id)
            ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->exists(), 404);
        $manager = $actor->canManageItflow();
        $today = CarbonImmutable::today(config('app.timezone'));
        $tasks = Task::query()->visibleTo($actor)
            ->where($table === 'projects' ? 'project_id' : 'sub_project_id', $id)
            ->get(['id', 'code', 'title', 'status', 'assignee_id', 'due_date', 'blocked_reason']);
        $total = $tasks->count();
        $done = $tasks->where('status', 'done')->count();
        $milestoneService = app(MilestoneService::class);
        $milestones = $milestoneService->visibleQuery($actor, true)
            ->where($table === 'projects' ? 'milestones.project_id' : 'milestones.sub_project_id', $id)
            ->get();
        $health = app(ProjectHealthCalculator::class)->calculate(
            (array) $row,
            $tasks->map(fn (Task $task) => $task->getAttributes())->all(),
            $milestones->map(fn (object $milestone) => (array) $milestone)->all(),
            $today,
            $manager,
        );
        $entity = array_intersect_key((array) $row, array_flip(['id', 'name', 'prefix', 'project_id', 'start_date',
            'target_end_date', 'original_start_date', 'original_end_date', 'actual_end_date', 'owner_id', 'lifecycle_status']));
        $entity['owner'] = $row->owner_id ? DB::table('users')->where('id', $row->owner_id)->first(['id', 'name', 'nip']) : null;
        if ($manager) {
            $entity['health_status'] = $row->health_status;
            $entity['health_notes'] = $row->health_notes;
        }
        $blocked = $tasks->filter(fn (Task $task) => $task->status !== 'done' && trim((string) $task->blocked_reason) !== '');
        $result = [
            'entity' => $entity,
            'progress' => $health['progress'],
            'health' => $health['health'],
            'statistics' => [
                'total' => $total, 'todo' => $tasks->where('status', 'todo')->count(),
                'in_progress' => $tasks->where('status', 'in_progress')->count(), 'done' => $done,
                'overdue' => $tasks->filter(fn (Task $task) => $task->status !== 'done' && $task->due_date
                    && $task->due_date->toDateString() < $today->toDateString())->count(),
                'blocked' => $blocked->count(),
            ],
            'blockers' => $blocked->map(fn (Task $task) => [
                'id' => $task->id, 'code' => $task->code, 'title' => $task->title, 'blocked_reason' => $task->blocked_reason,
                'assignee_id' => $task->assignee_id, 'due_date' => $task->due_date?->toDateString(),
            ])->values()->all(),
            'history' => $manager ? DB::table('project_histories as history')
                ->leftJoin('users', 'users.id', '=', 'history.changed_by')
                ->where('history.entity_type', $type)->where('history.entity_id', $id)
                ->orderByDesc('history.changed_at')->orderByDesc('history.id')
                ->get(['history.*', 'users.name as changed_by_name'])->all() : [],
            'can_manage' => $manager,
            'scope' => $manager ? 'all_tasks' : 'visible_tasks',
        ];
        $acceptance = app(UatService::class)->visibleQuery($actor)
            ->where($table === 'projects' ? 'uat_sessions.project_id' : 'uat_sessions.sub_project_id', $id)
            ->get(['uat_sessions.id', 'uat_sessions.status']);
        $result['uat_summary'] = [
            'total' => $acceptance->count(), 'approved' => $acceptance->where('status', 'approved')->count(),
            'pending_sign_off' => $acceptance->where('status', 'ready_for_sign_off')->count(),
            'rejected' => $acceptance->where('status', 'rejected')->count(),
        ];
        if ($table === 'projects') {
            $children = DB::table('sub_projects')->where('project_id', $id);
            if (! $manager) {
                $children->where(fn ($query) => $query
                    ->whereIn('id', Task::query()->visibleTo($actor)->where('project_id', $id)
                        ->whereNotNull('sub_project_id')->select('sub_project_id'))
                    ->orWhereIn('id', $milestoneService->visibleQuery($actor, true)->where('milestones.project_id', $id)
                        ->whereNotNull('milestones.sub_project_id')->select('milestones.sub_project_id')));
            }
            $result['sub_projects'] = $children->orderBy('id')->pluck('id')->map(function ($childId) use ($actor): array {
                return $this->detail('sub_projects', $childId, $actor);
            })->all();
        }

        return $result;
    }

    private function entityType(string $table): string
    {
        return match ($table) {
            'projects' => 'project',
            'sub_projects' => 'sub_project',
            default => throw new \InvalidArgumentException('Unsupported planning entity.'),
        };
    }
}
