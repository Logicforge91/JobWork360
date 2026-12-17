<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_api_credentials', function (Blueprint $t) {
            $t->unsignedBigInteger('token_id')->primary();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('membership_id');
            $t->unsignedInteger('auth_version');
            $t->timestamps();
            $t->index(['tenant_id', 'membership_id']);
        });
        Schema::create('managed_integration_messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('membership_id');
            $t->string('idempotency_key', 64);
            $t->string('reference', 120);
            $t->timestamps();
            $t->unique(['tenant_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_integration_messages');
        Schema::dropIfExists('managed_api_credentials');
    }
};
