<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_portal_invitations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('vendor_id');
            $t->unsignedBigInteger('contact_id');
            $t->unsignedBigInteger('invited_by');
            $t->char('token_hash', 64);
            $t->dateTime('expires_at', 6);
            $t->dateTime('accepted_at', 6)->nullable();
            $t->dateTime('revoked_at', 6)->nullable();
            $t->timestamps(6);
            $t->unique(['tenant_id', 'token_hash']);
            $t->index(['tenant_id', 'contact_id', 'expires_at']);
            $t->foreign('vendor_id', 'vpi_vendor_fk')->references('id')->on('vendors');
            $t->foreign('contact_id', 'vpi_contact_fk')->references('id')->on('vendor_contacts');
            $t->foreign('invited_by', 'vpi_issuer_fk')->references('id')->on('tenant_memberships');
        });
        Schema::create('vendor_receipt_reports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('dispatch_allocation_id');
            $t->unsignedBigInteger('vendor_membership_id');
            $t->decimal('reported_qty', 20, 6);
            $t->unsignedBigInteger('uom_id');
            $t->decimal('expected_qty', 20, 6);
            $t->string('reason', 500)->nullable();
            $t->string('status', 32)->default('pending_review');
            $t->timestamps(6);
            $t->unique(['tenant_id', 'dispatch_allocation_id'], 'vrr_one_report');
            $t->foreign('dispatch_allocation_id', 'vrr_alloc_fk')->references('id')->on('dispatch_allocations');
            $t->foreign('vendor_membership_id', 'vrr_member_fk')->references('id')->on('vendor_memberships');
            $t->foreign('uom_id', 'vrr_uom_fk')->references('id')->on('uoms');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_receipt_reports');
        Schema::dropIfExists('vendor_portal_invitations');
    }
};
