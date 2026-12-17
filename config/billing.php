<?php

return ['enabled' => (bool) env('JW_BILLING_ENABLED', false), 'write_mfa_minutes' => 15, 'max_lines' => 100, 'max_approval_amount' => env('JW_BILLING_APPROVAL_LIMIT', '1000000.00')];
