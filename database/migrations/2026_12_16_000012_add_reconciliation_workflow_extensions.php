<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['managed_receipt_workflows', 'managed_qc_results', 'managed_qc_actions', 'managed_job_workflows', 'managed_dispatch_workflows', 'dispatch_allocations', 'custody_balances', 'stock_movements', 'discrepancies', 'material_dispositions', 'job_closures', 'tenant_memberships'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing reconciliation prerequisite: '.$table);
            }
        }
        Schema::create('managed_reconciliation_actions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('job_id');
            $t->unsignedBigInteger('allocation_id');
            $t->unsignedBigInteger('discrepancy_id')->nullable();
            $t->unsignedBigInteger('source_location_id');
            $t->string('action_code', 32);
            $t->decimal('quantity', 20, 6);
            $t->string('status', 32)->default('proposed');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('event_id')->nullable();
            $t->unsignedBigInteger('disposition_id')->nullable();
            $t->json('source_snapshot');
            $t->string('source_hash', 64);
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->timestamps(6);
            $t->unique(['tenant_id', 'id'], 'mra_tenant_id');
            $t->index(['tenant_id', 'job_id', 'status'], 'mra_job_status');
            $t->index(['tenant_id', 'allocation_id', 'status'], 'mra_allocation_status');
            foreach (['job_id' => 'job_orders', 'allocation_id' => 'dispatch_allocations', 'discrepancy_id' => 'discrepancies', 'source_location_id' => 'stock_locations', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships', 'event_id' => 'stock_events', 'disposition_id' => 'material_dispositions'] as $key => $target) {
                $t->foreign(['tenant_id', $key], 'mra_'.$key)->references(['tenant_id', 'id'])->on($target);
            }
        });
        Schema::create('managed_job_closure_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('job_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('closure_id')->nullable();
            $t->string('status', 32)->default('submitted');
            $t->unsignedInteger('job_version');
            $t->unsignedInteger('row_version')->default(1);
            $t->json('snapshot');
            $t->string('snapshot_hash', 64);
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->timestamps(6);
            $t->unique(['tenant_id', 'id'], 'mjc_tenant_id');
            $t->index(['tenant_id', 'job_id', 'status'], 'mjc_job_status');
            foreach (['job_id' => 'job_orders', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships', 'closure_id' => 'job_closures'] as $key => $target) {
                $t->foreign(['tenant_id', $key], 'mjc_'.$key)->references(['tenant_id', 'id'])->on($target);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only reconciliation migration. Restore a verified backup.');
    }
};
