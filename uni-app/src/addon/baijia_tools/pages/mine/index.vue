<template>
  <view class="mine">
    <view class="top" :style="{ paddingTop: `${navTop}px` }">
      <view class="nav-row" :style="{ height: `${navHeight}px` }">
        <view class="gear-btn" @click="go('/addon/baijia_tools/pages/setting/index')">
          <text class="nc-iconfont nc-icon-shezhiV6xx1 gear-icon"></text>
        </view>
      </view>
      <view class="profile">
        <image class="avatar" :src="avatarSrc" mode="aspectFill" @error="avatarBroken = true" @click="info ? go('/addon/baijia_tools/pages/profile/index') : login()" />
        <view class="profile-copy" @click="info ? go('/addon/baijia_tools/pages/profile/index') : login()">
          <text class="nickname">{{ info ? (info.nickname || '的确省用户') : '点击登录' }}</text>
          <view class="uid-row">
            <text class="uid">{{ info ? `会员号：${info.member_no || info.member_id}` : '登录后查看余额、积分和省钱记录' }}</text>
            <button v-if="info && !info.mobile && privacyReady" class="bind-phone-pill" open-type="getPhoneNumber" @click.stop @getphonenumber="onBindPhone">绑定手机号</button>
            <button v-else-if="info && !info.mobile" class="bind-phone-pill" @click.stop="openPhonePrivacy">绑定手机号</button>
          </view>
        </view>
        <view class="task" @click="go('/app/pages/member/level')">做任务 ›</view>
      </view>
      <view v-if="progress" class="growth" @click="go('/app/pages/member/level')">
        <view class="track">
          <view class="track-fill" :style="{ width: `${trackFillPercent}%` }" />
          <view v-for="n in progress.nodes" :key="n.id" class="node" :class="{ reached: n.reached, current: n.current, first: n.left === 0, last: n.left === 100 }" :style="{ left: `${nodeTrackLeft(n.left)}%` }">
            <view v-if="n.current" class="node-tip">{{ n.name }}</view>
          </view>
        </view>
        <view class="growth-text">
          <text>成长值 <text class="growth-num">{{ progress.growth }}</text></text>
          <text>{{ progress.next ? `距${progress.next.name}还差${progress.next.gap}成长值` : '已达最高等级' }}</text>
        </view>
      </view>
    </view>

    <view class="panel">
      <!-- 萝卜仓 · 省钱票券 -->
      <view class="carrot-ticket" @click="need(ORDERS)">
        <view class="ticket-left">
          <view class="ticket-head">
            <image class="carrot-icon" src="/addon/baijia_tools/static/design/mine/carrot.png" mode="aspectFit" />
            <text class="ticket-brand">萝卜仓</text>
            <text class="ticket-sub">已帮你省下</text>
          </view>
          <text class="ticket-amount">¥{{ money(savedTotal) }}</text>
        </view>
        <view class="ticket-divider">
          <view class="notch notch-top" />
          <view class="dash" />
          <view class="notch notch-bottom" />
        </view>
        <view class="ticket-right">
          <image class="milktea-icon" src="/addon/baijia_tools/static/design/mine/milktea.png" mode="aspectFit" />
          <text class="milktea-text">≈ {{ cups }} 杯奶茶</text>
        </view>
      </view>

      <!-- 等级兔左右滑动卡片 -->
      <view class="rabbit-wrap">
        <view class="rabbit-arrow" :class="{ disabled: tierIdx <= 0 }" @click="stepTier(-1)"><view class="tri left" /></view>
        <swiper class="rabbit-swiper" :current="tierIdx" @change="onTierSwipe" circular="false">
          <swiper-item v-for="(tier, idx) in RABBIT_TIERS" :key="tier.id" class="rabbit-slide" @click="need('/app/pages/member/level')">
            <view class="rabbit-info">
              <text class="rabbit-title">{{ tier.title }}</text>
              <text class="rabbit-sub">{{ idx === myTierIdx ? '当前等级' : (idx < myTierIdx ? '已解锁等级' : `成长值满 ${tier.minGrowth} 解锁`) }}</text>
            </view>
            <image class="rabbit-img" :src="tier.img" mode="aspectFit" />
          </swiper-item>
        </swiper>
        <view class="rabbit-arrow" :class="{ disabled: tierIdx >= RABBIT_TIERS.length - 1 }" @click="stepTier(1)"><view class="tri right" /></view>
      </view>

      <view v-if="perks.length" class="perks">
        <view v-for="perk in perks" :key="perk.title" class="perk">
          <image v-if="perk.icon" class="perk-icon" :src="img(perk.icon)" mode="aspectFit" />
          <text>{{ perk.title }}</text>
        </view>
      </view>

      <view class="stats">
        <view class="stat" @click="need('/app/pages/member/balance')"><text class="stat-num">{{ money(balanceTotal) }}</text><text class="stat-name">余额</text></view>
        <view class="stat" @click="need('/app/pages/member/point')"><text class="stat-num">{{ info ? (info.point || 0) : '--' }}</text><text class="stat-name">积分</text></view>
      </view>

      <view v-for="group in groups" :key="group.title" class="group">
        <view class="group-head">
          <text class="group-title">{{ group.title }}</text>
          <view class="group-more" @click="tap(group.more)"><text>{{ group.moreText }}</text><image class="chevron" src="/addon/baijia_tools/static/design/mine/chevron-right.png" /></view>
        </view>
        <view class="group-grid">
          <button v-for="item in group.items" :key="item.name" class="cell" :disabled="item.share && memberStore.token && !info?.member_id" :open-type="item.share && memberStore.token && info?.member_id ? 'share' : ''" @click="tap(item)">
            <image class="cell-icon" :src="`/addon/baijia_tools/static/design/mine/${item.icon}.png`" />
            <text class="cell-name">{{ item.name }}</text>
          </button>
        </view>
      </view>
    </view>
  </view>
  <BjTabbar current="mine" />
  <!-- #ifdef MP-WEIXIN -->
  <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="privacyReady = true" @disagree="privacyReady = false" @phone="onBindPhone" />
  <!-- #endif -->
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { onShow, onShareAppMessage } from '@dcloudio/uni-app'
import { buildShareAppPayload } from '@/utils/shareConfig'
import { explainPhoneError } from '../../lib/wechat-phone.mjs'
import { checkNeedPrivacyPrompt, clearPrivacyAccepted, isPrivacyDeniedDetail } from '@/utils/privacyConsent'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import { img } from '@/utils/common'
import BjTabbar from '../../components/bj-tabbar.vue'
import { openService } from '../../lib/launch.js'
import { levelProgress, levelPerks, RABBIT_TIERS, rabbitTierIndex, milkTeaCups } from '../../lib/level.mjs'
import { bindMobile } from '@/app/api/member'
import request from '@/utils/request'

