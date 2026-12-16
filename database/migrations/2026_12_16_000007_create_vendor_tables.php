<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code', 32);
            $table->string('legal_name', 200);
            $table->string('display_name', 160);
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('vendor_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('name', 160);
            $table->string('email', 254);
            $table->string('phone', 32)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('vendor_id')->references('id')->on('vendors')->restrictOnDelete();
        });

        Schema::create('vendor_memberships', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('contact_id');
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('vendor_id')->references('id')->on('vendors')->restrictOnDelete();
            $table->foreign('membership_id')->references('id')->on('tenant_memberships')->restrictOnDelete();
            $table->foreign('contact_id')->references('id')->on('vendor_contacts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_memberships');
        Schema::dropIfExists('vendor_contacts');
        Schema::dropIfExists('vendors');
    }
};
