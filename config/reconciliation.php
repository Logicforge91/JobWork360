<?php

return ['enabled' => (bool) env('JW_RECONCILIATION_ENABLED', false), 'write_mfa_minutes' => 15, 'max_allocations' => 1000, 'max_movements_per_allocation' => 5000];
