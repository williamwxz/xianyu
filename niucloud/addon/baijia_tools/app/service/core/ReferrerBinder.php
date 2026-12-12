<?php
namespace addon\baijia_tools\app\service\core;

use think\facade\Db;

/**
 * Safely binds an unbound member's referrer (member.pid) once, atomically,
 * rejecting self-referrals, cross-site/deleted inviters, overwrites, and ancestor cycles.
 */
class ReferrerBinder
{
    private const MAX_ANCESTOR_HOPS = 32;

    /**
     * Pure cycle detector: returns true if binding $memberId under $candidatePid
     * would create a cycle in the parent chain.
     *
     * @param callable(int): int $lookupPid returns the parent pid (or 0 if none) for a given member_id
     */
    public static function hasCycle(int $memberId, int $candidatePid, callable $lookupPid): bool
    {
        if ($memberId <= 0 || $candidatePid <= 0) return false;
        if ($candidatePid === $memberId) return true;
        $cursor = $candidatePid;
        $seen = [$memberId => true];
        for ($hop = 0; $hop < self::MAX_ANCESTOR_HOPS && $cursor > 0; $hop++) {
            if (isset($seen[$cursor])) return true;
            $seen[$cursor] = true;
            $cursor = (int)$lookupPid($cursor);
            if ($cursor === $memberId) return true;
        }
        return false;
    }

    public static function bindIfUnbound(int $siteId, int $memberId, int $pid): array
    {
        if ($siteId <= 0 || $memberId <= 0 || $pid <= 0) {
            return ['bound' => false, 'pid' => 0, 'reason' => 'invalid'];
        }
        if ($pid === $memberId) {
            return ['bound' => false, 'pid' => 0, 'reason' => 'self'];
        }

        $member = Db::name('member')
            ->where(['site_id' => $siteId, 'member_id' => $memberId, 'is_del' => 0, 'delete_time' => 0])
            ->field('member_id, pid')
            ->find();
        if (!$member) {
            return ['bound' => false, 'pid' => 0, 'reason' => 'member_not_found'];
        }
        $currentPid = (int)($member['pid'] ?? 0);
        if ($currentPid > 0) {
            return ['bound' => false, 'pid' => $currentPid, 'reason' => 'already_bound'];
        }

        $inviter = Db::name('member')
            ->where(['site_id' => $siteId, 'member_id' => $pid, 'is_del' => 0, 'delete_time' => 0])
            ->field('member_id, pid')
            ->find();
        if (!$inviter) {
            return ['bound' => false, 'pid' => 0, 'reason' => 'inviter_not_found'];
        }

        $pidCache = [$pid => (int)($inviter['pid'] ?? 0)];
        $lookup = static function (int $id) use ($siteId, &$pidCache): int {
            if (array_key_exists($id, $pidCache)) return $pidCache[$id];
            $parent = (int)Db::name('member')
                ->where(['site_id' => $siteId, 'member_id' => $id, 'is_del' => 0, 'delete_time' => 0])
                ->value('pid');
            $pidCache[$id] = $parent;
            return $parent;
        };
        if (self::hasCycle($memberId, $pid, $lookup)) {
            return ['bound' => false, 'pid' => 0, 'reason' => 'cycle'];
        }

        $updated = Db::name('member')
            ->where(['site_id' => $siteId, 'member_id' => $memberId, 'pid' => 0, 'is_del' => 0, 'delete_time' => 0])
            ->update(['pid' => $pid]);
        if ($updated > 0) {
            return ['bound' => true, 'pid' => $pid, 'reason' => 'bound'];
        }

        $afterPid = (int)Db::name('member')
            ->where(['site_id' => $siteId, 'member_id' => $memberId])
            ->value('pid');
        return ['bound' => false, 'pid' => $afterPid, 'reason' => $afterPid > 0 ? 'already_bound' : 'noop'];
    }
}
