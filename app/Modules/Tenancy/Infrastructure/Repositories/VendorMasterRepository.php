<?php

namespace App\Modules\Tenancy\Infrastructure\Repositories;

use App\Modules\Tenancy\Infrastructure\Models\VendorMaster;
use Illuminate\Support\Facades\DB;

final class VendorMasterRepository
{
    public function query(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function vendor(object $w, string $id): VendorMaster
    {
        return VendorMaster::forTenant($w->tenant_id)->whereKey($id)->firstOrFail();
    }

    public function directory(object $w, array $f)
    {
        $q = VendorMaster::forTenant($w->tenant_id);
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['q'])) {
            $s = '%'.$f['q'].'%';
            $q->where(fn ($q) => $q->where('code', 'like', $s)->orWhere('legal_name', 'like', $s)->orWhere('display_name', 'like', $s)->orWhere('gstin', 'like', $s));
        }

        return $q->orderBy('code')->orderBy('id');
    }

    public function children(object $w, string $id, string $table)
    {
        $this->vendor($w, $id);

        return $this->query($w, $table)->where('vendor_id', $id);
    }

    public function choices(object $w, string $table)
    {
        return $this->query($w, $table)->where('status', 'active')->orderBy('id')->limit(500)->get();
    }
}
