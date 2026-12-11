<template>
  <view class="ord-page">
    <view class="hero">
      <view v-if="order" class="hero-inner">
        <view class="hero-row">
          <text class="brand-tag">{{ order.brand_name || '在线点餐' }}</text>
          <text :class="['state-badge', stateTone]">{{ order.status }}</text>
        </view>
        <text class="hero-headline">{{ heroHeadline }}</text>
        <text class="hero-sub">{{ heroSub }}</text>
      </view>
      <view v-else class="hero-inner">
        <text class="hero-headline">{{ loadError ? '订单加载失败' : '正在加载订单…' }}</text>
        <text class="hero-sub">{{ loadError ? '请检查网络后点击下方刷新重试' : '请稍候' }}</text>
      </view>
    </view>

    <view v-if="order" class="body">
      <!-- Post-payment or pending subscribe reminder bar -->
      <view v-if="showSubscribeBanner" class="notify-bar">
        <view class="notify-left">
          <text class="nc-iconfont nc-icon-xiaoxiV6xx notify-ico"></text>
          <text class="notify-txt">{{ subscribed ? '已开启微信通知，出取餐码后将第一时间提醒您' : '开启微信提醒，出取餐码后点消息直达本页看码' }}</text>
        </view>
        <button v-if="!subscribed && tmplIds.length" class="notify-btn" @click="askSubscribe(true)">开启提醒</button>
      </view>

      <!-- Main Moonvy pickup ticket card -->
      <view class="ticket-card">
        <view v-if="order.pickup" class="pickup-section">
          <text class="pickup-kicker">到店凭码 / 扫码取餐</text>
          <view class="pickup-code-row">
            <text class="pickup-code" selectable>{{ order.pickup }}</text>
            <button class="copy-pill" @click="copyText(order.pickup, '取餐码已复制')">复制</button>
          </view>

          <view class="qr-box">
            <image
              v-if="order.pickup_qr"
              class="qr-img"
              :src="order.pickup_qr"
              mode="aspectFit"
              show-menu-by-longpress
              @click="previewQr"
            />
            <canvas
              v-else-if="qrReady"
              canvas-id="pickupQr"
              class="qr-canvas"
              :style="{ width: qrSizePx + 'px', height: qrSizePx + 'px' }"
            />
          </view>
          <text class="qr-caption">{{ order.pickup_qr ? '点击放大或长按保存取餐二维码' : '取餐码二维码（也可直接向店员报码取餐）' }}</text>
        </view>

        <view v-else-if="isWaiting" class="waiting-section">
          <view class="wait-dot-ring">
            <text class="nc-iconfont nc-icon-shijianV6xx wait-ico"></text>
          </view>
          <text class="wait-title">{{ order.status }}</text>
          <text class="wait-desc">通常 1–3 分钟内出取餐码，页面每 10 秒自动刷新</text>
        </view>

        <view v-if="order.pickup || isWaiting" class="ticket-cut">
          <view class="notch left"></view>
          <view class="dash-line"></view>
          <view class="notch right"></view>
        </view>

        <view class="store-section">
          <text class="store-name">{{ order.title }}</text>
          <text v-if="order.address" class="store-addr">{{ order.address }}</text>
        </view>

        <view class="meta-list">
          <view v-if="order.summary" class="meta-row items-top">
            <text class="meta-lbl">餐品明细</text>
            <text class="meta-val right">{{ order.summary }}</text>
          </view>
          <view v-if="order.phone" class="meta-row">
            <text class="meta-lbl">取餐手机</text>
            <text class="meta-val">{{ order.phone }}</text>
          </view>
          <view v-if="order.dine" class="meta-row">
            <text class="meta-lbl">就餐方式</text>
            <text class="meta-val">{{ order.dine === 'dine' ? '店内堂食' : (order.dine === 'pickup' ? '到店自取' : '打包带走') }}</text>
          </view>
          <view v-if="order.orig_amount" class="meta-row">
            <text class="meta-lbl">门店原价</text>
            <text class="meta-orig">¥{{ order.orig_amount }}</text>
          </view>
          <view v-if="Number(order.saved_fen) > 0" class="meta-row">
            <text class="meta-lbl">本单已省</text>
            <text class="meta-save">已省 ¥{{ order.saved_amount }}</text>
          </view>
          <view class="meta-row">
            <text class="meta-lbl">实付金额</text>
            <text class="meta-price"><text class="sym">¥</text>{{ order.amount }}</text>
          </view>
          <view v-if="Number(order.growth_points) > 0 && order.state !== 'expired' && order.state !== 'refunded'" class="meta-row">
            <text class="meta-lbl">成长值奖励</text>
            <view class="growth-pill-wrap">
              <text class="meta-growth">+{{ order.growth_points }} 成长值</text>
              <text :class="['growth-tag', order.growth_awarded ? 'done' : '']">{{ order.growth_awarded ? '已到账' : '出餐后到账' }}</text>
            </view>
          </view>
          <view v-if="Number(order.point_points) > 0 && order.state !== 'expired' && order.state !== 'refunded'" class="meta-row">
            <text class="meta-lbl">积分奖励</text>
            <view class="growth-pill-wrap">
              <text class="meta-growth">+{{ order.point_points }} 积分</text>
              <text :class="['growth-tag', order.point_awarded ? 'done' : '']">{{ order.point_awarded ? '已到账' : '出餐后到账' }}</text>
            </view>
          </view>
          <view class="meta-row">
            <text class="meta-lbl">订单编号</text>
            <view class="sn-wrap" @click="copyText(order.id, '订单号已复制')">
              <text class="meta-sn" selectable>{{ order.id }}</text>
              <text class="sn-copy">复制</text>
            </view>
          </view>
        </view>

        <view v-if="order.state === 'quoted' && !order.can_pay" class="tip-box">
          体验验收中，本笔付款须经商户确认。
        </view>
        <view class="refund-note">
          出餐失败或门店异常关闭将自动原路退款；已出取餐码暂不支持自助退换，遇门店问题请联系客服。
        </view>
      </view>

      <!-- Actions -->
      <view class="actions">
        <button v-if="order.can_pay" class="btn-pay" :disabled="busy" @click="pay">
          {{ busy ? '正在调起支付…' : `微信支付 ¥${order.amount}` }}
        </button>
        <text v-if="order.can_pay && tmplIds.length" class="pay-hint">点击支付时可授权微信通知，下单成功及出餐时自动提醒</text>
        <button class="btn-refresh" :disabled="busy" @click="load(true)">刷新订单状态</button>
      </view>
    </view>

    <view v-else class="body">
      <button class="btn-refresh" :disabled="busy" @click="load(true)">刷新订单状态</button>
    </view>

    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="onPrivacyAgreed" @disagree="pendingCopy = null" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import { computed, getCurrentInstance, nextTick, ref, watch } from 'vue'
