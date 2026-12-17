<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformTenant extends Model
{
    protected $table = 'tenants';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['provisioning_state' => 'array'];
    }
}
