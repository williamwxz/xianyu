<template>
  <view class="brand-page">
    <!-- 顶部透明返回栏 -->
    <view class="nav-bar" :style="{ paddingTop: `${navTop}px`, height: `${navHeight}px` }">
      <view class="nav-back" @click="goBack">
        <text class="nc-iconfont nc-icon-zuoV6xx nav-back-ico"></text>
      </view>
    </view>

    <!-- 品牌全幅主视觉（从服务器远程加载，不占分包体积） -->
    <!-- 固定 750×944 盒子（与原图同比例）预留高度，避免 widthFix 加载完成后从小突然放大；加载完成再淡入 -->
    <view class="hero-wrap">
      <image
        v-if="heroUrl"
        :class="['hero-img', heroLoaded ? 'is-loaded' : '']"
        :src="heroUrl"
        mode="aspectFill"
        @load="heroLoaded = true"
        @error="heroLoaded = true"
      />
      <view class="hero-fade"></view>
    </view>

    <!-- 底部票券风交互卡片（对齐 Moonvy 去下单页） -->
    <view class="bottom-area">
      <view class="ticket-card">
        <!-- 必胜客：到店自取 + 扫码点餐双列 -->
        <view v-if="isPizzaHut" class="ticket-top dual">
          <view class="dual-item" @click="openStoreSheet">
            <text class="nc-iconfont nc-icon-gouwudaiV6xx1 dual-ico"></text>
            <view class="dual-label-row">
              <text class="dual-title">去下单</text>
              <text class="nc-iconfont nc-icon-youV6xx dual-arrow"></text>
            </view>
          </view>
          <view class="dual-sep"></view>
          <view class="dual-item" @click="openStoreSheet">
            <text class="nc-iconfont nc-icon-saotiaoxingmaV6xx dual-ico"></text>
            <view class="dual-label-row">
              <text class="dual-title">到店自取</text>
              <text class="nc-iconfont nc-icon-youV6xx dual-arrow"></text>
            </view>
          </view>
        </view>

        <!-- 即将上线品牌（库迪/瑞幸/汉堡王/喜茶/百果园） -->
        <view v-else-if="isComingSoon" class="ticket-top single" @click="onComingSoon">
          <view class="top-left">
            <view class="bag-box muted">
              <text class="nc-iconfont nc-icon-gouwudaiV6xx1 bag-ico"></text>
            </view>
            <view class="top-copy">
              <text class="top-title">即将上线</text>
              <text class="top-sub">正在对接官方直连点餐，敬请期待</text>
            </view>
          </view>
          <view class="soon-pill">敬请期待</view>
        </view>

        <!-- 常规可点餐品牌（麦当劳/肯德基/星巴克/奈雪的茶） -->
        <view v-else class="ticket-top single" @click="openStoreSheet">
          <view class="top-left">
            <view class="bag-box">
              <text class="nc-iconfont nc-icon-gouwudaiV6xx1 bag-ico"></text>
            </view>
            <view class="top-copy">
              <text class="top-title">去下单</text>
              <text class="top-sub">选择附近门店，享折扣直连点餐</text>
            </view>
          </view>
          <view class="go-circle">
            <text class="go-arrow">→</text>
          </view>
        </view>

        <!-- 票券虚线分割 + 左右缺口 -->
        <view class="ticket-split">
          <view class="notch left"></view>
          <view class="dash-line"></view>
          <view class="notch right"></view>
        </view>

        <!-- 底部：我的订单 | 在线客服 -->
        <view class="ticket-foot">
          <view class="foot-item" @click="goOrders">
            <text class="nc-iconfont nc-icon-dingdanliebiao foot-ico"></text>
            <text class="foot-text">我的订单</text>
          </view>
          <view class="foot-sep"></view>
          <!-- #ifdef MP-WEIXIN -->
          <button class="foot-item foot-btn" open-type="contact">
            <text class="nc-iconfont nc-icon-kefuV6xx1 foot-ico"></text>
            <text class="foot-text">在线客服</text>
          </button>
          <!-- #endif -->
          <!-- #ifndef MP-WEIXIN -->
          <view class="foot-item" @click="goService">
            <text class="nc-iconfont nc-icon-kefuV6xx1 foot-ico"></text>
            <text class="foot-text">在线客服</text>
          </view>
          <!-- #endif -->
        </view>
      </view>

      <text class="disclaimer">第三方代点餐服务，与品牌官方无关</text>
    </view>

    <!-- 半屏选择餐厅弹窗（对齐 Moonvy 选择餐厅半屏弹窗） -->
    <view v-if="showStoreSheet" class="sheet-overlay">
      <view class="sheet-backdrop" @click="showStoreSheet = false" @touchmove.stop.prevent></view>
      <view class="store-sheet" @click.stop>
        <view class="sheet-head">
          <picker class="city-picker" :range="cities" range-key="name" :value="cityIndex" @change="changeCity">
            <view class="city-row">
              <image class="pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
              <text class="city-name">{{ cities[cityIndex]?.name || '上海市' }}</text>
              <text class="city-arr">›</text>
            </view>
          </picker>
          <view class="close-btn" @click="showStoreSheet = false">
            <text class="nc-iconfont nc-icon-guanbiV6xx close-ico"></text>
          </view>
        </view>

        <view class="search-pill">
          <image class="search-ico" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
          <input v-model="keyword" class="search-in" placeholder="输入地址寻找周边门店" confirm-type="search" />
          <text v-if="keyword" class="search-clear" @click="keyword = ''">×</text>
        </view>

        <scroll-view scroll-y class="store-scroll">
          <rabbit-loading v-if="loading" text="正在查找周边门店…" :size="160" />
          <view v-else-if="loadError" class="feedback">
            <text>门店加载失败</text>
            <button class="retry" @click="loadStores">重新加载</button>
          </view>
          <view v-else-if="paused" class="feedback">{{ service?.name }}暂时停止接单</view>
          <view v-else-if="!filteredStores.length" class="feedback">
            {{ keyword.trim() ? '没有匹配的门店' : '当前城市暂无可点餐门店' }}
          </view>
          <view v-else class="store-list">
            <view
              v-for="store in filteredStores.slice(0, limit)"
              :key="store.id"
              :class="['store-row', !store.open ? 'is-closed' : '']"
              hover-class="row-hover"
              @click="selectStore(store)"
            >
              <view class="row-top">
                <text class="store-name">{{ store.name }}</text>
                <text class="row-chevron">›</text>
              </view>
              <view class="row-bottom">
                <text class="store-addr">{{ store.address || '到店自取门店' }}</text>
                <text class="store-meta">{{ store.open ? (store.distance ? `距您${store.distance}` : '可点餐') : (store.distance ? `休息中 · ${store.distance}` : '休息中') }}</text>
              </view>
            </view>
            <button v-if="filteredStores.length > limit" class="retry" @click="limit += 30">
              加载更多门店（剩余 {{ filteredStores.length - limit }} 家）
            </button>
          </view>
          <view class="sheet-spacer"></view>
        </scroll-view>

        <!-- 底部悬浮黑色胶囊 Dock：在线客服 | 我的订单 -->
        <view class="dock-wrap">
          <view class="dock">
            <!-- #ifdef MP-WEIXIN -->
            <button class="dock-btn" open-type="contact">
              <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-service.png" mode="aspectFit" />
              <text>在线客服</text>
            </button>
            <!-- #endif -->
            <!-- #ifndef MP-WEIXIN -->
            <view class="dock-btn" @click="goService">
              <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-service.png" mode="aspectFit" />
              <text>在线客服</text>
            </view>
            <!-- #endif -->
            <view class="dock-div"></view>
            <view class="dock-btn" @click="goOrders">
              <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-orders.png" mode="aspectFit" />
              <text>我的订单</text>
            </view>
          </view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup>