import { onLoad, onShow, onHide, onUnload } from '@dcloudio/uni-app'
import QRCode from 'qrcode/lib/core/qrcode'
import request from '@/utils/request'
import { copyWithPrivacy } from '@/utils/privacyConsent'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const instance = getCurrentInstance()
const member = useMemberStore()
const order = ref(null)
const busy = ref(false)
const loadError = ref(false)
const tmplIds = ref([])
const subscribed = ref(false)
const justPaid = ref(false)
const qrReady = ref(false)
const qrSizePx = 176
const wxPrivacyPopupRef = ref(null)
const pendingCopy = ref(null)

let sn = ''
let timer = null
let active = false
let reading = false
let syncedMemberOnIssued = false

const isWaiting = computed(() => ['paying', 'payment_check', 'submitting', 'pending'].includes(order.value?.state))
const stateTone = computed(() => {
  const s = order.value?.state
  if (s === 'issued') return 'is-ok'
  if (s === 'refunded' || s === 'expired') return 'is-muted'
  if (s === 'refund' || s === 'review') return 'is-warn'
  return 'is-wait'
})
const heroHeadline = computed(() => {
  const s = order.value?.state
  if (s === 'issued') return '已出餐，请凭码取餐'
  if (s === 'quoted') return '待确认付款'
  if (s === 'paying' || s === 'payment_check') return justPaid.value ? '付款成功，正在确认订单' : '等待微信支付确认'
  if (s === 'submitting') return '付款成功，正在向门店下单'
  if (s === 'pending') return '下单成功，等待门店出码'
  if (s === 'refund') return '退款处理中'
  if (s === 'refunded') return '已原路退款'
  if (s === 'expired') return '订单报价已过期'
  return order.value?.status || '订单详情'
})
const heroSub = computed(() => {
  const s = order.value?.state
  if (s === 'issued') return '向店员出示下方取餐码或二维码即可取餐'
  if (s === 'quoted') return '请在报价有效期内完成微信支付'
  if (isWaiting.value) return subscribed.value ? '出码后将通过微信服务通知提醒您' : '门店正在处理中，请稍候片刻'
  if (s === 'refunded') return '款项已原路退回至您的微信支付账户'
  if (s === 'expired') return '请返回门店菜单重新选餐下单'
  return '如有疑问请联系在线客服处理'
})
const showSubscribeBanner = computed(() => {
  if (!order.value) return false
  if (subscribed.value && isWaiting.value) return true
  return isWaiting.value && tmplIds.value.length > 0
})