const memberStore = useMemberStore()
const info = computed(() => memberStore.info)
const DEFAULT_AVATAR = '/addon/baijia_tools/static/design/rabbits/lv1.png'
const avatarBroken = ref(false)
watch(() => info.value?.headimg, () => { avatarBroken.value = false })
const avatarSrc = computed(() => (!avatarBroken.value && info.value?.headimg) ? img(info.value.headimg) : DEFAULT_AVATAR)
const balanceTotal = computed(() => info.value ? Number(info.value.balance || 0) + Number(info.value.money || 0) : null)
const money = (value) => (value === null || value === undefined) ? '--' : Number(value).toFixed(2)

const sys = uni.getSystemInfoSync()
const navTop = sys.statusBarHeight || 20
let navHeight = 44
// #ifdef MP-WEIXIN
const capsule = uni.getMenuButtonBoundingClientRect()
if (capsule && capsule.height) { navHeight = capsule.height + (capsule.top - navTop) * 2 }
// #endif

const ORDERS = '/addon/baijia_tools/pages/orders/index'
const PROMOTION = '/addon/baijia_tools/pages/promotion/index'
const PROMO_ORDERS = '/addon/baijia_tools/pages/promotion/orders'
const PROMO_TEAM = '/addon/baijia_tools/pages/promotion/team'
const PROMO_INVITE = '/addon/baijia_tools/pages/promotion/invite'
const PROMO_FAQ = '/addon/baijia_tools/pages/promotion/faq'
const PARTNER = '/addon/baijia_tools/pages/partner/index'

