<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // These tenant/id keys are required by the composite references used by
        // the managed workflow migrations that follow this baseline.
        foreach ([
            ['item_batches', ['tenant_id', 'id'], 'item_batches_tenant_id_id_unique'],
            ['stock_locations', ['tenant_id', 'id'], 'stock_locations_tenant_id_id_unique'],
            ['stock_reservations', ['tenant_id', 'id'], 'stock_reservations_tenant_id_id_unique'],
            ['dispatches', ['tenant_id', 'id'], 'dispatches_tenant_id_id_unique'],
            ['dispatch_allocations', ['tenant_id', 'id'], 'dispatch_allocations_tenant_id_id_unique'],
            ['qc_templates', ['tenant_id', 'id'], 'qc_templates_tenant_id_id_unique'],
            ['document_numbers', ['tenant_id', 'id'], 'document_numbers_tenant_id_id_unique'],
        ] as [$tableName, $columns, $indexName]) {
            if (! Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                    $table->unique($columns, $indexName);
                });
            }
        }

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->string('doc_type', 64);
            $table->string('series', 64);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps(6);
            $table->foreign('tenant_id', 'doc_seq_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('legal_entity_id', 'doc_seq_entity_fk')->references('id')->on('legal_entities')->restrictOnDelete();
            $table->unique(['tenant_id', 'legal_entity_id', 'doc_type', 'series'], 'doc_seq_scope_unique');
            $table->unique(['tenant_id', 'id'], 'document_sequences_tenant_id_id_unique');
        });

        Schema::create('conversion_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->string('status', 32)->default('completed');
            $table->timestamps(6);
            $table->foreign('tenant_id', 'conversion_runs_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_id'], 'conversion_runs_job_fk')->references(['tenant_id', 'id'])->on('job_orders')->restrictOnDelete();
            $table->unique(['tenant_id', 'job_id'], 'conversion_runs_job_unique');
            $table->unique(['tenant_id', 'id'], 'conversion_runs_tenant_id_id_unique');
        });

        Schema::table('job_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('job_orders', 'closed_at')) {
                $table->dateTime('closed_at', 6)->nullable();
            }
        });

        Schema::table('job_revision_lines', function (Blueprint $table): void {
            if (! Schema::hasColumn('job_revision_lines', 'conversion_rule_id')) {
                $table->unsignedBigInteger('conversion_rule_id')->nullable();
            }
        });

        Schema::table('dispatches', function (Blueprint $table): void {
            if (! Schema::hasColumn('dispatches', 'warehouse_id')) {
                $table->unsignedBigInteger('warehouse_id')->nullable();
            }
            if (! Schema::hasColumn('dispatches', 'external_ref')) {
                $table->string('external_ref', 120)->nullable();
            }
            if (! Schema::hasColumn('dispatches', 'transporter_json')) {
                $table->longText('transporter_json')->nullable();
            }
            if (! Schema::hasColumn('dispatches', 'posted_by')) {
                $table->unsignedBigInteger('posted_by')->nullable();
            }
            if (! Schema::hasColumn('dispatches', 'document_number_id')) {
                $table->unsignedBigInteger('document_number_id')->nullable();
            }
            if (! Schema::hasColumn('dispatches', 'particulars_snapshot')) {
                $table->longText('particulars_snapshot')->nullable();
            }
            if (! Schema::hasColumn('dispatches', 'row_version')) {
                $table->unsignedInteger('row_version')->default(1);
            }
        });

        Schema::table('dispatch_allocations', function (Blueprint $table): void {
            if (! Schema::hasColumn('dispatch_allocations', 'reservation_id')) {
                $table->unsignedBigInteger('reservation_id')->nullable();
            }
            if (! Schema::hasColumn('dispatch_allocations', 'base_quantity')) {
                $table->decimal('base_quantity', 20, 6)->nullable();
            }
            if (! Schema::hasColumn('dispatch_allocations', 'factor_to_base')) {
                $table->decimal('factor_to_base', 20, 8)->nullable();
            }
            if (! Schema::hasColumn('dispatch_allocations', 'item_snapshot')) {
                $table->longText('item_snapshot')->nullable();
            }
            if (! Schema::hasColumn('dispatch_allocations', 'row_version')) {
                $table->unsignedInteger('row_version')->default(1);
            }
        });

        Schema::table('dispatch_acknowledgements', function (Blueprint $table): void {
            if (! Schema::hasColumn('dispatch_acknowledgements', 'vendor_membership_id')) {
                $table->unsignedBigInteger('vendor_membership_id')->nullable();
            }
            if (! Schema::hasColumn('dispatch_acknowledgements', 'actual_qty')) {
                $table->decimal('actual_qty', 20, 6)->nullable();
            }
            if (! Schema::hasColumn('dispatch_acknowledgements', 'actual_uom_id')) {
                $table->unsignedBigInteger('actual_uom_id')->nullable();
            }
            if (! Schema::hasColumn('dispatch_acknowledgements', 'confirmed_base_qty')) {
                $table->decimal('confirmed_base_qty', 20, 6)->nullable();
            }
            if (! Schema::hasColumn('dispatch_acknowledgements', 'acknowledged_at')) {
                $table->dateTime('acknowledged_at', 6)->nullable();
            }
            if (! Schema::hasColumn('dispatch_acknowledgements', 'reason')) {
                $table->string('reason', 500)->nullable();
            }
        });

        Schema::table('document_numbers', function (Blueprint $table): void {
            if (! Schema::hasColumn('document_numbers', 'sequence_id')) {
                $table->unsignedBigInteger('sequence_id')->nullable();
            }
            if (! Schema::hasColumn('document_numbers', 'serial_no')) {
                $table->string('serial_no', 32)->nullable();
            }
            if (! Schema::hasColumn('document_numbers', 'allocated_at')) {
                $table->dateTime('allocated_at', 6)->nullable();
            }
        });

        Schema::table('qc_templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('qc_templates', 'process_id')) {
                $table->unsignedBigInteger('process_id')->nullable();
            }
            if (! Schema::hasColumn('qc_templates', 'version')) {
                $table->unsignedInteger('version')->default(1);
            }
            if (! Schema::hasColumn('qc_templates', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable();
            }
        });

        Schema::table('stock_events', function (Blueprint $table): void {
            if (! Schema::hasColumn('stock_events', 'reversal_of_id')) {
                $table->unsignedBigInteger('reversal_of_id')->nullable();
            }
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            if (! Schema::hasColumn('stock_movements', 'dispatch_allocation_id')) {
                $table->unsignedBigInteger('dispatch_allocation_id')->nullable();
            }
        });

        Schema::create('custody_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dispatch_allocation_id');
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('batch_id');
            $table->decimal('base_quantity', 20, 6)->default(0);
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamps(6);
            $table->foreign('tenant_id', 'custody_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'dispatch_allocation_id'], 'custody_allocation_fk')->references(['tenant_id', 'id'])->on('dispatch_allocations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'location_id'], 'custody_location_fk')->references(['tenant_id', 'id'])->on('stock_locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'batch_id'], 'custody_batch_fk')->references(['tenant_id', 'id'])->on('item_batches')->restrictOnDelete();
            $table->unique(['tenant_id', 'dispatch_allocation_id', 'location_id', 'batch_id'], 'custody_balance_unique');
            $table->unique(['tenant_id', 'id'], 'custody_balances_tenant_id_id_unique');
        });

        Schema::create('discrepancies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('dispatch_allocation_id');
            $table->unsignedBigInteger('batch_id');
            $table->string('category', 48);
            $table->decimal('quantity', 20, 6);
            $table->unsignedBigInteger('uom_id');
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->dateTime('due_at', 6)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('status', 32)->default('open');
            $table->string('resolution', 500)->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamps(6);
            $table->foreign('tenant_id', 'disc_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_id'], 'disc_job_fk')->references(['tenant_id', 'id'])->on('job_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'dispatch_allocation_id'], 'disc_allocation_fk')->references(['tenant_id', 'id'])->on('dispatch_allocations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'batch_id'], 'disc_batch_fk')->references(['tenant_id', 'id'])->on('item_batches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'uom_id'], 'disc_uom_fk')->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'owner_id'], 'disc_owner_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->index(['tenant_id', 'job_id', 'status'], 'disc_job_status_index');
            $table->unique(['tenant_id', 'id'], 'discrepancies_tenant_id_id_unique');
        });

        Schema::create('return_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('dispatch_allocation_id');
            $table->unsignedBigInteger('vendor_membership_id');
            $table->decimal('quantity', 20, 6);
            $table->unsignedBigInteger('uom_id');
            $table->string('external_ref', 120)->nullable();
            $table->string('note', 500);
            $table->string('status', 32)->default('submitted');
            $table->timestamps(6);
            $table->foreign('tenant_id', 'rr_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_id'], 'rr_job_fk')->references(['tenant_id', 'id'])->on('job_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'dispatch_allocation_id'], 'rr_allocation_fk')->references(['tenant_id', 'id'])->on('dispatch_allocations')->restrictOnDelete();
            $table->foreign('vendor_membership_id', 'rr_vendor_member_fk')->references('id')->on('vendor_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'uom_id'], 'rr_uom_fk')->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
            $table->index(['tenant_id', 'job_id', 'status'], 'rr_job_status_index');
            $table->unique(['tenant_id', 'id'], 'return_requests_tenant_id_id_unique');
        });

        Schema::create('material_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('external_ref', 120)->nullable();
            $table->string('status', 32)->default('draft');
            $table->unsignedInteger('row_version')->default(1);
            $table->unsignedBigInteger('document_number_id')->nullable();
            $table->date('received_on')->nullable();
            $table->dateTime('posted_at', 6)->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id', 'mr_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_id'], 'mr_job_fk')->references(['tenant_id', 'id'])->on('job_orders')->restrictOnDelete();
            $table->foreign('warehouse_id', 'mr_warehouse_fk')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('document_number_id', 'mr_document_fk')->references('id')->on('document_numbers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'posted_by'], 'mr_poster_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->index(['tenant_id', 'job_id', 'status'], 'mr_job_status_index');
            $table->unique(['tenant_id', 'id'], 'material_receipts_tenant_id_id_unique');
        });

        Schema::create('receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('dispatch_allocation_id');
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->unsignedBigInteger('return_request_id')->nullable();
            $table->unsignedBigInteger('uom_id');
            $table->decimal('quantity', 20, 6);
            $table->decimal('base_quantity', 20, 6);
            $table->decimal('factor_to_base', 20, 8);
            $table->string('condition_code', 32);
            $table->longText('item_snapshot')->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id', 'rl_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'receipt_id'], 'rl_receipt_fk')->references(['tenant_id', 'id'])->on('material_receipts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'dispatch_allocation_id'], 'rl_allocation_fk')->references(['tenant_id', 'id'])->on('dispatch_allocations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'batch_id'], 'rl_batch_fk')->references(['tenant_id', 'id'])->on('item_batches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'return_request_id'], 'rl_return_fk')->references(['tenant_id', 'id'])->on('return_requests')->restrictOnDelete();
            $table->foreign(['tenant_id', 'uom_id'], 'rl_uom_fk')->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
            $table->unique(['tenant_id', 'id'], 'receipt_lines_tenant_id_id_unique');
            $table->index(['tenant_id', 'receipt_id'], 'rl_receipt_index');
        });

        Schema::create('qc_criteria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('template_id');
            $table->string('criterion_code', 64);
            $table->string('label', 160);
            $table->string('method', 64);
            $table->boolean('required_flag')->default(true);
            $table->timestamps(6);
            $table->foreign('tenant_id', 'qcc_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'template_id'], 'qcc_template_fk')->references(['tenant_id', 'id'])->on('qc_templates')->restrictOnDelete();
            $table->unique(['tenant_id', 'template_id', 'criterion_code'], 'qcc_template_code_unique');
            $table->unique(['tenant_id', 'id'], 'qc_criteria_tenant_id_id_unique');
        });

        Schema::create('qc_inspections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('receipt_line_id');
            $table->unsignedBigInteger('template_id');
            $table->unsignedBigInteger('inspector_id');
            $table->string('status', 32)->default('pending');
            $table->decimal('sample_qty', 20, 6);
            $table->dateTime('assigned_at', 6)->nullable();
            $table->dateTime('inspected_at', 6)->nullable();
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamps(6);
            $table->foreign('tenant_id', 'qci_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'receipt_line_id'], 'qci_line_fk')->references(['tenant_id', 'id'])->on('receipt_lines')->restrictOnDelete();
            $table->foreign(['tenant_id', 'template_id'], 'qci_template_fk')->references(['tenant_id', 'id'])->on('qc_templates')->restrictOnDelete();
            $table->foreign(['tenant_id', 'inspector_id'], 'qci_inspector_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->unique(['tenant_id', 'receipt_line_id'], 'qci_line_unique');
            $table->unique(['tenant_id', 'id'], 'qc_inspections_tenant_id_id_unique');
        });

        Schema::create('qc_measurements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('inspection_id');
            $table->unsignedBigInteger('criterion_id');
            $table->unsignedInteger('sample_no');
            $table->string('measured_text', 500)->nullable();
            $table->boolean('passed')->default(false);
            $table->dateTime('observed_at', 6)->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id', 'qcm_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'inspection_id'], 'qcm_inspection_fk')->references(['tenant_id', 'id'])->on('qc_inspections')->restrictOnDelete();
            $table->foreign(['tenant_id', 'criterion_id'], 'qcm_criterion_fk')->references(['tenant_id', 'id'])->on('qc_criteria')->restrictOnDelete();
            $table->unique(['tenant_id', 'inspection_id', 'criterion_id', 'sample_no'], 'qcm_sample_unique');
            $table->unique(['tenant_id', 'id'], 'qc_measurements_tenant_id_id_unique');
        });

        Schema::create('qc_dispositions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('inspection_id');
            $table->unsignedBigInteger('receipt_line_id');
            $table->unsignedBigInteger('event_id');
            $table->decimal('accepted_qty', 20, 6);
            $table->decimal('rejected_qty', 20, 6);
            $table->string('reason', 500);
            $table->unsignedBigInteger('approved_by');
            $table->boolean('reversal_flag')->default(false);
            $table->timestamps(6);
            $table->foreign('tenant_id', 'qcd_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'inspection_id'], 'qcd_inspection_fk')->references(['tenant_id', 'id'])->on('qc_inspections')->restrictOnDelete();
            $table->foreign(['tenant_id', 'receipt_line_id'], 'qcd_line_fk')->references(['tenant_id', 'id'])->on('receipt_lines')->restrictOnDelete();
            $table->foreign(['tenant_id', 'event_id'], 'qcd_event_fk')->references(['tenant_id', 'id'])->on('stock_events')->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by'], 'qcd_approver_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->unique(['tenant_id', 'inspection_id'], 'qcd_inspection_unique');
            $table->unique(['tenant_id', 'id'], 'qc_dispositions_tenant_id_id_unique');
        });

        Schema::create('defect_codes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code', 64);
            $table->string('description', 255);
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign('tenant_id', 'defect_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'code'], 'defect_code_unique');
            $table->unique(['tenant_id', 'id'], 'defect_codes_tenant_id_id_unique');
        });

        Schema::create('qc_rejections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('disposition_id');
            $table->unsignedBigInteger('defect_code_id');
            $table->decimal('quantity', 20, 6);
            $table->string('responsibility', 64);
            $table->string('reason', 500)->nullable();
            $table->string('status', 32)->default('open');
            $table->timestamps(6);
            $table->foreign('tenant_id', 'qcr_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'disposition_id'], 'qcr_disposition_fk')->references(['tenant_id', 'id'])->on('qc_dispositions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'defect_code_id'], 'qcr_defect_fk')->references(['tenant_id', 'id'])->on('defect_codes')->restrictOnDelete();
            $table->unique(['tenant_id', 'disposition_id'], 'qcr_disposition_unique');
            $table->unique(['tenant_id', 'id'], 'qc_rejections_tenant_id_id_unique');
        });

        Schema::create('rework_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('rejection_id');
            $table->string('action_code', 32);
            $table->decimal('quantity', 20, 6);
            $table->string('status', 32)->default('proposed');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id', 'rwo_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'rejection_id'], 'rwo_rejection_fk')->references(['tenant_id', 'id'])->on('qc_rejections')->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by'], 'rwo_approver_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'event_id'], 'rwo_event_fk')->references(['tenant_id', 'id'])->on('stock_events')->restrictOnDelete();
            $table->unique(['tenant_id', 'id'], 'rework_orders_tenant_id_id_unique');
        });

        Schema::create('material_dispositions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dispatch_allocation_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('discrepancy_id')->nullable();
            $table->string('type_code', 32);
            $table->decimal('base_quantity', 20, 6);
            $table->string('scrap_owner', 64)->nullable();
            $table->string('reason', 500);
            $table->string('status', 32)->default('proposed');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id', 'md_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'dispatch_allocation_id'], 'md_allocation_fk')->references(['tenant_id', 'id'])->on('dispatch_allocations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'batch_id'], 'md_batch_fk')->references(['tenant_id', 'id'])->on('item_batches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'location_id'], 'md_location_fk')->references(['tenant_id', 'id'])->on('stock_locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'discrepancy_id'], 'md_discrepancy_fk')->references(['tenant_id', 'id'])->on('discrepancies')->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by'], 'md_approver_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'event_id'], 'md_event_fk')->references(['tenant_id', 'id'])->on('stock_events')->restrictOnDelete();
            $table->unique(['tenant_id', 'id'], 'material_dispositions_tenant_id_id_unique');
            $table->index(['tenant_id', 'dispatch_allocation_id', 'status'], 'md_allocation_status_index');
        });

        Schema::create('job_closures', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->dateTime('snapshot_at', 6);
            $table->longText('snapshot_json');
            $table->string('decision', 32);
            $table->string('reason', 500);
            $table->unsignedBigInteger('approved_by');
            $table->timestamps(6);
            $table->foreign('tenant_id', 'jc_tenant_fk')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_id'], 'jc_job_fk')->references(['tenant_id', 'id'])->on('job_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by'], 'jc_approver_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->unique(['tenant_id', 'job_id'], 'jc_job_unique');
            $table->unique(['tenant_id', 'id'], 'job_closures_tenant_id_id_unique');
        });

        $foreign = static function (string $tableName, array|string $columns, array|string $references, string $on, string $name): void {
            if (! Schema::hasIndex($tableName, $name)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $references, $on, $name): void {
                    $table->foreign($columns, $name)->references($references)->on($on)->restrictOnDelete();
                });
            }
        };

        $foreign('job_revision_lines', 'conversion_rule_id', 'id', 'conversion_rules', 'job_revision_lines_conversion_rule_id_foreign');
        $foreign('dispatches', 'warehouse_id', 'id', 'warehouses', 'dispatches_warehouse_id_foreign');
        $foreign('dispatches', 'posted_by', 'id', 'tenant_memberships', 'dispatches_posted_by_foreign');
        $foreign('dispatches', 'document_number_id', 'id', 'document_numbers', 'dispatches_document_number_id_foreign');
        $foreign('dispatch_allocations', 'reservation_id', 'id', 'stock_reservations', 'dispatch_allocations_reservation_id_foreign');
        $foreign('dispatch_acknowledgements', 'vendor_membership_id', 'id', 'vendor_memberships', 'dispatch_acknowledgements_vendor_membership_id_foreign');
        $foreign('dispatch_acknowledgements', 'actual_uom_id', 'id', 'uoms', 'dispatch_acknowledgements_actual_uom_id_foreign');
        $foreign('document_numbers', 'sequence_id', 'id', 'document_sequences', 'document_numbers_sequence_id_foreign');
        $foreign('qc_templates', 'process_id', 'id', 'processes', 'qc_templates_process_id_foreign');
        $foreign('qc_templates', 'approved_by', 'id', 'tenant_memberships', 'qc_templates_approved_by_foreign');
        $foreign('stock_events', 'reversal_of_id', 'id', 'stock_events', 'stock_events_reversal_of_id_foreign');
        $foreign('stock_movements', ['tenant_id', 'dispatch_allocation_id'], ['tenant_id', 'id'], 'dispatch_allocations', 'stock_movements_dispatch_allocation_fk');
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only receipt/reconciliation baseline migration; restore a verified backup.');
    }
};
