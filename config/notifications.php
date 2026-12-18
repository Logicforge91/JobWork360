<?php

return [
    'enabled' => (bool) env('JW_NOTIFICATIONS_ENABLED', false),
    'scheduler_enabled' => (bool) env('JW_NOTIFICATIONS_SCHEDULER_ENABLED', false),
    'email_enabled' => (bool) env('JW_NOTIFICATIONS_EMAIL_ENABLED', false),
    'events_per_tick' => 25,
    'rules_per_tick' => 25,
    'rule_limit' => 100,
];
