<?php
namespace addon\baijia_tools\app\service\core;

use app\service\core\sys\CoreConfigService;
use core\exception\ApiException;

/**
 * 在线点餐让利: the supplier menu gives each item an official store price and a lower channel
 * price (`amount`). The member pays official − (official − channel) × rate, so the platform and
 * the member share the gap. Rate is set in 系统工具 → 肯德基点餐货源 (default 100%: the whole gap goes to the member).
 */
class DiningShare
{
    private const KEY = 'BAIJIA_DINING_SHARE';
    public const DEFAULT_RATE = 1.0;

    public static function rate(int $site): float
    {
        static $memo = [];
        if (!isset($memo[$site])) {
            $config = (new CoreConfigService())->getConfigValue($site, self::KEY);
            $rate = is_array($config) && is_numeric($config['rate'] ?? null) ? (float)$config['rate'] : self::DEFAULT_RATE;
            $memo[$site] = max(0.0, min(1.0, $rate));
        }
        return $memo[$site];
    }

    public static function save(int $site, $rate): void
    {
        if (!is_numeric($rate) || (float)$rate < 0 || (float)$rate > 1) throw new ApiException('让利比例须在 0 到 100% 之间');
        (new CoreConfigService())->setConfig($site, self::KEY, ['rate' => round((float)$rate, 4)]);
    }

    /**
     * Member unit price in fen. The discount is rounded down so the member never pays less
     * than official − gap × rate, which keeps the platform at or above the channel price.
     */
    public static function memberFen(int $officialFen, ?int $channelFen, float $rate): int
    {
        if ($channelFen === null || $channelFen <= 0 || $channelFen >= $officialFen || $rate <= 0) return $officialFen;
        // Integer basis points: a float product such as 100 × 0.29 can land on 28.999… and floor a fen short.
        $bp = min(10000, (int)round($rate * 10000));
        return $officialFen - intdiv(($officialFen - $channelFen) * $bp, 10000);
    }

    /**
     * Cart total the member pays. Carts with channel-priced lines pay the menu total plus any
     * supplier extras above the store total (packaging); other carts pay the supplier total.
     */
    public static function checkoutFen(int $menuMemberFen, int $menuOfficialFen, int $supplierFen, bool $channelPriced): int
    {
        if (!$channelPriced) return $supplierFen;
        return max(1, $menuMemberFen + max(0, $supplierFen - $menuOfficialFen));
    }

    /** Parses a supplier yuan amount ("15.26", 15.26) to fen, or null. */
    public static function fen($yuan): ?int
    {
        if (!is_numeric($yuan) || (float)$yuan <= 0) return null;
        return (int)round((float)$yuan * 100);
    }
}
