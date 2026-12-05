<?php
namespace addon\baijia_tools\app\service\api;

use core\base\BaseApiService;
use think\facade\Db;

/**
 * Extended member profile (wechat_no, real_name, id_card, email, occupation, hobby)
 * plus mentor lookup for 我的资料 / 我的导师 / 个人资料.
 */
class MemberProfileService extends BaseApiService
{
    public function get(): array
    {
        $member = Db::name('member')
            ->where('site_id', $this->site_id)
            ->where('member_id', $this->member_id)
            ->field('member_id, member_no, nickname, headimg, mobile, sex, birthday, pid')
            ->find() ?: [];
        $ext = Db::name('baijia_member_profile')
            ->where('site_id', $this->site_id)
            ->where('member_id', $this->member_id)
            ->find() ?: [];

        $mentor = null;
        $pid = (int)($member['pid'] ?? 0);
        if ($pid > 0) {
            $m = Db::name('member')
                ->where('site_id', $this->site_id)
                ->where('member_id', $pid)
                ->where('is_del', 0)
                ->field('member_id, member_no, nickname, headimg')
                ->find();
            if ($m) {
                $mExt = Db::name('baijia_member_profile')
                    ->where('site_id', $this->site_id)
                    ->where('member_id', $pid)
                    ->find() ?: [];
                $mentor = [
                    'member_id' => (int)$m['member_id'],
                    'member_no' => (string)($m['member_no'] ?? ''),
                    'nickname' => (string)($m['nickname'] ?: '的确省导师'),
                    'headimg' => (string)($m['headimg'] ?? ''),
                    'wechat_no' => (string)($mExt['wechat_no'] ?? ''),
                ];
            }
        }

        return [
            'member_id' => (int)($member['member_id'] ?? $this->member_id),
            'member_no' => (string)($member['member_no'] ?? ''),
            'nickname' => (string)($member['nickname'] ?? ''),
            'headimg' => (string)($member['headimg'] ?? ''),
            'mobile' => (string)($member['mobile'] ?? ''),
            'sex' => (int)($member['sex'] ?? 0),
            'birthday' => (string)($member['birthday'] ?? ''),
            'wechat_no' => (string)($ext['wechat_no'] ?? ''),
            'real_name' => (string)($ext['real_name'] ?? ''),
            'id_card' => (string)($ext['id_card'] ?? ''),
            'email' => (string)($ext['email'] ?? ''),
            'occupation' => (string)($ext['occupation'] ?? ''),
            'hobby' => (string)($ext['hobby'] ?? ''),
            'mentor' => $mentor,
        ];
    }

    public function save(array $input): array
    {
        $memberUpdates = [];
        if (array_key_exists('nickname', $input) && trim((string)$input['nickname']) !== '') {
            $memberUpdates['nickname'] = mb_substr(trim((string)$input['nickname']), 0, 50);
        }
        if (array_key_exists('headimg', $input) && is_string($input['headimg']) && $input['headimg'] !== '') {
            $memberUpdates['headimg'] = mb_substr(trim($input['headimg']), 0, 255);
        }
        if (array_key_exists('sex', $input) && $input['sex'] !== '' && $input['sex'] !== null) {
            $sex = (int)$input['sex'];
            if (in_array($sex, [0, 1, 2], true)) $memberUpdates['sex'] = $sex;
        }
        if (array_key_exists('birthday', $input) && is_string($input['birthday'])) {
            $b = trim($input['birthday']);
            if ($b === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $b)) {
                $memberUpdates['birthday'] = $b;
            }
        }
        if ($memberUpdates) {
            Db::name('member')
                ->where('site_id', $this->site_id)
                ->where('member_id', $this->member_id)
                ->update($memberUpdates);
        }

        $limits = [
            'wechat_no' => 64,
            'real_name' => 64,
            'id_card' => 32,
            'email' => 120,
            'occupation' => 64,
            'hobby' => 120,
        ];
        $extUpdates = [];
        foreach ($limits as $field => $max) {
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $extUpdates[$field] = mb_substr(trim((string)$input[$field]), 0, $max);
            }
        }
        if ($extUpdates) {
            $extUpdates['update_time'] = time();
            $exists = Db::name('baijia_member_profile')
                ->where('site_id', $this->site_id)
                ->where('member_id', $this->member_id)
                ->find();
            if ($exists) {
                Db::name('baijia_member_profile')
                    ->where('id', (int)$exists['id'])
                    ->update($extUpdates);
            } else {
                Db::name('baijia_member_profile')->insert(array_merge([
                    'site_id' => (int)$this->site_id,
                    'member_id' => (int)$this->member_id,
                    'wechat_no' => '',
                    'real_name' => '',
                    'id_card' => '',
                    'email' => '',
                    'occupation' => '',
                    'hobby' => '',
                    'update_time' => time(),
                ], $extUpdates));
            }
        }

        return $this->get();
    }
}