const groups = [
  { title: '订单中心', moreText: '全部', more: { url: ORDERS }, items: [
    { name: '我的消费', icon: 'orders', url: ORDERS },
    { name: '霸王餐', icon: 'bawangcan', service: 'bawangcan' },
    { name: '我的积分', icon: 'point', url: '/app/pages/member/point' },
    { name: '我的余额', icon: 'balance', url: '/app/pages/member/balance' }
  ] },
  { title: '推广管理', moreText: '进入', more: { url: PROMOTION }, items: [
    { name: '订单管理', icon: 'order-manage', url: PROMO_ORDERS },
    { name: '收益明细', icon: 'income', url: PROMOTION },
    { name: '我的粉丝', icon: 'fans', url: PROMO_TEAM },
    { name: '邀请好友', icon: 'invite', url: PROMO_INVITE }
  ] },
  { title: '合伙人管理', moreText: '进入', more: { url: PARTNER }, items: [
    { name: '店铺订单', icon: 'shop', url: PARTNER + '?tab=orders' },
    { name: '店铺收益', icon: 'shop-income', url: PARTNER + '?tab=income' },
    { name: '帮助中心', icon: 'help', page: PROMO_FAQ },
    { name: '邀请好友', icon: 'invite', url: PROMO_INVITE },
    { name: '发圈素材', icon: 'material', url: PROMO_INVITE },
    { name: '店铺海报', icon: 'poster', url: PARTNER + '?tab=poster' }
  ] }
]

const DEFAULT_LEVELS = RABBIT_TIERS.slice(0, 4).map((t) => ({
  level_id: t.id,
  level_name: t.title,
  growth: t.minGrowth
}))
const levels = ref([])
const savedTotal = ref(0)
let levelsLoad = null
const activeLevels = computed(() => (levels.value && levels.value.length) ? levels.value : DEFAULT_LEVELS)
const progress = computed(() => info.value ? levelProgress(activeLevels.value, info.value.growth, info.value.member_level) : null)
// Match Moonvy design: nodes span 15%..94% so the active tooltip centers cleanly over the first dot with a leading filled segment.
const NODE_MIN = 15
const NODE_MAX = 94
const nodeTrackLeft = (rawLeft) => +(NODE_MIN + (Math.max(0, Math.min(100, Number(rawLeft) || 0)) / 100) * (NODE_MAX - NODE_MIN)).toFixed(2)
const trackFillPercent = computed(() => {
  const p = progress.value
  if (!p) return 0
  if (p.percent >= 100) return 100
  if (!p.nodes.some((n) => n.reached)) return 0
  return +(NODE_MIN + (p.percent / 100) * (NODE_MAX - NODE_MIN)).toFixed(2)
})
const perks = computed(() => {
  const id = info.value && info.value.member_level
  return levelPerks(levels.value.find((l) => l.level_id == id)).slice(0, 4)
})
const myTierIdx = computed(() => rabbitTierIndex(info.value?.growth || 0))
const tierIdx = ref(0)
watch(myTierIdx, (v) => { tierIdx.value = v }, { immediate: true })
const currentTier = computed(() => RABBIT_TIERS[tierIdx.value] || RABBIT_TIERS[0])
const cups = computed(() => milkTeaCups(savedTotal.value))

function stepTier(delta) {
  const next = tierIdx.value + delta
  if (next >= 0 && next < RABBIT_TIERS.length) tierIdx.value = next
}
function onTierSwipe(e) {
  const idx = Number(e?.detail?.current)
  if (!Number.isNaN(idx) && idx >= 0 && idx < RABBIT_TIERS.length) tierIdx.value = idx
}

onShow(() => {
  checkNeedPrivacyPrompt((need) => { privacyReady.value = !need })
  if (!memberStore.token) {
    savedTotal.value = 0
    return
  }
  memberStore.getMemberInfo()
  request.get('baijia_tools/cps/summary', {}, { showErrorMessage: false })
    .then((res) => {
      const d = res.data || {}
      savedTotal.value = d.total_saved !== undefined && d.total_saved !== null
        ? Number(d.total_saved)
        : Number(d.credited || 0) + Number(d.pending || 0)
    })
    .catch(() => {})
  if (!levelsLoad) {
    levelsLoad = request.get('member/level', {}, { showErrorMessage: false })
      .then((res) => { levels.value = res.data || [] })
      .catch(() => { levelsLoad = null })
  }
})