import { ref, computed } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import { img } from '@/utils/common'
import cities from '../../lib/meituan-cities.json'
import { getService } from '../../lib/services.mjs'
import { consumeReopenStoreSheet, sortStoresByDistance } from '../../lib/dining-ui.mjs'
import { markManualCity, syncCityFromCoords } from '../../lib/location.js'

const NATIVE_BRANDS = new Set(['kfc', 'mcdonalds', 'starbucks', 'nayuki', 'pizzahut'])
const brandId = ref('mcdonalds')
const navTop = ref(44)
const navHeight = ref(44)

// #ifdef MP-WEIXIN
try {
  const rect = uni.getMenuButtonBoundingClientRect()
  if (rect && rect.top) {
    navTop.value = rect.top
    navHeight.value = rect.height
  }
} catch (e) {}
// #endif

const service = computed(() => getService(brandId.value) || getService('mcdonalds'))
const isComingSoon = computed(() => Boolean(service.value?.comingSoon))
const isPizzaHut = computed(() => brandId.value === 'pizzahut')
// 等 onLoad 确定品牌后再请求主视觉，避免先下载默认 mcdonalds 图再切换
const heroReady = ref(false)
const heroUrl = computed(() => (heroReady.value ? img(`static/baijia_tools/dining-hero/${brandId.value}.jpg`) : ''))
const heroLoaded = ref(false)

