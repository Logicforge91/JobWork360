<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_admins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('role_code', 64);
            $table->string('status', 32)->default('active');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['role_code', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admins');
    }
};
