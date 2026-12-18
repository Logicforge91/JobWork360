<?php

namespace App\Modules\Billing\Application;

use App\Modules\Inventory\Domain\Quantity;
use InvalidArgumentException;

final class DecimalMoney
{
    public const AMOUNT = '/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,2})?$/D';

    public const RATE = '/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,8})?$/D';

    public const PERCENT = '/^(0|[1-9][0-9]{0,2})(\.[0-9]{1,4})?$/D';

    private const DB_AMOUNT = '/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,4})?$/D';

    public static function money(string $s): string
    {
        if (! preg_match(self::DB_AMOUNT, $s) || bccomp($s, bcadd($s, '0', 2), 4) !== 0) {
            throw new InvalidArgumentException('Money must have at most two nonzero decimal places and fit the pilot limit.');
        }

        return bcadd($s, '0', 2);
    }

    public static function rate(string $r): string
    {
        if (! preg_match(self::RATE, $r)) {
            throw new InvalidArgumentException('Invalid rate.');
        }

        return bcadd($r, '0', 8);
    }

    public static function percent(string $p): string
    {
        if (! preg_match(self::PERCENT, $p) || bccomp($p, '100', 4) > 0) {
            throw new InvalidArgumentException('Percent must be between 0 and 100.');
        }

        return bcadd($p, '0', 4);
    }

    private static function rounded(string $s): string
    {
        return self::money(bcadd($s, '0.005', 2));
    }

    public static function line(string $qty, string $rate): string
    {
        Quantity::units($qty);

        return self::rounded(bcmul($qty, self::rate($rate), 14));
    }

    public static function tax(string $net, string $percent): string
    {
        return self::rounded(bcdiv(bcmul(self::money($net), self::percent($percent), 6), '100', 8));
    }

    public static function add(string $a, string $b): string
    {
        return self::money(bcadd(self::money($a), self::money($b), 2));
    }

    public static function sub(string $a, string $b): string
    {
        if (self::cmp($a, $b) < 0) {
            throw new InvalidArgumentException('Negative amount.');
        }

        return self::money(bcsub(self::money($a), self::money($b), 2));
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp(self::money($a), self::money($b), 2);
    }

    public static function sum(iterable $v): string
    {
        $total = '0.00';
        foreach ($v as $s) {
            $total = self::add($total, (string) $s);
        }

        return $total;
    }

    public static function absDiff(string $a, string $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::sub($a, $b) : self::sub($b, $a);
    }
}
