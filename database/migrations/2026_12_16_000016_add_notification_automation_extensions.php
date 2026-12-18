<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // These base tables are required by the notification workflow. Older local
        // databases may not have received their original migration, so create the
        // compatible baseline here before adding the managed extensions.
        if (! Schema::hasTable('notification_rules')) {
            Schema::create('notification_rules', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->string('rule_code', 120);
                $t->string('trigger_code', 120);
                $t->text('timing_json');
                $t->unsignedBigInteger('recipient_role_id')->nullable();
                $t->string('channel', 32);
                $t->boolean('enabled')->default(false);
                $t->timestamps();
                $t->index(['tenant_id', 'enabled']);
                $t->unique(['tenant_id', 'id'], 'notification_rules_tenant_id');
                $t->unique(['tenant_id', 'rule_code']);
            });
        }
        if (Schema::hasTable('notification_rules') && ! collect(DB::select("SHOW INDEX FROM notification_rules WHERE Key_name = 'notification_rules_tenant_id'"))->count()) {
            Schema::table('notification_rules', function (Blueprint $t) {
                $t->unique(['tenant_id', 'id'], 'notification_rules_tenant_id');
            });
        }
        if (! Schema::hasTable('outbox_events')) {
            Schema::create('outbox_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->string('event_key', 160);
                $t->string('event_type', 120);
                $t->json('payload');
                $t->string('status', 24)->default('pending');
                $t->dateTime('available_at');
                $t->unsignedSmallInteger('attempts')->default(0);
                $t->text('last_error')->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'event_key']);
                $t->index(['status', 'available_at']);
            });
        }
        foreach (['notification_rules', 'notification_deliveries', 'outbox_events', 'tenant_memberships', 'sites', 'vendors', 'vendor_memberships', 'managed_job_workflows', 'managed_vendor_invoices', 'managed_payment_schedules', 'managed_mis_schedules'] as $name) {
            if (! Schema::hasTable($name)) {
                throw new RuntimeException('Missing notification prerequisite: '.$name);
            }
        }
        $base = fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('tenant_id'), $t->timestamps(6)];
        $fk = function (Blueprint $t, string $p, array $map) {
            foreach ($map as $k => $table) {
                $t->foreign(['tenant_id', $k], $p.'_'.$k)->references(['tenant_id', 'id'])->on($table);
            }
        };
        if (! Schema::hasTable('managed_notification_templates')) {
            Schema::create('managed_notification_templates', function (Blueprint $t) use ($base, $fk) {
                $base($t);
                $t->unsignedBigInteger('created_by');
                $t->string('name', 120);
                $t->string('subject', 160);
                $t->text('body');
                $t->unique(['tenant_id', 'id'], 'mnt_tid');
                $t->unique(['tenant_id', 'name'], 'mnt_name');
                $fk($t, 'mnt', ['created_by' => 'tenant_memberships']);
            });
        }
        if (! Schema::hasTable('managed_notification_rules')) {
            Schema::create('managed_notification_rules', function (Blueprint $t) use ($base, $fk) {
                $base($t);
                $t->unsignedBigInteger('rule_id');
                $t->unsignedBigInteger('site_id');
                $t->unsignedBigInteger('template_id');
                $t->unsignedBigInteger('created_by');
                $t->string('audience', 24);
                $t->unsignedSmallInteger('threshold');
                $t->unsignedInteger('row_version')->default(1);
                $t->unsignedBigInteger('scan_after_id')->default(0);
                $t->dateTime('next_scan_at', 6)->nullable();
                $t->string('last_error', 48)->nullable();
                $t->unique(['tenant_id', 'rule_id'], 'mnr_rule');
                $t->index(['next_scan_at', 'id'], 'mnr_due');
                $t->index(['tenant_id', 'site_id'], 'mnr_site');
                $fk($t, 'mnr', ['rule_id' => 'notification_rules', 'site_id' => 'sites', 'template_id' => 'managed_notification_templates', 'created_by' => 'tenant_memberships']);
            });
        }
        if (! Schema::hasTable('managed_notification_messages')) {
            Schema::create('managed_notification_messages', function (Blueprint $t) use ($base, $fk) {
                $base($t);
                $t->unsignedBigInteger('delivery_id');
                $t->unsignedBigInteger('site_id');
                $t->unsignedBigInteger('template_id');
                $t->unsignedBigInteger('vendor_membership_id')->nullable();
                $t->string('subject', 160);
                $t->text('body');
                $t->string('source_token', 120);
                $t->dateTime('read_at', 6)->nullable();
                $t->dateTime('claimed_at', 6)->nullable();
                $t->string('claim_token', 36)->nullable();
                $t->unique(['tenant_id', 'delivery_id'], 'mnm_delivery');
                $t->index(['tenant_id', 'site_id', 'id'], 'mnm_site');
                $t->index(['claimed_at', 'id'], 'mnm_claim');
                $fk($t, 'mnm', ['delivery_id' => 'notification_deliveries', 'site_id' => 'sites', 'template_id' => 'managed_notification_templates', 'vendor_membership_id' => 'vendor_memberships']);
            });
        }
        if (! Schema::hasTable('managed_notification_preferences')) {
            Schema::create('managed_notification_preferences', function (Blueprint $t) use ($base, $fk) {
                $base($t);
                $t->unsignedBigInteger('membership_id');
                $t->boolean('email_opt_in')->default(false);
                $t->unique(['tenant_id', 'membership_id'], 'mnp_member');
                $fk($t,'mnp',['membership_id' => 'tenant_memberships']);
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only notification migration. Preserve delivery/audit evidence; use reviewed backup recovery.');
    }
};
