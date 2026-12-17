<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'vendors_tenant_id_id_unique');
        });

        Schema::create('processes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id'], 'processes_tenant_id_id_unique');
        });

        Schema::create('vendor_capabilities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('process_id');
            $table->string('status', 32)->default('active');
            $table->string('notes', 1000)->nullable();
            $table->timestamps(6);
            $table->foreign(['tenant_id', 'vendor_id'], 'vendor_capabilities_vendor_fk')->references(['tenant_id', 'id'])->on('vendors')->restrictOnDelete();
            $table->foreign(['tenant_id', 'process_id'], 'vendor_capabilities_process_fk')->references(['tenant_id', 'id'])->on('processes')->restrictOnDelete();
            $table->unique(['tenant_id', 'vendor_id', 'process_id']);
        });

        Schema::create('vendor_rates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('process_id');
            $table->unsignedBigInteger('uom_id');
            $table->string('billing_basis', 32);
            $table->string('currency', 3)->default('INR');
            $table->decimal('unit_rate', 20, 8);
            $table->dateTime('effective_from', 6);
            $table->dateTime('effective_to', 6)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 32)->default('draft');
            $table->unsignedInteger('precedence')->default(0);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps(6);
            $table->foreign(['tenant_id', 'vendor_id'], 'vendor_rates_vendor_fk')->references(['tenant_id', 'id'])->on('vendors')->restrictOnDelete();
            $table->foreign(['tenant_id', 'item_id'], 'vendor_rates_item_fk')->references(['tenant_id', 'id'])->on('items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'process_id'], 'vendor_rates_process_fk')->references(['tenant_id', 'id'])->on('processes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'uom_id'], 'vendor_rates_uom_fk')->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by'], 'vendor_rates_approver_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->index(['tenant_id', 'vendor_id', 'status']);
            $table->index(['tenant_id', 'item_id', 'process_id', 'uom_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_rates');
        Schema::dropIfExists('vendor_capabilities');
        Schema::dropIfExists('processes');

        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropUnique('vendors_tenant_id_id_unique');
        });
    }
};
