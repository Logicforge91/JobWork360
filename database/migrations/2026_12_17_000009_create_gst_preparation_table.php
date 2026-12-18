<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_gst_records', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('site_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->string('kind', 24);
            $t->string('reference', 120);
            $t->json('payload');
            $t->date('effective_on');
            $t->string('status', 20)->default('pending');
            $t->string('review_reason', 500)->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'site_id', 'kind', 'reference']);
            $t->index(['tenant_id', 'site_id', 'kind', 'effective_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_gst_records');
    }
};
