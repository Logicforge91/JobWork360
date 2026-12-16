<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('action_code', 80);
            $table->uuid('request_key');
            $table->char('payload_hash', 64);
            $table->string('result_ref', 32);
            $table->timestamps(6);
            $table->unique(['actor_user_id', 'action_code', 'request_key'], 'platform_command_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_commands');
    }
};
