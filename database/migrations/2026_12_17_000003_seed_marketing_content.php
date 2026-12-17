<?php

use Database\Seeders\MarketingContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketing_content')) {
            throw new RuntimeException(
                'The marketing_content table must exist before seeding public content.'
            );
        }

        // Laravel Cloud runs migrations during deployment, but does not run the
        // full DatabaseSeeder. Seed only the public homepage content here so
        // production does not depend on demo users or tenant data.
        app(MarketingContentSeeder::class)->run();
    }

    public function down(): void
    {
        throw new RuntimeException('The public marketing content migration is forward-only.');
    }
};
