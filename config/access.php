<?php

return [
    'enabled' => (bool) env('JW_AUTH_ENABLED', false),
    'registration' => (bool) env('JW_AUTH_REGISTRATION', false),
    'session_hours' => 12,
    'mfa_minutes' => 15,
    // Demo MFA is deliberately unavailable outside local/testing environments,
    // even if a deployment accidentally carries the variable forward.
    'demo_mfa_code' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)
        ? env('JW_DEMO_MFA_CODE')
        : null,
];
