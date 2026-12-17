<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_memberships', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'tenant_memberships_tenant_id_id_unique');
        });

        Schema::table('uoms', function (Blueprint $table): void {
            $table->string('name', 160)->nullable();
            $table->string('dimension', 32)->default('count');
            $table->string('status', 32)->default('active');
            $table->unique(['tenant_id', 'id'], 'uoms_tenant_id_id_unique');
        });

        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('sku', 120);
            $table->string('description', 255);
            $table->unsignedBigInteger('base_uom_id');
            $table->unsignedTinyInteger('precision_digits')->default(0);
            $table->boolean('batch_required')->default(false);
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('base_uom_id')->references('id')->on('uoms')->restrictOnDelete();
            $table->unique(['tenant_id', 'sku']);
            $table->unique(['tenant_id', 'id'], 'items_tenant_id_id_unique');
        });

        Schema::table('item_batches', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_id')->nullable();
            $table->date('manufactured_on')->nullable();
            $table->string('status', 32)->default('active');
            $table->index(['tenant_id', 'item_id'], 'item_batches_tenant_item_index');
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
        });

        Schema::create('item_uoms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('uom_id');
            $table->decimal('factor_to_base', 20, 8);
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('effective_from', 6);
            $table->dateTime('effective_to', 6)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign(['tenant_id', 'item_id'], 'item_uoms_item_fk')->references(['tenant_id', 'id'])->on('items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'uom_id'], 'item_uoms_uom_fk')->references(['tenant_id', 'id'])->on('uoms')->restrictOnDelete();
            $table->unique(['tenant_id', 'item_id', 'uom_id']);
        });

        Schema::create('stock_locations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('site_id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('code', 100);
            $table->string('bucket', 32)->default('warehouse_available');
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('legal_entity_id')->references('id')->on('legal_entities')->restrictOnDelete();
            $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->unique(['tenant_id', 'site_id', 'code']);
            $table->index(['tenant_id', 'warehouse_id']);
        });

        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('batch_id');
            $table->decimal('quantity', 20, 6)->default(0);
            $table->decimal('reserved_qty', 20, 6)->default(0);
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('stock_locations')->restrictOnDelete();
            $table->foreign('batch_id')->references('id')->on('item_batches')->restrictOnDelete();
            $table->unique(['tenant_id', 'location_id', 'batch_id']);
        });

        Schema::create('stock_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('event_type', 32);
            $table->string('source_type', 80);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 120);
            $table->char('payload_hash', 64);
            $table->dateTime('effective_at', 6);
            $table->dateTime('posted_at', 6)->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'posted_by'], 'stock_events_posted_by_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'id'], 'stock_events_tenant_id_id_unique');
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('event_id');
            $table->unsignedInteger('line_no');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->decimal('base_quantity', 20, 6);
            $table->timestamps(6);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('event_id')->references('id')->on('stock_events')->restrictOnDelete();
            $table->foreign('batch_id')->references('id')->on('item_batches')->restrictOnDelete();
            $table->foreign('from_location_id')->references('id')->on('stock_locations')->restrictOnDelete();
            $table->foreign('to_location_id')->references('id')->on('stock_locations')->restrictOnDelete();
            $table->unique(['tenant_id', 'event_id', 'line_no']);
        });

        Schema::create('conversion_rules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('input_item_id');
            $table->unsignedBigInteger('output_item_id');
            $table->decimal('factor', 20, 8)->default(1);
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign(['tenant_id', 'input_item_id'], 'conversion_rules_input_fk')->references(['tenant_id', 'id'])->on('items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'output_item_id'], 'conversion_rules_output_fk')->references(['tenant_id', 'id'])->on('items')->restrictOnDelete();
            $table->index(['tenant_id', 'input_item_id']);
            $table->index(['tenant_id', 'output_item_id']);
        });

        Schema::create('qc_templates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('item_id');
            $table->string('name', 160)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->foreign(['tenant_id', 'item_id'], 'qc_templates_item_fk')->references(['tenant_id', 'id'])->on('items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_templates');
        Schema::dropIfExists('conversion_rules');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_events');
        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('item_uoms');

        Schema::table('item_batches', function (Blueprint $table): void {
            $table->dropForeign(['item_id']);
            $table->dropIndex('item_batches_tenant_item_index');
            $table->dropColumn(['item_id', 'manufactured_on', 'status']);
        });

        Schema::dropIfExists('items');

        Schema::table('uoms', function (Blueprint $table): void {
            $table->dropUnique('uoms_tenant_id_id_unique');
            $table->dropColumn(['name', 'dimension', 'status']);
        });

        Schema::table('tenant_memberships', function (Blueprint $table): void {
            $table->dropUnique('tenant_memberships_tenant_id_id_unique');
        });
    }
};
