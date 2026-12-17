<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformPlan extends Model
{
    protected $table = 'plans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['features' => 'array', 'limits_json' => 'array', 'monthly_price' => 'decimal:4'];
    }
}
