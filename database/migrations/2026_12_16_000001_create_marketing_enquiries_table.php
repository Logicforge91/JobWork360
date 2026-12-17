<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_enquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->string('company', 120);
            $table->string('email', 254);
            $table->string('interest', 32)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('consented_at');
            $table->timestamps();
            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_enquiries');
    }
};
