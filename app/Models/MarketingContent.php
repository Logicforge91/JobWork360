<?php

namespace App\Models;

use App\Modules\Tenancy\Infrastructure\Models\PlatformPlan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class MarketingContent
{
    public function features(): array
    {
        return $this->section('features');
    }

    public function industries(): array
    {
        return $this->section('industries');
    }

    public function steps(): array
    {
        return array_values($this->section('steps'));
    }

    public function faqs(): array
    {
        return array_values($this->section('faqs'));
    }

    public function calculator(): array
    {
        $calculator = $this->section('calculator')['reconcile'] ?? null;

        abort_if($calculator === null, 500, 'Marketing calculator content is missing.');

        return $calculator;
    }

    public function plans(): array
    {
        $plans = $this->databasePlans();

        return $plans !== [] ? $plans : $this->section('plans');
    }

    private function section(string $section): array
    {
        abort_unless(
            Schema::hasTable('marketing_content'),
            500,
            'Marketing content is not installed. Run php artisan migrate.',
        );

        $entries = MarketingEntry::query()
            ->where('section', $section)
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        abort_if(
            $entries->isEmpty(),
            500,
            "Marketing content section [{$section}] is empty. Run php artisan db:seed --class=MarketingContentSeeder.",
        );

        return $entries
            ->mapWithKeys(fn (MarketingEntry $entry): array => [$entry->slug => $entry->payload ?? []])
            ->all();
    }

    private function databasePlans(): array
    {
        if (! Schema::hasTable('plans')) {
            return [];
        }

        $plans = PlatformPlan::query()
            ->where('status', 'active')
            ->get();

        if ($plans->isEmpty()) {
            return [];
        }

        return $plans->mapWithKeys(function (PlatformPlan $plan): array {
            $features = collect($plan->features ?? [])
                ->filter()
                ->keys()
                ->map(fn (string $key): string => Str::headline($key));
            $limits = collect($plan->limits_json ?? [])
                ->map(fn ($value, string $key): string => Str::headline($key).': '.$value);
            $items = $features->merge($limits)->values()->all();

            return [(string) $plan->code => [
                'name' => $plan->name,
                'price' => number_format((float) $plan->monthly_price, 0, '.', ','),
                'currency' => $plan->currency,
                'summary' => 'Configured subscription plan for your manufacturing workspace.',
                'items' => $items,
            ]];
        })->all();
    }
}
