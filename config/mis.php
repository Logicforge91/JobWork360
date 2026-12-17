<?php

return [
    'enabled' => (bool) env('JW_MIS_ENABLED', false),
    'scheduler_enabled' => (bool) env('JW_MIS_SCHEDULER_ENABLED', false),
    'write_mfa_minutes' => 15,
    'max_rows' => 500,
    'max_days' => 366,
    'max_snapshot_bytes' => 1500000,
    'retention_days' => 7,
    'max_schedules_per_membership' => 20,
    'scheduler_batch' => 20,
];
