<template>
  <view class="store-page">
    <view v-if="!brand" class="feedback">未找到点餐品牌</view>
    <template v-else>
      <view class="hero" :style="{ paddingTop: `${navTop}px` }">
        <view class="nav-bar" :style="{ height: `${navHeight}px` }">
          <view class="nav-back" @click="goBack">
            <text class="nc-iconfont nc-icon-zuoV6xx nav-back-ico"></text>
          </view>
          <text class="nav-title">选择餐厅</text>
          <view class="nav-spacer"></view>
        </view>
        <view class="hero-top">
          <view class="hero-copy">
            <text class="hero-pill">自助下单</text>
            <view class="hero-title">到店取餐</view>
            <view class="hero-sub">提前3–10分钟下单，到店凭取餐码取餐</view>
          </view>
          <image class="hero-bag" src="/static/design/moonvy/store-bag.png" mode="aspectFit" />
        </view>
        <view class="steps">
          <view class="step"><text class="nc-iconfont nc-icon-dianpuV6xx step-ico"></text><text class="step-txt">选择餐厅</text></view>
          <text class="step-arr">›</text>
          <view class="step"><text class="nc-iconfont nc-icon-gouwuV6xx1 step-ico"></text><text class="step-txt">选择产品</text></view>
          <text class="step-arr">›</text>
          <view class="step"><text class="nc-iconfont nc-icon-shijianV6xx step-ico"></text><text class="step-txt">等待取餐码</text></view>
          <text class="step-arr">›</text>
          <view class="step"><text class="nc-iconfont nc-icon-gouwucheV6xx1 step-ico"></text><text class="step-txt">到店取餐</text></view>
        </view>
      </view>

      <view class="sheet">
        <view class="unified-search">
          <picker class="city-picker" :range="cities" range-key="name" :value="cityIndex" @change="changeCity">
            <view class="city">
              <image class="pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
              <text class="city-name">{{ cities[cityIndex].name }}</text>
              <image class="arrow" src="/addon/baijia_tools/static/design/icon-arrow-down.png" mode="aspectFit" />
            </view>
          </picker>
          <view class="filter-sep"></view>
          <view class="search">
            <image class="search-icon" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
            <input v-model="keyword" class="query" placeholder="输入地址寻找周边门店" confirm-type="search" />
          </view>
        </view>

        <rabbit-loading v-if="loading" text="正在查找周边门店…" :size="160" />
        <view v-else-if="error" class="feedback">
          <text>门店加载失败</text>
          <button class="retry" @click="load">重新加载</button>
        </view>
        <view v-else-if="paused" class="feedback">{{ brand.name }}暂时停止接单</view>
        <view v-else-if="!filtered.length" class="feedback">
          {{ keyword.trim() ? '没有匹配的门店' : '当前城市暂无可点餐门店' }}
        </view>
        <view v-else class="store-list">
          <view
            v-for="store in filtered.slice(0, limit)"
            :key="store.id"
            :class="['store-row', !store.open ? 'is-closed' : '']"
            hover-class="row-hover"
            @click="select(store)"
          >
            <view class="row-top">
              <text class="store-name">{{ store.name }}</text>
              <text class="row-chevron">›</text>
            </view>
            <view class="row-bottom">
              <text class="address">{{ store.address || '到店自取门店' }}</text>
              <text :class="['status', store.open ? 'is-open' : '']">{{ store.open ? (store.distance ? `距您${store.distance}` : '可点餐') : (store.distance ? `休息中 · ${store.distance}` : '休息中') }}</text>
            </view>
          </view>
          <button v-if="filtered.length > limit" class="retry" @click="limit += 30">加载更多门店（剩余 {{ filtered.length - limit }} 家）</button>
        </view>
      </view>

      <view class="dock-wrap">
        <view class="dock">
          <button class="dock-btn" open-type="contact">
            <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-service.png" mode="aspectFit" />
            <text>在线客服</text>
          </button>
          <view class="dock-div" />
          <view class="dock-btn" @click="goOrders">
            <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-orders.png" mode="aspectFit" />
            <text>我的订单</text>
          </view>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup>
import { ref, computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import request from '@/utils/request'
import cities from '../../lib/meituan-cities.json'
import { getService } from '../../lib/services.mjs'
import { sortStoresByDistance } from '../../lib/dining-ui.mjs'
import { markManualCity, syncCityFromCoords } from '../../lib/location.js'

const navTop = ref(44)
const navHeight = ref(44)
// #ifdef MP-WEIXIN
try {
  const rect = uni.getMenuButtonBoundingClientRect()
  if (rect && rect.top) {
    navTop.value = rect.top
    navHeight.value = rect.height
  }
} catch {}
// #endif

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.switchTab({ url: '/addon/baijia_tools/pages/home/index' })
}

