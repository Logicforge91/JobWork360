<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformSubscription extends Model
{
    protected $table = 'subscriptions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['entitlement_snapshot' => 'array', 'start_at' => 'immutable_datetime', 'end_at' => 'immutable_datetime'];
    }
}
