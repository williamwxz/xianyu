<template>
  <view class="shop-page">
    <view class="hero">
      <BjNav title="我的小店" />
      <view v-if="!member.token" class="center-box">
        <text class="note">登录后查看合伙人小店</text>
        <button class="dark-btn" @click="login">立即登录</button>
      </view>
      <view v-else-if="state === 'loading'" class="center-box">
        <text class="note">加载中…</text>
      </view>
      <view v-else-if="state === 'error'" class="center-box">
        <text class="note">加载失败</text>
        <button class="dark-btn" @click="refresh">点击重试</button>
      </view>
      <view v-else-if="!shop" class="center-box">
        <text class="empty-h">还没有开通合伙人店铺</text>
        <text class="note">店铺由平台在后台为合伙人开通。开通后，顾客从你的店铺链接或店铺码进入下单，订单会记在你的店铺。</text>
      </view>
      <template v-else>
        <view class="shop-head" @click="go('/addon/baijia_tools/pages/partner/settings')">
          <image v-if="shop.avatar" class="shop-avatar" :src="img(shop.avatar)" mode="aspectFill" />
          <view v-else class="shop-avatar shop-empty">{{ (shop.shop_name || '店').slice(0, 1) }}</view>
          <view class="shop-meta">
            <view class="name-row">
              <text class="shop-name">{{ shop.shop_name }}</text>
              <text class="status-tag">{{ shop.status === 1 ? '营业中' : '已停用' }}</text>
            </view>
            <text class="shop-intro">{{ shop.intro || '欢迎光临本店 · 点击配置店铺资料 ›' }}</text>
          </view>
        </view>
        <view class="contact-row">
          <view class="contact-pill" @click="copyWechat">
            <text class="c-text">{{ shop.wechat || '未填微信号' }}</text>
            <text class="c-act">{{ shop.wechat ? '复制' : '去填写' }}</text>
          </view>
          <view class="contact-pill" @click="callPhone">
            <text class="c-text">{{ shop.phone || '未填电话' }}</text>
            <text class="c-act">{{ shop.phone ? '拨打' : '去填写' }}</text>
          </view>
        </view>
      </template>
    </view>

    <template v-if="shop">
      <!-- 3 指标 -->
      <view class="stats-bar">
        <view class="stat" @click="openPanel('orders')">
          <text class="s-num">{{ shop.today_orders ?? 0 }}</text>
          <text class="s-label">今日订单</text>
        </view>
        <view class="stat border-l" @click="openPanel('income')">
          <text class="s-num">{{ shop.total_commission ?? '0.00' }}</text>
          <text class="s-label">累计佣金</text>
        </view>
        <view class="stat border-l" @click="go('/app/pages/member/commission')">
          <text class="s-num">{{ shop.withdrawable ?? '0.00' }}</text>
          <text class="s-label">可提现</text>
        </view>
      </view>

      <!-- 快捷视图切换：小店主页 / 店铺订单 / 店铺收益 -->
      <view class="mode-tabs">
        <view class="m-tab" :class="{ active: panel === 'home' }" @click="panel = 'home'">小店主页</view>
        <view class="m-tab" :class="{ active: panel === 'orders' }" @click="openPanel('orders')">店铺订单</view>
        <view class="m-tab" :class="{ active: panel === 'income' }" @click="openPanel('income')">店铺收益</view>
      </view>

      <!-- 小店主页：本店业务 + 小店商品 -->
      <view v-if="panel === 'home'" class="content">
        <view class="section">
          <view class="sec-head">
            <text class="sec-title">本店业务</text>
            <text class="sec-link" @click="go('/addon/baijia_tools/pages/partner/buttons')">去选择 ›</text>
          </view>
          <view v-if="visibleButtons.length" class="btn-grid">
            <view v-for="btn in visibleButtons" :key="btn.id" class="biz-cell" @click="openBizLink(btn.link_url)">
              <image class="biz-icon" :src="btn.icon || '/addon/baijia_tools/static/design/mine/shop.png'" mode="aspectFit" />
              <text class="biz-name">{{ btn.name }}</text>
            </view>
          </view>
          <view v-else class="sec-empty">
            <text class="sec-tip">还没有配置业务按钮</text>
            <view class="dark-pill-sm" @click="go('/addon/baijia_tools/pages/partner/buttons')">去添加</view>
          </view>
        </view>

        <view class="section">
          <view class="sec-head">
            <text class="sec-title">小店商品</text>
            <text class="sec-link" @click="go('/addon/baijia_tools/pages/partner/goods')">去选品 ›</text>
          </view>
          <view v-if="shop.goods && shop.goods.length" class="goods-grid">
            <view v-for="g in shop.goods" :key="g.id" class="goods-card" @click="openGoods(g)">
              <image class="g-cover" :src="g.cover" mode="aspectFill" />
              <view class="g-body">
                <text class="g-title">{{ g.title }}</text>
                <view class="g-foot">
                  <text class="g-price">¥{{ g.price }}</text>
                  <text class="g-sales">已售 {{ g.sales || 0 }}</text>
                </view>
              </view>
            </view>
          </view>
          <view v-else class="sec-empty">
            <text class="sec-tip">还没有选品，去给小店挑几件</text>
            <view class="dark-pill-sm" @click="go('/addon/baijia_tools/pages/partner/goods')">去选品</view>
          </view>
        </view>
      </view>

      <!-- 店铺订单 -->
      <view v-else-if="panel === 'orders'" class="content">
        <view class="filters">
          <text v-for="f in FILTERS" :key="f.key" class="filter" :class="{ active: filter === f.key }" @click="setFilter(f.key)">{{ f.name }}</text>
        </view>
        <text class="sub-note">只显示顾客从本店链接或店铺码进入后下的订单，不含邀请好友订单。</text>
        <view v-for="order in orders" :key="order.id" class="order-card">
          <view class="o-row"><text class="o-title">{{ order.title }}</text><text class="o-status">{{ order.status_name }}</text></view>
          <text class="o-meta">{{ order.source_name }} · {{ order.pay_time }} · 实付 ¥{{ order.pay_amount }}</text>
          <text v-if="order.reward && order.reward.state !== 'none'" class="o-meta">店铺奖励：{{ order.reward.text }}{{ ['credited', 'pending'].includes(order.reward.state) ? ' ¥' + order.reward.amount : '' }}</text>
        </view>
        <text v-if="listLoading" class="sub-note center">加载中…</text>
        <button v-else-if="listError" class="more-btn" @click="loadOrders">加载失败，点击重试</button>
        <button v-else-if="more" class="more-btn" @click="loadOrders">加载更多</button>
        <text v-else-if="!orders.length" class="sub-note center">暂无店铺订单</text>
      </view>

      <!-- 店铺收益 -->
      <view v-else class="content">
        <text v-if="!income" class="sub-note center">加载中…</text>
        <template v-else>
          <view class="income-grid">
            <view class="ic-card"><text class="ic-n">{{ income.pending.orders }}</text><text class="ic-l">待结算 · ¥{{ income.pending.turnover }}</text></view>
            <view class="ic-card"><text class="ic-n">{{ income.settled.orders }}</text><text class="ic-l">已结算 · ¥{{ income.settled.turnover }}</text></view>
            <view class="ic-card"><text class="ic-n">{{ income.invalid.orders }}</text><text class="ic-l">已失效 · ¥{{ income.invalid.turnover }}</text></view>
          </view>
          <view class="rev-card">
            <view class="o-row"><text class="o-title">店铺奖励已入账</text><text class="rev-num">¥{{ income.revenue.credited }}</text></view>
            <view v-if="Number(income.revenue.pending) > 0" class="o-row"><text class="o-meta">待结算</text><text class="o-status">¥{{ income.revenue.pending }}</text></view>
            <view v-if="income.revenue.reconcile_orders" class="o-row"><text class="o-meta">待对账订单</text><text class="o-status">{{ income.revenue.reconcile_orders }} 笔</text></view>
            <text class="sub-note">{{ income.revenue.note }}。上方笔数和金额为顾客实付，退款或失效的订单计入已失效。已入账奖励可在佣金中提现。</text>
          </view>
        </template>
      </view>

      <!-- 底部黑色胶囊操作栏 -->
      <view class="dock-wrap">
        <view class="dock">
          <button class="dock-btn" open-type="share" :disabled="shop.status !== 1">
            <text class="dock-ico">🏪</text>
            <text class="dock-txt">分享小店</text>
          </button>
          <view class="dock-div" />
          <view class="dock-btn" @click="openPoster">
            <text class="dock-ico">🧾</text>
            <text class="dock-txt">店铺招牌</text>
          </view>
          <view class="dock-div" />
          <view class="dock-btn" @click="go('/addon/baijia_tools/pages/partner/goods')">
            <text class="dock-ico">🏷️</text>
            <text class="dock-txt">选品</text>
          </view>
        </view>
      </view>
    </template>

    <!-- 店铺招牌二维码弹窗 -->
    <view v-if="posterOpen" class="mask" @click="posterOpen = false">
      <view class="poster-sheet" @click.stop>
        <view class="p-head">
          <text class="p-title">{{ shop?.shop_name }} · 店铺招牌</text>
          <text class="p-close" @click="posterOpen = false">×</text>
        </view>
        <text class="p-sub">保存店铺码张贴或发给顾客，扫码进入下单即归属本店</text>
        <image v-if="qrcode" class="p-qr" :src="qrcode" mode="aspectFit" show-menu-by-longpress />
        <view v-else class="p-qr-empty">
          <text>{{ qrLoading ? '生成店铺码中…' : '暂未生成店铺码' }}</text>
          <button v-if="!qrLoading && shop?.status === 1" class="dark-btn" @click="loadQrcode">生成店铺码</button>
        </view>
        <text v-if="qrcode" class="p-tip">长按店铺码保存到相册</text>
      </view>
    </view>

    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="onPrivacyAgreed" @disagree="pendingCopyWechat = false" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onLoad, onShow, onShareAppMessage } from '@dcloudio/uni-app'
