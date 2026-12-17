<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Billing\Application\BillingService;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Receipts\Application\ReceiptService;
use App\Modules\Reconciliation\Application\ReconciliationService;

final class ReportCatalog
{
    public const REPORTS = [
        'jobs' => ['Job performance', 'rpt-05.operations', true, true],
        'vendors' => ['Vendor performance scorecard', 'rpt-05.operations', true, true],
        'inventory' => ['Inventory and batch ageing', 'rpt-05.inventory', false, false],
        'quality' => ['Receipt quality and rejection', 'rpt-05.quality', true, true],
        'material' => ['Material reconciliation and wastage', 'rpt-05.quality', true, true],
        'payables' => ['Accounts payable and ageing', 'rpt-05.finance', false, true],
        'margin' => ['Job estimated profitability', 'rpt-05.finance', true, true],
    ];

    public static function available(string $code): bool
    {
        return match ($code) {
            'jobs','vendors' => JobService::enabled(),
            'inventory' => (bool) config('inventory.enabled'),
            'quality' => ReceiptService::enabled(),
            'material' => ReconciliationService::enabled(),
            'payables','margin' => BillingService::enabled(),
            default => false,
        };
    }

    public static function info(string $code): array
    {
        abort_unless(isset(self::REPORTS[$code]) && self::available($code), 404);

        return self::REPORTS[$code];
    }
}
