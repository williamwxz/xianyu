<template>
  <view class="street">
    <!-- 顶部透明悬浮栏：城市切换 + 磨砂搜索框（对齐 Moonvy 地图页） -->
    <view class="header" :style="{ paddingTop: `${navTop}px` }">
      <view class="title-row" :style="{ height: `${navHeight}px` }">
        <picker class="city-picker" :range="cityData" range-key="name" :value="cityIndex" @change="onCityChange">
          <view class="city-trigger">
            <image class="pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
            <text class="city">{{ cityName || '上海市' }}</text>
            <view class="caret" />
          </view>
        </picker>
      </view>
      <view class="search" @click="goSearch">
        <image class="search-icon" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
        <text class="search-ph">请输入搜索关键词</text>
      </view>
    </view>

    <!-- 可上下浏览的 375×1148pt 等距街区插画（1pt = 2rpx），首次进入自动定位到门店广场中心 -->
    <scroll-view
      class="map-scroll"
      scroll-y
      enhanced
      :bounces="false"
      :show-scrollbar="false"
      :scroll-top="scrollTop"
      :scroll-with-animation="false"
    >
      <!-- 街区底图为远程大图：画布固定 750×2296rpx 底色占位，底图加载完再与灯牌一起淡入，避免灯牌先出、底图突然弹出 -->
      <view class="canvas">
        <image
          :class="['street-art', streetLoaded ? 'is-loaded' : '']"
          :src="streetUrl"
          mode="scaleToFill"
          @load="streetLoaded = true"
          @error="streetLoaded = true"
        />
        <image
          v-for="spot in SPOTS"
          :key="spot.key"
          class="spot"
          :class="{ selected: selected?.key === spot.key, 'is-loaded': streetLoaded }"
          :src="`/addon/baijia_tools/static/design/map/label-${spot.key}.png`"
          :style="{ left: `${spot.x * 2}rpx`, top: `${spot.y * 2}rpx`, width: `${spot.w * 2}rpx`, height: `${spot.h * 2}rpx` }"
          @click="selected = spot"
        />
      </view>
    </scroll-view>

    <view v-if="selected" class="shelf">
      <view class="shelf-bar">
        <text class="shop-name">{{ selected.label || getService(selected.service).name }}</text>
        <text class="enter" @click="openService(selected.service)">进入 ›</text>
        <text class="dismiss" aria-label="关闭" @click="selected = null">×</text>
      </view>
      <ProductFeed v-if="shelfKeyword" :city-id="cityId" :keyword="shelfKeyword" horizontal />
    </view>
  </view>
  <BjTabbar current="map" />
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import { onLoad, onShow, onShareAppMessage } from '@dcloudio/uni-app'
import { buildShareAppPayload } from '@/utils/shareConfig'
import { img } from '@/utils/common'
import BjTabbar from '../../components/bj-tabbar.vue'
import cityData from '../../lib/meituan-cities.json'
import { openService } from '../../lib/launch.js'
import { markManualCity } from '../../lib/location.js'
import ProductFeed from '../../components/product-feed.vue'
import { getService } from '../../lib/services.mjs'

const selected = ref(null)
const streetUrl = img('static/baijia_tools/map/street.png')
const streetLoaded = ref(false)
const cityId = ref('')
const cityIndex = ref(0)
const scrollTop = ref(0)
const categories = { coffee: '瑞幸咖啡', tea: '奈雪的茶', food: '美食', bawangcan: '餐饮' }
const shelfKeyword = computed(() => categories[selected.value?.key])

// Shop signs from Moonvy 地图 / Frame 2131174567 (position/size in design pt, 375×1148pt).
const SPOTS = [
  { key: 'movie', service: 'movie', x: 55, y: 330, w: 67, h: 53 },
  { key: 'coffee', service: 'luckin', x: 165, y: 328, w: 64, h: 52 },
  { key: 'tea', service: 'nayuki', x: 265, y: 310, w: 68, h: 58 },
  { key: 'bawangcan', service: 'bawangcan', x: 11, y: 512, w: 70, h: 52 },
  { key: 'food', service: 'daodian', x: 244, y: 509, w: 95, h: 56 },
  { key: 'ai', service: 'ai', label: '省钱助手', x: 187, y: 776, w: 81.5, h: 52.5 }
]

const sys = uni.getSystemInfoSync()
const navTop = sys.statusBarHeight || 20
let navHeight = 44
// #ifdef MP-WEIXIN
const capsule = uni.getMenuButtonBoundingClientRect()
if (capsule && capsule.height) { navHeight = capsule.height + (capsule.top - navTop) * 2 }
// #endif

