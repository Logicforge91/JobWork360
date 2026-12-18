<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_compliance_documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('site_id');
            $t->unsignedBigInteger('vendor_id');
            $t->string('title', 160);
            $t->string('category', 40);
            $t->timestamps();
            $t->index(['tenant_id', 'site_id', 'vendor_id']);
        });
        Schema::create('managed_compliance_versions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('document_id');
            $t->unsignedInteger('version');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->string('storage_key', 64)->unique();
            $t->char('sha256', 64);
            $t->unsignedInteger('bytes');
            $t->date('expires_on')->nullable();
            $t->string('status', 24)->default('pending');
            $t->string('review_reason', 500)->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'document_id', 'version']);
            $t->index(['tenant_id', 'status', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_compliance_versions');
        Schema::dropIfExists('managed_compliance_documents');
    }
};
