<?php
namespace addon\baijia_tools\app\service\core;

/**
 * Approved rule: the direct inviter earns 5% of platform commission (before self rebate).
 * Second level (the direct inviter's own inviter) is implemented but OFF until its rate, and
 * whether it is carved out of the 5%, are approved: see level2().
 */
class ReferralCommission
{
    public const SITE_ID = 100000;
    public const RATE = 0.05;

    public static function amount($commission): float
    {
        return self::split($commission, true, false, 0.0, false)[0];
    }

    /**
     * Second-level settings from .env [DISTRIBUTION]; unset means no second-level reward.
     * LEVEL2_RATE: share of platform commission. LEVEL2_FROM_DIRECT=1: paid out of the direct 5%.
     * Orders snapshot these at first attribution, so changing them never re-prices older orders.
     * @return array{0: float, 1: bool}
     */
    public static function level2(): array
    {
        $fromDirect = (int)env('DISTRIBUTION.LEVEL2_FROM_DIRECT', 0) === 1;
        $rate = max(0.0, min($fromDirect ? self::RATE : 1.0, (float)env('DISTRIBUTION.LEVEL2_RATE', 0)));
        return [$rate, $fromDirect];
    }

    /**
     * [direct, level2] rewards for one order in yuan, each rounded DOWN to a cent.
     * Upstream commission is persisted as DECIMAL(10,2); neither self rebate nor NET_FACTOR is deducted.
     */
    public static function split($commission, bool $hasDirect, bool $hasLevel2, float $rate2, bool $fromDirect): array
    {
        if (!$hasDirect) return [0.0, 0.0];
        $cents = max(0, (int)round((float)$commission * 100));
        $direct = intdiv($cents, 20);
        $level2 = $hasLevel2 && $rate2 > 0 ? (int)floor($cents * $rate2 + 1e-6) : 0;
        if ($fromDirect) {
            $level2 = min($level2, $direct);
            $direct -= $level2;
        }
        return [$direct / 100.0, $level2 / 100.0];
    }

    public static function delta(int $status, int $credited, $creditedAmount, $target): float
    {
        if ($credited === 2) return 0.0; // a reversed order cannot earn again
        if ($status === CpsOrderNormalizer::INVALID) return $credited === 1 ? -(float)$creditedAmount : 0.0;
        if ($status !== CpsOrderNormalizer::SETTLED) return 0.0;
        return round((float)$target - ($credited === 1 ? (float)$creditedAmount : 0), 2);
    }
}
