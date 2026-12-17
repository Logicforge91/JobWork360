<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('site_id');
            $table->string('status', 32)->default('pending');
            $table->unsignedBigInteger('document_number_id')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('vendor_id')->references('id')->on('vendors')->restrictOnDelete();
            $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete();
            $table->foreign('document_number_id')->references('id')->on('document_numbers')->restrictOnDelete();
        });

        Schema::create('job_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedInteger('revision_no');
            $table->string('status', 32)->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('job_id')->references('id')->on('job_orders')->restrictOnDelete();
        });

        Schema::create('job_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('item_id')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('job_id')->references('id')->on('job_orders')->restrictOnDelete();
            $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
        });

        Schema::create('job_revision_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_line_id');
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('output_item_id')->nullable();
            $table->unsignedBigInteger('uom_id');
            $table->string('description_snapshot', 500);
            $table->decimal('quantity', 20, 6);
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('job_line_id')->references('id')->on('job_lines')->restrictOnDelete();
            $table->foreign('revision_id')->references('id')->on('job_revisions')->restrictOnDelete();
            $table->foreign('output_item_id')->references('id')->on('items')->restrictOnDelete();
            $table->foreign('uom_id')->references('id')->on('uoms')->restrictOnDelete();
        });

        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('revision_id');
            $table->string('status', 32)->default('pending');
            $table->timestamp('posted_at')->nullable();
            $table->date('movement_date')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('job_id')->references('id')->on('job_orders')->restrictOnDelete();
            $table->foreign('revision_id')->references('id')->on('job_revisions')->restrictOnDelete();
        });

        Schema::create('dispatch_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dispatch_id');
            $table->unsignedBigInteger('uom_id');
            $table->unsignedBigInteger('revision_line_id');
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->decimal('quantity', 20, 6);
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('dispatch_id')->references('id')->on('dispatches')->restrictOnDelete();
            $table->foreign('uom_id')->references('id')->on('uoms')->restrictOnDelete();
            $table->foreign('revision_line_id')->references('id')->on('job_revision_lines')->restrictOnDelete();
            $table->foreign('batch_id')->references('id')->on('item_batches')->restrictOnDelete();
        });

        Schema::create('dispatch_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dispatch_allocation_id');
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('dispatch_allocation_id')->references('id')->on('dispatch_allocations')->restrictOnDelete();
            $table->unique(['tenant_id', 'dispatch_allocation_id'], 'da_tenant_alloc_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_acknowledgements');
        Schema::dropIfExists('dispatch_allocations');
        Schema::dropIfExists('dispatches');
        Schema::dropIfExists('job_revision_lines');
        Schema::dropIfExists('job_lines');
        Schema::dropIfExists('job_revisions');
        Schema::dropIfExists('job_orders');
    }
};
