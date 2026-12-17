<?php

namespace App\Modules\Inventory\Domain;

use InvalidArgumentException;

final class Quantity
{
    // Deliberate 12 integer-digit cap keeps exact millionths within signed 64-bit range.
    public const PATTERN = '/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,6})?$/D';

    public const MAX = 999999999999999999;

    public static function units(string $v, int $precision = 6): int
    {
        if (! preg_match(self::PATTERN, $v) || $precision < 0 || $precision > 6) {
            throw new InvalidArgumentException('Invalid quantity.');
        }
        [$whole,$fraction] = array_pad(explode('.', $v, 2), 2, '');
        if (strlen(rtrim($fraction, '0')) > $precision) {
            throw new InvalidArgumentException('Quantity exceeds item precision.');
        }

        return (int) $whole * 1000000 + (int) str_pad($fraction, 6, '0');
    }

    public static function decimal(int $v): string
    {
        if ($v < 0 || $v > self::MAX) {
            throw new InvalidArgumentException('Quantity outside supported range.');
        }

        return intdiv($v, 1000000).'.'.str_pad((string) ($v % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