import { buildShareAppPayload } from '@/utils/shareConfig'
import { copyWithPrivacy } from '@/utils/privacyConsent'
import request from '@/utils/request'
import { img } from '@/utils/common'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import BjNav from '../../components/bj-nav.vue'
import { openMeituanProduct } from '../../lib/launch.js'

const FILTERS = [
  { key: '', name: '全部' },
  { key: 'pending', name: '待结算' },
  { key: 'settled', name: '已结算' },
  { key: 'invalid', name: '已失效' }
]

const member = useMemberStore()
const panel = ref('home')
const filter = ref('')
const state = ref('idle')
const shop = ref(null)
const orders = ref([])
const page = ref(1)
const more = ref(false)
const listLoading = ref(false)
const listError = ref(false)
const income = ref(null)
const posterOpen = ref(false)
const qrcode = ref('')
const qrLoading = ref(false)
const wxPrivacyPopupRef = ref(null)
const pendingCopyWechat = ref(false)
let version = 0

const visibleButtons = computed(() => (shop.value?.buttons || []).filter((b) => Number(b.visible) !== 0))

const go = (url) => uni.navigateTo({ url })
const login = () => useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/partner/index' })

function openPanel(name) {
  panel.value = name
  if (name === 'orders' && !orders.value.length && !listLoading.value) loadOrders()
  if (name === 'income' && !income.value) loadIncome()
}