const go = (url) => uni.navigateTo({ url })
const login = () => useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/mine/index' })
const need = (url) => (memberStore.token ? go(url) : login())
const wxPrivacyPopupRef = ref(null)
const privacyReady = ref(false)
function openPhonePrivacy() {
  wxPrivacyPopupRef.value?.openForPhone?.()
}
async function onBindPhone(e) {
  if (isPrivacyDeniedDetail(e?.detail)) {
    clearPrivacyAccepted()
    privacyReady.value = false
    openPhonePrivacy()
    return
  }
  const err = explainPhoneError(e.detail, wxPrivacyPopupRef, false)
  if (err) { uni.showToast({ title: err, icon: 'none' }); return }
  uni.showLoading({ title: '绑定中' })
  try {
    await bindMobile({ mobile_code: e.detail.code })
    await memberStore.getMemberInfo()
    uni.showToast({ title: '手机号绑定成功', icon: 'success' })
  } catch (ex) {
    if (ex?.msg) uni.showToast({ title: ex.msg, icon: 'none' })
  } finally { uni.hideLoading() }
}
const tap = (item) => {
  if (item.share) {
    if (!memberStore.token) login()
    return
  }
  if (item.service) openService(item.service)
  else if (item.page) go(item.page)
  else need(item.url)
}

onShareAppMessage(() => buildShareAppPayload('/addon/baijia_tools/pages/home/index' + (info.value?.member_id ? '?mid=' + info.value.member_id : '')))
</script>