const showStoreSheet = ref(false)
const cityIndex = ref(0)
const keyword = ref('')
const source = ref('')
const paused = ref(false)
const limit = ref(30)
const stores = ref([])
const loading = ref(false)
const loadError = ref(false)
const userLoc = ref(null)
let loadedCityKey = ''
let reqVersion = 0
let locRequested = false

function readCachedLoc() {
  try {
    const cached = uni.getStorageSync('baijia_last_location')
    const lat = Number(cached?.latitude)
    const lng = Number(cached?.longitude)
    if (Number.isFinite(lat) && Number.isFinite(lng) && lat !== 0 && lng !== 0) {
      return { latitude: lat, longitude: lng, ts: Number(cached?.ts) || 0 }
    }
  } catch {}
  return null
}

function ensureUserLocation() {
  const cached = readCachedLoc()
  if (cached) userLoc.value = { latitude: cached.latitude, longitude: cached.longitude }
  const fresh = cached && (Date.now() - cached.ts) < 5 * 60 * 1000
  if (fresh || locRequested) return
  locRequested = true
  try {
    uni.getLocation({
      type: 'gcj02',
      success: async ({ latitude, longitude }) => {
        if (Number.isFinite(latitude) && Number.isFinite(longitude) && latitude !== 0 && longitude !== 0) {
          userLoc.value = { latitude, longitude }
          const matched = await syncCityFromCoords(latitude, longitude)
          if (matched) {
            const idx = cities.findIndex(c => c.id === matched.id)
            if (idx >= 0 && idx !== cityIndex.value) {
              cityIndex.value = idx
              loadStores()
            }
          }
        }
      },
      fail: () => {}
    })
  } catch {}
}

const sortedStores = computed(() => sortStoresByDistance(stores.value, userLoc.value))

const filteredStores = computed(() => {
  const q = keyword.value.trim()
  if (!q) return sortedStores.value
  return sortedStores.value.filter(s => (s.name + (s.address || '')).includes(q))
})

