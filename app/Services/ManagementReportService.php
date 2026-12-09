<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManagementReportService
{
    public const PRESETS = ['today', 'this_week', 'last_week', 'last_7_days', 'mtd', 'last_month', 'ytd', 'all_time', 'custom'];

    public const LABELS = [
        'task_completion' => 'Task Completion',
        'on_time_delivery' => 'On-Time Delivery',
        'overdue_task' => 'Overdue Tasks',
        'project_on_track' => 'Projects On Track',
        'milestone_on_time' => 'Milestones On Time',
        'uat_completion' => 'UAT / Trial Completion',
    ];

    public const SECTIONS = ['tasks', 'projects', 'subprojects', 'pics', 'milestones', 'uat', 'overdue'];

    public function __construct(private KpiSnapshotService $snapshots) {}

    public function definitions(): array
    {
        $cohorts = [
            'task_completion' => ['Done target-cohort tasks at cutoff', 'Tasks due in period plus known unfinished carry-over at period start'],
            'on_time_delivery' => ['Completed before the revised deadline at completion', 'Known completed-in-period tasks with a known completion deadline'],
            'overdue_task' => ['Target-cohort tasks still open after deadline at cutoff', 'Same target cohort as Task Completion; completed-late is separate'],
            'project_on_track' => ['Eligible active parent projects with effective health On Track', 'In Progress / On Hold parent projects; full descendant health, PIC means project owner'],
            'milestone_on_time' => ['Cohort milestones achieved on time against revised deadline at achievement', 'Milestones committed by original due date in period, subject to audited cancellation policy'],
            'uat_completion' => ['Cohort sessions business-approved with approval evidence at cutoff', 'UAT / Trial sessions committed by original due date in period'],
        ];
        $definitions = [];
        foreach (self::LABELS as $key => $label) {
            $definitions[$key] = ['label' => $label, 'numerator' => $cohorts[$key][0], 'denominator' => $cohorts[$key][1],
                'unit' => 'percent', 'direction' => $key === 'overdue_task' ? 'lower' : 'higher',
                'zero_denominator' => 'N/A', 'targets' => 'Draft configurable targets, not approved company policy'];
        }

        return $definitions;
    }

    public function normalize(array $input, string $workspace = 'it'): array
    {
        abort_unless(in_array($workspace, ['it', 'finance'], true), 403);
        $data = Validator::make($input, [
            'period' => ['sometimes', Rule::in(self::PRESETS)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'cutoff' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('workspace', $workspace)],
            'sub_project_id' => ['nullable', 'integer', Rule::exists('sub_projects', 'id')->where(fn ($query) => $query->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace)))],
            'pic_ids' => ['sometimes', 'array', 'max:10000'],
            'pic_ids.*' => ['integer', 'distinct', Rule::exists('workspace_memberships', 'user_id')->where('workspace', $workspace)],
            'snapshot_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();
        if (isset($data['snapshot_id'])) {
            return ['snapshot_id' => (int) $data['snapshot_id']];
        }
        $period = $data['period'] ?? (isset($data['start_date'], $data['end_date']) ? 'custom' : 'mtd');
        $today = CarbonImmutable::today(config('app.timezone', 'UTC'));
        [$start, $end] = match ($period) {
            'today' => [$today, $today],
            'this_week' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today],
            'last_week' => [$today->subWeek()->startOfWeek(CarbonImmutable::MONDAY), $today->subWeek()->endOfWeek(CarbonImmutable::SUNDAY)],
            'last_7_days' => [$today->subDays(6), $today],
            'mtd' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'ytd' => [$today->startOfYear(), $today],
            'all_time' => [CarbonImmutable::parse($this->earliestDate($workspace), $today->timezone), $today],
            default => [isset($data['start_date']) ? CarbonImmutable::parse($data['start_date'], $today->timezone) : null,
                isset($data['end_date']) ? CarbonImmutable::parse($data['end_date'], $today->timezone) : null],
        };
        if (! $start || ! $end || $end->lt($start)) {
            throw ValidationException::withMessages(['end_date' => 'Custom periods require valid start and end dates in chronological order.']);
        }
        $max = $this->maxDays($period);
        if ($start->diffInDays($end->startOfDay()) + 1 > $max) {
            throw ValidationException::withMessages(['period' => "The requested period exceeds the supported maximum of {$max} local calendar days; it has not been truncated."]);
        }
        if (isset($data['sub_project_id'])) {
            $parent = (int) DB::table('sub_projects')->where('id', $data['sub_project_id'])
                ->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace))->value('project_id');
            if (isset($data['project_id']) && (int) $data['project_id'] !== $parent) {
                throw ValidationException::withMessages(['sub_project_id' => 'Sub-project does not belong to project.']);
            }
            $data['project_id'] = $parent;
        }
        unset($data['snapshot_id']);
        $data['period'] = $period;
        $data['start_date'] = $start->toDateString();
        $data['end_date'] = $end->toDateString();
        $data['pic_ids'] = array_map('intval', $data['pic_ids'] ?? []);
        sort($data['pic_ids']);

        return $data;
    }

    public function fullReport(array $input, User $actor, string $workspace = 'it'): array
    {
        $this->authorize($actor, $workspace);
        $normalized = $this->normalize($input, $workspace);
        $snapshot = isset($normalized['snapshot_id']) ? $this->snapshots->show($normalized['snapshot_id'], $actor, $workspace) : null;
        $report = $snapshot ? $snapshot['payload'] : $this->snapshots->report($normalized, $actor, $workspace);
        $report['definitions'] = $this->definitions();
        foreach ($report['kpis'] as $key => &$metric) {
            $metric['label'] = self::LABELS[$key];
            $metric['target_met'] = $metric['value'] !== null && $metric['quality']['status'] === 'complete'
                ? match ($metric['target']['operator'] ?? '>=') {
                    '<=' => $metric['value'] <= $metric['target']['value'],
                    '=' => abs($metric['value'] - $metric['target']['value']) < 0.0000001,
                    '>=' => $metric['value'] >= $metric['target']['value'],
                    default => null,
                } : null;
        }
        unset($metric);
        $report['snapshot'] = $snapshot ? array_intersect_key($snapshot, array_flip(['id', 'sha256', 'generated_at', 'generated_by'])) : null;
        $report['presentation'] = ['labels_basis' => 'current_lookup_not_historical',
            'facts_basis' => $snapshot ? 'immutable_snapshot_payload' : 'consistent_read_core_report',
            'period_preset' => $snapshot ? null : $normalized['period'],
            'section_scope' => 'Eligible KPI cohort rows only, not all current board records',
            'subproject_progress' => 'Not calculated: the core payload has no full descendant subproject health dataset',
            'pic_task_counts' => 'Unique union of task detail IDs per cutoff assignee, never a sum of overlapping denominators'];
        $report['sections'] = $this->sections($report);
        $report['section_counts'] = array_map('count', $report['sections']);
        $report['summary'] = [
            'task_target_count' => $report['kpis']['task_completion']['denominator'],
            'task_done_count' => $report['kpis']['task_completion']['numerator'],
            'overdue_count' => $report['kpis']['overdue_task']['numerator'],
            'completed_late_count' => count($report['kpis']['overdue_task']['details']['completed_late'] ?? []),
            'health_counts' => $report['kpis']['project_on_track']['health_counts'],
        ];
        $report['charts'] = $this->charts($report);
        $report['presentation'] += $this->labels($report['sections'], $workspace);

        return $report;
    }

    public function overview(array $input, User $actor, string $workspace = 'it'): array
    {
        $report = $this->fullReport($input, $actor, $workspace);
        unset($report['sections']);
        unset($report['presentation']['labels']['tasks'], $report['presentation']['labels']['milestones'], $report['presentation']['labels']['uat_sessions']);
        $strip = function (array $value) use (&$strip): array {
            unset($value['details']);
            foreach ($value as &$item) {
                if (is_array($item)) {
                    $item = $strip($item);
                }
            }

            return $value;
        };

        return $strip($report);
    }

    public function details(array $input, User $actor, string $workspace = 'it'): array
    {
        $this->authorize($actor, $workspace);
        $data = Validator::make($input, [
            'section' => ['sometimes', Rule::in(self::SECTIONS)],
            'metric' => ['sometimes', Rule::in(array_keys(self::LABELS))],
            'bucket' => ['sometimes', Rule::in(['numerator', 'denominator', 'completed_late'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();
        if (($data['bucket'] ?? null) === 'completed_late' && ($data['metric'] ?? null) !== 'overdue_task') {
            throw ValidationException::withMessages(['bucket' => 'Completed-late records are available only for overdue_task.']);
        }
        $report = $this->fullReport($input, $actor, $workspace);
        $section = $data['section'] ?? 'tasks';
        $metric = $data['metric'] ?? null;
        $bucket = $data['bucket'] ?? 'denominator';
        $rows = $metric ? ($report['kpis'][$metric]['details'][$bucket] ?? []) : $report['sections'][$section];
        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? 25);

        return ['snapshot_id' => $report['snapshot']['id'] ?? null, 'period' => $report['period'], 'filters' => $report['filters'],
            'section' => $metric ? null : $section, 'metric' => $metric, 'bucket' => $metric ? $bucket : null,
            'data' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'current_page' => $page,
            'per_page' => $perPage, 'total' => count($rows), 'last_page' => max(1, (int) ceil(count($rows) / $perPage)),
            'presentation' => $report['presentation'], 'quality' => $report['quality']];
    }

    public function meta(array $input, User $actor, string $workspace = 'it'): array
    {
        $this->authorize($actor, $workspace);
        $data = Validator::make($input, ['page' => ['sometimes', 'integer', 'min:1', 'max:2147483647']])->validate();
        $snapshots = DB::table('kpi_report_snapshots')->where('workspace', $workspace)
            ->select(['id', 'generated_by', 'generated_at', 'calculation_version', 'period_start', 'period_end', 'cutoff', 'filters', 'sha256'])
            ->orderByDesc('id')->paginate(20, ['*'], 'page', (int) ($data['page'] ?? 1));

        return ['presets' => self::PRESETS, 'projects' => DB::table('projects')->where('workspace', $workspace)->orderBy('name')->get(['id', 'name'])->all(),
            'sub_projects' => DB::table('sub_projects')->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace))->orderBy('name')->get(['id', 'name', 'project_id'])->all(),
            'users' => DB::table('users')->whereIn('id', DB::table('workspace_memberships')->select('user_id')->where('workspace', $workspace))->orderBy('name')->get(['id', 'name', 'is_active'])->all(),
            'snapshots' => $snapshots->toArray(), 'earliest_date' => $this->earliestDate($workspace),
            'timezone' => config('app.timezone', 'UTC'), 'max_days' => $this->maxDays('custom'),
            'max_alltime_days' => $this->maxDays('all_time'), 'definitions' => $this->definitions()];
    }

    private function authorize(User $actor, string $workspace): void
    {
        abort_unless(in_array($workspace, ['it', 'finance'], true), 403);
        $current = User::find($actor->id);
        abort_unless($current && $current->is_active && $current->canManageItflow() && $current->belongsToWorkspace($workspace), 403);
    }

    private function maxDays(string $period): int
    {
        return $period === 'all_time' ? min(max(1, (int) config('itflow.kpi.max_alltime_days', 10000)), max(1, (int) config('itflow.kpi.max_days', 366)))
            : max(1, (int) config('itflow.kpi.max_days', 366));
    }

    private function earliestDate(string $workspace): string
    {
        $dates = [];
        foreach (['tasks', 'projects', 'sub_projects', 'milestones', 'uat_sessions'] as $table) {
            $query = DB::table($table);
            $date = ($table === 'projects' ? $query->where('workspace', $workspace)
                : $query->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace)))->min('created_at');
            if ($date) {
                $dates[] = CarbonImmutable::parse($date, 'UTC')->setTimezone(config('app.timezone', 'UTC'))->toDateString();
            }
        }

        return $dates === [] ? CarbonImmutable::today(config('app.timezone', 'UTC'))->toDateString() : min($dates);
    }

    private function sections(array $report): array
    {
        $kpis = $report['kpis'];
        $tasks = [];
        foreach (['task_completion', 'overdue_task', 'on_time_delivery'] as $key) {
            foreach ($kpis[$key]['details']['denominator'] as $row) {
                // Completion-time deadline evidence must not replace the target cohort's cutoff row.
                $tasks[$row['id']] ??= $row;
            }
        }
        ksort($tasks);
        $sections = ['tasks' => array_values($tasks), 'projects' => $kpis['project_on_track']['details']['denominator'],
            'subprojects' => [], 'pics' => [], 'milestones' => $kpis['milestone_on_time']['details']['denominator'],
            'uat' => $kpis['uat_completion']['details']['denominator'], 'overdue' => $kpis['overdue_task']['details']['numerator']];
        $subs = $pics = [];
        $overdueIds = array_fill_keys(array_column($sections['overdue'], 'id'), true);
        foreach (['tasks', 'milestones', 'uat'] as $section) {
            foreach ($sections[$section] as $row) {
                $sub = $row['sub_project_id'] ?? null;
                if ($sub !== null) {
                    $subs[$sub] ??= ['id' => (int) $sub, 'project_id' => $row['project_id'], 'task_ids' => [], 'milestone_ids' => [], 'uat_ids' => [], 'planned' => null, 'actual' => null];
                    $field = match ($section) {
                        'tasks' => 'task_ids', 'milestones' => 'milestone_ids', default => 'uat_ids'
                    };
                    $subs[$sub][$field][] = $row['id'];
                }
                $pic = $row[match ($section) {
                    'tasks' => 'assignee_id', 'milestones' => 'owner_id', default => 'tester_id'
                }] ?? null;
                $picKey = $pic === null ? 'unassigned' : (string) $pic;
                $pics[$picKey] ??= ['id' => $pic === null ? null : (int) $pic, 'task_ids' => [], 'milestone_ids' => [], 'uat_ids' => [], 'done_task_count' => 0, 'overdue_task_count' => 0];
                $field = match ($section) {
                    'tasks' => 'task_ids', 'milestones' => 'milestone_ids', default => 'uat_ids'
                };
                $pics[$picKey][$field][] = $row['id'];
                if ($section === 'tasks') {
                    $pics[$picKey]['done_task_count'] += $row['status'] === 'done' ? 1 : 0;
                    $pics[$picKey]['overdue_task_count'] += isset($overdueIds[$row['id']]) ? 1 : 0;
                }
            }
        }
        foreach (['subprojects' => $subs, 'pics' => $pics] as $section => $rows) {
            foreach ($rows as $row) {
                foreach (['task', 'milestone', 'uat'] as $kind) {
                    $row[$kind.'_ids'] = array_values(array_unique($row[$kind.'_ids']));
                    $row[$kind.'_count'] = count($row[$kind.'_ids']);
                }
                $sections[$section][] = $row;
            }
        }

        return $sections;
    }

    private function charts(array $report): array
    {
        $trend = [];
        foreach (self::LABELS as $key => $label) {
            $trend[$key] = ['label' => $label, 'values' => [$report['previous_period']['kpis'][$key]['value'], $report['kpis'][$key]['value']],
                'quality' => [$report['previous_period']['kpis'][$key]['quality']['status'], $report['kpis'][$key]['quality']['status']]];
        }
        $distribution = [];
        foreach ($report['kpis']['task_completion']['details']['denominator'] as $row) {
            $distribution[$row['status']] = ($distribution[$row['status']] ?? 0) + 1;
        }

        return ['period_comparison' => ['kind' => 'two_point_period_comparison_not_daily_trend',
            'labels' => ['Previous Period', 'Current Period'], 'periods' => [$report['previous_period']['period'], $report['period']], 'series' => $trend],
            'task_distribution' => ['basis' => 'task_completion_target_cohort_at_cutoff', 'counts' => $distribution],
            'health_counts' => $report['kpis']['project_on_track']['health_counts'],
            'planned_actual' => array_map(fn ($row) => ['id' => $row['id'], 'planned' => $row['planned'] ?? null, 'actual' => $row['actual'] ?? null], $report['sections']['projects'])];
    }

    private function labels(array $sections, string $workspace): array
    {
        $ids = ['projects' => [], 'sub_projects' => [], 'users' => [], 'tasks' => [], 'milestones' => [], 'uat_sessions' => []];
        foreach (['tasks' => 'tasks', 'projects' => 'projects', 'subprojects' => 'sub_projects', 'pics' => 'users', 'milestones' => 'milestones', 'uat' => 'uat_sessions'] as $section => $table) {
            foreach ($sections[$section] as $row) {
                $ids[$table][] = $row['id'];
                foreach (['project_id' => 'projects', 'sub_project_id' => 'sub_projects', 'assignee_id' => 'users', 'owner_id' => 'users', 'tester_id' => 'users'] as $field => $related) {
                    if (isset($row[$field])) {
                        $ids[$related][] = $row[$field];
                    }
                }
            }
        }
        $labels = [];
        $nips = [];
        foreach ($ids as $table => $values) {
            $column = $table === 'tasks' ? 'title' : 'name';
            $query = DB::table($table)->whereIn('id', array_values(array_unique(array_filter($values))));
            if ($table === 'projects') {
                $query->where('workspace', $workspace);
            } elseif ($table !== 'users') {
                $query->whereIn('project_id', DB::table('projects')->select('id')->where('workspace', $workspace));
            } else {
                $query->whereIn('id', DB::table('workspace_memberships')->select('user_id')->where('workspace', $workspace));
            }
            if ($table === 'users') {
                $rows = $query->get(['id', 'name', 'nip']);
                $labels[$table] = $rows->pluck('name', 'id')->all();
                foreach ($rows as $row) {
                    $nips[$row->id] = (string) $row->nip;
                }
            } else {
                $labels[$table] = $query->pluck($column, 'id')->all();
            }
        }

        return ['labels' => $labels, 'user_nips' => $nips];
    }
}