<style scoped>
@import "../../styles/base.css";
.mine { min-height: 100vh; background: #fff; color: #202120; font-size: 28rpx; padding-bottom: calc(192rpx + env(safe-area-inset-bottom)); }
.top { padding-left: 32rpx; padding-right: 32rpx; padding-bottom: 48rpx; background: linear-gradient(180deg, #dffb63 0%, #e7fb7f 70%, #eefc9a 100%); }
.nav-row { display: flex; align-items: center; }
.gear-btn { width: 64rpx; height: 64rpx; border-radius: 50%; background: rgba(255, 255, 255, 0.72); display: flex; align-items: center; justify-content: center; }
.gear-icon { font-size: 36rpx; color: #202120; line-height: 1; }
.profile { display: flex; align-items: center; padding-top: 28rpx; }
.avatar { width: 112rpx; height: 112rpx; border-radius: 50%; border: 4rpx solid #fff; flex-shrink: 0; background: #fff; }
.profile-copy { flex: 1; min-width: 0; padding-left: 24rpx; }
.nickname { display: block; font-size: 36rpx; font-weight: 800; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.uid-row { display: flex; align-items: center; gap: 12rpx; margin-top: 6rpx; flex-wrap: wrap; }
.uid { display: block; font-size: 22rpx; color: #6b6d69; }
.bind-phone-pill { margin: 0; padding: 0 18rpx; height: 38rpx; line-height: 38rpx; border-radius: 20rpx; background: rgba(32, 33, 32, .85); color: #d4fa20; font-size: 20rpx; font-weight: 600; border: none; }
.bind-phone-pill::after { border: none; }
.task { flex-shrink: 0; padding: 0 28rpx; height: 64rpx; line-height: 64rpx; border-radius: 32rpx; background: #202120; color: #fff; font-size: 24rpx; font-weight: 600; }
.growth { margin-top: 112rpx; }
.track { position: relative; height: 10rpx; margin: 0; border-radius: 40rpx; background: #e6e6c6; }
.track-fill { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 40rpx; background: #1d1d1d; }
.node { position: absolute; top: 50%; width: 22rpx; height: 22rpx; margin: -11rpx 0 0 -11rpx; border-radius: 50%; background: #d9d9d9; border: 4rpx solid #ffffff; box-sizing: border-box; z-index: 2; }
.node.reached, .node.current { background: #1d1d1d; border-color: #ffffff; }
.node-tip { position: absolute; bottom: 32rpx; left: 50%; transform: translateX(-50%); padding: 10rpx 22rpx; border-radius: 14rpx; background: #1d1d1d; color: #ffffff; font-size: 24rpx; font-weight: 600; line-height: 1.3; white-space: nowrap; }
.node-tip::after { content: ''; position: absolute; left: 50%; bottom: -9rpx; transform: translateX(-50%); width: 0; height: 0; border-left: 10rpx solid transparent; border-right: 10rpx solid transparent; border-top: 10rpx solid #1d1d1d; }
.node.last .node-tip { left: auto; right: -16rpx; transform: none; }
.node.last .node-tip::after { left: auto; right: 17rpx; transform: none; }
.growth-text { display: flex; justify-content: space-between; margin-top: 26rpx; font-size: 24rpx; color: #5b5e58; }
.growth-num { color: #202120; font-weight: 800; }

.panel { padding: 36rpx 32rpx 0; background: #fff; }
.carrot-ticket { display: flex; align-items: stretch; border-radius: 24rpx; overflow: hidden; border: 2rpx solid #ece9dc; background: #fffcf1; }
.ticket-left { flex: 1; padding: 24rpx 28rpx; display: flex; flex-direction: column; justify-content: center; }
.ticket-head { display: flex; align-items: center; gap: 10rpx; }
.carrot-icon { width: 30rpx; height: 30rpx; }
.ticket-brand { font-size: 26rpx; font-weight: 700; color: #202120; }
.ticket-sub { font-size: 22rpx; color: #8a8c88; }
.ticket-amount { margin-top: 10rpx; font-size: 48rpx; font-weight: 800; color: #202120; line-height: 1.1; }
.ticket-divider { position: relative; width: 24rpx; background: linear-gradient(90deg, #fffcf1 50%, #e7f99e 50%); display: flex; justify-content: center; }
.dash { width: 0; border-left: 2rpx dashed #d2d9b8; margin: 16rpx 0; }
.notch { position: absolute; left: 2rpx; width: 20rpx; height: 20rpx; border-radius: 50%; background: #fff; }
.notch-top { top: -12rpx; }
.notch-bottom { bottom: -12rpx; }
.ticket-right { width: 210rpx; background: #e7f99e; padding: 18rpx 16rpx; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.milktea-icon { width: 64rpx; height: 74rpx; }
.milktea-text { margin-top: 8rpx; font-size: 22rpx; font-weight: 600; color: #3c4520; }

.rabbit-wrap { display: flex; align-items: center; margin-top: 32rpx; padding: 18rpx 0 24rpx; border-bottom: 1rpx solid #f1f0eb; }
.rabbit-arrow { width: 40rpx; height: 80rpx; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.rabbit-arrow.disabled { opacity: 0.25; }
.tri { width: 0; height: 0; border-top: 10rpx solid transparent; border-bottom: 10rpx solid transparent; }
.tri.left { border-right: 14rpx solid #202120; }
.tri.right { border-left: 14rpx solid #202120; }
.rabbit-swiper { flex: 1; height: 152rpx; min-width: 0; }
.rabbit-slide { display: flex; align-items: center; justify-content: space-between; padding: 0 12rpx; box-sizing: border-box; }
.rabbit-info { flex: 1; min-width: 0; padding-right: 16rpx; }
.rabbit-title { display: block; font-size: 40rpx; font-weight: 800; color: #202120; line-height: 1.25; }
.rabbit-sub { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 10rpx; }
.rabbit-img { width: 136rpx; height: 136rpx; flex-shrink: 0; }

.perks { display: flex; flex-wrap: wrap; gap: 16rpx 32rpx; padding: 20rpx 0 0; }
.perk { display: flex; align-items: center; font-size: 24rpx; }
.perk-icon { width: 48rpx; height: 48rpx; margin-right: 10rpx; border-radius: 50%; background: #f7f5f2; }

.stats { display: flex; padding: 36rpx 0; border-bottom: 1rpx solid #f1f0eb; }
.stat { flex: 1; text-align: center; }
.stat + .stat { border-left: 1rpx solid #f1f0eb; }
.stat-num { display: block; font-size: 40rpx; font-weight: 800; color: #202120; }
.stat-name { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 8rpx; }

.group { padding: 40rpx 0 16rpx; }
.group-head { display: flex; justify-content: space-between; align-items: center; }
.group-title { font-size: 32rpx; font-weight: 800; }
.group-more { display: flex; align-items: center; font-size: 24rpx; color: #8a8c88; }
.chevron { width: 28rpx; height: 28rpx; margin-left: 4rpx; }
.group-grid { display: flex; flex-wrap: wrap; margin-top: 20rpx; }
.cell { width: 25%; background: transparent; padding: 18rpx 0 22rpx; line-height: 1.4; display: flex; flex-direction: column; align-items: center; border: none; }
.cell::after { border: none; }
.cell-icon { width: 48rpx; height: 48rpx; }
.cell-name { font-size: 24rpx; color: #202120; margin-top: 12rpx; }
</style>
