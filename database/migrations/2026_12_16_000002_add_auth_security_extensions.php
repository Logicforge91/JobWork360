<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users', function (Blueprint $table) { $table->unsignedBigInteger('mfa_last_step')->nullable(); });
        Schema::create('mfa_recovery_codes', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('code_hash',64)->unique(); $table->dateTime('used_at',6)->nullable(); $table->timestamps(6);
        });
    }
    public function down(): void { Schema::dropIfExists('mfa_recovery_codes'); Schema::table('users', fn (Blueprint $table) => $table->dropColumn('mfa_last_step')); }
};