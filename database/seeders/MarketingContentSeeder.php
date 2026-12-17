<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class MarketingContentSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        foreach (config('marketing.fallback', []) as $section => $entries) {
            foreach ($entries as $sort => $payload) {
                $slug = is_string($sort) ? $sort : $section.'-'.($sort + 1);

                DB::table('marketing_content')->insertOrIgnore([
                    'section' => $section,
                    'slug' => $slug,
                    'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                    'sort_order' => is_string($sort) ? 0 : $sort,
                    'status' => 'published',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
