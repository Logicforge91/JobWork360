<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('membership_id')->nullable();
            $table->unsignedBigInteger('site_id')->nullable();
            $table->string('action_code', 100);
            $table->string('resource_type', 100);
            $table->unsignedBigInteger('resource_id');
            $table->char('correlation_id', 36);
            $table->timestamp('occurred_at')->useCurrent();
            $table->string('reason', 500)->nullable();
            $table->longText('before_json')->nullable();
            $table->longText('after_json')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id'], 'notification_deliveries_tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('membership_id')->references('id')->on('tenant_memberships')->restrictOnDelete();
            $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete();
        });

        Schema::create('idempotency_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('membership_id');
            $table->string('operation', 100);
            $table->char('request_key', 36)->unique();
            $table->char('payload_hash', 64);
            $table->string('status', 32)->default('completed');
            $table->string('result_type', 32);
            $table->unsignedBigInteger('result_id');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('membership_id')->references('id')->on('tenant_memberships')->restrictOnDelete();
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('recipient_id');
            $table->string('channel', 32);
            $table->string('status', 32);
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('idempotency_requests');
        Schema::dropIfExists('audit_events');
    }
};
