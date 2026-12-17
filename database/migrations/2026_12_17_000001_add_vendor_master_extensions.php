<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['vendors', 'vendor_contacts', 'vendor_capabilities', 'vendor_rates', 'vendor_portal_invitations', 'audit_events', 'idempotency_requests'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing vendor baseline table: '.$table);
            }
        }

        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('gstin', 15)->nullable();
            $table->longText('address_json')->nullable();
            $table->longText('terms_json')->nullable();
            $table->unsignedInteger('profile_version')->default(1);
        });

        Schema::create('vendor_document_register', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('document_type', 32);
            $table->string('reference', 160);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'vendor_id', 'document_type', 'reference'], 'vdr_reference_unique');
            $table->foreign(['tenant_id', 'vendor_id'], 'vdr_vendor_fk')->references(['tenant_id', 'id'])->on('vendors')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_document_register');

        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropColumn(['gstin', 'address_json', 'terms_json', 'profile_version']);
        });
    }
};
