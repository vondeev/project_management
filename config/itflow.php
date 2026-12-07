<?php

return [
<<<<<<< HEAD
    'cross_team_reader_id' => env('ITFLOW_CROSS_TEAM_READER_ID'),
    'export_reader_id' => env('ITFLOW_EXPORT_READER_ID'),
=======
    'project_health_at_risk_threshold' => (float) env('ITFLOW_PROJECT_HEALTH_AT_RISK_THRESHOLD', 10),
    'kpi' => [
        'max_rows' => 10000,
        'max_days' => (int) env('ITFLOW_KPI_MAX_DAYS', 3660),
        'targets' => [
            'task_completion' => ['operator' => '>=', 'value' => 90, 'label' => 'Draft target'],
            'on_time_delivery' => ['operator' => '>=', 'value' => 90, 'label' => 'Draft target'],
            'overdue_task' => ['operator' => '<=', 'value' => 5, 'label' => 'Draft target'],
            'project_on_track' => ['operator' => '>=', 'value' => 90, 'label' => 'Draft target'],
            'milestone_on_time' => ['operator' => '>=', 'value' => 90, 'label' => 'Draft target'],
            'uat_completion' => ['operator' => '=', 'value' => 100, 'label' => 'Draft target'],
        ],
    ],
>>>>>>> 4f385b7f78d79c9783338c12e84910f6ee031aed
];
