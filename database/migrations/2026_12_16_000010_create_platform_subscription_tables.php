<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->string('code', 32)->primary();
            $table->unsignedInteger('version')->default(1);
            $table->string('name', 160);
            $table->decimal('monthly_price', 12, 3);
            $table->string('currency', 8)->default('INR');
            $table->longText('features');
            $table->longText('limits_json');
            $table->string('status', 32)->default('active');
            $table->timestamps();
        });

        Schema::create('platform_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('plan_code', 32);
            $table->unsignedInteger('plan_version')->default(1);
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('plan_code')->references('code')->on('plans')->restrictOnDelete();
        });

        Schema::create('platform_audit_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('action_code', 100);
            $table->string('resource_type', 100);
            $table->unsignedBigInteger('resource_id');
            $table->char('correlation_id', 36);
            $table->timestamp('occurred_at')->useCurrent();
            $table->string('reason', 500)->nullable();
            $table->longText('before_json')->nullable();
            $table->longText('after_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_events');
        Schema::dropIfExists('platform_subscriptions');
        Schema::dropIfExists('plans');
    }
};
