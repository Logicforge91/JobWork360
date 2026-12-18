<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['managed_job_closure_requests', 'job_closures', 'job_revision_lines', 'billing_eligibilities', 'vendor_invoices', 'invoice_lines', 'invoice_matches', 'invoice_approvals', 'invoice_disputes', 'invoice_credits', 'vendor_payments', 'payment_allocations', 'vendor_memberships'] as $name) {
            if (! Schema::hasTable($name)) {
                throw new RuntimeException('Missing billing prerequisite: '.$name);
            }
        }
        // All mutable workflow records share tenant-composite foreign keys.
        $base = fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('tenant_id'), $t->timestamps(6)];
        $fk = function (Blueprint $t, string $prefix, array $fields) {
            foreach ($fields as $key => $target) {
                $t->foreign(['tenant_id', $key], $prefix.'_'.$key)->references(['tenant_id', 'id'])->on($target);
            }
        };
        Schema::create('managed_billing_sources', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            foreach (['job_id', 'closure_id', 'line_id', 'created_by'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('eligibility_id')->nullable();
            $t->string('basis', 32);
            $t->decimal('quantity', 20, 6);
            $t->string('status', 32);
            $t->json('source_snapshot');
            $t->string('source_hash', 64);
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mbs_tid');
            $t->unique(['tenant_id', 'eligibility_id'], 'mbs_eligibility');
            $t->index(['tenant_id', 'job_id', 'line_id', 'status'], 'mbs_job_line');
            $fk($t, 'mbs', ['job_id' => 'job_orders', 'closure_id' => 'job_closures', 'line_id' => 'job_revision_lines', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships', 'eligibility_id' => 'billing_eligibilities']);
        });
        Schema::create('managed_billing_tax_rules', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('site_id');
            $t->unsignedInteger('version');
            $t->string('label', 100);
            $t->decimal('percent', 7, 4);
            $t->string('status', 32)->default('proposed');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->timestamp('approved_at', 6)->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mbt_tid');
            $t->unique(['tenant_id', 'site_id', 'version'], 'mbt_version');
            $fk($t, 'mbt', ['site_id' => 'sites', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships']);
        });
        Schema::create('managed_vendor_billing_grants', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('vendor_membership_id');
            $t->unsignedBigInteger('changed_by');
            $t->string('status', 16);
            $t->unique(['tenant_id', 'vendor_membership_id'], 'mvbg_member');
            $fk($t, 'mvbg', ['vendor_membership_id' => 'vendor_memberships', 'changed_by' => 'tenant_memberships']);
        });
        Schema::create('managed_vendor_invoices', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            foreach (['invoice_id', 'job_id', 'site_id', 'tax_rule_id', 'created_by'] as $key) {
                $t->unsignedBigInteger($key);
            }
            foreach (['submitted_by', 'matched_by', 'reviewed_by'] as $key) {
                $t->unsignedBigInteger($key)->nullable();
            }
            $t->json('tax_snapshot');
            $t->json('party_snapshot');
            $t->string('match_hash', 64)->nullable();
            $t->text('review_reason')->nullable();
            $t->unique(['tenant_id', 'invoice_id'], 'mvi_invoice');
            $t->index(['tenant_id', 'site_id', 'job_id'], 'mvi_scope');
            $fk($t, 'mvi', ['invoice_id' => 'vendor_invoices', 'job_id' => 'job_orders', 'site_id' => 'sites', 'tax_rule_id' => 'managed_billing_tax_rules', 'created_by' => 'tenant_memberships', 'submitted_by' => 'tenant_memberships', 'matched_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships']);
        });
        Schema::create('managed_invoice_lines', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('invoice_line_id');
            $t->unsignedBigInteger('eligibility_id');
            $t->unique(['tenant_id', 'invoice_line_id'], 'mil_line');
            $t->unique(['tenant_id', 'invoice_id', 'eligibility_id'], 'mil_claim');
            $fk($t, 'mil', ['invoice_id' => 'vendor_invoices', 'invoice_line_id' => 'invoice_lines', 'eligibility_id' => 'billing_eligibilities']);
        });
        Schema::create('managed_billing_notes', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            foreach (['invoice_id', 'approval_id', 'created_by'] as $key) {
                $t->unsignedBigInteger($key);
            }$t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('credit_id')->nullable();
            $t->string('kind', 32);
            $t->string('reference', 120);
            $t->date('effective_on');
            $t->decimal('net_amount', 20, 4);
            $t->decimal('tax_amount', 20, 4);
            $t->string('status', 32)->default('proposed');
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mbn_tid');
            $t->unique(['tenant_id', 'invoice_id', 'reference'], 'mbn_ref');
            $fk($t, 'mbn', ['invoice_id' => 'vendor_invoices', 'approval_id' => 'invoice_approvals', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships', 'credit_id' => 'invoice_credits']);
        });
        Schema::create('managed_billing_payments', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('payment_id')->nullable();
            $t->string('reference', 120);
            $t->date('paid_on');
            $t->decimal('amount', 20, 4);
            $t->string('status', 32)->default('proposed');
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mbp_tid');
            $t->unique(['tenant_id', 'invoice_id', 'reference'], 'mbp_ref');
            $fk($t, 'mbp', ['invoice_id' => 'vendor_invoices', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships', 'payment_id' => 'vendor_payments']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only finance migration. Restore verified backup rather than deleting financial evidence.');
    }
};
