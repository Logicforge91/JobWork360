<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class VendorMaster extends Model
{
    protected $table = 'vendors';

    protected $guarded = ['*'];

    protected $casts = ['address_json' => 'array', 'terms_json' => 'array', 'profile_version' => 'integer'];

    public function scopeForTenant($query, int|string $tenant)
    {
        return $query->where('tenant_id', $tenant);
    }
}