function openPoster() {
  posterOpen.value = true
  if (!qrcode.value) loadQrcode()
}

function copyWechat(allowRetry = true) {
  if (!shop.value?.wechat) return go('/addon/baijia_tools/pages/partner/settings')
  copyWithPrivacy(shop.value.wechat, {
    successMsg: '微信号已复制',
    popupRef: wxPrivacyPopupRef,
    allowRetry,
    onNeedPrivacy: () => { pendingCopyWechat.value = true }
  })
}

function onPrivacyAgreed() {
  if (!pendingCopyWechat.value) return
  pendingCopyWechat.value = false
  copyWechat(false)
}

function callPhone() {
  if (!shop.value?.phone) return go('/addon/baijia_tools/pages/partner/settings')
  uni.makePhoneCall({ phoneNumber: shop.value.phone })
}

function openBizLink(url) {
  if (!url) return
  uni.navigateTo({ url, fail: () => uni.reLaunch({ url }) })
}

function openGoods(g) {
  if (g.source === 'meituan') {
    let extra = {}
    try { extra = g.payload ? JSON.parse(g.payload) : {} } catch {}
    openMeituanProduct({
      id: extra.id || g.item_id,
      platform: extra.platform,
      biz_line: extra.biz_line ?? ''
    })
  } else {
    go('/addon/baijia_tools/pages/catalog/index')
  }
}

