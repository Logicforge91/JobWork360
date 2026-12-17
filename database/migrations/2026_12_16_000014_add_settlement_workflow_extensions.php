<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['managed_vendor_invoices', 'managed_billing_payments', 'vendor_payments', 'payment_allocations', 'tenant_memberships', 'vendors', 'legal_entities'] as $name) {
            if (! Schema::hasTable($name)) {
                throw new RuntimeException('Missing settlement prerequisite: '.$name);
            }
        }
        $base = fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('tenant_id'), $t->timestamps(6)];
        $fk = function (Blueprint $t, string $prefix, array $fields) {
            foreach ($fields as $key => $target) {
                $t->foreign(['tenant_id', $key], $prefix.'_'.$key)->references(['tenant_id', 'id'])->on($target);
            }
        };
        Schema::create('managed_settlement_requests', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            foreach (['vendor_id', 'legal_entity_id', 'created_by'] as $k) {
                $t->unsignedBigInteger($k);
            }
            foreach (['reviewed_by', 'target_payment_id', 'result_payment_id'] as $k) {
                $t->unsignedBigInteger($k)->nullable();
            }
            $t->string('action', 24);
            $t->string('record_kind', 24)->nullable();
            $t->string('external_ref', 120)->nullable();
            $t->date('effective_on');
            $t->decimal('amount', 20, 4);
            $t->string('status', 24)->default('proposed');
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'msr_tid');
            $t->unique(['tenant_id', 'vendor_id', 'legal_entity_id', 'external_ref'], 'msr_external');
            $t->index(['tenant_id', 'legal_entity_id', 'vendor_id', 'status'], 'msr_scope');
            $t->index(['tenant_id', 'target_payment_id', 'status'], 'msr_target');
            $fk($t, 'msr', ['vendor_id' => 'vendors', 'legal_entity_id' => 'legal_entities', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships', 'target_payment_id' => 'vendor_payments', 'result_payment_id' => 'vendor_payments']);
        });
        Schema::create('managed_settlement_lines', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            foreach (['request_id', 'invoice_id'] as $k) {
                $t->unsignedBigInteger($k);
            }$t->unsignedBigInteger('allocation_id')->nullable();
            $t->decimal('amount', 20, 4);
            $t->unique(['tenant_id', 'request_id', 'invoice_id'], 'msl_claim');
            $t->unique(['tenant_id', 'allocation_id'], 'msl_allocation');
            $fk($t, 'msl', ['request_id' => 'managed_settlement_requests', 'invoice_id' => 'vendor_invoices', 'allocation_id' => 'payment_allocations']);
        });
        Schema::create('managed_settlement_payment_meta', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('payment_id');
            $t->unsignedBigInteger('origin_request_id');
            $t->unsignedBigInteger('reconciliation_request_id')->nullable();
            $t->string('kind', 24);
            $t->unique(['tenant_id', 'payment_id'], 'msp_payment');
            $t->unique(['tenant_id', 'origin_request_id'], 'msp_origin');
            $t->unique(['tenant_id', 'reconciliation_request_id'], 'msp_reconciliation');
            $fk($t, 'msp', ['payment_id' => 'vendor_payments', 'origin_request_id' => 'managed_settlement_requests', 'reconciliation_request_id' => 'managed_settlement_requests']);
        });
        Schema::create('managed_payment_schedules', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedInteger('version');
            $t->date('due_on');
            $t->string('status', 24)->default('proposed');
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mps_tid');
            $t->unique(['tenant_id', 'invoice_id', 'version'], 'mps_version');
            $t->index(['tenant_id', 'invoice_id', 'status'], 'mps_status');
            $fk($t, 'mps', ['invoice_id' => 'vendor_invoices', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only settlement migration; preserve financial evidence and use reviewed backup recovery.');
    }
};
