<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['managed_job_workflows', 'dispatches', 'dispatch_allocations', 'dispatch_acknowledgements', 'stock_balances', 'stock_reservations', 'stock_events', 'stock_movements', 'custody_balances', 'document_numbers', 'document_sequences', 'discrepancies', 'vendor_receipt_reports'] as $t) {
            if (! Schema::hasTable($t)) {
                throw new RuntimeException('Missing dispatch prerequisite: '.$t);
            }
        }
        Schema::create('managed_dispatch_workflows', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('dispatch_id');
            $t->unsignedBigInteger('created_by');
            $t->timestamps(6);
            $t->unique(['tenant_id', 'dispatch_id'], 'managed_dispatch_unique');
            $t->foreign(['tenant_id', 'dispatch_id'], 'managed_dispatch_fk')->references(['tenant_id', 'id'])->on('dispatches');
            $t->foreign(['tenant_id', 'created_by'], 'managed_dispatch_maker')->references(['tenant_id', 'id'])->on('tenant_memberships');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only dispatch migration. Restore a verified backup.');
    }
};
