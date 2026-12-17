<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformAuditEvent extends Model
{
    protected $table = 'platform_audit_events';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['metadata_json' => 'array', 'occurred_at' => 'immutable_datetime'];
    }
}