const cityName = computed(() => cityData[cityIndex.value]?.name || '')

function syncCity() {
  const id = uni.getStorageSync('baijia_meituan_city') || 'WKV2HMXUEK634WP64CUCUQGM64'
  cityId.value = id
  const idx = cityData.findIndex((c) => c.id === id)
  cityIndex.value = idx >= 0 ? idx : 0
}

function onCityChange(e) {
  const idx = Number(e.detail.value)
  if (Number.isNaN(idx) || !cityData[idx]) return
  cityIndex.value = idx
  cityId.value = cityData[idx].id
  markManualCity(cityData[idx].id)
}

onLoad(() => {
  syncCity()
  nextTick(() => {
    // Frame the central plaza matching Moonvy 地图 artboard (y = 380rpx on 750rpx canvas).
    scrollTop.value = Math.round(uni.upx2px(380))
  })
})

onShow(() => {
  syncCity()
})

const goSearch = () => uni.navigateTo({ url: '/addon/baijia_tools/pages/catalog/index?search=1&city=' + cityId.value })

onShareAppMessage(() => buildShareAppPayload('/addon/baijia_tools/pages/map/index'))
</script>

<style scoped>
.street { position: relative; width: 100vw; height: 100vh; overflow: hidden; background: #fff9f1; }
.header { position: fixed; top: 0; left: 0; right: 0; z-index: 4; padding: 0 32rpx 16rpx; pointer-events: none; }
.title-row { display: flex; align-items: center; pointer-events: auto; }
.city-picker { max-width: 60%; }
.city-trigger { display: inline-flex; align-items: center; gap: 8rpx; padding: 6rpx 12rpx 6rpx 2rpx; }
.pin { width: 32rpx; height: 32rpx; flex-shrink: 0; }
.city { font-size: 32rpx; font-weight: 800; color: #161716; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; text-shadow: 0 2rpx 8rpx rgba(255, 252, 240, 0.85); }
.caret { width: 0; height: 0; margin-left: 2rpx; border-left: 7rpx solid transparent; border-right: 7rpx solid transparent; border-top: 9rpx solid #161716; flex-shrink: 0; }
.search { pointer-events: auto; display: flex; align-items: center; height: 76rpx; margin-top: 16rpx; padding: 0 28rpx; border-radius: 38rpx; background: rgba(255, 255, 255, 0.9); box-shadow: 0 6rpx 20rpx rgba(95, 86, 62, 0.08); }
.search-icon { width: 30rpx; height: 30rpx; margin-right: 14rpx; opacity: 0.45; flex-shrink: 0; }
.search-ph { color: #a4a6a1; font-size: 27rpx; }

.map-scroll { width: 100%; height: 100vh; background: #fff9f1; }
.canvas { position: relative; width: 750rpx; height: 2296rpx; overflow: hidden; }
.street-art { display: block; width: 750rpx; height: 2296rpx; opacity: 0; transition: opacity .3s ease-out; }
.street-art.is-loaded { opacity: 1; }
/* 灯牌是本地小图会先于远程底图出现：底图就绪前隐藏且不可点 */
.spot { position: absolute; z-index: 1; opacity: 0; pointer-events: none; transition: transform .2s ease-out, opacity .3s ease-out; transform-origin: bottom center; }
.spot.is-loaded { opacity: 1; pointer-events: auto; }
.spot:active { transform: scale(.94); }
.spot.selected { animation: bounce .35s ease-out; transform: scale(1.08); }
@keyframes bounce { 50% { transform: translateY(-8rpx) scale(1.12); } }

.shelf { position: fixed; z-index: 6; left: 24rpx; right: 24rpx; bottom: calc(156rpx + env(safe-area-inset-bottom)); background: #ffffff; padding: 22rpx 24rpx; border-radius: 28rpx; box-shadow: 0 12rpx 40rpx rgba(32, 33, 32, 0.14); animation: rise .2s ease-out; }
@keyframes rise { from { transform: translateY(18rpx); opacity: 0; } }
.shelf-bar { display: flex; align-items: center; gap: 20rpx; }
.shop-name { flex: 1; font-size: 29rpx; font-weight: 800; color: #202120; }
.enter { padding: 8rpx 20rpx; border-radius: 999rpx; background: #202120; color: #eafb9d; font-size: 23rpx; font-weight: 700; }
.dismiss { padding: 4rpx 10rpx; font-size: 36rpx; color: #8c8f88; line-height: 1; }
</style>
