<?php

return [
    'enabled' => (bool) env('JW_SETTLEMENT_ENABLED', false),
    'write_mfa_minutes' => 15,
    'max_approval_amount' => env('JW_SETTLEMENT_APPROVAL_LIMIT', '1000000.00'),
    'max_lines' => 50,
    'max_report_records' => 500,
];