function stop() {
  clearTimeout(timer)
  timer = null
}

async function fetchNotifyConfig() {
  // #ifdef MP-WEIXIN
  try {
    const { data } = await request.get('baijia_tools/kfc/notify-config', {}, { showErrorMessage: false })
    if (Array.isArray(data?.tmpl_ids)) {
      tmplIds.value = data.tmpl_ids.filter(Boolean).slice(0, 3)
    }
  } catch {
    // Non-fatal: payment always works even if templates are not configured yet.
  }
  // #endif
}

function askSubscribe(showFeedback = false) {
  // #ifdef MP-WEIXIN
  if (!tmplIds.value.length || typeof uni.requestSubscribeMessage !== 'function') {
    return Promise.resolve(false)
  }
  return new Promise(resolve => {
    uni.requestSubscribeMessage({
      tmplIds: tmplIds.value,
      success: res => {
        const accepted = tmplIds.value.some(id => res?.[id] === 'accept')
        if (accepted) {
          subscribed.value = true
          if (showFeedback) uni.showToast({ title: '已开启取餐微信提醒', icon: 'none' })
        } else if (showFeedback) {
          uni.showToast({ title: '未开启提醒，您也可在此页刷新查看', icon: 'none' })
        }
        resolve(accepted)
      },
      fail: () => {
        if (showFeedback) uni.showToast({ title: '暂时无法开启提醒', icon: 'none' })
        resolve(false)
      }
    })
  })
  // #endif
  // #ifndef MP-WEIXIN
  return Promise.resolve(false)
  // #endif
}

function utf8Bytes(str) {
  const out = []
  for (let i = 0; i < str.length; i++) {
    let cp = str.charCodeAt(i)
    if (cp < 0x80) {
      out.push(cp)
    } else if (cp < 0x800) {
      out.push(0xc0 | (cp >> 6), 0x80 | (cp & 0x3f))
    } else if (cp < 0xd800 || cp >= 0xe000) {
      out.push(0xe0 | (cp >> 12), 0x80 | ((cp >> 6) & 0x3f), 0x80 | (cp & 0x3f))
    } else {
      i++
      cp = 0x10000 + (((cp & 0x3ff) << 10) | (str.charCodeAt(i) & 0x3ff))
      out.push(0xf0 | (cp >> 18), 0x80 | ((cp >> 12) & 0x3f), 0x80 | ((cp >> 6) & 0x3f), 0x80 | (cp & 0x3f))
    }
  }
  return new Uint8Array(out)
}

