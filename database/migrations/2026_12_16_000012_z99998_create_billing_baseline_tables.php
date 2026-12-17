<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The billing and settlement extension migrations use tenant-scoped
        // composite foreign keys. Add the referenced keys to legacy tables
        // before those extensions are created.
        foreach (['job_revision_lines', 'vendors', 'vendor_memberships', 'sites', 'legal_entities'] as $tableName) {
            $indexName = $tableName.'_tenant_id_id_unique';

            if (Schema::hasTable($tableName) && ! Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->unique(['tenant_id', 'id'], $indexName);
                });
            }
        }

        if (! Schema::hasTable('billing_eligibilities')) {
            Schema::create('billing_eligibilities', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('job_revision_line_id');
                $table->string('source_type', 32);
                $table->unsignedBigInteger('source_id');
                $table->string('billing_basis', 32);
                $table->unsignedBigInteger('billing_uom_id');
                $table->decimal('quantity', 20, 6);
                $table->decimal('unit_rate', 20, 8);
                $table->string('currency', 3)->default('INR');
                $table->decimal('eligible_amount', 20, 4);
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'be_tenant_id');
                $table->unique(['tenant_id', 'job_revision_line_id', 'source_type', 'source_id', 'billing_basis'], 'be_source_unique');
                $table->index(['tenant_id', 'job_revision_line_id'], 'be_line_index');
                $table->foreign(['tenant_id', 'job_revision_line_id'], 'be_line_fk')
                    ->references(['tenant_id', 'id'])->on('job_revision_lines')->restrictOnDelete();
                $table->foreign(['tenant_id', 'billing_uom_id'], 'be_uom_fk')
                    ->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
                $table->foreign(['tenant_id', 'reversal_of_id'], 'be_reversal_fk')
                    ->references(['tenant_id', 'id'])->on('billing_eligibilities')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('vendor_invoices')) {
            Schema::create('vendor_invoices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('vendor_id');
                $table->unsignedBigInteger('legal_entity_id');
                $table->string('invoice_ref', 120);
                $table->string('normalized_ref', 120);
                $table->date('invoice_date');
                $table->string('currency', 3)->default('INR');
                $table->decimal('net_amount', 20, 4)->default(0);
                $table->decimal('tax_amount', 20, 4)->default(0);
                $table->decimal('gross_amount', 20, 4)->default(0);
                $table->string('status', 32)->default('draft');
                $table->unsignedInteger('row_version')->default(1);
                $table->timestamp('submitted_at', 6)->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'vi_tenant_id');
                $table->unique(['tenant_id', 'vendor_id', 'legal_entity_id', 'normalized_ref'], 'vi_reference_unique');
                $table->index(['tenant_id', 'vendor_id', 'legal_entity_id', 'status'], 'vi_scope_index');
                $table->foreign(['tenant_id', 'vendor_id'], 'vi_vendor_fk')
                    ->references(['tenant_id', 'id'])->on('vendors')->restrictOnDelete();
                $table->foreign(['tenant_id', 'legal_entity_id'], 'vi_entity_fk')
                    ->references(['tenant_id', 'id'])->on('legal_entities')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_lines')) {
            Schema::create('invoice_lines', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('invoice_id');
                $table->unsignedBigInteger('job_revision_line_id');
                $table->unsignedBigInteger('billing_uom_id');
                $table->decimal('quantity', 20, 6);
                $table->decimal('unit_rate', 20, 8);
                $table->decimal('net_amount', 20, 4);
                $table->decimal('tax_amount', 20, 4);
                $table->json('tax_snapshot');
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'il_tenant_id');
                $table->index(['tenant_id', 'invoice_id'], 'il_invoice_index');
                $table->foreign(['tenant_id', 'invoice_id'], 'il_invoice_fk')
                    ->references(['tenant_id', 'id'])->on('vendor_invoices')->restrictOnDelete();
                $table->foreign(['tenant_id', 'job_revision_line_id'], 'il_line_fk')
                    ->references(['tenant_id', 'id'])->on('job_revision_lines')->restrictOnDelete();
                $table->foreign(['tenant_id', 'billing_uom_id'], 'il_uom_fk')
                    ->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_matches')) {
            Schema::create('invoice_matches', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('invoice_line_id');
                $table->unsignedBigInteger('eligibility_id');
                $table->decimal('claimed_qty', 20, 6);
                $table->decimal('expected_amount', 20, 4);
                $table->decimal('claimed_amount', 20, 4);
                $table->string('variance_reason', 500)->nullable();
                $table->string('status', 32)->default('matched');
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'im_tenant_id');
                $table->unique(['tenant_id', 'invoice_line_id'], 'im_line_unique');
                $table->index(['tenant_id', 'eligibility_id', 'status'], 'im_eligibility_index');
                $table->foreign(['tenant_id', 'invoice_line_id'], 'im_line_fk')
                    ->references(['tenant_id', 'id'])->on('invoice_lines')->restrictOnDelete();
                $table->foreign(['tenant_id', 'eligibility_id'], 'im_eligibility_fk')
                    ->references(['tenant_id', 'id'])->on('billing_eligibilities')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_approvals')) {
            Schema::create('invoice_approvals', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('match_id');
                $table->unsignedBigInteger('approved_by');
                $table->decimal('approved_qty', 20, 6);
                $table->decimal('net_amount', 20, 4);
                $table->decimal('tax_amount', 20, 4);
                $table->timestamp('approved_at', 6);
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'ia_tenant_id');
                $table->unique(['tenant_id', 'match_id'], 'ia_match_unique');
                $table->foreign(['tenant_id', 'match_id'], 'ia_match_fk')
                    ->references(['tenant_id', 'id'])->on('invoice_matches')->restrictOnDelete();
                $table->foreign(['tenant_id', 'approved_by'], 'ia_approver_fk')
                    ->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
                $table->foreign(['tenant_id', 'reversal_of_id'], 'ia_reversal_fk')
                    ->references(['tenant_id', 'id'])->on('invoice_approvals')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_disputes')) {
            Schema::create('invoice_disputes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('invoice_line_id');
                $table->unsignedBigInteger('owner_id');
                $table->decimal('amount', 20, 4);
                $table->string('reason', 500);
                $table->string('status', 32)->default('open');
                $table->timestamp('resolved_at', 6)->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'id_tenant_id');
                $table->index(['tenant_id', 'invoice_line_id', 'status'], 'id_line_status_index');
                $table->foreign(['tenant_id', 'invoice_line_id'], 'id_line_fk')
                    ->references(['tenant_id', 'id'])->on('invoice_lines')->restrictOnDelete();
                $table->foreign(['tenant_id', 'owner_id'], 'id_owner_fk')
                    ->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_credits')) {
            Schema::create('invoice_credits', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('approval_id');
                $table->string('credit_ref', 120);
                $table->decimal('net_amount', 20, 4);
                $table->decimal('tax_amount', 20, 4);
                $table->unsignedBigInteger('approved_by');
                $table->date('effective_on');
                $table->string('reason', 500);
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'ic_tenant_id');
                $table->unique(['tenant_id', 'credit_ref'], 'ic_reference_unique');
                $table->index(['tenant_id', 'approval_id'], 'ic_approval_index');
                $table->foreign(['tenant_id', 'approval_id'], 'ic_approval_fk')
                    ->references(['tenant_id', 'id'])->on('invoice_approvals')->restrictOnDelete();
                $table->foreign(['tenant_id', 'approved_by'], 'ic_approver_fk')
                    ->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
                $table->foreign(['tenant_id', 'reversal_of_id'], 'ic_reversal_fk')
                    ->references(['tenant_id', 'id'])->on('invoice_credits')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('vendor_payments')) {
            Schema::create('vendor_payments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('vendor_id');
                $table->unsignedBigInteger('legal_entity_id');
                $table->string('external_ref', 120);
                $table->date('paid_on');
                $table->string('currency', 3)->default('INR');
                $table->decimal('amount', 20, 4);
                $table->unsignedBigInteger('recorded_by');
                $table->string('reason', 500);
                $table->string('status', 32)->default('posted');
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'vp_tenant_id');
                $table->unique(['tenant_id', 'vendor_id', 'legal_entity_id', 'external_ref'], 'vp_reference_unique');
                $table->index(['tenant_id', 'vendor_id', 'legal_entity_id', 'status'], 'vp_scope_index');
                $table->foreign(['tenant_id', 'vendor_id'], 'vp_vendor_fk')
                    ->references(['tenant_id', 'id'])->on('vendors')->restrictOnDelete();
                $table->foreign(['tenant_id', 'legal_entity_id'], 'vp_entity_fk')
                    ->references(['tenant_id', 'id'])->on('legal_entities')->restrictOnDelete();
                $table->foreign(['tenant_id', 'recorded_by'], 'vp_recorder_fk')
                    ->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
                $table->foreign(['tenant_id', 'reversal_of_id'], 'vp_reversal_fk')
                    ->references(['tenant_id', 'id'])->on('vendor_payments')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('payment_allocations')) {
            Schema::create('payment_allocations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('payment_id');
                $table->unsignedBigInteger('invoice_id');
                $table->decimal('amount', 20, 4);
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->timestamps(6);
                $table->unique(['tenant_id', 'id'], 'pa_tenant_id');
                $table->unique(['tenant_id', 'payment_id', 'invoice_id'], 'pa_payment_invoice_unique');
                $table->index(['tenant_id', 'invoice_id'], 'pa_invoice_index');
                $table->foreign(['tenant_id', 'payment_id'], 'pa_payment_fk')
                    ->references(['tenant_id', 'id'])->on('vendor_payments')->restrictOnDelete();
                $table->foreign(['tenant_id', 'invoice_id'], 'pa_invoice_fk')
                    ->references(['tenant_id', 'id'])->on('vendor_invoices')->restrictOnDelete();
                $table->foreign(['tenant_id', 'reversal_of_id'], 'pa_reversal_fk')
                    ->references(['tenant_id', 'id'])->on('payment_allocations')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('The billing baseline migration is forward-only. Restore a verified backup instead.');
    }
};
