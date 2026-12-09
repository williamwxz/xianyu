<?php
namespace addon\baijia_tools\app\service\core;

use app\service\core\sys\CoreConfigService;
use core\exception\ApiException;
use think\facade\Cache;

/**
 * Dynamic homepage banner configuration backed by Niucloud site config (BAIJIA_HOME_BANNERS).
 * Allows admins to swap, schedule, or carousel homepage hero banners without republishing the Mini Program.
 */
class HomeBannerService
{
    public const CONFIG_KEY = 'BAIJIA_HOME_BANNERS';
    private const MAX_ITEMS = 10;
    private const LINK_TYPES = ['none', 'service', 'page', 'miniProgram'];

    private static function cacheKey(int $siteId): string
    {
        return 'baijia_home_banners_v1_' . $siteId;
    }

    public static function sanitizeItems(array $raw): array
    {
        if (count($raw) > self::MAX_ITEMS) {
            throw new ApiException('首页横幅最多配置 ' . self::MAX_ITEMS . ' 张');
        }
        $clean = [];
        foreach (array_values($raw) as $idx => $item) {
            if (!is_array($item)) continue;
            $image = trim((string)($item['image'] ?? ''));
            if ($image === '') continue;
            if (!preg_match('#^(?:https?://|/(?:addon|static|upload)/|upload/)#i', $image)) {
                throw new ApiException('第 ' . ($idx + 1) . ' 张横幅图片地址格式无效');
            }
            $linkType = (string)($item['link_type'] ?? 'none');
            if (!in_array($linkType, self::LINK_TYPES, true)) {
                $linkType = 'none';
            }
            $target = trim((string)($item['target'] ?? ''));
            $appId = trim((string)($item['app_id'] ?? ''));
            if ($linkType === 'page' && $target !== '' && !str_starts_with($target, '/')) {
                throw new ApiException('页面路径必须以 / 开头');
            }
            if ($linkType === 'miniProgram' && $appId !== '' && !preg_match('/^wx[a-zA-Z0-9]{10,32}$/', $appId)) {
                throw new ApiException('小程序 AppID 格式无效');
            }
            $id = trim((string)($item['id'] ?? ''));
            if ($id === '' || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id)) {
                $id = 'banner_' . ($idx + 1);
            }
            $clean[] = [
                'id' => $id,
                'title' => mb_substr(trim((string)($item['title'] ?? '')), 0, 40),
                'subtitle' => mb_substr(trim((string)($item['subtitle'] ?? '')), 0, 80),
                'image' => mb_substr($image, 0, 500),
                'link_type' => $linkType,
                'target' => mb_substr($target, 0, 255),
                'app_id' => $appId,
                'enabled' => !array_key_exists('enabled', $item) || (bool)$item['enabled'],
                'sort' => (int)($item['sort'] ?? ($idx + 1) * 10),
            ];
        }
        usort($clean, static fn($a, $b) => ($a['sort'] <=> $b['sort']));
        return array_values($clean);
    }

    public static function all(int $siteId): array
    {
        $stored = (new CoreConfigService())->getConfigValue($siteId, self::CONFIG_KEY);
        $items = is_array($stored['items'] ?? null) ? $stored['items'] : [];
        return self::sanitizeItems($items);
    }

    public static function publicList(int $siteId): array
    {
        return Cache::remember(self::cacheKey($siteId), static function () use ($siteId) {
            return array_values(array_filter(self::all($siteId), static fn($b) => !empty($b['enabled'])));
        }, 60);
    }

    public static function save(int $siteId, array $items): array
    {
        $clean = self::sanitizeItems($items);
        (new CoreConfigService())->setConfig($siteId, self::CONFIG_KEY, ['items' => $clean]);
        Cache::delete(self::cacheKey($siteId));
        return $clean;
    }
}
