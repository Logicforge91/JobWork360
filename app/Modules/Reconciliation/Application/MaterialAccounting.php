<?php

namespace App\Modules\Reconciliation\Application;

use App\Modules\Inventory\Domain\Quantity as Q;
use InvalidArgumentException;

final class MaterialAccounting
{
    public static function units($v): int
    {
        return Q::units((string) $v);
    }

    public static function add(int $a, int $b): int
    {
        if ($a < 0 || $b < 0 || $a > Q::MAX - $b) {
            throw new InvalidArgumentException('Quantity aggregate outside supported range.');
        }

        return $a + $b;
    }

    public static function sum(iterable $amounts): int
    {
        $n = 0;
        foreach ($amounts as $v) {
            $n = self::add($n, self::units($v));
        }

        return $n;
    }

    public static function signed(int $n): string
    {
        return $n < 0 ? '-'.Q::decimal(-$n) : Q::decimal($n);
    }

    // Separate the upstream and downstream equations: QC scrap is already part of received quantity.
    public static function gaps(int $issued, int $transit, int $vendor, int $received, int $preTerminal, int $accepted, int $rejected, int $pending, int $rejectHold, int $reworkHold, int $qcScrap): array
    {
        $up = self::add(self::add(self::add($transit, $vendor), $received), $preTerminal);
        $down = self::add(self::add($accepted, $rejected), $pending);
        $reject = self::add(self::add($rejectHold, $reworkHold), $qcScrap);

        return ['issued_gap' => $issued - $up, 'receipt_gap' => $received - $down, 'rejection_gap' => $rejected - $reject];
    }
}
