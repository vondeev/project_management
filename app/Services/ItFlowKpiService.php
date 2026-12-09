<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ItFlowKpiService
{
    public const CALCULATION_VERSION = '1.0.0';

    private string $timezone;

    private CarbonImmutable $now;

    private array $filters;

    private array $data;

    private int $remaining;

    private int $orphanTasks;

    private int $orphanProjects;

    private string $workspace;

    private array $projectIds;

    public function report(array $input, User $actor, string $workspace = 'it'): array
    {
        abort_unless(in_array($workspace, ['it', 'finance'], true), 403);
        $this->workspace = $workspace;
        $actor = User::query()->find($actor->id);
        abort_unless($actor && $actor->is_active && $actor->canManageItflow() && $actor->belongsToWorkspace($workspace), 403);
        $this->now = CarbonImmutable::now('UTC');
        $this->timezone = config('app.timezone', 'UTC');
        $input = Validator::make($input, [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'cutoff' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('workspace', $workspace)],
            'sub_project_id' => ['nullable', 'integer', Rule::exists('sub_projects', 'id')->where(fn ($query) => $query->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace)))],
            'pic_ids' => ['sometimes', 'array', 'max:10000'],
            'pic_ids.*' => ['integer', 'distinct'],
        ])->validate();
        $start = CarbonImmutable::parse($input['start_date'], $this->timezone)->startOfDay();
        $end = CarbonImmutable::parse($input['end_date'], $this->timezone)->addDay()->startOfDay();
        $days = (int) $start->diffInDays($end);
        $maximumDays = max(1, (int) config('itflow.kpi.max_days', 366));
        if ($days > $maximumDays) {
            $this->invalid('end_date', "Reporting periods may not exceed {$maximumDays} local calendar days.");
        }
        $cutoff = isset($input['cutoff']) ? CarbonImmutable::parse($input['cutoff'])->utc() : $this->now->min($end);
        if ($cutoff->gt($this->now) || $cutoff->gt($end) || $cutoff->lt($start)) {
            $this->invalid('cutoff', 'Cutoff must be within the period and no later than now or the exclusive period end.');
        }
        $pics = array_map('intval', $input['pic_ids'] ?? []);
        sort($pics);
        if ($pics !== [] && DB::table('workspace_memberships')->where('workspace', $workspace)->whereIn('user_id', $pics)->count() !== count($pics)) {
            $this->invalid('pic_ids', 'All PIC IDs must refer to existing users.');
        }
        if (isset($input['sub_project_id'])) {
            $parent = (int) DB::table('sub_projects')->where('id', $input['sub_project_id'])
                ->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace))->value('project_id');
            if (isset($input['project_id']) && (int) $input['project_id'] !== $parent) {
                $this->invalid('sub_project_id', 'Sub-project does not belong to project.');
            }
            $input['project_id'] = $parent;
        }
        $this->filters = ['project_id' => isset($input['project_id']) ? (int) $input['project_id'] : null,
            'sub_project_id' => isset($input['sub_project_id']) ? (int) $input['sub_project_id'] : null, 'pic_ids' => $pics];
        $this->remaining = max(1, (int) config('itflow.kpi.max_rows', config('itflow.kpi_max_rows', 10000)));
        $this->load();
        $previousStart = $start->subDays($days);
        // Calendar-day offset preserves local wall time across DST instead of shifting by seconds.
        $elapsedDays = (int) $start->diffInDays($cutoff->setTimezone($this->timezone)->startOfDay());
        $localCutoff = $cutoff->setTimezone($this->timezone);
        $previousCutoff = $previousStart->addDays($elapsedDays)->setTime($localCutoff->hour, $localCutoff->minute, $localCutoff->second, $localCutoff->micro)->min($start);
        $current = $this->calculate($start, $end, $cutoff);
        $previous = $this->calculate($previousStart, $start, $previousCutoff);
        $changes = [];
        foreach ($current['kpis'] as $key => $metric) {
            $prior = $previous['kpis'][$key];
            $changes[$key] = $metric['value'] !== null && $prior['value'] !== null
                && $metric['quality']['status'] === 'complete' && $prior['quality']['status'] === 'complete'
                ? $metric['value'] - $prior['value'] : null;
        }

        return $current + ['workspace' => $workspace, 'filters' => $this->filters, 'calculation_version' => self::CALCULATION_VERSION,
            'generated_at' => $this->now->toISOString(), 'previous_period' => $previous,
            'changes' => $changes, 'change_unit' => 'percentage_points'];
    }

    private function load(): void
    {
        $this->data = [];
        $this->projectIds = array_fill_keys(DB::table('projects')->where('workspace', $this->workspace)->pluck('id')->all(), true);
        $definitions = [
            'task' => ['tasks', 'task_histories', 'task_id', ['id', 'created_at', 'status', 'project_id', 'sub_project_id', 'assignee_id', 'due_date', 'original_due_date', 'completed_at']],
            'milestone' => ['milestones', 'milestone_histories', 'milestone_id', ['id', 'created_at', 'status', 'project_id', 'sub_project_id', 'owner_id', 'due_date', 'original_due_date', 'original_start_date', 'weight', 'completed_at', 'approved_at']],
            'uat' => ['uat_sessions', 'uat_histories', 'uat_id', ['id', 'created_at', 'status', 'project_id', 'sub_project_id', 'tester_id', 'type', 'due_date', 'original_due_date', 'approved_at', 'approval_evidence']],
            'case' => ['uat_cases', 'uat_histories', 'case_id', ['id', 'created_at', 'uat_id', 'tester_id', 'status', 'archived_at', 'tested_at']],
            'project' => ['projects', 'project_histories', 'entity_id', ['id', 'created_at', 'owner_id', 'lifecycle_status', 'target_end_date', 'original_start_date', 'original_end_date', 'health_status']],
        ];
        foreach ($definitions as $kind => [$table, $historyTable, $foreign, $columns]) {
            // Do not filter mutable membership by today's values: that loses reassigned historical work.
            $query = DB::table($table)->where('created_at', '<=', $this->now->format('Y-m-d H:i:s.u'));
            if ($kind === 'project') {
                $query->where('workspace', $this->workspace);
            } elseif ($kind === 'case') {
                $query->whereIn('uat_id', array_keys($this->data['uat']));
            } else {
                $query->whereIn('project_id', array_keys($this->projectIds));
            }
            if (in_array($kind, ['task', 'milestone', 'uat'], true) && $this->filters['project_id']) {
                $projectId = $this->filters['project_id'];
                $query->where(fn ($q) => $q->where('project_id', $projectId)->orWhereIn('id', DB::table($historyTable)
                    ->select($foreign)->where('changed_field', 'project_id')
                    ->where(fn ($h) => $h->where('old_value', (string) $projectId)->orWhere('new_value', (string) $projectId))));
            }
            if ($kind === 'project' && $this->filters['project_id']) {
                $query->where('id', $this->filters['project_id']);
            }
            $rows = $this->bounded($query->orderBy('id')->select($columns));
            $historyQuery = DB::table($historyTable)->whereIn($foreign, array_column($rows, 'id'))
                ->where('changed_at', '<=', $this->now->format('Y-m-d H:i:s.u'));
            if ($kind === 'project') {
                $historyQuery->where('entity_type', 'project');
            } elseif ($kind === 'uat') {
                $historyQuery->whereNull('case_id');
            }
            $histories = $this->bounded($historyQuery->orderBy('changed_at')->orderBy('id')
                ->select(['id', $foreign, 'changed_field', 'old_value', 'new_value', 'reason', 'changed_at']));
            $grouped = [];
            foreach ($histories as $history) {
                $grouped[$history[$foreign]][] = $history;
            }
            foreach ($rows as $row) {
                $this->data[$kind][$row['id']] = new KpiHistoricalState($row, $grouped[$row['id']] ?? [], $kind, $this->now);
            }
            $this->data[$kind] ??= [];
        }
        $this->orphanTasks = (int) DB::table('task_histories')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tasks')->whereColumn('tasks.id', 'task_histories.task_id'))
            ->whereIn('task_id', DB::table('task_histories')->select('task_id')
                ->where(fn ($q) => $q->where('changed_field', 'workspace')->where('new_value', $this->workspace))
                ->orWhere(fn ($q) => $q->where('changed_field', 'project_id')->whereIn('new_value', array_keys($this->projectIds))))
            ->when($this->filters['project_id'], fn ($query) => $query->whereIn('task_id', DB::table('task_histories')
                ->select('task_id')->where('changed_field', 'project_id')
                ->where(fn ($history) => $history->where('old_value', (string) $this->filters['project_id'])->orWhere('new_value', (string) $this->filters['project_id']))))
            ->distinct()->count('task_id');
        $this->orphanProjects = (int) DB::table('project_histories')->where('entity_type', 'project')
            ->where('changed_field', 'workspace')->where('new_value', $this->workspace)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('projects')->whereColumn('projects.id', 'project_histories.entity_id'))
            ->distinct()->count('entity_id');
    }

    private function bounded(Builder $query): array
    {
        $rows = $query->limit($this->remaining + 1)->get()->map(fn ($row) => (array) $row)->all();
        if (count($rows) > $this->remaining) {
            $this->invalid('report', 'Report row budget exceeded; narrow the reporting scope or increase the configured budget.');
        }
        $this->remaining -= count($rows);

        return $rows;
    }

    private function calculate(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $cutoff): array
    {
        $keys = ['task_completion', 'on_time_delivery', 'overdue_task', 'project_on_track', 'milestone_on_time', 'uat_completion'];
        $metrics = array_fill_keys($keys, ['details' => ['numerator' => [], 'denominator' => []], 'reasons' => []]);
        $original = ['details' => ['numerator' => [], 'denominator' => []], 'reasons' => []];
        $taskStates = [];
        $milestoneStates = [];
        $asof = $cutoff->eq($end) ? $cutoff->subMicrosecond() : $cutoff;
        $beforeStart = $start->subMicrosecond();
        foreach ($this->data['task'] as $id => $history) {
            if (! $history->existsAt($asof)) {
                continue;
            }
            $snapshot = $history->snapshot(['project_id', 'sub_project_id', 'assignee_id', 'status', 'due_date', 'completed_at', 'original_due_date'], $asof);
            $row = $snapshot['values'];
            if (! in_array('project_id', $snapshot['missing'], true) && ! isset($this->projectIds[(int) $row['project_id']])) {
                continue;
            }
            $taskStates[$id] = $snapshot;
            if ($this->knownOutsideScope($snapshot, 'assignee_id')) {
                continue;
            }
            if ($this->missing($snapshot, ['project_id', 'sub_project_id', 'assignee_id'])) {
                foreach (['task_completion', 'overdue_task', 'on_time_delivery'] as $key) {
                    $this->reason($metrics[$key], 'missing_scope_history', $id);
                }

                continue;
            }
            if (! $this->matches($row, 'assignee_id')) {
                continue;
            }
            foreach (['task_completion', 'overdue_task', 'on_time_delivery'] as $key) {
                if (! $snapshot['creation_verified']) {
                    $this->reason($metrics[$key], 'missing_creation_history', $id);
                }
            }
            if ($this->missing($snapshot, ['project_id', 'sub_project_id', 'assignee_id', 'status', 'due_date'])) {
                foreach (['task_completion', 'overdue_task', 'on_time_delivery'] as $key) {
                    $this->reason($metrics[$key], 'missing_field_history', $id);
                }

                continue;
            }
            $target = $row['due_date'] && $row['due_date'] >= $start->toDateString() && $row['due_date'] < $end->toDateString();
            if (! $row['due_date']) {
                $this->reason($metrics['task_completion'], 'missing_deadline', $id);
                $this->reason($metrics['overdue_task'], 'missing_deadline', $id);
            }
            if (! $target && $history->existsAt($beforeStart)) {
                $initial = $history->snapshot(['status'], $beforeStart);
                if ($initial['missing'] !== []) {
                    $this->reason($metrics['task_completion'], 'missing_start_history', $id);
                    $this->reason($metrics['overdue_task'], 'missing_start_history', $id);
                } else {
                    $target = $initial['values']['status'] !== 'done';
                }
            }
            if ($target) {
                $this->include($metrics['task_completion'], $row, $row['status'] === 'done');
                $this->include($metrics['overdue_task'], $row, $row['status'] !== 'done' && $row['due_date'] && $cutoff->gte($this->deadline($row['due_date'])));
                if ($row['status'] === 'done' && $row['completed_at'] && $row['due_date'] && CarbonImmutable::parse($row['completed_at'], 'UTC')->gte($this->deadline($row['due_date']))) {
                    $metrics['overdue_task']['details']['completed_late'][$id] = $this->detail($row);
                }
            }
            if ($row['status'] !== 'done') {
                continue;
            }
            if (! $row['completed_at'] || in_array('completed_at', $snapshot['missing'], true)) {
                $this->reason($metrics['on_time_delivery'], 'missing_completion', $id);

                continue;
            }
            $completed = CarbonImmutable::parse($row['completed_at'], 'UTC');
            if ($completed->lt($start) || $completed->gte($end) || $completed->gt($cutoff)) {
                continue;
            }
            $deadline = $history->deadlineAt($completed);
            if (! $deadline['known'] || ! $deadline['value']) {
                $this->reason($metrics['on_time_delivery'], 'missing_completion_deadline', $id);
            } else {
                $this->include($metrics['on_time_delivery'], array_replace($row, ['due_date' => $deadline['value']]), $completed->lt($this->deadline($deadline['value'])));
            }
            if (in_array('original_due_date', $snapshot['missing'], true) || ! $row['original_due_date']) {
                $this->reason($original, 'missing_original_deadline', $id);
            } else {
                $this->include($original, $row, $completed->lt($this->deadline($row['original_due_date'])));
            }
        }
        foreach (['milestone' => 'milestone_on_time', 'uat' => 'uat_completion'] as $kind => $key) {
            foreach ($this->data[$kind] as $id => $history) {
                if (! $history->existsAt($asof)) {
                    continue;
                }
                $fields = ['project_id', 'sub_project_id', $kind === 'milestone' ? 'owner_id' : 'tester_id', 'status', 'due_date', 'original_due_date', 'approved_at'];
                $fields = array_merge($fields, $kind === 'milestone' ? ['weight', 'original_start_date', 'completed_at'] : ['approval_evidence']);
                $snapshot = $history->snapshot($fields, $asof);
                $row = $snapshot['values'];
                if (! in_array('project_id', $snapshot['missing'], true) && ! isset($this->projectIds[(int) $row['project_id']])) {
                    continue;
                }
                if ($kind === 'milestone') {
                    $milestoneStates[$id] = $snapshot;
                }
                if ($this->knownOutsideScope($snapshot, $kind === 'milestone' ? 'owner_id' : 'tester_id')) {
                    continue;
                }
                if ($this->missing($snapshot, ['project_id', 'sub_project_id', $kind === 'milestone' ? 'owner_id' : 'tester_id'])) {
                    $this->reason($metrics[$key], 'missing_scope_history', $id);

                    continue;
                }
                if (! $this->matches($row, $kind === 'milestone' ? 'owner_id' : 'tester_id')) {
                    continue;
                }
                if (! $snapshot['creation_verified']) {
                    $this->reason($metrics[$key], 'missing_creation_history', $id);
                }
                if ($this->missing($snapshot, ['project_id', 'sub_project_id', $kind === 'milestone' ? 'owner_id' : 'tester_id', 'status', 'original_due_date'])) {
                    $this->reason($metrics[$key], 'missing_field_history', $id);

                    continue;
                }
                if (! $row['original_due_date']) {
                    $this->reason($metrics[$key], 'missing_original_deadline', $id);

                    continue;
                }
                if ($row['original_due_date'] < $start->toDateString() || $row['original_due_date'] >= $end->toDateString()) {
                    continue;
                }
                if ($row['status'] === 'cancelled') {
                    if ($history->cancellationApproved($asof, $this->deadline($row['original_due_date']))) {
                        $metrics[$key]['details']['excluded_cancelled'][$id] = $this->detail($row);

                        continue;
                    }
                    $this->reason($metrics[$key], 'late_or_unaudited_cancellation', $id);
                }
                $approved = $row['approved_at'] && CarbonImmutable::parse($row['approved_at'], 'UTC')->lte($asof);
                if ($kind === 'milestone') {
                    $approvedDeadline = $history->deadlineAt($row['completed_at'] ? CarbonImmutable::parse($row['completed_at'], 'UTC')->min($asof) : $asof);
                    $success = $row['status'] === 'completed' && $approved && $row['completed_at'] && $approvedDeadline['value']
                        && $approvedDeadline['known']
                        && CarbonImmutable::parse($row['completed_at'], 'UTC')->lte($asof)
                        && CarbonImmutable::parse($row['completed_at'], 'UTC')->lt($this->deadline($approvedDeadline['value']));
                    if (! $approvedDeadline['known'] || $this->missing($snapshot, ['approved_at', 'completed_at', 'due_date']) || ! $row['due_date'] || ($row['status'] === 'completed' && (! $row['completed_at'] || ! $row['approved_at']))) {
                        $this->reason($metrics[$key], 'missing_achievement_or_approval', $id);
                    }
                } else {
                    $success = $row['status'] === 'approved' && $approved && trim((string) $row['approval_evidence']) !== '';
                    if ($this->missing($snapshot, ['approved_at', 'approval_evidence']) || ($row['status'] === 'approved' && (! $approved || trim((string) $row['approval_evidence']) === ''))) {
                        $this->reason($metrics[$key], 'missing_approval_evidence', $id);
                    }
                }
                $this->include($metrics[$key], $row, (bool) $success);
            }
        }
        $this->projects($metrics['project_on_track'], $taskStates, $milestoneStates, $asof);
        if ($this->orphanTasks > 0) {
            foreach (['task_completion', 'on_time_delivery', 'overdue_task', 'project_on_track'] as $key) {
                $metrics[$key]['reasons']['deleted_task_history_without_tombstone'] = ['count' => $this->orphanTasks];
            }
        }
        if ($this->orphanProjects > 0 && ! $this->filters['project_id']) {
            $metrics['project_on_track']['reasons']['deleted_project_history_without_tombstone'] = ['count' => $this->orphanProjects];
        }
        foreach ($metrics['on_time_delivery']['reasons'] as $reason => $items) {
            if ($reason !== 'missing_completion_deadline') {
                $original['reasons'][$reason] = $items;
            }
        }
        foreach ($metrics as $key => &$metric) {
            $metric = $this->finish($metric, $key);
        }
        unset($metric);
        $metrics['on_time_delivery']['variants'] = ['original' => $this->finish($original, 'on_time_delivery')];
        if ($metrics['on_time_delivery']['variants']['original']['quality']['status'] !== 'complete') {
            $metrics['on_time_delivery']['quality']['status'] = $metrics['on_time_delivery']['denominator'] ? 'partial' : 'unavailable';
            $metrics['on_time_delivery']['quality']['reasons'][] = ['code' => 'incomplete_original_deadline_comparison', 'count' => 1];
        }
        $metrics['on_time_delivery']['deadline_basis'] = 'revised_due_date_at_actual_completion';
        $metrics['milestone_on_time']['deadline_basis'] = 'original_due_cohort_revised_deadline_at_achievement';
        $metrics['uat_completion']['case_metrics'] = $this->cases($metrics['uat_completion']['details']['denominator'], $asof);
        if ($metrics['uat_completion']['case_metrics']['quality']['status'] !== 'complete') {
            $metrics['uat_completion']['quality']['status'] = $metrics['uat_completion']['denominator'] ? 'partial' : 'unavailable';
            $metrics['uat_completion']['quality']['reasons'][] = ['code' => 'missing_case_history',
                'count' => $metrics['uat_completion']['case_metrics']['quality']['missing_history_count']];
        }
        $metrics['project_on_track']['health_counts'] = array_fill_keys(['on_track', 'at_risk', 'off_track', 'not_assessed'], 0);
        foreach ($metrics['project_on_track']['details']['denominator'] as $project) {
            $metrics['project_on_track']['health_counts'][$project['health']['effective']]++;
        }
        $metrics['project_on_track']['scope_policy'] = 'selected_parent_project_full_descendant_health_owner_pic';
        $partial = array_filter($metrics, fn ($metric) => $metric['quality']['status'] !== 'complete');

        return ['period' => ['start_date' => $start->toDateString(), 'end_date' => $end->subDay()->toDateString(),
            'cutoff' => $cutoff->utc()->toISOString(), 'timezone' => $this->timezone],
            'provisional' => $cutoff->lt($end), 'cohort_policy' => 'full_period_due_targets_plus_known_unfinished_start_carryover',
            'kpis' => $metrics, 'quality' => ['status' => $partial === [] ? 'complete' : 'partial',
                'reasons' => array_map(fn ($metric) => $metric['quality'], $partial)]];
    }

    private function projects(array &$metric, array $tasks, array $milestones, CarbonImmutable $at): void
    {
        foreach ($this->data['project'] as $id => $history) {
            if (! $history->existsAt($at)) {
                continue;
            }
            $snapshot = $history->snapshot(['owner_id', 'lifecycle_status', 'target_end_date', 'original_start_date', 'original_end_date', 'health_status'], $at);
            $row = $snapshot['values'];
            if ($this->filters['pic_ids'] !== [] && ! in_array('owner_id', $snapshot['missing'], true)
                && ! in_array((int) $row['owner_id'], $this->filters['pic_ids'], true)) {
                continue;
            }
            if ($snapshot['missing'] !== []) {
                $this->reason($metric, 'missing_project_history', $id);
                if (! in_array('lifecycle_status', $snapshot['missing'], true) && in_array($row['lifecycle_status'], ['in_progress', 'on_hold'], true)
                    && ($this->filters['pic_ids'] === [] || (! in_array('owner_id', $snapshot['missing'], true) && in_array((int) $row['owner_id'], $this->filters['pic_ids'], true)))) {
                    $this->include($metric, $row + ['health' => ['calculated' => 'not_assessed', 'effective' => 'not_assessed']], false);
                }

                continue;
            }
            if ($this->filters['pic_ids'] !== [] && ! in_array((int) $row['owner_id'], $this->filters['pic_ids'], true)) {
                continue;
            }
            if (! in_array($row['lifecycle_status'], ['in_progress', 'on_hold'], true)) {
                if ($row['lifecycle_status'] === null) {
                    $this->reason($metric, 'missing_lifecycle', $id);
                }

                continue;
            }
            $children = array_filter($tasks, fn ($s) => (int) $s['values']['project_id'] === (int) $id);
            $weighted = array_filter($milestones, fn ($s) => (int) $s['values']['project_id'] === (int) $id);
            // Unknown membership could hide work in this project, so do not certify a historical health result.
            $unknown = array_filter(array_merge($tasks, $milestones), fn ($s) => in_array('project_id', $s['missing'], true));
            foreach (array_merge($children, $weighted) as $child) {
                if ($child['missing'] !== [] || ! $child['creation_verified']) {
                    $unknown[] = $child;
                }
            }
            if ($unknown !== []) {
                $this->reason($metric, 'missing_descendant_history', $id);
                $this->include($metric, $row + ['health' => ['calculated' => 'not_assessed', 'effective' => 'not_assessed']], false);

                continue;
            }
            foreach ($weighted as $milestoneId => &$child) {
                $m = $child['values'];
                if ($m['status'] === 'cancelled' && (! $m['original_due_date']
                    || ! $this->data['milestone'][$milestoneId]->cancellationApproved($at, $this->deadline($m['original_due_date'])))) {
                    $child['values']['status'] = 'pending';
                    $this->reason($metric, 'late_or_unaudited_cancellation', $id);
                }
            }
            unset($child);
            $result = app(ProjectHealthCalculator::class)->calculate($row, array_column($children, 'values'), array_column($weighted, 'values'), $at);
            $health = $result['health'];
            if ($health['effective'] === 'not_assessed') {
                $this->reason($metric, 'unassessed_health', $id);
            }
            $this->include($metric, $row + ['health' => $health, 'planned' => $result['progress']['planned'], 'actual' => $result['progress']['actual']], $health['effective'] === 'on_track');
        }
    }

    private function cases(array $sessions, CarbonImmutable $at): array
    {
        $ids = array_column($sessions, 'id');
        $total = $executed = $passed = $unknown = 0;
        foreach ($this->data['case'] as $history) {
            if (! $history->existsAt($at)) {
                continue;
            }
            $snapshot = $history->snapshot(['uat_id', 'status', 'archived_at', 'tested_at'], $at);
            $row = $snapshot['values'];
            if (in_array('uat_id', $snapshot['missing'], true)) {
                $unknown++;

                continue;
            }
            if (! in_array((int) $row['uat_id'], $ids, true)) {
                continue;
            }
            if ($snapshot['missing'] !== [] || ! $snapshot['creation_verified']) {
                $unknown++;

                continue;
            }
            if ($row['archived_at'] !== null) {
                continue;
            }
            $total++;
            if (in_array($row['status'], ['passed', 'failed'], true) && $row['tested_at'] && CarbonImmutable::parse($row['tested_at'], 'UTC')->lte($at)) {
                $executed++;
                $passed += $row['status'] === 'passed' ? 1 : 0;
            }
        }

        return ['total' => $total, 'executed' => $executed, 'passed' => $passed,
            'execution_completion' => ['numerator' => $executed, 'denominator' => $total, 'value' => $total ? 100 * $executed / $total : null],
            'pass_rate' => ['numerator' => $passed, 'denominator' => $executed, 'value' => $executed ? 100 * $passed / $executed : null],
            'quality' => ['status' => $unknown ? ($total ? 'partial' : 'unavailable') : 'complete', 'missing_history_count' => $unknown]];
    }

    private function matches(array $row, string $pic): bool
    {
        return isset($this->projectIds[(int) $row['project_id']])
            && (! $this->filters['project_id'] || (int) $row['project_id'] === $this->filters['project_id'])
            && (! $this->filters['sub_project_id'] || (int) $row['sub_project_id'] === $this->filters['sub_project_id'])
            && ($this->filters['pic_ids'] === [] || in_array((int) $row[$pic], $this->filters['pic_ids'], true));
    }

    private function knownOutsideScope(array $snapshot, string $pic): bool
    {
        if (! in_array('project_id', $snapshot['missing'], true)
            && ! isset($this->projectIds[(int) $snapshot['values']['project_id']])) {
            return true;
        }
        foreach (['project_id', 'sub_project_id'] as $field) {
            if ($this->filters[$field] && ! in_array($field, $snapshot['missing'], true)
                && (int) $snapshot['values'][$field] !== $this->filters[$field]) {
                return true;
            }
        }

        return $this->filters['pic_ids'] !== [] && ! in_array($pic, $snapshot['missing'], true)
            && ! in_array((int) $snapshot['values'][$pic], $this->filters['pic_ids'], true);
    }

    private function missing(array $snapshot, array $fields): bool
    {
        return array_intersect($snapshot['missing'], $fields) !== [];
    }

    private function include(array &$metric, array $row, bool $success): void
    {
        $metric['details']['denominator'][$row['id']] = $this->detail($row);
        if ($success) {
            $metric['details']['numerator'][$row['id']] = $this->detail($row);
        }
    }

    private function detail(array $row): array
    {
        return array_intersect_key($row, array_flip(['id', 'project_id', 'sub_project_id', 'assignee_id', 'owner_id', 'tester_id', 'status',
            'lifecycle_status', 'due_date', 'original_due_date', 'completed_at', 'approved_at', 'health', 'planned', 'actual']));
    }

    private function reason(array &$metric, string $reason, int $id): void
    {
        $metric['reasons'][$reason]['ids'][$id] = true;
    }

    private function finish(array $metric, string $key): array
    {
        $numerator = count($metric['details']['numerator']);
        $denominator = count($metric['details']['denominator']);
        $reasons = [];
        foreach ($metric['reasons'] as $code => $items) {
            $reasons[] = ['code' => $code, 'count' => $items['count'] ?? count($items['ids'] ?? [])];
        }
        $defaults = ['task_completion' => 95, 'on_time_delivery' => 95, 'overdue_task' => 5,
            'project_on_track' => 90, 'milestone_on_time' => 95, 'uat_completion' => 100];

        return ['numerator' => $numerator, 'denominator' => $denominator,
            'value' => $denominator ? 100 * $numerator / $denominator : null,
            'target' => config('itflow.kpi_targets.'.$key, config('itflow.kpi.targets.'.$key, ['operator' => $key === 'overdue_task' ? '<=' : '>=', 'value' => $defaults[$key]])),
            'details' => array_map('array_values', $metric['details']),
            'quality' => ['status' => $reasons === [] ? 'complete' : ($denominator ? 'partial' : 'unavailable'),
                'reasons' => $reasons, 'missing_history_count' => array_sum(array_column(array_filter($reasons, fn ($r) => str_contains($r['code'], 'history')), 'count'))]];
    }

    private function deadline(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $this->timezone)->addDay()->startOfDay();
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