function drawFallbackQr(code) {
  if (!code || order.value?.pickup_qr) {
    qrReady.value = false
    return
  }
  try {
    // Pass Uint8Array bytes so qrcode never invokes TextEncoder (unavailable on iOS/Android WeChat JSC).
    const model = QRCode.create([{ data: utf8Bytes(String(code)), mode: 'byte' }], { errorCorrectionLevel: 'M' })
    const count = model.modules.size
    const data = model.modules.data
    qrReady.value = true
    nextTick(() => {
      const ctx = uni.createCanvasContext('pickupQr', instance?.proxy)
      const quiet = 3
      const cell = Math.floor(qrSizePx / (count + quiet * 2))
      const drawSize = cell * count
      const offset = Math.floor((qrSizePx - drawSize) / 2)
      ctx.setFillStyle('#ffffff')
      ctx.fillRect(0, 0, qrSizePx, qrSizePx)
      ctx.setFillStyle('#202120')
      for (let r = 0; r < count; r++) {
        for (let c = 0; c < count; c++) {
          if (data[r * count + c]) {
            ctx.fillRect(offset + c * cell, offset + r * cell, cell, cell)
          }
        }
      }
      ctx.draw()
    })
  } catch {
    qrReady.value = false
  }
}

watch(
  () => [order.value?.pickup, order.value?.pickup_qr],
  ([code, imgUrl]) => {
    if (code && !imgUrl) drawFallbackQr(code)
    else qrReady.value = false
  },
  { immediate: true }
)

async function load(manual = false) {
  if (!sn || reading) return
  if (!member.token) {
    useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/dining/order', param: { sn } })
    return
  }
  reading = true
  stop()
  try {
    const res = await request.get('baijia_tools/kfc/detail', { sn }, { showErrorMessage: manual })
    order.value = res.data
    loadError.value = false
    if (res.data?.state === 'issued' && !syncedMemberOnIssued) {
      syncedMemberOnIssued = true
      member.getMemberInfo()
    }
    if (manual) uni.showToast({ title: '已刷新', icon: 'none' })
  } catch {
    if (!order.value) loadError.value = true
  } finally {
    reading = false
    if (active && ['paying', 'payment_check', 'submitting', 'pending', 'refund'].includes(order.value?.state)) {
      timer = setTimeout(() => load(false), 10000)
    }
  }
}

async function pay() {
  if (busy.value) return
  busy.value = true
  try {
    // Request subscribe message authorization inside the user tap gesture before payment.
    if (tmplIds.value.length && !subscribed.value) {
      await askSubscribe(false)
    }
    const { data } = await request.post('baijia_tools/kfc/pay', { sn })
    const payRes = await new Promise(resolve => {
      uni.requestPayment({
        provider: 'wxpay',
        ...data,
        success: () => resolve('ok'),
        fail: err => resolve(String(err?.errMsg || '').includes('cancel') ? 'cancel' : 'fail')
      })
    })
    if (payRes === 'ok') {
      justPaid.value = true
      uni.showToast({
        title: subscribed.value ? '支付成功，出餐后将微信通知您' : '支付成功，正在为您出餐',
        icon: 'none',
        duration: 2500
      })
    } else if (payRes === 'cancel') {
      uni.showToast({ title: '已取消支付', icon: 'none' })
    }
  } finally {
    busy.value = false
    await load(false)
  }
}

function copyText(text, msg, allowRetry = true) {
  if (!text) return
  copyWithPrivacy(String(text), {
    successMsg: msg || '已复制',
    popupRef: wxPrivacyPopupRef,
    allowRetry,
    onNeedPrivacy: () => { pendingCopy.value = { text, msg } }
  })
}

function onPrivacyAgreed() {
  const pending = pendingCopy.value
  pendingCopy.value = null
  if (pending) copyText(pending.text, pending.msg, false)
}

function previewQr() {
  const urls = order.value?.pickup_qrs?.length ? order.value.pickup_qrs : (order.value?.pickup_qr ? [order.value.pickup_qr] : [])
  if (!urls.length) return
  uni.previewImage({ current: urls[0], urls })
}

