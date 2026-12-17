<?php

return [
    'enabled' => (bool) env('JW_AUTH_ENABLED', false),
    'registration' => (bool) env('JW_AUTH_REGISTRATION', false),
    'session_hours' => 12,
    'mfa_minutes' => 15,
    'demo_mfa_code' => env('JW_DEMO_MFA_CODE'),
];