const brand = ref(null)
const cityIndex = ref(0)
const keyword = ref('')
const source = ref('')
const paused = ref(false)
const limit = ref(30)
const stores = ref([])
const loading = ref(true)
const error = ref(false)
const userLoc = ref(null)
let locRequested = false

function ensureUserLocation() {
  try {
    const cached = uni.getStorageSync('baijia_last_location')
    const lat = Number(cached?.latitude)
    const lng = Number(cached?.longitude)
    if (Number.isFinite(lat) && Number.isFinite(lng) && lat !== 0 && lng !== 0) {
      userLoc.value = { latitude: lat, longitude: lng }
      if ((Date.now() - (Number(cached?.ts) || 0)) < 5 * 60 * 1000) return
    }
  } catch {}
  if (locRequested) return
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
              load()
            }
          }
        }
      },
      fail: () => {}
    })
  } catch {}
}

const sortedStores = computed(() => sortStoresByDistance(stores.value, userLoc.value))
const filtered = computed(() => {
  const q = keyword.value.trim()
  return q ? sortedStores.value.filter(s => (s.name + (s.address || '')).includes(q)) : sortedStores.value
})
const NATIVE_BRANDS = new Set(['kfc', 'mcdonalds', 'starbucks', 'nayuki', 'pizzahut'])
let version = 0

async function load() {
  const current = ++version
  loading.value = true
  error.value = false
  limit.value = 30
  stores.value = []
  try {
    const id = brand.value.id
    const isNative = NATIVE_BRANDS.has(id)
    const city = cities[cityIndex.value]
    const endpoint = id === 'kfc'
      ? 'baijia_tools/native/kfc'
      : (isNative ? 'baijia_tools/native/dining' : 'baijia_tools/dining/catalog')
    const query = { brand: id, city: isNative ? city.name : city.id }
    if (isNative && userLoc.value) {
      query.lat = userLoc.value.latitude
      query.lng = userLoc.value.longitude
    }
    const res = await request.get(endpoint, query, { showErrorMessage: false })
    if (version === current) {
      stores.value = (res.data.stores || []).map(s => ({
        ...s,
        name: String(s?.name || '').replace(/[\r\n]+/g, ' ').replace(/\s{2,}/g, ' ').trim(),
        address: String(s?.address || '').replace(/[\r\n]+/g, ' ').replace(/\s{2,}/g, ' ').trim(),
      }))
      source.value = res.data.source || ''
      paused.value = res.data.paused === true
    }
  } catch { if (version === current) error.value = true }
  finally { if (version === current) loading.value = false }
}

function changeCity(e) {
  const idx = Number(e.detail.value)
  if (!brand.value || !cities[idx]) return
  cityIndex.value = idx
  markManualCity(cities[idx].id)
  keyword.value = ''
  load()
}

function select(store) {
  if (!store.open) {
    uni.showToast({ title: '该门店休息中，请选择其他门店', icon: 'none' })
    return
  }
  uni.navigateTo({
    url: './menu?brand=' + brand.value.id + '&city=' + cities[cityIndex.value].id + '&store=' + encodeURIComponent(store.id) + '&source=' + encodeURIComponent(source.value)
  })
}

function goOrders() {
  uni.navigateTo({ url: '/addon/baijia_tools/pages/orders/index?tab=dining' })
}

onLoad(query => {
  const service = getService(query?.brand)
  if (!service?.brand || service.jtk || service.comingSoon) return
  brand.value = service
  uni.setNavigationBarTitle({ title: '选择餐厅 · ' + brand.value.name })
  ensureUserLocation()
  const saved = uni.getStorageSync('baijia_meituan_city') || 'WKV2HMXUEK634WP64CUCUQGM64'
  cityIndex.value = Math.max(0, cities.findIndex(c => c.id === saved))
  load()
})
</script>

