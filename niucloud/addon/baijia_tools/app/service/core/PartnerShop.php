<?php
namespace addon\baijia_tools\app\service\core;

use core\exception\CommonException;
use think\facade\Db;

/**
 * Partner shops on the same site. A shop is bound to one partner member by an admin only;
 * members cannot create or claim shops. Orders belong to the shop whose link or QR code the
 * customer entered through, recorded per order in the CPS sid (see sid()).
 */
class PartnerShop
{
    public const TABLE = 'baijia_partner_shop';
    public const ACTIVE = 1, DISABLED = 0;

    /** sid written into upstream links: s{site}m{member}|g, plus d{shop} for a shop entry. */
    public static function sid(int $siteId, int $memberId, int $shopId = 0): string
    {
        return 's' . $siteId . ($memberId > 0 ? 'm' . $memberId : 'g') . ($shopId > 0 ? 'd' . $shopId : '');
    }

    /** Shop id usable for a NEW link: an active shop on this site, else 0 (no attribution). */
    public static function activeId(int $siteId, $shop): int
    {
        if (!is_scalar($shop) || !preg_match('/^[1-9]\d{0,8}$/D', (string)$shop)) return 0;
        return (int)Db::name(self::TABLE)->where(['id' => (int)$shop, 'site_id' => $siteId, 'status' => self::ACTIVE])->value('id');
    }

    /** Whether a recorded shop belongs to this site; disabling a shop keeps its past orders. */
    public static function belongs(int $siteId, int $shopId): bool
    {
        return $shopId > 0 && Db::name(self::TABLE)->where(['id' => $shopId, 'site_id' => $siteId])->count() > 0;
    }

    /** The partner's own shop on this site, or null. */
    public static function ofMember(int $siteId, int $memberId): ?array
    {
        if ($memberId <= 0) return null;
        $shop = Db::name(self::TABLE)->where(['site_id' => $siteId, 'member_id' => $memberId])
            ->field('id, shop_name, status, create_time')->find();
        return $shop ?: null;
    }

    public static function page(int $siteId, int $page, int $limit = 20): array
    {
        $query = Db::name(self::TABLE)->alias('s')
            ->leftJoin('member m', 'm.member_id = s.member_id AND m.site_id = s.site_id')
            ->where('s.site_id', $siteId);
        $total = (clone $query)->count();
        $rows = $query->field('s.id, s.member_id, s.shop_name, s.status, s.bind_uid, s.create_time, m.nickname, m.member_no')
            ->order('s.id desc')->page(max(1, $page), $limit)->select()->toArray();
        foreach ($rows as &$row) $row['create_time'] = date('Y-m-d H:i', (int)$row['create_time']);
        return ['list' => $rows, 'total' => $total];
    }

    /** Admin binding. One shop per partner; a member already bound keeps the existing shop. */
    public static function bind(int $siteId, int $memberId, string $name, int $uid): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 30) throw new CommonException('店铺名称需为 1-30 个字');
        $member = Db::name('member')->where(['site_id' => $siteId, 'member_id' => $memberId, 'is_del' => 0, 'delete_time' => 0])->find();
        if (!$member) throw new CommonException('会员不存在');
        if (Db::name(self::TABLE)->where(['site_id' => $siteId, 'member_id' => $memberId])->count()) throw new CommonException('该会员已绑定店铺');
        $now = time();
        return (int)Db::name(self::TABLE)->insertGetId(['site_id' => $siteId, 'member_id' => $memberId, 'shop_name' => $name,
            'status' => self::ACTIVE, 'bind_uid' => $uid, 'create_time' => $now, 'update_time' => $now]);
    }

    /** Disabled shops stop new attribution; orders already attributed stay with the shop. */
    public static function setStatus(int $siteId, int $id, int $status): void
    {
        if (!in_array($status, [self::ACTIVE, self::DISABLED], true)) throw new CommonException('状态无效');
        $changed = Db::name(self::TABLE)->where(['site_id' => $siteId, 'id' => $id])->update(['status' => $status, 'update_time' => time()]);
        if (!$changed && !Db::name(self::TABLE)->where(['site_id' => $siteId, 'id' => $id])->count()) throw new CommonException('店铺不存在');
    }
}
