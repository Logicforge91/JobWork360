<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['managed_dispatch_workflows', 'return_requests', 'material_receipts', 'receipt_lines', 'qc_templates', 'qc_criteria', 'qc_inspections', 'qc_measurements', 'qc_dispositions', 'qc_rejections', 'defect_codes', 'rework_orders', 'material_dispositions', 'stock_balances', 'custody_balances', 'stock_events', 'stock_movements', 'document_numbers'] as $t) {
            if (! Schema::hasTable($t)) {
                throw new RuntimeException('Missing receipt prerequisite: '.$t);
            }
        }
        $marker = function (string $table, string $key, string $target, string $prefix, bool $maker = false, bool $snapshot = false) {
            Schema::create($table, function (Blueprint $t) use ($key, $target, $prefix, $maker, $snapshot) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->unsignedBigInteger($key);
                $t->timestamps(6);
                $t->unique(['tenant_id', $key], $prefix.'_unique');
                $t->foreign(['tenant_id', $key], $prefix.'_ref')->references(['tenant_id', 'id'])->on($target);
                if ($maker) {
                    $t->unsignedBigInteger('created_by');
                    $t->foreign(['tenant_id', 'created_by'], $prefix.'_maker')->references(['tenant_id', 'id'])->on('tenant_memberships');
                }
                if ($snapshot) {
                    $t->json('snapshot')->nullable();
                }
            });
        };
        $marker('managed_return_requests', 'return_request_id', 'return_requests', 'mrr');
        $marker('managed_receipt_workflows', 'receipt_id', 'material_receipts', 'mrw', true, true);
        $marker('managed_qc_templates', 'template_id', 'qc_templates', 'mqt', true);
        $marker('managed_qc_actions', 'rework_id', 'rework_orders', 'mqa', true, true);
        Schema::create('managed_qc_results', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('inspection_id');
            $t->decimal('accepted_qty', 20, 6);
            $t->decimal('rejected_qty', 20, 6);
            $t->unsignedBigInteger('defect_code_id')->nullable();
            $t->string('note', 500);
            $t->timestamps(6);
            $t->unique(['tenant_id', 'inspection_id'], 'mqr_unique');
            $t->foreign(['tenant_id', 'inspection_id'], 'mqr_inspection')->references(['tenant_id', 'id'])->on('qc_inspections');
            $t->foreign(['tenant_id', 'defect_code_id'], 'mqr_defect')->references(['tenant_id', 'id'])->on('defect_codes');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only receipt migration; restore a verified backup.');
    }
};