function setFilter(next) {
  if (filter.value === next) return
  filter.value = next
  orders.value = []
  page.value = 1
  more.value = false
  loadOrders()
}

async function refresh() {
  if (!member.token) return
  const current = ++version
  state.value = 'loading'
  income.value = null
  orders.value = []
  page.value = 1
  more.value = false
  listError.value = false
  try {
    const { data } = await request.get('baijia_tools/partner/shop', {}, { showErrorMessage: false })
    if (current !== version) return
    shop.value = data.shop
    state.value = 'ready'
    if (shop.value) {
      if (panel.value === 'orders') loadOrders()
      if (panel.value === 'income') loadIncome()
      if (posterOpen.value && !qrcode.value) loadQrcode()
    }
  } catch {
    if (current === version) state.value = 'error'
  }
}

async function loadOrders() {
  if (!shop.value || listLoading.value) return
  const current = version
  listLoading.value = true
  listError.value = false
  try {
    const { data } = await request.get('baijia_tools/partner/orders', { page: page.value, tab: filter.value }, { showErrorMessage: false })
    if (current !== version) return
    orders.value.push(...(data.list || []))
    more.value = !!data.has_more
    page.value++
  } catch {
    if (current === version) listError.value = true
  } finally {
    if (current === version) listLoading.value = false
  }
}

function loadIncome() {
  if (!shop.value) return
  const current = version
  request.get('baijia_tools/partner/income', {}, { showErrorMessage: false })
    .then(({ data }) => { if (current === version) income.value = data })
    .catch(() => {})
}

async function loadQrcode() {
  if (!shop.value || qrLoading.value) return
  qrLoading.value = true
  try {
    const { data } = await request.get('baijia_tools/partner/qrcode')
    qrcode.value = data.qrcode || ''
  } finally {
    qrLoading.value = false
  }
}

onLoad((query) => {
  if (query?.tab === 'orders' || query?.tab === 'income') panel.value = query.tab
  if (query?.tab === 'poster') posterOpen.value = true
})

onShow(() => {
  refresh()
  if (posterOpen.value && shop.value && !qrcode.value) loadQrcode()
})

onShareAppMessage(() => buildShareAppPayload('/addon/baijia_tools/pages/home/index' + (shop.value ? `?shop=${shop.value.id}` : '')))
</script>

