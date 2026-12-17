<?php

namespace App\Modules\Gst\Domain;

final class Tax
{
    public static function calculate(string $amount, string $rate, bool $interState): array
    {
        if (! preg_match('/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,2})?$/D', $amount) || ! preg_match('/^(0|[1-9][0-9]{0,2})(\.[0-9]{1,2})?$/D', $rate)) {
            throw new \InvalidArgumentException('Invalid decimal.');
        }
        $parse = static function (string $value): int {
            [$whole, $fraction] = array_pad(explode('.', $value), 2, '');

            return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
        };
        $net = $parse($amount);
        $basis = $parse($rate);
        abort_if($basis > 10000, 422, 'Rate exceeds 100 percent.');
        $tax = intdiv($net * $basis + 5000, 10000);
        $half = intdiv($net * $basis + 10000, 20000);
        $cgst = $interState ? 0 : $half;
        $sgst = $cgst;
        $igst = $interState ? $tax : 0;
        $format = static fn (int $value): string => intdiv($value, 100).'.'.str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);

        return ['net' => $format($net), 'cgst' => $format($cgst), 'sgst' => $format($sgst), 'igst' => $format($igst), 'tax' => $format($cgst + $sgst + $igst), 'gross' => $format($net + $cgst + $sgst + $igst)];
    }
}