onLoad(q => {
  sn = q?.sn ? decodeURIComponent(String(q.sn)) : ''
  fetchNotifyConfig()
})
onShow(() => {
  active = true
  load(false)
})
onHide(() => {
  active = false
  stop()
})
onUnload(() => {
  active = false
  stop()
})
</script>

<style scoped>
.ord-page {
  min-height: 100vh;
  background: #f7f8f7;
  color: #202120;
  padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
}

.hero {
  background: linear-gradient(180deg, #edfc9b 0%, #f5fecc 65%, #f7f8f7 100%);
  padding: 28rpx 32rpx 64rpx;
}
.hero-inner { display: flex; flex-direction: column; }
.hero-row { display: flex; align-items: center; gap: 14rpx; margin-bottom: 14rpx; }
.brand-tag {
  padding: 6rpx 18rpx;
  border-radius: 24rpx;
  background: #202120;
  color: #eafb9d;
  font-size: 22rpx;
  font-weight: 700;
}
.state-badge {
  padding: 6rpx 16rpx;
  border-radius: 24rpx;
  font-size: 22rpx;
  font-weight: 700;
}
.state-badge.is-ok { background: #202120; color: #d4fa20; }
.state-badge.is-wait { background: rgba(255, 255, 255, 0.82); color: #51691f; }
.state-badge.is-warn { background: #fef3d6; color: #9a6200; }
.state-badge.is-muted { background: rgba(32, 33, 32, 0.08); color: #6e706b; }

.hero-headline { font-size: 40rpx; font-weight: 800; color: #202120; line-height: 1.3; }
.hero-sub { margin-top: 8rpx; font-size: 24rpx; color: #52574b; line-height: 1.45; }

.body { margin-top: -36rpx; padding: 0 28rpx; }

.notify-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  padding: 18rpx 22rpx;
  margin-bottom: 20rpx;
  border-radius: 20rpx;
  background: #f3fcd9;
  border: 1rpx solid #dff2a6;
}
.notify-left { display: flex; align-items: center; gap: 10rpx; flex: 1; min-width: 0; }
.notify-ico { font-size: 28rpx; color: #51691f; flex-shrink: 0; }
.notify-txt { font-size: 23rpx; color: #3c4520; line-height: 1.4; }
.notify-btn {
  margin: 0;
  padding: 0 22rpx;
  height: 52rpx;
  line-height: 52rpx;
  border-radius: 26rpx;
  background: #202120;
  color: #eafb9d;
  font-size: 22rpx;
  font-weight: 700;
  flex-shrink: 0;
}
.notify-btn::after { border: none; }

.ticket-card {
  background: #fff;
  border-radius: 28rpx;
  padding: 36rpx 30rpx 32rpx;
  box-shadow: 0 6rpx 24rpx rgba(32, 33, 32, 0.04);
  overflow: hidden;
}

.pickup-section {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 4rpx 0 12rpx;
}
.pickup-kicker { font-size: 24rpx; color: #8c8f88; font-weight: 600; }
.pickup-code-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16rpx;
  margin-top: 12rpx;
}
.pickup-code {
  font-size: 64rpx;
  font-weight: 900;
  letter-spacing: 6rpx;
  color: #202120;
  line-height: 1.1;
}
.copy-pill {
  margin: 0;
  padding: 0 20rpx;
  height: 46rpx;
  line-height: 46rpx;
  border-radius: 23rpx;
  background: #f3fcd9;
  color: #3c4d14;
  font-size: 22rpx;
  font-weight: 700;
}
.copy-pill::after { border: none; }

.qr-box {
  margin-top: 26rpx;
  padding: 18rpx;
  border-radius: 24rpx;
  background: #fff;
  border: 2rpx solid #eef1e6;
  display: flex;
  align-items: center;
  justify-content: center;
}
.qr-img { width: 352rpx; height: 352rpx; display: block; }
.qr-canvas { display: block; }
.qr-caption { margin-top: 14rpx; font-size: 22rpx; color: #8c8f88; }

.waiting-section {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 18rpx 0 16rpx;
  text-align: center;
}
.wait-dot-ring {
  width: 88rpx;
  height: 88rpx;
  border-radius: 50%;
  background: #f3fcd9;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 16rpx;
}
.wait-ico { font-size: 42rpx; color: #51691f; }
.wait-title { font-size: 30rpx; font-weight: 800; color: #202120; }
.wait-desc { margin-top: 8rpx; font-size: 23rpx; color: #8c8f88; }

.ticket-cut {
  position: relative;
  display: flex;
  align-items: center;
  margin: 28rpx -30rpx;
  height: 28rpx;
}
.dash-line { flex: 1; border-top: 2rpx dashed #e6e8e0; margin: 0 20rpx; }
.notch {
  width: 28rpx;
  height: 28rpx;
  border-radius: 50%;
  background: #f7f8f7;
  flex-shrink: 0;
}
.notch.left { margin-left: -14rpx; }
.notch.right { margin-right: -14rpx; }

.store-section { padding-bottom: 20rpx; border-bottom: 1rpx solid #f2f3ef; }
.store-name { display: block; font-size: 32rpx; font-weight: 800; color: #202120; line-height: 1.35; }
.store-addr { display: block; margin-top: 8rpx; font-size: 23rpx; color: #8c8f88; line-height: 1.45; }

.meta-list { padding-top: 16rpx; display: flex; flex-direction: column; gap: 18rpx; }
.meta-row { display: flex; align-items: center; justify-content: space-between; gap: 24rpx; font-size: 25rpx; }
.meta-row.items-top { align-items: flex-start; }
.meta-lbl { color: #8c8f88; flex-shrink: 0; }
.meta-val { color: #202120; font-weight: 500; line-height: 1.5; }
.meta-val.right { text-align: right; flex: 1; word-break: break-all; }
.meta-price { color: #e53935; font-size: 36rpx; font-weight: 800; line-height: 1; }
.meta-price .sym { font-size: 24rpx; margin-right: 2rpx; }
.meta-orig { color: #9c9e98; font-size: 25rpx; text-decoration: line-through; }
.meta-save { padding: 4rpx 14rpx; border-radius: 12rpx; background: #fff1f0; color: #e53935; font-size: 24rpx; font-weight: 700; }
.growth-pill-wrap { display: flex; align-items: center; gap: 10rpx; }
.meta-growth { color: #202120; font-size: 25rpx; font-weight: 700; }
.growth-tag { padding: 2rpx 12rpx; border-radius: 10rpx; background: #f3f4f0; color: #6e706b; font-size: 20rpx; font-weight: 600; }
.growth-tag.done { background: #e8fb9b; color: #2f420f; }
.refund-note { margin-top: 22rpx; padding-top: 18rpx; border-top: 1rpx solid #f2f3ef; font-size: 21rpx; color: #9c9e98; line-height: 1.5; }

.sn-wrap { display: flex; align-items: center; gap: 10rpx; min-width: 0; }
.meta-sn { font-size: 23rpx; color: #5f635b; word-break: break-all; }
.sn-copy {
  padding: 2rpx 12rpx;
  border-radius: 10rpx;
  background: #f3f4f0;
  color: #202120;
  font-size: 20rpx;
  font-weight: 600;
  flex-shrink: 0;
}

.tip-box {
  margin-top: 24rpx;
  padding: 18rpx 20rpx;
  border-radius: 16rpx;
  background: #f9fde9;
  color: #51691f;
  font-size: 23rpx;
  text-align: center;
}

.actions { margin-top: 28rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; }
.btn-pay {
  width: 100%;
  height: 92rpx;
  line-height: 92rpx;
  border-radius: 46rpx;
  background: #d4fa20;
  color: #202120;
  font-size: 30rpx;
  font-weight: 800;
}
.btn-pay::after, .btn-refresh::after { border: none; }
.pay-hint { font-size: 22rpx; color: #8c8f88; text-align: center; }
.btn-refresh {
  width: 100%;
  height: 84rpx;
  line-height: 84rpx;
  border-radius: 42rpx;
  background: #202120;
  color: #fff;
  font-size: 27rpx;
  font-weight: 700;
}
</style>
