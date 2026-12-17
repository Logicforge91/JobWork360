<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformAuditEvent extends Model
{
    protected $table = 'platform_audit_events';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'before_json' => 'array',
            'after_json' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
