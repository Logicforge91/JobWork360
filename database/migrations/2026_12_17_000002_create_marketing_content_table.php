<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_content', function (Blueprint $table): void {
            $table->id();
            $table->string('section', 40);
            $table->string('slug', 120);
            $table->longText('payload');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 32)->default('published');
            $table->timestamps();
            $table->unique(['section', 'slug']);
            $table->index(['section', 'status', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_content');
    }
};