async function loadStores() {
  const id = brandId.value
  const isNative = NATIVE_BRANDS.has(id)
  const city = cities[cityIndex.value]
  if (!city) return
  const current = ++reqVersion
  loading.value = true
  loadError.value = false
  limit.value = 30
  stores.value = []
  try {
    const endpoint = id === 'kfc'
      ? 'baijia_tools/native/kfc'
      : (isNative ? 'baijia_tools/native/dining' : 'baijia_tools/dining/catalog')
    const query = { brand: id, city: isNative ? city.name : city.id }
    if (isNative && userLoc.value) {
      query.lat = userLoc.value.latitude
      query.lng = userLoc.value.longitude
    }
    const res = await request.get(endpoint, query, { showErrorMessage: false })
    if (reqVersion === current) {
      stores.value = (res.data?.stores || []).map(s => ({
        ...s,
        name: String(s?.name || '').replace(/[\r\n]+/g, ' ').replace(/\s{2,}/g, ' ').trim(),
        address: String(s?.address || '').replace(/[\r\n]+/g, ' ').replace(/\s{2,}/g, ' ').trim(),
      }))
      source.value = res.data?.source || ''
      paused.value = res.data?.paused === true
      loadedCityKey = `${id}:${city.id}`
    }
  } catch {
    if (reqVersion === current) loadError.value = true
  } finally {
    if (reqVersion === current) loading.value = false
  }
}

function openStoreSheet() {
  if (isComingSoon.value) return onComingSoon()
  ensureUserLocation()
  const saved = uni.getStorageSync('baijia_meituan_city') || 'WKV2HMXUEK634WP64CUCUQGM64'
  const idx = Math.max(0, cities.findIndex(c => c.id === saved))
  cityIndex.value = idx
  showStoreSheet.value = true
  const city = cities[idx]
  if (loadedCityKey !== `${brandId.value}:${city?.id}` || (!stores.value.length && !loading.value)) {
    loadStores()
  }
}

function changeCity(e) {
  const idx = Number(e.detail.value)
  if (!cities[idx]) return
  cityIndex.value = idx
  markManualCity(cities[idx].id)
  keyword.value = ''
  loadStores()
}

function selectStore(store) {
  if (!store.open) {
    uni.showToast({ title: '该门店休息中，请选择其他门店', icon: 'none' })
    return
  }
  showStoreSheet.value = false
  uni.navigateTo({
    url: './menu?brand=' + brandId.value + '&city=' + cities[cityIndex.value].id + '&store=' + encodeURIComponent(store.id) + '&source=' + encodeURIComponent(source.value)
  })
}

onLoad((opts) => {
  if (opts?.brand && getService(opts.brand)) {
    brandId.value = opts.brand
  }
  heroReady.value = true
  ensureUserLocation()
  const saved = uni.getStorageSync('baijia_meituan_city') || 'WKV2HMXUEK634WP64CUCUQGM64'
  cityIndex.value = Math.max(0, cities.findIndex(c => c.id === saved))
  if (opts?.choose === '1' && !isComingSoon.value) {
    openStoreSheet()
  }
})

onShow(() => {
  if (consumeReopenStoreSheet(brandId.value) && !isComingSoon.value) {
    openStoreSheet()
  }
})

const goBack = () => {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/addon/baijia_tools/pages/home/index' })
}

const onComingSoon = () => {
  uni.showToast({ title: `${service.value?.name || '该品牌'}点餐即将上线，敬请期待`, icon: 'none' })
}

const goOrders = () => {
  uni.navigateTo({ url: '/addon/baijia_tools/pages/orders/index?tab=dining' })
}

const goService = () => {
  uni.navigateTo({ url: '/app/pages/member/contact' })
}
</script>

