<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class MarketingEnquiry extends Model
{
    protected $fillable = ['kind', 'company', 'email', 'interest', 'message', 'consented_at'];

    protected $hidden = ['email', 'message'];

    protected function casts(): array
    {
        return ['consented_at' => 'immutable_datetime'];
    }
}
