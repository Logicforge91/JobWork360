<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('process_id')->nullable()->after('site_id');
            $table->unsignedBigInteger('created_by')->nullable()->after('document_number_id');
            $table->unsignedInteger('row_version')->default(1)->after('status');
            $table->unique(['tenant_id', 'id'], 'job_orders_tenant_id_id_unique');
            $table->foreign('process_id')->references('id')->on('processes')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('tenant_memberships')->restrictOnDelete();
        });

        Schema::table('job_revisions', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable()->after('job_id');
            $table->date('planned_dispatch')->nullable()->after('due_date');
            $table->text('notes')->nullable()->after('planned_dispatch');
            $table->text('reason')->nullable()->after('notes');
            $table->unsignedInteger('row_version')->default(1)->after('status');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');
            $table->longText('terms_snapshot')->nullable()->after('approved_by');
            $table->foreign('created_by')->references('id')->on('tenant_memberships')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('tenant_memberships')->restrictOnDelete();
        });

        Schema::table('job_lines', function (Blueprint $table): void {
            $table->unsignedInteger('line_no')->default(1)->after('job_id');
        });

        Schema::table('job_revision_lines', function (Blueprint $table): void {
            $table->decimal('base_quantity', 20, 6)->nullable()->after('quantity');
            $table->unsignedBigInteger('rate_id')->nullable()->after('base_quantity');
            $table->decimal('unit_rate', 20, 8)->nullable()->after('rate_id');
            $table->unsignedBigInteger('billing_uom_id')->nullable()->after('unit_rate');
            $table->string('billing_basis', 32)->nullable()->after('billing_uom_id');
            $table->string('currency', 3)->default('INR')->after('billing_basis');
            $table->longText('rate_snapshot')->nullable()->after('currency');
            $table->foreign('rate_id')->references('id')->on('vendor_rates')->restrictOnDelete();
            $table->foreign('billing_uom_id')->references('id')->on('uoms')->restrictOnDelete();
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_revision_line_id');
            $table->unsignedBigInteger('balance_id');
            $table->decimal('quantity', 20, 6);
            $table->string('status', 32)->default('active');
            $table->timestamp('released_at')->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('job_revision_line_id')->references('id')->on('job_revision_lines')->restrictOnDelete();
            $table->foreign('balance_id')->references('id')->on('stock_balances')->restrictOnDelete();
            $table->index(['tenant_id', 'job_revision_line_id', 'status'], 'stock_reservations_line_status_index');
        });

        Schema::create('approval_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name', 160);
            $table->string('status', 32)->default('draft');
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('target_type', 80);
            $table->unsignedBigInteger('target_id');
            $table->string('decision', 32);
            $table->string('reason', 500)->nullable();
            $table->timestamp('decided_at');
            $table->uuid('correlation_id')->unique();
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('actor_id')->references('id')->on('tenant_memberships')->restrictOnDelete();
            $table->index(['tenant_id', 'target_type', 'target_id'], 'approval_actions_target_index');
        });

        Schema::create('vendor_job_decisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('vendor_membership_id');
            $table->string('decision', 32);
            $table->string('reason', 500)->nullable();
            $table->date('proposed_due_date')->nullable();
            $table->timestamp('decided_at');
            $table->string('review_status', 32)->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('revision_id')->references('id')->on('job_revisions')->restrictOnDelete();
            $table->foreign('vendor_membership_id')->references('id')->on('vendor_memberships')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('tenant_memberships')->restrictOnDelete();
            $table->unique(['tenant_id', 'revision_id'], 'vendor_job_decisions_revision_unique');
        });

        Schema::create('job_progress_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('vendor_membership_id');
            $table->string('stage', 32);
            $table->timestamp('event_at');
            $table->date('estimated_completion')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('job_id')->references('id')->on('job_orders')->restrictOnDelete();
            $table->foreign('vendor_membership_id')->references('id')->on('vendor_memberships')->restrictOnDelete();
            $table->index(['tenant_id', 'job_id', 'event_at'], 'job_progress_job_event_index');
        });

        foreach (['job_orders', 'job_revisions', 'job_lines', 'job_revision_lines', 'stock_reservations', 'stock_balances', 'vendor_rates', 'approval_policies', 'approval_actions', 'vendor_job_decisions', 'job_progress_events', 'dispatches', 'inventory_postings'] as $table) {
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
        Schema::dropIfExists('job_progress_events');
        Schema::dropIfExists('vendor_job_decisions');
        Schema::dropIfExists('approval_actions');
        Schema::dropIfExists('approval_policies');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('managed_job_workflows');

        Schema::table('job_revision_lines', function (Blueprint $table): void {
            $table->dropForeign(['rate_id']);
            $table->dropForeign(['billing_uom_id']);
            $table->dropColumn(['base_quantity', 'rate_id', 'unit_rate', 'billing_uom_id', 'billing_basis', 'currency', 'rate_snapshot']);
        });

        Schema::table('job_revisions', function (Blueprint $table): void {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['approved_by']);
            $table->dropColumn(['created_by', 'planned_dispatch', 'notes', 'reason', 'row_version', 'approved_by', 'terms_snapshot']);
        });

        Schema::table('job_lines', function (Blueprint $table): void {
            $table->dropColumn('line_no');
        });

        Schema::table('job_orders', function (Blueprint $table): void {
            $table->dropForeign(['process_id']);
            $table->dropForeign(['created_by']);
            $table->dropUnique('job_orders_tenant_id_id_unique');
            $table->dropColumn(['process_id', 'created_by', 'row_version']);
        });
    }
};
