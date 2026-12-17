<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saved_report_filters')) {
            Schema::create('saved_report_filters', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->unsignedBigInteger('membership_id');
                $t->string('report_code', 40);
                $t->string('name', 120);
                $t->json('filters_json');
                $t->timestamps(6);
                $t->unique(['tenant_id', 'membership_id', 'report_code', 'name'], 'srf_name');
                $t->index(['tenant_id', 'membership_id', 'report_code'], 'srf_owner');
                $t->foreign(['tenant_id', 'membership_id'], 'srf_membership')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            });
        }
        foreach (['managed_job_workflows', 'managed_payment_schedules', 'managed_settlement_requests', 'managed_billing_sources', 'tenant_memberships', 'sites', 'job_orders'] as $name) {
            if (! Schema::hasTable($name)) {
                throw new RuntimeException('Missing MIS prerequisite: '.$name);
            }
        }
        $base = fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('tenant_id'), $t->timestamps(6)];
        $fk = function (Blueprint $t, string $prefix, array $fields) {
            foreach ($fields as $key => $target) {
                $t->foreign(['tenant_id', $key], $prefix.'_'.$key)->references(['tenant_id', 'id'])->on($target);
            }
        };
        Schema::create('managed_mis_schedules', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('membership_id');
            $t->unsignedBigInteger('site_id');
            $t->string('report_code', 40);
            $t->string('name', 120);
            $t->json('filters_json');
            $t->string('cadence', 16);
            $t->unsignedSmallInteger('lookback_days');
            $t->dateTime('next_run_at', 6);
            $t->string('status', 24)->default('active');
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mms_tid');
            $t->index(['status', 'next_run_at'], 'mms_due');
            $t->index(['tenant_id', 'membership_id', 'status'], 'mms_owner');
            $fk($t, 'mms', ['membership_id' => 'tenant_memberships', 'site_id' => 'sites']);
        });
        Schema::create('managed_mis_runs', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('schedule_id');
            $t->unsignedBigInteger('membership_id');
            $t->unsignedBigInteger('site_id');
            $t->string('report_code', 40);
            $t->dateTime('scheduled_for', 6);
            $t->json('filters_json');
            $t->longText('snapshot_json')->nullable();
            $t->string('status', 24);
            $t->string('error_code', 48)->nullable();
            $t->dateTime('expires_at', 6);
            $t->unique(['tenant_id', 'schedule_id', 'scheduled_for'], 'mmr_slot');
            $t->index(['tenant_id', 'membership_id', 'created_at'], 'mmr_owner');
            $t->index(['status', 'expires_at'], 'mmr_expiry');
            $fk($t, 'mmr', ['schedule_id' => 'managed_mis_schedules', 'membership_id' => 'tenant_memberships', 'site_id' => 'sites']);
        });
        Schema::create('managed_mis_cost_estimates', function (Blueprint $t) use ($base, $fk) {
            $base($t);
            $t->unsignedBigInteger('job_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedInteger('version');
            $t->decimal('revenue_net', 20, 4);
            $t->decimal('other_cost_net', 20, 4);
            $t->string('status', 24)->default('proposed');
            $t->text('reason');
            $t->text('review_reason')->nullable();
            $t->unsignedInteger('row_version')->default(1);
            $t->unique(['tenant_id', 'id'], 'mmc_tid');
            $t->unique(['tenant_id', 'job_id', 'version'], 'mmc_version');
            $t->index(['tenant_id', 'job_id', 'status'], 'mmc_status');
            $fk($t, 'mmc', ['job_id' => 'job_orders', 'created_by' => 'tenant_memberships', 'reviewed_by' => 'tenant_memberships']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only MIS migration. Preserve estimate and audit history; use reviewed backup recovery.');
    }
};