<style scoped>
.brand-page {
  min-height: 100vh;
  background: linear-gradient(180deg, #eafb9d 0%, #f4fbd2 44%, #fbfaeb 100%);
  color: #202120;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding-bottom: calc(36rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
}

.nav-bar { display: flex; align-items: center; padding: 0 24rpx; position: relative; z-index: 5; }
.nav-back { width: 64rpx; height: 64rpx; display: flex; align-items: center; justify-content: flex-start; }
.nav-back-ico { font-size: 40rpx; color: #202120; font-weight: 600; }

/* 主视觉原图 750×944px：按 750rpx 宽固定 944rpx 高，首帧即占满最终尺寸，不再回流 */
.hero-wrap { position: relative; width: 750rpx; height: 944rpx; flex-shrink: 0; overflow: hidden; }
.hero-img { width: 750rpx; height: 944rpx; display: block; opacity: 0; transition: opacity .28s ease-out; }
.hero-img.is-loaded { opacity: 1; }
.hero-fade { position: absolute; left: 0; right: 0; bottom: 0; height: 120rpx; background: linear-gradient(180deg, rgba(251, 250, 235, 0) 0%, #fbfaeb 100%); pointer-events: none; }

.bottom-area { padding: 0 30rpx; margin-top: -36rpx; position: relative; z-index: 4; }
.ticket-card { background: #ffffff; border-radius: 32rpx; border: 1rpx solid rgba(32, 33, 32, 0.06); box-shadow: 0 12rpx 32rpx rgba(32, 33, 32, 0.05); overflow: hidden; }
.ticket-top.single { display: flex; align-items: center; justify-content: space-between; padding: 38rpx 38rpx 32rpx; }
.top-left { display: flex; align-items: center; gap: 28rpx; flex: 1; min-width: 0; }
.bag-box { width: 86rpx; height: 86rpx; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.bag-box.muted { opacity: 0.55; }
.bag-ico { font-size: 64rpx; color: #202120; }
.top-copy { display: flex; flex-direction: column; min-width: 0; }
.top-title { font-size: 46rpx; font-weight: 800; color: #202120; line-height: 1.15; letter-spacing: 1rpx; }
.top-sub { font-size: 23rpx; color: #7e817a; margin-top: 8rpx; }
.go-circle { width: 72rpx; height: 72rpx; border-radius: 50%; background: #d4fa20; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.go-arrow { font-size: 36rpx; color: #202120; font-weight: 700; line-height: 1; }
.soon-pill { padding: 12rpx 24rpx; border-radius: 999rpx; background: #f2f3ef; color: #6b6e66; font-size: 24rpx; font-weight: 600; flex-shrink: 0; }

.ticket-top.dual { display: flex; align-items: center; padding: 36rpx 16rpx 32rpx; }
.dual-item { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14rpx; }
.dual-ico { font-size: 52rpx; color: #202120; }
.dual-label-row { display: flex; align-items: center; gap: 4rpx; }
.dual-title { font-size: 32rpx; font-weight: 800; color: #202120; }
.dual-arrow { font-size: 26rpx; color: #8a8c88; }
.dual-sep { width: 2rpx; height: 88rpx; background: #f0f1ed; }

.ticket-split { position: relative; height: 28rpx; display: flex; align-items: center; padding: 0 32rpx; }
.dash-line { width: 100%; border-top: 2rpx dashed #d8dad2; }
.notch { position: absolute; top: 50%; transform: translateY(-50%); width: 32rpx; height: 32rpx; border-radius: 50%; background: #f6f6ec; }
.notch.left { left: -16rpx; }
.notch.right { right: -16rpx; }

.ticket-foot { display: flex; align-items: center; height: 108rpx; }
.foot-item { flex: 1; height: 100%; display: flex; align-items: center; justify-content: center; gap: 12rpx; }
.foot-btn { background: transparent; border: none; margin: 0; padding: 0; line-height: normal; }
.foot-btn::after, .dock-btn::after, .retry::after { border: none; }
.foot-ico { font-size: 36rpx; color: #202120; }
.foot-text { font-size: 29rpx; font-weight: 600; color: #202120; }
.foot-sep { width: 2rpx; height: 36rpx; background: #efefe9; }
.disclaimer { display: block; text-align: center; font-size: 22rpx; color: #9c9e98; margin-top: 24rpx; }

/* 半屏选择餐厅弹窗 */
.sheet-overlay { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 40; display: flex; flex-direction: column; justify-content: flex-end; }
.sheet-backdrop { position: absolute; top: 0; right: 0; bottom: 0; left: 0; background: rgba(0, 0, 0, 0.42); }
.store-sheet { position: relative; z-index: 1; height: 58vh; min-height: 760rpx; max-height: 78vh; background: #ffffff; border-radius: 40rpx 40rpx 0 0; padding: 34rpx 32rpx 0; box-sizing: border-box; display: flex; flex-direction: column; animation: sheetUp .22s ease-out; }
@keyframes sheetUp { from { transform: translateY(100%); } to { transform: translateY(0); } }
.sheet-head { display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
.city-picker { max-width: 72%; }
.city-row { display: inline-flex; align-items: center; gap: 10rpx; }
.pin { width: 32rpx; height: 32rpx; flex-shrink: 0; }
.city-name { font-size: 34rpx; font-weight: 800; color: #161716; }
.city-arr { font-size: 32rpx; color: #555852; line-height: 1; margin-left: 2rpx; }
.close-btn { width: 56rpx; height: 56rpx; display: flex; align-items: center; justify-content: flex-end; }
.close-ico { font-size: 34rpx; color: #202120; }

.search-pill { flex-shrink: 0; display: flex; align-items: center; gap: 12rpx; height: 76rpx; margin-top: 24rpx; padding: 0 26rpx; border-radius: 38rpx; background: #f4f5f4; }
.search-ico { width: 28rpx; height: 28rpx; opacity: 0.42; flex-shrink: 0; }
.search-in { flex: 1; min-width: 0; height: 100%; font-size: 27rpx; color: #202120; }
.search-clear { padding: 4rpx 8rpx; font-size: 32rpx; color: #9c9e98; }

.store-scroll { flex: 1; min-height: 0; margin-top: 12rpx; }
.store-row { padding: 30rpx 2rpx; border-bottom: 1rpx solid #f1f2f0; }
.row-hover { background: #fafbf8; }
.is-closed { opacity: 0.5; }
.row-top { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.store-name { flex: 1; min-width: 0; font-size: 31rpx; font-weight: 700; color: #161716; line-height: 1.38; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.row-chevron { font-size: 34rpx; color: #b5b7b1; flex-shrink: 0; line-height: 1; }
.row-bottom { margin-top: 10rpx; display: flex; align-items: center; justify-content: space-between; gap: 20rpx; }
.store-addr { flex: 1; min-width: 0; font-size: 24rpx; color: #8c8f88; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.store-meta { flex-shrink: 0; font-size: 23rpx; color: #8c8f88; }

.feedback { padding: 90rpx 24rpx; text-align: center; color: #8c8f88; font-size: 26rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; }
.retry { margin: 20rpx auto; padding: 0 32rpx; width: fit-content; height: 64rpx; line-height: 64rpx; border-radius: 32rpx; background: #f3f4f0; color: #202120; font-size: 24rpx; font-weight: 600; }
.sheet-spacer { height: calc(140rpx + env(safe-area-inset-bottom)); }

.dock-wrap { position: absolute; left: 0; right: 0; bottom: calc(24rpx + env(safe-area-inset-bottom)); display: flex; justify-content: center; pointer-events: none; }
.dock { pointer-events: auto; display: inline-flex; align-items: center; height: 92rpx; padding: 0 28rpx; border-radius: 999rpx; background: #1c1d1c; box-shadow: 0 12rpx 32rpx rgba(0, 0, 0, 0.22); }
.dock-btn { display: inline-flex; align-items: center; gap: 10rpx; padding: 0 24rpx; height: 100%; background: transparent; color: #ffffff; font-size: 27rpx; font-weight: 600; line-height: 1; margin: 0; border: none; }
.dock-ico { width: 48rpx; height: 48rpx; flex-shrink: 0; }
.dock-div { width: 1rpx; height: 30rpx; background: rgba(255, 255, 255, 0.2); }
</style>
