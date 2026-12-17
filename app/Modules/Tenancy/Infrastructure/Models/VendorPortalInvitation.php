<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class VendorPortalInvitation extends Model
{
    protected $table = 'vendor_portal_invitations';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    protected $hidden = ['token_hash'];
}
