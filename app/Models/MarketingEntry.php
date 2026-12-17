<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class MarketingEntry extends Model
{
    protected $table = 'marketing_content';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