<style scoped>
.store-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(116rpx + env(safe-area-inset-bottom)); }
.hero { padding: 0 32rpx 46rpx; background: linear-gradient(180deg, #edfc9b 0%, #f4fdc2 58%, #fbfeea 100%); }
.nav-bar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 18rpx; }
.nav-back { width: 64rpx; height: 64rpx; display: flex; align-items: center; justify-content: flex-start; margin-left: -8rpx; }
.nav-back-ico { font-size: 38rpx; color: #1d1e1d; font-weight: 600; }
.nav-title { font-size: 34rpx; font-weight: 700; color: #1d1e1d; }
.nav-spacer { width: 64rpx; }
.hero-top { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; }
.hero-copy { flex: 1; min-width: 0; }
.hero-pill { display: inline-block; padding: 8rpx 22rpx; border-radius: 999rpx; background: #e3fa5a; color: #1d1e1d; font-size: 24rpx; font-weight: 700; }
.hero-title { margin-top: 16rpx; font-size: 52rpx; font-weight: 800; line-height: 1.18; color: #1d1e1d; }
.hero-sub { margin-top: 12rpx; font-size: 24rpx; color: #666a5e; }
.hero-bag { width: 176rpx; height: 172rpx; flex-shrink: 0; display: block; }
.steps { margin-top: 28rpx; display: flex; align-items: center; justify-content: space-between; padding: 0 6rpx; }
.step { display: flex; flex-direction: column; align-items: center; gap: 8rpx; }
.step-ico { font-size: 38rpx; line-height: 1; color: #1d1e1d; }
.step-txt { font-size: 22rpx; color: #1d1e1d; font-weight: 500; }
.step-arr { font-size: 24rpx; color: #8c9182; margin-top: -26rpx; }

.sheet { margin-top: -16rpx; border-radius: 32rpx 32rpx 0 0; background: #fff; padding: 28rpx 28rpx 20rpx; }
.unified-search { display: flex; align-items: center; height: 78rpx; padding: 0 24rpx; border-radius: 39rpx; background: #f5f6f5; margin-bottom: 12rpx; }
.city-picker { max-width: 34%; flex-shrink: 0; }
.city { display: flex; align-items: center; gap: 6rpx; height: 78rpx; font-size: 27rpx; font-weight: 700; color: #1d1e1d; }
.city-name { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.pin { width: 26rpx; height: 26rpx; flex-shrink: 0; }
.arrow { width: 16rpx; height: 16rpx; flex-shrink: 0; }
.filter-sep { width: 2rpx; height: 30rpx; background: #e2e3df; margin: 0 20rpx; flex-shrink: 0; }
.search { flex: 1; min-width: 0; display: flex; align-items: center; gap: 10rpx; height: 100%; }
.search-icon { width: 28rpx; height: 28rpx; flex-shrink: 0; opacity: .45; }
.query { flex: 1; min-width: 0; height: 100%; font-size: 25rpx; color: #1d1e1d; }

.store-list { margin-top: 8rpx; }
.store-row { padding: 28rpx 4rpx; border-bottom: 1rpx solid #f1f1f1; }
.row-hover { background: #fafaf7; }
.is-closed { opacity: .55; }
.row-top { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.store-name { flex: 1; min-width: 0; font-size: 31rpx; font-weight: 700; color: #202120; line-height: 1.4; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.row-chevron { font-size: 34rpx; color: #b5b7b1; flex-shrink: 0; line-height: 1; }
.row-bottom { margin-top: 10rpx; display: flex; align-items: center; justify-content: space-between; gap: 20rpx; }
.address { flex: 1; min-width: 0; font-size: 24rpx; color: #8c8f88; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.status { flex-shrink: 0; font-size: 23rpx; color: #999; }
.status.is-open { color: #8c8f88; font-weight: 400; }

.feedback { padding: 80rpx 24rpx; text-align: center; color: #8c8f88; font-size: 26rpx; }
.retry { margin: 24rpx auto 0; padding: 0 32rpx; width: fit-content; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: #f4f5f0; color: #202120; font-size: 25rpx; font-weight: 600; }
.retry::after, .dock-btn::after { border: none; }

.dock-wrap { position: fixed; left: 0; right: 0; bottom: calc(24rpx + env(safe-area-inset-bottom)); z-index: 10; display: flex; justify-content: center; pointer-events: none; }
.dock { pointer-events: auto; display: inline-flex; align-items: center; height: 92rpx; padding: 0 28rpx; border-radius: 999rpx; background: #1c1d1c; box-shadow: 0 12rpx 32rpx rgba(0, 0, 0, 0.22); }
.dock-btn { display: inline-flex; align-items: center; gap: 10rpx; padding: 0 24rpx; height: 100%; background: transparent; color: #ffffff; font-size: 27rpx; font-weight: 600; line-height: 1; margin: 0; border: none; }
.dock-ico { width: 48rpx; height: 48rpx; flex-shrink: 0; }
.dock-div { width: 1rpx; height: 30rpx; background: rgba(255, 255, 255, 0.2); }
</style>