<style scoped>
.shop-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(160rpx + env(safe-area-inset-bottom)); }
.hero { background: linear-gradient(180deg, #dffb63 0%, #eafca1 80%, #fff 100%); padding-bottom: 28rpx; }
.center-box { padding: 48rpx 40rpx; text-align: center; }
.empty-h { display: block; font-size: 32rpx; font-weight: 800; margin-bottom: 12rpx; }
.note { display: block; font-size: 26rpx; color: #5b5e58; line-height: 1.6; }
.dark-btn { display: inline-block; margin-top: 24rpx; padding: 0 48rpx; height: 80rpx; line-height: 80rpx; border-radius: 40rpx; background: #1e1f1e; color: #d4fa20; font-size: 28rpx; font-weight: 700; border: none; }

.shop-head { display: flex; align-items: center; padding: 20rpx 32rpx 24rpx; }
.shop-avatar { width: 108rpx; height: 108rpx; border-radius: 50%; border: 4rpx solid #fff; flex-shrink: 0; }
.shop-empty { background: #202120; color: #d4fa20; font-size: 44rpx; font-weight: 800; line-height: 100rpx; text-align: center; }
.shop-meta { flex: 1; min-width: 0; padding-left: 22rpx; }
.name-row { display: flex; align-items: center; gap: 14rpx; }
.shop-name { font-size: 36rpx; font-weight: 800; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.status-tag { padding: 4rpx 16rpx; border-radius: 8rpx; background: #202120; color: #fff; font-size: 20rpx; flex-shrink: 0; }
.shop-intro { display: block; font-size: 22rpx; color: #5b5e58; margin-top: 8rpx; }

.contact-row { display: flex; gap: 16rpx; padding: 0 32rpx; }
.contact-pill { flex: 1; display: flex; align-items: center; justify-content: space-between; background: rgba(255, 255, 255, 0.9); border-radius: 20rpx; padding: 18rpx 22rpx; font-size: 24rpx; }
.c-text { color: #5b5e58; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; max-width: 210rpx; }
.c-act { color: #679c00; font-weight: 700; flex-shrink: 0; }

.stats-bar { display: flex; padding: 28rpx 0; border-bottom: 1rpx solid #f1f0eb; }
.stat { flex: 1; text-align: center; }
.stat.border-l { border-left: 1rpx solid #f1f0eb; }
.s-num { display: block; font-size: 40rpx; font-weight: 800; }
.s-label { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 6rpx; }

.mode-tabs { display: flex; padding: 12rpx 32rpx 0; border-bottom: 1rpx solid #f1f0eb; }
.m-tab { flex: 1; text-align: center; padding: 22rpx 0; font-size: 28rpx; color: #8a8c88; position: relative; }
.m-tab.active { color: #202120; font-weight: 800; }
.m-tab.active::after { content: ''; position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 56rpx; height: 6rpx; border-radius: 3rpx; background: #202120; }

.content { padding: 28rpx 32rpx; }
.section { margin-bottom: 44rpx; }
.sec-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24rpx; }
.sec-title { font-size: 32rpx; font-weight: 800; }
.sec-link { font-size: 24rpx; color: #8a8c88; }
.sec-empty { text-align: center; padding: 32rpx 0; }
.sec-tip { display: block; font-size: 24rpx; color: #9a9c97; margin-bottom: 24rpx; }
.dark-pill-sm { display: inline-block; padding: 18rpx 64rpx; border-radius: 40rpx; background: #1e1f1e; color: #fff; font-size: 26rpx; font-weight: 600; }

.btn-grid { display: flex; flex-wrap: wrap; }
.biz-cell { width: 25%; display: flex; flex-direction: column; align-items: center; padding: 16rpx 0; }
.biz-icon { width: 76rpx; height: 76rpx; border-radius: 20rpx; }
.biz-name { font-size: 24rpx; margin-top: 10rpx; color: #202120; }

.goods-grid { display: flex; flex-wrap: wrap; gap: 20rpx; }
.goods-card { width: calc(50% - 10rpx); background: #fafaf6; border-radius: 20rpx; overflow: hidden; }
.g-cover { width: 100%; height: 240rpx; background: #eee; }
.g-body { padding: 16rpx; }
.g-title { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: 26rpx; font-weight: 600; line-height: 1.35; height: 70rpx; }
.g-foot { display: flex; align-items: baseline; justify-content: space-between; margin-top: 10rpx; }
.g-price { color: #e53935; font-size: 30rpx; font-weight: 800; }
.g-sales { font-size: 20rpx; color: #9a9c97; }

.filters { display: flex; gap: 16rpx; margin-bottom: 16rpx; }
.filter { padding: 10rpx 24rpx; border-radius: 28rpx; background: #f4f5f0; font-size: 24rpx; color: #6e706b; }
.filter.active { background: #202120; color: #d4fa20; font-weight: 700; }
.sub-note { display: block; font-size: 22rpx; color: #8a8c88; line-height: 1.6; margin-bottom: 16rpx; }
.sub-note.center { text-align: center; padding: 48rpx 0; }
.order-card { background: #fafaf6; border-radius: 20rpx; padding: 24rpx; margin-bottom: 16rpx; }
.o-row { display: flex; justify-content: space-between; align-items: center; gap: 16rpx; }
.o-title { font-size: 28rpx; font-weight: 700; flex: 1; }
.o-status { font-size: 24rpx; color: #202120; font-weight: 600; }
.o-meta { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 8rpx; }
.more-btn { margin-top: 16rpx; background: #f4f5f0; color: #202120; border-radius: 40rpx; font-size: 26rpx; }

.income-grid { display: flex; gap: 16rpx; margin-bottom: 20rpx; }
.ic-card { flex: 1; background: #fafaf6; border-radius: 20rpx; padding: 24rpx 12rpx; text-align: center; }
.ic-n { display: block; font-size: 38rpx; font-weight: 800; }
.ic-l { display: block; font-size: 20rpx; color: #8a8c88; margin-top: 8rpx; }
.rev-card { background: #fafaf6; border-radius: 20rpx; padding: 28rpx; }
.rev-num { font-size: 36rpx; font-weight: 800; color: #e53935; }

.dock-wrap { position: fixed; left: 0; right: 0; bottom: calc(28rpx + env(safe-area-inset-bottom)); display: flex; justify-content: center; z-index: 30; pointer-events: none; }
.dock { pointer-events: auto; display: flex; align-items: center; background: #1e1f1e; border-radius: 56rpx; padding: 14rpx 28rpx; box-shadow: 0 12rpx 32rpx rgba(0, 0, 0, 0.2); }
.dock-btn { display: flex; align-items: center; gap: 10rpx; padding: 8rpx 22rpx; background: transparent; color: #fff; font-size: 26rpx; font-weight: 600; border: none; line-height: 1.4; }
.dock-btn::after { border: none; }
.dock-ico { font-size: 30rpx; }
.dock-txt { color: #fff; }
.dock-div { width: 1rpx; height: 32rpx; background: rgba(255, 255, 255, 0.2); }

.mask { position: fixed; top: 0; right: 0; bottom: 0; left: 0; background: rgba(0, 0, 0, 0.45); z-index: 99; display: flex; align-items: flex-end; }
.poster-sheet { width: 100%; background: #fff; border-radius: 36rpx 36rpx 0 0; padding: 32rpx 36rpx calc(48rpx + env(safe-area-inset-bottom)); text-align: center; }
.p-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12rpx; }
.p-title { font-size: 32rpx; font-weight: 800; }
.p-close { font-size: 48rpx; color: #8a8c88; line-height: 1; }
.p-sub { display: block; font-size: 24rpx; color: #8a8c88; margin-bottom: 24rpx; }
.p-qr { width: 380rpx; height: 380rpx; margin: 0 auto; display: block; }
.p-qr-empty { width: 380rpx; height: 380rpx; margin: 0 auto; border-radius: 20rpx; background: #f4f5f0; color: #8a8c88; display: flex; flex-direction: column; align-items: center; justify-content: center; font-size: 26rpx; }
.p-tip { display: block; margin-top: 20rpx; font-size: 24rpx; color: #6e706b; }
</style>
