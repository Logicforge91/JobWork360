<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plans') || Schema::hasColumn('plans', 'id')) {
            return;
        }

        // `code` is the legacy primary key. Add a numeric unique key without
        // attempting to create a second primary key.
        DB::statement('ALTER TABLE `plans` ADD `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE AFTER `code`');
    }

    public function down(): void
    {
        if (Schema::hasTable('plans') && Schema::hasColumn('plans', 'id')) {
            DB::statement('ALTER TABLE `plans` DROP COLUMN `id`');
        }
    }
};
