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
        return $this->section('calculator')['reconcile'] ?? config('marketing.fallback.calculator.reconcile', []);
    }

    public function plans(): array
    {
        $plans = $this->databasePlans();

        return $plans !== [] ? $plans : $this->section('plans');
    }

    private function section(string $section): array
    {
        $fallback = config("marketing.fallback.{$section}", []);

        try {
            if (! Schema::hasTable('marketing_content')) {
                return $fallback;
            }

            $entries = MarketingEntry::query()
                ->where('section', $section)
                ->where('status', 'published')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        } catch (\Throwable) {
            return $fallback;
        }

        if ($entries->isEmpty()) {
            return $fallback;
        }

        return $entries->mapWithKeys(fn (MarketingEntry $entry): array => [$entry->slug => $entry->payload ?? []])->all();
    }

    private function databasePlans(): array
    {
        try {
            if (! Schema::hasTable('plans')) {
                return [];
            }

            $plans = PlatformPlan::query()->where('status', 'active')->get();
        } catch (\Throwable) {
            return [];
        }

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
                'currency_symbol' => config('marketing.currency_symbols.'.$plan->currency, $plan->currency),
                'summary' => 'Configured subscription plan for your manufacturing workspace.',
                'items' => $items,
            ]];
        })->all();
    }
}
