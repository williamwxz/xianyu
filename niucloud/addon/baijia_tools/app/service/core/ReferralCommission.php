<?php
namespace addon\baijia_tools\app\service\core;

/**
 * Approved reward rules (William, 2026-12-04), all on the order's platform settled commission:
 * - direct inviter 5%; second-level inviter (the direct inviter's inviter) an extra 1%, not taken from the 5%;
 * - shop owner 20% of the order's remaining positive net income: channel net settleable income
 *   minus the buyer rebate and the direct and second-level rewards actually payable. Neither channel
 *   reports per-order net income, so shop rewards wait for settlement evidence (待对账).
 * An owner who is also the direct or second-level inviter earns both. A shop reward on the owner's
 * own purchase is not approved yet and is held. Everything is in cents and rounded DOWN.
 * Orders snapshot the second-level and shop rates when first attributed, so the rules apply to
 * orders attributed after release and never reach back to earlier orders.
 */
class ReferralCommission
{
    public const SITE_ID = 100000;
    public const RATE = 0.05;
    public const LEVEL2_RATE = 0.01;
    public const SHOP_RATE = 0.20;

    public static function cents($yuan): int
    {
        return max(0, (int)round((float)$yuan * 100));
    }

    public static function amount($commission): float
    {
        return self::split($commission, true, false, 0.0)[0];
    }

    /** [direct, second level] rewards in yuan. A second level exists only under a direct inviter. */
    public static function split($commission, bool $hasDirect, bool $hasLevel2, float $rate2): array
    {
        if (!$hasDirect) return [0.0, 0.0];
        $cents = self::cents($commission);
        $level2 = $hasLevel2 && $rate2 > 0 ? (int)floor($cents * $rate2 + 1e-6) : 0;
        return [intdiv($cents, 20) / 100.0, $level2 / 100.0];
    }

    /**
     * Shop owner's reward in yuan from the order's CONFIRMED net settleable income (what the channel
     * actually settles for this order after its fees, taken from settlement evidence). Channel fees
     * are therefore never estimated or deducted again here; the buyer rebate and the referral
     * rewards are subtracted as actually payable. A non-positive remainder pays nothing.
     */
    public static function shop($netIncome, $buyerRebate, $direct, $level2, float $rate): float
    {
        $remaining = self::cents($netIncome) - self::cents($buyerRebate) - self::cents($direct) - self::cents($level2);
        return $rate > 0 && $remaining > 0 ? (int)floor($remaining * $rate + 1e-6) / 100.0 : 0.0;
    }

    /**
     * Change to apply to a role's paid amount. An invalidated order (status INVALID, or terminal
     * credited = 2) returns whatever is still paid; a settled one moves to the target.
     */
    public static function delta(int $status, int $credited, $paid, $target): float
    {
        if ($credited === 2 || $status === CpsOrderNormalizer::INVALID) return round(-(float)$paid, 2);
        if ($status !== CpsOrderNormalizer::SETTLED) return 0.0;
        return round((float)$target - (float)$paid, 2);
    }
}
