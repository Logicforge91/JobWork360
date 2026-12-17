<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

final class VendorReceiptReport extends Model
{
    protected $table = 'vendor_receipt_reports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['reported_qty' => 'decimal:6', 'expected_qty' => 'decimal:6'];
    }
}
