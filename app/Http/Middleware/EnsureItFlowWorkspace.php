<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureItFlowWorkspace
{
    public function handle(Request $request, Closure $next, string $workspace): Response
    {
        abort_unless(in_array($workspace, ['it', 'finance'], true)
            && $request->user()?->belongsToWorkspace($workspace), 403);

        $request->attributes->set('itflow_workspace', $workspace);

        $resources = [
            'project' => 'projects', 'subProject' => 'sub_projects', 'task' => 'tasks',
            'milestone' => 'milestones', 'uat' => 'uat_sessions', 'case' => 'uat_cases',
            'evidence' => 'uat_evidence', 'snapshot' => 'kpi_report_snapshots',
        ];
        foreach ($resources as $parameter => $table) {
            if ($request->route($parameter) !== null) {
                abort_unless($this->resourceWorkspace($table, $request->route($parameter)) === $workspace, 404);
            }
        }

        foreach (['project_id' => 'projects', 'sub_project_id' => 'sub_projects', 'sub_project' => 'sub_projects',
            'task_id' => 'tasks', 'task' => 'tasks',
            'linked_task_id' => 'tasks', 'milestone_id' => 'milestones', 'case_id' => 'uat_cases',
            'snapshot_id' => 'kpi_report_snapshots'] as $field => $table) {
            $id = $request->input($field);
            if (is_scalar($id) && ctype_digit((string) $id)) {
                $owner = $this->resourceWorkspace($table, $id);
                abort_if($owner !== null && $owner !== $workspace, 404);
            }
        }

        foreach ((array) $request->input('tasks', []) as $task) {
            if (is_array($task) && isset($task['id']) && is_scalar($task['id'])) {
                $owner = $this->resourceWorkspace('tasks', $task['id']);
                abort_if($owner !== null && $owner !== $workspace, 404);
            }
        }

        if ($request->filled('project') && is_scalar($request->input('project'))) {
            $column = $request->is('board/api/export', 'finance/board/api/export') ? 'prefix' : 'id';
            $owner = DB::table('projects')->where($column, $request->input('project'))->value('workspace');
            abort_if($owner !== null && $owner !== $workspace, 404);
        }

        return $next($request);
    }

    private function resourceWorkspace(string $table, mixed $id): ?string
    {
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }
        $query = DB::table($table)->where($table.'.id', $id);
        if (in_array($table, ['projects', 'kpi_report_snapshots'], true)) {
            return $query->value('workspace');
        }
        if (in_array($table, ['uat_cases', 'uat_evidence'], true)) {
            $query->join('uat_sessions', 'uat_sessions.id', '=', $table.'.uat_id');
            $table = 'uat_sessions';
        }

        return $query->join('projects', 'projects.id', '=', $table.'.project_id')->value('projects.workspace');
    }
}
