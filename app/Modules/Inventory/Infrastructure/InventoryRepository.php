<?php

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Support\Facades\DB;

final class InventoryRepository
{
    public function __construct(private WorkspaceAccess $access) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function sites(object $w): array
    {
        return $this->access->sites($w)->pluck('id')->all();
    }

    public function physical(object $w)
    {
        return $this->q($w, 'stock_locations')->whereIn('site_id', $this->sites($w))->where('bucket', 'warehouse_available')->whereNotNull('warehouse_id')->whereNull('vendor_id');
    }

    public function warehouses(object $w)
    {
        return $this->q($w, 'warehouses')->whereIn('site_id', $this->sites($w))->where('status', 'active');
    }

    public function balances(object $w)
    {
        return $this->q($w, 'stock_balances')->whereIn('location_id', $this->physical($w)->select('id'));
    }

    public function ledger(object $w)
    {
        $ids = $this->q($w, 'stock_locations')->whereIn('site_id', $this->sites($w))->select('id');

        return $this->q($w, 'stock_movements')->whereIn('from_location_id', clone $ids)->whereIn('to_location_id', $ids);
    }

    public function choices(object $w, string $table)
    {
        return $this->q($w, $table)->where('status', 'active')->orderBy('id')->limit(1000)->get();
    }
}
