<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class ProjectHealthCalculator
{
    public function calculate(array $project, array $tasks, array $milestones, CarbonImmutable $cutoff, bool $manager = true): array
    {
        $today = $cutoff->setTimezone(config('app.timezone'))->startOfDay();
        $tasks = collect($tasks);
        $milestones = collect($milestones);
        $total = $tasks->count();
        $done = $tasks->where('status', 'done')->count();
        $weighted = $milestones->isNotEmpty();
        $actual = $total > 0 ? 100 * $done / $total : null;
        $planned = null;
        $unfinished = $manager ? $project['lifecycle_status'] !== 'completed' || $done < $total : $total > 0 && $done < $total;
        if ($weighted) {
            // Archive retains commitments; only cancellation removes weight from the metric.
            $eligible = $milestones->where('status', '!=', 'cancelled');
            $weight = (float) $eligible->sum('weight');
            $achieved = (float) $eligible->filter(fn (array $milestone) => $milestone['completed_at'] !== null
                && in_array($milestone['status'], ['ready_for_review', 'completed'], true))->sum('weight');
            $actual = $weight > 0 ? 100 * $achieved / $weight : null;
            $unfinished = $manager ? $project['lifecycle_status'] !== 'completed' || $achieved < $weight : $achieved < $weight;
            $plannedWeight = 0;
            $baselineComplete = $weight > 0;
            foreach ($eligible as $milestone) {
                if (! $milestone['original_start_date'] || ! $milestone['original_due_date']) {
                    $baselineComplete = false;

                    break;
                }
                $start = CarbonImmutable::parse($milestone['original_start_date'], config('app.timezone'))->startOfDay();
                $end = CarbonImmutable::parse($milestone['original_due_date'], config('app.timezone'))->startOfDay();
                if ($start->greaterThan($end)) {
                    $baselineComplete = false;

                    break;
                }
                $days = $start->diffInDays($end) + 1;
                $elapsed = $start->diffInDays($today, false) + 1;
                $plannedWeight += (float) $milestone['weight'] * max(0, min(1, $elapsed / $days));
            }
            $planned = $baselineComplete ? 100 * $plannedWeight / $weight : null;
        } elseif ($project['original_start_date'] && $project['original_end_date'] && $project['original_start_date'] <= $project['original_end_date']) {
            $start = CarbonImmutable::parse($project['original_start_date'], config('app.timezone'))->startOfDay();
            $end = CarbonImmutable::parse($project['original_end_date'], config('app.timezone'))->startOfDay();
            $days = $start->diffInDays($end) + 1;
            $elapsed = $start->diffInDays($today, false) + 1;
            $planned = max(0, min(100, 100 * $elapsed / $days));
        }
        $variance = $actual !== null && $planned !== null ? $actual - $planned : null;
        $expired = $project['target_end_date'] && $project['target_end_date'] < $today->toDateString();
        $threshold = max(0, (float) config('itflow.project_health_at_risk_threshold', 10));
        $calculated = match (true) {
            $project['lifecycle_status'] === 'cancelled' => 'not_assessed',
            $expired && $unfinished => 'off_track',
            $variance === null => 'not_assessed',
            $variance >= 0 => 'on_track',
            $variance >= -$threshold => 'at_risk',
            default => 'off_track',
        };

        return [
            'progress' => [
                'planned' => $planned, 'actual' => $actual, 'variance' => $variance,
                'provisional' => ! $weighted, 'method' => $weighted ? 'milestone_weights' : 'task_count_provisional',
            ],
            'health' => ['calculated' => $calculated, 'effective' => $manager ? ($project['health_status'] ?? $calculated) : $calculated],
        ];
    }
}
