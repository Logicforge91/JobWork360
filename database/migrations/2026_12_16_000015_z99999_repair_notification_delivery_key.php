<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_deliveries')) {
            return;
        }

        $exists = DB::select("SHOW INDEX FROM notification_deliveries WHERE Key_name = 'notification_deliveries_tenant_id'");
        if (! $exists) {
            Schema::table('notification_deliveries', function (Blueprint $table) {
                $table->unique(['tenant_id', 'id'], 'notification_deliveries_tenant_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_deliveries')) {
            Schema::table('notification_deliveries', function (Blueprint $table) {
                $table->dropUnique('notification_deliveries_tenant_id');
            });
        }
    }
};
