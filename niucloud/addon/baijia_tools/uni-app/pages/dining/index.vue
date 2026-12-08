<template>
  <view class="store-page">
    <view v-if="!brand" class="feedback">未找到点餐品牌</view>
    <template v-else>
      <view class="hero">
        <view class="hero-top">
          <view class="hero-copy">
            <text class="hero-pill">自助下单</text>
            <view class="hero-title">到店取餐</view>
            <view class="hero-sub">提前3-10分钟下单，到店凭取餐码取餐</view>
          </view>
          <view class="hero-art">
            <image v-if="brand.img" class="hero-logo" :src="`/addon/baijia_tools/static/design/${brand.img}`" mode="aspectFit" />
            <text v-else class="hero-initial" :style="{ color: brand.color }">{{ brand.icon }}</text>
            <text class="hero-check">✓</text>
          </view>
        </view>
        <view class="steps">
          <view class="step"><text class="nc-iconfont nc-icon-dianpuV6xx step-ico"></text><text class="step-txt">选择餐厅</text></view>
          <text class="step-arr">›</text>
          <view class="step"><text class="nc-iconfont nc-icon-gouwuV6xx1 step-ico"></text><text class="step-txt">选择产品</text></view>
          <text class="step-arr">›</text>
          <view class="step"><text class="nc-iconfont nc-icon-a-riliV6xx-36 step-ico"></text><text class="step-txt">等待取餐码</text></view>
          <text class="step-arr">›</text>
          <view class="step"><text class="nc-iconfont nc-icon-gouwucheV6xx1 step-ico"></text><text class="step-txt">到店取餐</text></view>
        </view>
      </view>

      <view class="sheet">
        <view class="filters">
          <picker class="city-picker" :range="cities" range-key="name" :value="cityIndex" @change="changeCity">
            <view class="city">
              <image class="pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
              <text class="city-name">{{ cities[cityIndex].name }}</text>
              <image class="arrow" src="/addon/baijia_tools/static/design/icon-arrow-down.png" mode="aspectFit" />
            </view>
          </picker>
          <view class="search">
            <image class="search-icon" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
            <input v-model="keyword" class="query" placeholder="输入地址寻找周边门店" confirm-type="search" />
          </view>
        </view>

        <view v-if="loading" class="feedback">正在查找周边门店…</view>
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
              <text :class="['status', store.open ? 'is-open' : '']">{{ store.open ? '可点餐' : '休息中' }}</text>
            </view>
          </view>
          <button v-if="filtered.length > limit" class="retry" @click="limit += 30">加载更多门店（剩余 {{ filtered.length - limit }} 家）</button>
        </view>
      </view>

      <view class="foot-bar">
        <button class="foot-btn" open-type="contact">
          <text class="nc-iconfont nc-icon-kefuV6xx1 foot-ico"></text>
          <text>在线客服</text>
        </button>
        <view class="foot-sep" />
        <view class="foot-btn" @click="goOrders">
          <text class="nc-iconfont nc-icon-dingdanliebiao foot-ico"></text>
          <text>我的订单</text>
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

const brand = ref(null)
const cityIndex = ref(0)
const keyword = ref('')
const source = ref('')
const paused = ref(false)
const limit = ref(30)
const stores = ref([])
const loading = ref(true)
const error = ref(false)
const filtered = computed(() => stores.value.filter(s => (s.name + (s.address || '')).includes(keyword.value.trim())))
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
    const res = await request.get(endpoint,
      { brand: id, city: isNative ? city.name : city.id }, { showErrorMessage: false })
    if (version === current) {
      stores.value = res.data.stores || []
      source.value = res.data.source || ''
      paused.value = res.data.paused === true
    }
  } catch { if (version === current) error.value = true }
  finally { if (version === current) loading.value = false }
}

function changeCity(e) {
  if (!brand.value || !cities[Number(e.detail.value)]) return
  cityIndex.value = Number(e.detail.value)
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
  uni.navigateTo({ url: '/addon/baijia_tools/pages/orders/index' })
}

onLoad(query => {
  const service = getService(query?.brand)
  if (!service?.brand || service.jtk || service.comingSoon) return
  brand.value = service
  uni.setNavigationBarTitle({ title: '选择餐厅 · ' + brand.value.name })
  const saved = uni.getStorageSync('baijia_meituan_city') || 'WKV2HMXUEK634WP64CUCUQGM64'
  cityIndex.value = Math.max(0, cities.findIndex(c => c.id === saved))
  load()
})
</script>

