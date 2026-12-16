<?php

return [
    'enabled' => (bool) env('JW_PLATFORM_ENABLED', false),
    'write_mfa_minutes' => 15,
    'roles' => [
        'super_admin' => ['read', 'tenant.manage', 'plan.manage', 'subscription.manage', 'audit.read'],
        'platform_viewer' => ['read'],
        'billing_operator' => ['read', 'plan.manage', 'subscription.manage'],
    ],
];
