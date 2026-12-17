<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['job_orders', 'job_revisions', 'job_lines', 'job_revision_lines', 'stock_reservations', 'stock_balances', 'vendor_rates', 'approval_actions', 'vendor_job_decisions', 'job_progress_events', 'dispatches', 'inventory_postings', 'idempotency_requests'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing prerequisite: '.$table);
            }
        }
        Schema::create('managed_job_workflows', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('job_id');
            $t->timestamps(6);
            $t->unique(['tenant_id', 'job_id'], 'managed_job_unique');
            $t->foreign(['tenant_id', 'job_id'], 'managed_job_order')->references(['tenant_id', 'id'])->on('job_orders');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only job workflow migration; restore a verified backup.');
    }
};
