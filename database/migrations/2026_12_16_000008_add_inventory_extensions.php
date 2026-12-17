<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['items', 'uoms', 'item_batches', 'item_uoms', 'stock_locations', 'stock_balances', 'stock_events', 'stock_movements'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing inventory baseline table: '.$table);
            }
        }

        Schema::table('items', function (Blueprint $table): void {
            $table->string('category', 100)->nullable();
            $table->decimal('reorder_level', 20, 6)->default(0);
            $table->unsignedInteger('profile_version')->default(1);
        });

        Schema::create('inventory_postings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('membership_id');
            $table->uuid('request_key');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('event_id')->nullable();
            $table->timestamps(6);
            $table->unique(['tenant_id', 'request_key'], 'inv_post_key');
            $table->foreign(['tenant_id', 'membership_id'], 'inv_post_member')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'event_id'], 'inv_post_event')->references(['tenant_id', 'id'])->on('stock_events')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_postings');

        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn(['category', 'reorder_level', 'profile_version']);
        });
    }
};
