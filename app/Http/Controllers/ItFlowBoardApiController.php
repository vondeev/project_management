<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use App\Services\ProjectPlanningService;
use App\Services\TaskLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ItFlowBoardApiController extends Controller
{
    public function __construct(private TaskLifecycleService $lifecycle) {}

    private function canManageWorkspace(Request $request): bool
    {
        return $request->user()->canManageItflow();
    }

    private function allowedTask(Request $request, int $id): Task
    {
        return Task::query()->manageableBy($request->user())->whereKey($id)->firstOrFail();
    }

    private function taskPayload(Task $task): array
    {
        $task->load(['assignee:id,name,nip', 'reporter:id,name,nip']);

        return [
            'id' => $task->id, 'code' => $task->code, 'title' => $task->title,
            'description' => $task->description, 'status' => $task->status,
            'category' => $task->category, 'priority' => $task->priority,
            'project_id' => $task->project_id, 'sub_project_id' => $task->sub_project_id,
            'assignee_id' => $task->assignee_id, 'reporter_id' => $task->reporter_id,
            'due_date' => $task->due_date?->format('Y-m-d'),
            'start_date' => $task->start_date?->toDateString(),
            'original_due_date' => $task->original_due_date?->toDateString(),
            'started_at' => $task->started_at?->utc()->toIso8601String(),
            'completed_at' => $task->completed_at?->utc()->toIso8601String(),
            'completion_notes' => $task->completion_notes, 'blocked_reason' => $task->blocked_reason,
            'delivery_status' => $task->deliveryStatus(), 'application_timezone' => config('app.timezone'),
            'history' => DB::table('task_histories')->join('users', 'users.id', '=', 'task_histories.changed_by')
                ->where('task_id', $task->id)->orderByDesc('changed_at')->orderByDesc('task_histories.id')
                ->get(['task_histories.*', 'users.name as actor_name']),
            'created_at' => $task->created_at?->toIso8601String(),
            'project' => DB::table('projects')->where('id', $task->project_id)->first(['id', 'prefix', 'name']),
            'sub_project' => DB::table('sub_projects')->where('id', $task->sub_project_id)->first(['id', 'name', 'project_id']),
            'assignee' => $task->assignee, 'reporter' => $task->reporter,
            'subtasks' => DB::table('subtasks')->where('task_id', $task->id)->orderBy('id')->get(['id', 'title', 'is_done as done']),
            'comments' => DB::table('task_comments')->join('users', 'users.id', '=', 'task_comments.user_id')
                ->where('task_id', $task->id)->orderBy('task_comments.created_at')
                ->get(['task_comments.id', 'task_comments.body as text', 'task_comments.created_at as time', 'users.id as user_id', 'users.name as author_name']),
        ];
    }

    public function meta(Request $request): JsonResponse
    {
        $user = $request->user();
        $projects = DB::table('projects')->where('workspace', $request->attributes->get('itflow_workspace', 'it'))
            ->orderBy('id')->get(['id', 'prefix', 'name']);
        $subProjects = DB::table('sub_projects')->whereIn('project_id', $projects->pluck('id'))
            ->orderBy('id')->get(['id', 'project_id', 'name']);
        $assignees = Task::readableAssignees($user)->orderBy('name')->get(['id', 'name', 'nip', 'role']);

        return response()->json(compact('projects', 'subProjects', 'assignees'));
    }

    public function users(Request $request): JsonResponse
    {
        abort_unless($this->canManageWorkspace($request), 403);
        $workspace = $request->attributes->get('itflow_workspace', 'it');

        return response()->json([
            'users' => User::query()->whereIn('id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))
                ->orderBy('name')->get(['id', 'name', 'nip', 'role', 'is_active'])
                ->map(fn (User $user) => [
                    'id' => $user->id, 'name' => $user->name, 'nip' => $user->nip,
                    'role' => $user->role, 'is_active' => $user->is_active,
                    'tl_ids' => DB::table('tl_staff')->where('staff_id', $user->id)
                        ->whereIn('tl_id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))
                        ->pluck('tl_id')->values(),
                    'has_history' => DB::table('tasks')->where(fn ($q) => $q->where('assignee_id', $user->id)->orWhere('reporter_id', $user->id))->exists() || DB::table('task_comments')->where('user_id', $user->id)->exists()
                        || DB::table('task_histories')->where('changed_by', $user->id)->exists()
                        || $this->hasProjectHistory($user->id),
                ]),
            'tls' => User::query()->whereIn('id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))
                ->where('role', 'tl')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'nip']),
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        abort_unless($this->canManageWorkspace($request), 403);
        abort_if($request->input('role') === 'developer' && ! $request->user()->isDeveloper(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'nip' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (strcasecmp($value, 'Developer') === 0) {
                    $fail('NIP Developer dicadangkan.');
                }
            }, 'unique:users,nip'],
            'role' => ['required', Rule::in(['manager_it', 'tl', 'it_staff'])], 'password' => ['required', 'string', 'min:8', 'max:255'],
            'username' => ['prohibited'],
            'assignment_mode' => ['required', Rule::in(['atl', 'tl'])], 'tl_ids' => ['nullable', 'array'], 'tl_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);
        $this->validateTlIds($data['role'], $data['assignment_mode'], $data['tl_ids'] ?? []);
        $user = DB::transaction(function () use ($data): User {
            $workspace = request()->attributes->get('itflow_workspace', 'it');
            $user = User::create(['name' => trim($data['name']), 'nip' => $data['nip'], 'role' => $data['role'], 'password' => Hash::make($data['password']), 'is_active' => true,
                'default_workspace' => $workspace]);
            DB::table('workspace_memberships')->where('user_id', $user->id)->delete();
            DB::table('workspace_memberships')->insert(['user_id' => $user->id, 'workspace' => $workspace]);
            $this->syncTlStaff($user, $data['tl_ids'] ?? []);

            return $user;
        });

        return response()->json($user->only(['id', 'name', 'nip', 'role', 'is_active']), 201);
    }

    public function updateUser(Request $request, int $user): JsonResponse
    {
        abort_unless($this->canManageWorkspace($request), 403);
        $model = User::findOrFail($user);
        abort_unless($model->belongsToWorkspace($request->attributes->get('itflow_workspace', 'it')), 404);
        abort_if(count($model->workspaces()) > 1, 403, 'Akun lintas workspace tidak dapat diubah melalui Manajemen User.');
        abort_if($model->isDeveloper() && ! $request->user()->isDeveloper(), 403);
        abort_if($model->canManageItflow() && ! $model->isDeveloper(), 403, 'Akun ATL/Manager IT dilindungi.');
        abort_if($request->input('role') === 'developer' && ! $request->user()->isDeveloper(), 403);
        abort_if($model->isDeveloper(), 403, 'Gunakan command Developer untuk mengelola akun Developer.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'nip' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (strcasecmp($value, 'Developer') === 0) {
                    $fail('NIP Developer dicadangkan.');
                }
            }, Rule::unique('users', 'nip')->ignore($model->id)],
            'role' => ['required', Rule::in(['manager_it', 'tl', 'it_staff'])], 'password' => ['nullable', 'string', 'min:8', 'max:255'],
            'username' => ['prohibited'],
            'assignment_mode' => ['required', Rule::in(['atl', 'tl'])], 'tl_ids' => ['nullable', 'array'], 'tl_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);
        $this->validateTlIds($data['role'], $data['assignment_mode'], $data['tl_ids'] ?? []);
        DB::transaction(function () use ($model, $data): void {
            $values = ['name' => trim($data['name']), 'nip' => $data['nip'], 'role' => $data['role']];
            if (! empty($data['password'])) {
                $values['password'] = Hash::make($data['password']);
            }
            $model->update($values);
            $this->syncTlStaff($model, $data['tl_ids'] ?? []);
        });

        return response()->json($model->fresh()->only(['id', 'name', 'nip', 'role', 'is_active']));
    }

    public function destroyUser(Request $request, int $user): JsonResponse
    {
        abort_unless($this->canManageWorkspace($request), 403);
        $model = User::findOrFail($user);
        abort_unless($model->belongsToWorkspace($request->attributes->get('itflow_workspace', 'it')), 404);
        abort_if(count($model->workspaces()) > 1, 403, 'Akun lintas workspace tidak dapat dihapus atau dinonaktifkan melalui Manajemen User.');
        abort_if($model->isDeveloper() && ! $request->user()->isDeveloper(), 403);
        abort_if($model->canManageItflow(), 403, 'Akun ATL/Manager IT dilindungi.');
        abort_if($model->id === $request->user()->id, 422, 'Akun yang sedang digunakan tidak dapat dihapus.');
        $hasHistory = DB::table('tasks')->where(fn ($query) => $query->where('assignee_id', $model->id)->orWhere('reporter_id', $model->id))->exists() || DB::table('task_comments')->where('user_id', $model->id)->exists()
            || DB::table('task_histories')->where('changed_by', $model->id)->exists()
            || $this->hasProjectHistory($model->id);
        if ($hasHistory) {
            $model->update(['is_active' => false]);

            return response()->json(['deactivated' => true]);
        }
        DB::transaction(function () use ($model): void {
            DB::table('tl_staff')->where(fn ($q) => $q->where('tl_id', $model->id)->orWhere('staff_id', $model->id))->delete();
            $model->delete();
        });

        return response()->json(['deleted' => true]);
    }

    private function validateTlIds(string $role, string $assignmentMode, array $tlIds): void
    {
        $workspace = request()->attributes->get('itflow_workspace', 'it');
        abort_if($tlIds && User::query()->whereIn('id', $tlIds)->whereNotIn('id', DB::table('workspace_memberships')
            ->where('workspace', $workspace)->select('user_id'))->exists(), 422, 'TL harus berada dalam workspace yang sama.');
        abort_if(in_array($role, ['developer', 'manager_it', 'tl'], true) && ($assignmentMode !== 'atl' || $tlIds), 422, 'Pilihan relasi hanya tersedia untuk Staff.');
        abort_if($role === 'it_staff' && $assignmentMode === 'tl' && count($tlIds) < 1, 422, 'Pilih minimal satu TL.');
        abort_if($role === 'it_staff' && $assignmentMode === 'atl' && $tlIds, 422, 'Staff langsung ke ATL tidak boleh memiliki relasi TL.');
        abort_if($tlIds && User::query()->whereIn('id', $tlIds)->where('role', '!=', 'tl')->exists(), 422, 'Relasi hanya dapat menggunakan user TL.');
    }

    private function syncTlStaff(User $user, array $tlIds): void
    {
        DB::table('tl_staff')->where('staff_id', $user->id)->delete();
        foreach (array_unique($tlIds) as $tlId) {
            DB::table('tl_staff')->insert(['tl_id' => $tlId, 'staff_id' => $user->id]);
        }
    }

    public function project(Request $request): JsonResponse
    {
        $request->merge(['prefix' => strtoupper((string) $request->input('prefix'))]);
        $planning = app(ProjectPlanningService::class);
        $data = $request->validate(array_merge([
            'name' => ['required', 'string', 'max:255'],
            'prefix' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9]+$/', 'unique:projects,prefix'],
            'sub_projects' => ['nullable', 'array'], 'sub_projects.*' => ['string', 'max:150'],
        ], $planning->rules()));
        $project = DB::transaction(function () use ($data, $planning, $request) {
            $id = DB::table('projects')->insertGetId(['name' => $data['name'], 'prefix' => strtoupper($data['prefix']),
                'workspace' => $request->attributes->get('itflow_workspace', 'it'), 'next_task_number' => 101, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            foreach (array_unique(array_filter(array_map('trim', $data['sub_projects'] ?? []))) as $name) {
                DB::table('sub_projects')->insert(['project_id' => $id, 'name' => $name, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            }

            $data['deadline_change_reason'] = $data['deadline_change_reason'] ?? 'Initial project plan';

            return $planning->save('projects', $id, $data, $request->user());
        });

        return response()->json($project, 201);
    }

    public function subProject(Request $request): JsonResponse
    {
        abort_unless(DB::table('projects')->where('id', $request->input('project_id'))
            ->where('workspace', $request->attributes->get('itflow_workspace', 'it'))->exists(), 404);
        $planning = app(ProjectPlanningService::class);
        $data = $request->validate(array_merge(['project_id' => ['required', 'integer', 'exists:projects,id'], 'name' => ['required', 'string', 'max:150', Rule::unique('sub_projects')->where('project_id', $request->input('project_id'))]], $planning->rules()));
        $item = DB::transaction(function () use ($data, $planning, $request) {
            $id = DB::table('sub_projects')->insertGetId(['project_id' => $data['project_id'], 'name' => trim($data['name']), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $data['deadline_change_reason'] = $data['deadline_change_reason'] ?? 'Initial sub-project plan';

            return $planning->save('sub_projects', $id, $data, $request->user());
        });

        return response()->json($item, 201);
    }

    private function hasProjectHistory(int $userId): bool
    {
        return DB::table('projects')->where('owner_id', $userId)->exists()
            || DB::table('sub_projects')->where('owner_id', $userId)->exists()
            || DB::table('project_histories')->where('changed_by', $userId)->exists()
            || DB::table('milestones')->where('owner_id', $userId)->orWhere('approved_by', $userId)->exists()
            || DB::table('milestone_histories')->where('changed_by', $userId)->exists()
            || DB::table('uat_sessions')->where(fn ($query) => $query->where('tester_id', $userId)
                ->orWhere('approver_id', $userId)->orWhere('approved_by', $userId)->orWhere('exception_by', $userId))->exists()
            || DB::table('uat_cases')->where('tester_id', $userId)->exists()
            || DB::table('uat_histories')->where('actor_id', $userId)->exists()
            || DB::table('uat_results')->where('actor_id', $userId)->orWhere('tester_id', $userId)->exists()
            || DB::table('uat_evidence')->where('uploaded_by', $userId)->exists()
            || DB::table('kpi_report_snapshots')->where('generated_by', $userId)->exists();
    }

    public function destroyProject(int $project): JsonResponse
    {
        return DB::transaction(function () use ($project): JsonResponse {
            $item = DB::table('projects')->where('id', $project)
                ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->lockForUpdate()->first();
            abort_unless($item, 404);
            abort_if(DB::table('tasks')->where('project_id', $project)->exists(), 409, 'Project tidak dapat dihapus karena masih memiliki task.');
            abort_if(DB::table('sub_projects')->where('project_id', $project)->exists(), 409, 'Project tidak dapat dihapus karena masih memiliki sub-project.');
            abort_if(DB::table('milestones')->where('project_id', $project)->exists(), 409, 'Project memiliki riwayat milestone dan tidak dapat dihapus.');
            abort_if(DB::table('uat_sessions')->where('project_id', $project)->exists(), 409, 'Project memiliki riwayat UAT / Trial dan tidak dapat dihapus.');
            DB::table('project_histories')->insert(['entity_type' => 'project', 'entity_id' => $project,
                'changed_by' => request()->user()->id, 'changed_field' => 'workspace', 'old_value' => null,
                'new_value' => $item->workspace, 'reason' => 'Workspace at deletion', 'changed_at' => now('UTC')]);
            DB::table('projects')->where('id', $project)->delete();

            return response()->json(['deleted' => true]);
        });
    }

    public function destroySubProject(int $subProject): JsonResponse
    {
        return DB::transaction(function () use ($subProject): JsonResponse {
            $item = DB::table('sub_projects')->where('id', $subProject)->lockForUpdate()->first();
            abort_unless($item, 404);
            abort_unless(DB::table('projects')->where('id', $item->project_id)
                ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->exists(), 404);
            abort_if(DB::table('tasks')->where('sub_project_id', $subProject)->exists(), 409, 'Sub-project tidak dapat dihapus karena masih memiliki task.');
            abort_if(DB::table('milestones')->where('sub_project_id', $subProject)->exists(), 409, 'Sub-project memiliki riwayat milestone dan tidak dapat dihapus.');
            abort_if(DB::table('uat_sessions')->where('sub_project_id', $subProject)->exists(), 409, 'Sub-project memiliki riwayat UAT / Trial dan tidak dapat dihapus.');
            DB::table('sub_projects')->where('id', $subProject)->delete();

            return response()->json(['deleted' => true]);
        });
    }

    public function storeTask(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(DB::table('projects')->where('id', $request->input('project_id'))
            ->where('workspace', $request->attributes->get('itflow_workspace', 'it'))->exists(), 404);
        $data = $request->validate(array_merge([
            'project_id' => ['required', 'integer', 'exists:projects,id'], 'sub_project_id' => ['nullable', 'integer', 'exists:sub_projects,id'],
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['todo', 'in_progress', 'done'])], 'category' => ['required', Rule::in(['maintenance', 'development'])],
            'priority' => ['required', Rule::in(['low', 'high', 'critical', 'basic', 'great', 'epic'])],
            'assignee_id' => ['required', 'integer'], 'due_date' => ['nullable', 'date'], 'subtasks' => ['nullable', 'array'], 'subtasks.*' => ['string', 'max:255'],
        ], $this->lifecycleRules()));
        $this->validatePair($data['project_id'], $data['sub_project_id'] ?? null, $data['category'], $data['priority']);
        abort_unless(Task::allowedAssignees($user)->whereKey($data['assignee_id'])->exists(), 403);
        if ($user->role === 'it_staff') {
            $data['assignee_id'] = $user->id;
        }
        $task = DB::transaction(function () use ($data, $user) {
            $project = DB::table('projects')->where('id', $data['project_id'])->lockForUpdate()->first();
            $number = $project->next_task_number;
            DB::table('projects')->where('id', $project->id)->update(['next_task_number' => $number + 1, 'updated_at' => now()]);
            $task = new Task(['reporter_id' => $user->id, 'code' => $project->prefix.'-'.$number]);
            $task = $this->lifecycle->save($task, $data, $user);
            $taskId = $task->id;
            foreach (array_filter(array_map('trim', $data['subtasks'] ?? [])) as $title) {
                DB::table('subtasks')->insert(['task_id' => $taskId, 'title' => $title, 'is_done' => false, 'created_at' => now(), 'updated_at' => now()]);
            }

            return Task::findOrFail($taskId);
        });

        return response()->json($this->taskPayload($task), 201);
    }

    public function showTask(Request $request, int $task): JsonResponse
    {
        return response()->json($this->taskPayload(Task::query()->visibleTo($request->user())->whereKey($task)->firstOrFail()));
    }

    public function updateTask(Request $request, int $task): JsonResponse
    {
        $model = $this->allowedTask($request, $task);
        $user = $request->user();
        $data = $request->validate(array_merge(['title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'status' => [Rule::in(['todo', 'in_progress', 'done'])], 'project_id' => ['sometimes', 'required', 'integer', 'exists:projects,id'], 'sub_project_id' => ['present', 'nullable', 'integer', 'exists:sub_projects,id'], 'category' => [Rule::in(['maintenance', 'development'])], 'priority' => [Rule::in(['low', 'high', 'critical', 'basic', 'great', 'epic'])], 'assignee_id' => ['required', 'integer'], 'due_date' => ['nullable', 'date'], 'subtasks' => ['nullable', 'array'], 'subtasks.*.id' => ['nullable', 'integer'], 'subtasks.*.title' => ['required', 'string', 'max:255'], 'subtasks.*.done' => ['boolean'], 'comment' => ['nullable', 'string', 'max:5000']], $this->lifecycleRules()));
        $this->validatePair($data['project_id'] ?? $model->project_id, $data['sub_project_id'], $data['category'] ?? $model->category, $data['priority'] ?? $model->priority);
        abort_unless(Task::allowedAssignees($user)->whereKey($data['assignee_id'])->exists(), 403);
        if ($user->role === 'it_staff') {
            $data['assignee_id'] = $user->id;
        }
        DB::transaction(function () use ($model, $data, $user) {
            $this->lifecycle->save($model, $data, $user, $data['deadline_change_reason'] ?? null);
            $existingIds = [];
            foreach ($data['subtasks'] ?? [] as $sub) {
                if (! empty($sub['id'])) {
                    $existing = DB::table('subtasks')->where('task_id', $model->id)->where('id', $sub['id']);
                    abort_unless((clone $existing)->exists(), 422, 'Sub-task tidak sesuai task.');
                    $existing->update(['title' => $sub['title'], 'is_done' => (bool) ($sub['done'] ?? false), 'updated_at' => now()]);
                    $existingIds[] = $sub['id'];
                } else {
                    $existingIds[] = DB::table('subtasks')->insertGetId(['task_id' => $model->id, 'title' => $sub['title'],
                        'is_done' => (bool) ($sub['done'] ?? false), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('subtasks')->where('task_id', $model->id)->whereNotIn('id', $existingIds)->delete();
            if (trim((string) ($data['comment'] ?? '')) !== '') {
                DB::table('task_comments')->insert(['task_id' => $model->id, 'user_id' => $user->id, 'body' => trim($data['comment']), 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return response()->json($this->taskPayload($model->fresh()));
    }

    public function updateStatus(Request $request, int $task): JsonResponse
    {
        $model = $this->allowedTask($request, $task);
        $data = $request->validate([
            'status' => ['required', Rule::in(['todo', 'in_progress', 'done'])],
            'started_at' => ['prohibited'], 'completed_at' => ['prohibited'], 'original_due_date' => ['prohibited'],
        ]);
        $model = $this->lifecycle->save($model, $data, $request->user());

        return response()->json($this->taskPayload($model));
    }

    private function lifecycleRules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'completion_notes' => ['nullable', 'string', 'max:10000'],
            'blocked_reason' => ['nullable', 'string', 'max:5000'],
            'deadline_change_reason' => ['nullable', 'string', 'max:5000'],
            'started_at' => ['prohibited'], 'completed_at' => ['prohibited'], 'original_due_date' => ['prohibited'],
        ];
    }

    public function destroyTask(Request $request, int $task): JsonResponse
    {
        $model = $this->allowedTask($request, $task);
        abort_if(DB::table('milestone_task')->where('task_id', $model->id)->exists(), 409, 'Task pendukung milestone tidak dapat dihapus.');
        abort_if(DB::table('uat_cases')->where('linked_task_id', $model->id)->exists(), 409, 'Task terkait UAT / Trial tidak dapat dihapus.');
        DB::transaction(function () use ($model, $request): void {
            DB::table('task_histories')->insert(['task_id' => $model->id, 'changed_by' => $request->user()->id,
                'changed_field' => 'workspace', 'old_value' => null,
                'new_value' => $request->attributes->get('itflow_workspace'),
                'reason' => 'Workspace at deletion', 'changed_at' => now('UTC')]);
            $model->delete();
        });

        return response()->json(['deleted' => true]);
    }

    private function validatePair(int $projectId, ?int $subProjectId, string $category, string $priority): void
    {
        abort_unless(DB::table('projects')->where('id', $projectId)
            ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->exists(), 404);
        if ($subProjectId !== null) {
            abort_unless(DB::table('sub_projects')->where('id', $subProjectId)->where('project_id', $projectId)->exists(), 422, 'Sub-project tidak sesuai project.');
        }
        $valid = $category === 'maintenance' ? ['low', 'high', 'critical'] : ['basic', 'great', 'epic'];
        abort_unless(in_array($priority, $valid, true), 422, 'Level tidak sesuai kategori.');
    }
}