<style scoped>
.store-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(116rpx + env(safe-area-inset-bottom)); }
.hero { padding: 28rpx 32rpx 48rpx; background: linear-gradient(180deg, #e5ff6e 0%, #f5ffd6 65%, #f9ffeb 100%); }
.hero-top { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; }
.hero-copy { flex: 1; min-width: 0; }
.hero-pill { display: inline-block; padding: 6rpx 20rpx; border-radius: 24rpx; background: #d4fa20; color: #202120; font-size: 24rpx; font-weight: 700; }
.hero-title { margin-top: 14rpx; font-size: 48rpx; font-weight: 800; line-height: 1.2; color: #202120; }
.hero-sub { margin-top: 10rpx; font-size: 24rpx; color: #5b6052; }
.hero-art { position: relative; width: 132rpx; height: 132rpx; border-radius: 32rpx; background: rgba(255, 255, 255, .92); box-shadow: 0 12rpx 28rpx rgba(130, 170, 20, .18); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.hero-logo { width: 92rpx; height: 92rpx; }
.hero-initial { font-size: 48rpx; font-weight: 800; }
.hero-check { position: absolute; right: -8rpx; bottom: -8rpx; width: 42rpx; height: 42rpx; line-height: 42rpx; text-align: center; border-radius: 50%; background: #52c41a; color: #fff; font-size: 24rpx; font-weight: 800; box-shadow: 0 4rpx 10rpx rgba(82, 196, 26, .35); }
.steps { margin-top: 32rpx; display: flex; align-items: center; justify-content: space-between; padding: 0 6rpx; }
.step { display: flex; flex-direction: column; align-items: center; gap: 6rpx; }
.step-ico { font-size: 36rpx; line-height: 1; }
.step-txt { font-size: 22rpx; color: #202120; font-weight: 500; }
.step-arr { font-size: 26rpx; color: #8c9182; margin-top: -22rpx; }

.sheet { margin-top: -24rpx; border-radius: 32rpx 32rpx 0 0; background: #fff; padding: 28rpx 28rpx 20rpx; }
.filters { display: flex; align-items: center; gap: 18rpx; margin-bottom: 12rpx; }
.city-picker { max-width: 34%; flex-shrink: 0; }
.city { display: flex; align-items: center; gap: 6rpx; height: 72rpx; font-size: 28rpx; font-weight: 700; color: #202120; }
.city-name { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.pin { width: 28rpx; height: 28rpx; flex-shrink: 0; }
.arrow { width: 18rpx; height: 18rpx; flex-shrink: 0; }
.search { flex: 1; min-width: 0; display: flex; align-items: center; gap: 10rpx; height: 72rpx; padding: 0 24rpx; border-radius: 36rpx; background: #f5f5f5; }
.search-icon { width: 28rpx; height: 28rpx; flex-shrink: 0; opacity: .55; }
.query { flex: 1; min-width: 0; height: 100%; font-size: 25rpx; color: #202120; }

.store-list { margin-top: 8rpx; }
.store-row { padding: 28rpx 4rpx; border-bottom: 1rpx solid #f1f1f1; }
.row-hover { background: #fafaf7; }
.is-closed { opacity: .55; }
.row-top { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.store-name { flex: 1; min-width: 0; font-size: 31rpx; font-weight: 700; color: #202120; line-height: 1.4; }
.row-chevron { font-size: 34rpx; color: #b5b7b1; flex-shrink: 0; line-height: 1; }
.row-bottom { margin-top: 10rpx; display: flex; align-items: center; justify-content: space-between; gap: 20rpx; }
.address { flex: 1; min-width: 0; font-size: 24rpx; color: #8c8f88; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.status { flex-shrink: 0; font-size: 23rpx; color: #999; }
.status.is-open { color: #51691f; font-weight: 600; }

.feedback { padding: 80rpx 24rpx; text-align: center; color: #8c8f88; font-size: 26rpx; }
.retry { margin: 24rpx auto 0; padding: 0 32rpx; width: fit-content; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: #f4f5f0; color: #202120; font-size: 25rpx; font-weight: 600; }
.retry::after, .foot-btn::after { border: none; }

.foot-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 10; display: flex; align-items: center; background: #fff; border-top: 1rpx solid #efefef; padding: 14rpx 0 calc(14rpx + env(safe-area-inset-bottom)); }
.foot-btn { flex: 1; display: flex; align-items: center; justify-content: center; gap: 10rpx; height: 64rpx; line-height: 64rpx; background: transparent; color: #202120; font-size: 28rpx; font-weight: 600; padding: 0; margin: 0; }
.foot-ico { font-size: 32rpx; }
.foot-sep { width: 1rpx; height: 34rpx; background: #e8e8e8; }
</style>
