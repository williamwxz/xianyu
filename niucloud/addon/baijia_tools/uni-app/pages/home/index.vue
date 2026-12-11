<template>
  <view class="home">
    <view class="hero-wrap">
      <swiper
        v-if="banners.length > 1"
        class="hero-swiper"
        autoplay
        circular
        :interval="4500"
        :duration="450"
        @change="onBannerChange"
      >
        <swiper-item v-for="(b, idx) in banners" :key="b.id" class="hero-slide" @click="onTapBanner(b)">
          <view v-if="isDefaultHero(b.image) && HERO_LAYERS" :class="['hero-layers', heroPlayed && idx === bannerIdx ? 'play' : '']">
            <image class="hero-layer" :src="HERO_LAYERS.bg" mode="aspectFill" @load="onHeroLayer" />
            <image class="hero-layer hero-text" :src="HERO_LAYERS.text" mode="aspectFill" @load="onHeroLayer" />
            <image class="hero-layer hero-rabbit" :src="HERO_LAYERS.rabbit" mode="aspectFill" @load="onHeroLayer" />
          </view>
          <image v-else :class="['hero-img', 'hero-fade', loadedSlides[b.id] ? 'shown' : '']" :src="bannerImg(b.image)" mode="aspectFill" @load="loadedSlides[b.id] = true" @error="loadedSlides[b.id] = true" />
        </swiper-item>
      </swiper>
      <view v-else class="hero-single" @click="banners[0] && onTapBanner(banners[0])">
        <view v-if="isDefaultHero(banners[0]?.image) && HERO_LAYERS" :class="['hero-layers', heroPlayed ? 'play' : '']">
          <image class="hero-layer" :src="HERO_LAYERS.bg" mode="aspectFill" @load="onHeroLayer" />
          <image class="hero-layer hero-text" :src="HERO_LAYERS.text" mode="aspectFill" @load="onHeroLayer" />
          <image class="hero-layer hero-rabbit" :src="HERO_LAYERS.rabbit" mode="aspectFill" @load="onHeroLayer" />
        </view>
        <image v-else :class="['hero-img', 'hero-fade', singleLoaded ? 'shown' : '']" :src="bannerImg(banners[0]?.image || DEFAULT_HERO)" mode="aspectFill" @load="singleLoaded = true" @error="singleLoaded = true" />
      </view>
      <view v-if="banners.length > 1" class="hero-dots">
        <view v-for="(b, idx) in banners" :key="b.id" :class="['hero-dot', idx === bannerIdx ? 'active' : '']" />
      </view>
    </view>
    <view class="header" :style="{ paddingTop: `${navTop}px` }">
      <view class="title-row" :style="{ height: `${navHeight}px` }">
        <view class="weather-box">
          <image v-if="isSunnyWeather" class="weather-sun" src="/addon/baijia_tools/static/design/weather-sun.png" mode="aspectFit" />
          <text v-else class="weather-ico">{{ weather.icon }}</text>
          <view class="weather-meta">
            <text class="weather-temp">{{ weather.temp !== null ? `${weather.temp}°` : '的确省' }}</text>
            <text class="weather-desc">{{ weather.text ? `${weather.text} ｜ ${guide}` : guide }}</text>
          </view>
        </view>
      </view>
      <view class="search-row">
        <picker mode="multiSelector" :range="[provinces, pickerNames]" :value="pickerValue" @cancel="resetPicker" @columnchange="changeColumn" @change="changeCity">
          <view class="city">
            <image class="city-icon" src="/addon/baijia_tools/static/design/icon-location.png" />
            <text class="city-name">{{ city.name }}</text>
            <image class="city-arrow" src="/addon/baijia_tools/static/design/icon-arrow-down.png" />
          </view>
        </picker>
        <view class="search" @click="browse(true)">
          <image class="search-icon" src="/addon/baijia_tools/static/design/icon-search.png" />
          <text>请输入搜索关键词</text>
        </view>
      </view>
    </view>

    <view class="body">
      <view class="grid card">
        <view v-for="item in grid" :key="item.id" :class="['grid-item', item.comingSoon ? 'is-soon' : '']" @click="openService(item.id)">
          <view class="grid-icon-wrap">
            <image v-if="item.img" class="grid-icon" :src="`/addon/baijia_tools/static/design/${item.img}`" mode="aspectFit" />
            <view v-else class="brand-badge" :style="{ background: `linear-gradient(135deg, ${item.color}, ${item.colorTo})` }">{{ item.icon }}</view>
            <text v-if="item.comingSoon" class="soon-badge">敬请期待</text>
          </view>
          <text class="grid-name">{{ item.name }}</text>
        </view>
      </view>

      <view class="entries">
        <view class="entry entry-food" @click="openService('bawangcan')">
          <text class="entry-title">霸王餐</text>
          <text class="entry-sub">0元抢大餐</text>
          <text class="entry-go">GO</text>
          <image class="entry-art" src="/addon/baijia_tools/static/design/card-bawangcan.png" mode="aspectFit" />
        </view>
        <view class="entry entry-movie" @click="openService('movie')">
          <text class="entry-title">热门电影</text>
          <text class="entry-sub">特惠看大片</text>
          <text class="entry-go">GO</text>
          <image class="entry-art" src="/addon/baijia_tools/static/design/card-movie.png" mode="aspectFit" />
        </view>
      </view>

      <view class="section-bar">
        <view class="section-name"><image class="section-icon" src="/addon/baijia_tools/static/design/icon-meituan.png" /><text>美团到店</text></view>
        <view class="section-more" @click="browse(false)">更多 ›</view>
      </view>
      <ProductFeed :city-id="city.id" />
    </view>
  </view>
  <BjTabbar current="home" />
</template>

<script>
// Module-level session guard so reLaunch tab switches do not re-trigger location prompt.
let startupLocRequested = false
</script>

<script setup>
import { computed, ref, watch } from 'vue'
import { onLoad, onShow, onShareAppMessage } from '@dcloudio/uni-app'
import ProductFeed from '../../components/product-feed.vue'
import { saveInviteReferrer } from '@/utils/interceptor'
import { enterShop, parseInviteMid } from '../../lib/shop-entry.mjs'
import { img } from '@/utils/common'
import BjTabbar from '../../components/bj-tabbar.vue'
import cityData from '../../lib/meituan-cities.json'
import { HOME_GRID, getService } from '../../lib/services.mjs'
import { buildShareAppPayload } from '@/utils/shareConfig'
import { queryWeappNeedAuthorization, syncWeappPrivacyAfterNativeConsent } from '@/utils/privacyConsent'
import { dailyCopy } from '../../lib/daily-copy.mjs'
import { openService } from '../../lib/launch.js'
import { getSavedCity, markManualCity, readSavedCoords, syncCityFromCoords, isCitySyncedFromGps } from '../../lib/location.js'
import request from '@/utils/request'

const DEFAULT_HERO = '/addon/baijia_tools/static/design/hero.png'
// Layered default banner: the 文案 slides in and the 兔子 fades in over the background.
// Each layer is a full 750×700 transparent PNG on the same canvas as hero.png, so the layers
// line up without offsets. Set to null to fall back to the flat hero.png (with a fade-in).
// Waiting on the designer's export of the three layers from Moonvy 首页 → Frame 5.
const HERO_LAYERS = null
// const HERO_LAYERS = {
//   bg: '/addon/baijia_tools/static/design/hero/bg.png',
//   text: '/addon/baijia_tools/static/design/hero/text.png',
//   rabbit: '/addon/baijia_tools/static/design/hero/rabbit.png'
// }
const heroPlayed = ref(false)
const singleLoaded = ref(false)
const loadedSlides = ref({})
let heroLayersLoaded = 0
function onHeroLayer() {
  // Start the animation once all three layers are decoded, so nothing pops in mid-way.
  if (++heroLayersLoaded >= 3) heroPlayed.value = true
}
function isDefaultHero(src) {
  return !src || src === DEFAULT_HERO
}
const banners = ref([])
const bannerIdx = ref(0)
let bannerLoadedAt = 0

function bannerImg(src) {
  if (!src) return DEFAULT_HERO
  if (src.startsWith('/addon/') || src.startsWith('http://') || src.startsWith('https://')) return src
  return img(src)
}

function loadBanners(force = false) {
  if (!force && bannerLoadedAt && (Date.now() - bannerLoadedAt) < 60 * 1000) return
  request.get('baijia_tools/home/banners', {}, { showErrorMessage: false })
    .then(({ data }) => {
      bannerLoadedAt = Date.now()
      const items = Array.isArray(data?.items) ? data.items.filter((b) => b && b.image) : []
      banners.value = items
      if (bannerIdx.value >= items.length) bannerIdx.value = 0
    })
    .catch(() => {})
}

function onBannerChange(e) {
  bannerIdx.value = Number(e?.detail?.current) || 0
}

function onTapBanner(b) {
  if (!b || !b.link_type || b.link_type === 'none') return
  if (b.link_type === 'service' && b.target) {
    openService(b.target)
  } else if (b.link_type === 'page' && b.target) {
    uni.navigateTo({ url: b.target })
  } else if (b.link_type === 'miniProgram' && b.app_id) {
    uni.navigateToMiniProgram({ appId: b.app_id, path: b.target || '' })
  }
}

const guide = ref(dailyCopy())
const weather = ref({ temp: null, text: '', icon: '☀️' })
const isSunnyWeather = computed(() => !weather.value.text || weather.value.text.includes('晴'))
const grid = HOME_GRID.map(getService)

// Custom nav bar: line the title up with the WeChat capsule button.
const sys = uni.getSystemInfoSync()
let navTop = sys.statusBarHeight || 20
let navHeight = 44
// #ifdef MP-WEIXIN
const capsule = uni.getMenuButtonBoundingClientRect()
if (capsule && capsule.height) { navHeight = capsule.height + (capsule.top - navTop) * 2 }
// #endif

const city = ref(getSavedCity())
// Server returns weather + `copy` (AI / rule copy per city, time bucket, festival, weather).
// dailyCopy() is only the placeholder until the server answers; refresh on show when stale.
const WEATHER_STALE_MS = 20 * 60 * 1000
let weatherVersion = 0
let weatherCity = ''
let weatherAt = 0
function loadWeather(cityName) {
  const v = ++weatherVersion
  if (cityName !== weatherCity) {
    weather.value = { temp: null, text: '', icon: '☀️' }
    guide.value = dailyCopy()
  }
  weatherCity = cityName
  weatherAt = Date.now()
  request.get('baijia_tools/weather', { city: cityName }, { showErrorMessage: false })
    .then(({ data }) => {
      if (v !== weatherVersion) return
      if (data && (data.temp !== null || data.text)) {
        weather.value = { temp: data.temp ?? null, text: data.text || '', icon: data.icon || '☀️' }
      }
      const copy = typeof data?.copy === 'string' ? data.copy.trim() : ''
      if (copy) guide.value = copy
    })
    .catch(() => {})
}
function refreshWeatherIfStale() {
  const name = city.value?.name
  if (name && name === weatherCity && Date.now() - weatherAt > WEATHER_STALE_MS) loadWeather(name)
}
watch(() => city.value?.name, (name) => { if (name) loadWeather(name) }, { immediate: true })
const provinces = [...new Set(cityData.map(c => c.province))]
const pickerValue = ref([0, 0])
const pickerCities = computed(() => cityData.filter(c => c.province === provinces[pickerValue.value[0]]))
const pickerNames = computed(() => pickerCities.value.map(c => c.name))
function resetPicker() {
  const cities = cityData.filter(c => c.province === city.value.province)
  pickerValue.value = [provinces.indexOf(city.value.province), cities.findIndex(c => c.id === city.value.id)]
}
resetPicker()
function applyCity(next) {
  if (!next || next.id === city.value?.id) return
  city.value = next
  resetPicker()
}
function syncSavedCity() {
  applyCity(getSavedCity())
  if (!isCitySyncedFromGps()) {
    const coords = readSavedCoords()
    if (coords) {
      syncCityFromCoords(coords.latitude, coords.longitude).then((matched) => {
        if (matched) applyCity(matched)
      })
    }
  }
}
function changeColumn({ detail }) {
  const value = Number(detail.value)
  if (Number(detail.column) === 0 && provinces[value]) pickerValue.value = [value, 0]
  if (Number(detail.column) === 1 && pickerCities.value[value]) pickerValue.value = [pickerValue.value[0], value]
}
function changeCity({ detail }) {
  const [province, index] = detail.value
  const next = cityData.filter(c => c.province === provinces[province])[index]
  if (!next) return resetPicker()
  city.value = next
  markManualCity(city.value.id)
  resetPicker()
}
function browse(search) {
  uni.navigateTo({ url: '/addon/baijia_tools/pages/catalog/index?city=' + city.value.id + (search ? '&search=1' : '') })
}
function requestStartupLocation() {
  if (startupLocRequested) return
  startupLocRequested = true
  queryWeappNeedAuthorization((privacyNeededBefore) => {
    uni.getLocation({
      type: 'gcj02',
      success: async ({ latitude, longitude }) => {
        syncWeappPrivacyAfterNativeConsent(privacyNeededBefore)
        const matched = await syncCityFromCoords(latitude, longitude)
        if (matched) applyCity(matched)
      },
      fail: () => {
        // User declined or location unavailable; manual city picker remains available.
      }
    })
  })
}

onLoad(query => {
  saveInviteReferrer(parseInviteMid(query))
  enterShop(query)
  loadBanners(true)
  requestStartupLocation()
  if (query?.search) browse(true)
})

onShow(() => {
  syncSavedCity()
  refreshWeatherIfStale()
  loadBanners(false)
})

onShareAppMessage(() => buildShareAppPayload('/addon/baijia_tools/pages/home/index'))
</script>

<style scoped>
@import "../../styles/base.css";
.home { position: relative; min-height: 100vh; background: #fffaf0; color: #202120; font-size: 28rpx; padding-bottom: calc(150rpx + env(safe-area-inset-bottom)); }
.hero-wrap { position: absolute; top: 0; left: 0; width: 750rpx; height: 700rpx; overflow: hidden; }
.hero-single { width: 750rpx; height: 700rpx; }
/* Fixed 750×700 box (hero.png's size) so the banner never reflows when the image arrives. */
.hero-fade { opacity: 0; transition: opacity .35s ease-out; }
.hero-fade.shown { opacity: 1; }
.hero-layers { position: relative; width: 750rpx; height: 700rpx; }
.hero-layer { position: absolute; left: 0; top: 0; width: 750rpx; height: 700rpx; }
.hero-text, .hero-rabbit { opacity: 0; }
.hero-layers.play .hero-text { animation: heroTextIn .7s cubic-bezier(.22, .9, .32, 1) .1s both; }
.hero-layers.play .hero-rabbit { animation: heroRabbitIn .9s ease-out .35s both; }
@keyframes heroTextIn {
  from { opacity: 0; transform: translateX(-80rpx); }
  to { opacity: 1; transform: translateX(0); }
}
@keyframes heroRabbitIn {
  from { opacity: 0; transform: translateY(16rpx) scale(.97); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}
.hero-swiper { width: 750rpx; height: 700rpx; }
.hero-slide { width: 750rpx; height: 700rpx; }
.hero-img { display: block; width: 750rpx; height: 700rpx; }
.hero-dots { position: absolute; left: 32rpx; bottom: 164rpx; z-index: 2; display: flex; align-items: center; gap: 10rpx; }
.hero-dot { width: 12rpx; height: 10rpx; border-radius: 999rpx; background: rgba(32, 33, 32, .22); transition: width .2s ease, background .2s ease; }
.hero-dot.active { width: 32rpx; background: #202120; }
.header { position: absolute; top: 0; left: 0; right: 0; z-index: 2; padding-left: 32rpx; padding-right: 32rpx; pointer-events: none; }
.title-row { display: flex; align-items: center; max-width: calc(100% - 190rpx); pointer-events: auto; }
.weather-box { display: flex; align-items: center; min-width: 0; gap: 12rpx; }
.weather-sun { width: 52rpx; height: 52rpx; flex-shrink: 0; }
.weather-ico { font-size: 42rpx; line-height: 1; flex-shrink: 0; }
.weather-meta { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
.weather-temp { font-size: 30rpx; font-weight: 800; color: #202120; }
.weather-desc { font-size: 21rpx; color: #53584c; margin-top: 2rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.brand-badge { width: 88rpx; height: 88rpx; margin: 6rpx 0; border-radius: 26rpx; color: #fff; font-size: 38rpx; font-weight: 800; display: flex; align-items: center; justify-content: center; box-shadow: 0 6rpx 16rpx rgba(0, 0, 0, .08); }
.search-row { display: flex; align-items: center; gap: 20rpx; margin-top: 12rpx; pointer-events: auto; }
.city { display: flex; align-items: center; }
.city-icon { width: 32rpx; height: 32rpx; }
.city-name { font-size: 28rpx; font-weight: 600; margin: 0 6rpx; max-width: 160rpx; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.city-arrow { width: 24rpx; height: 24rpx; }
.search { flex: 1; height: 68rpx; border-radius: 34rpx; background: rgba(255, 255, 255, .9); display: flex; align-items: center; padding: 0 24rpx; color: #a6a8a4; font-size: 26rpx; }
.search-input { flex: 1; min-width: 0; height: 68rpx; font-size: 26rpx; color: #202120; }
.search-ph { color: #a6a8a4; }
.search-note { margin-top: 24rpx; font-size: 24rpx; color: #6b6d69; }
.search-icon { width: 32rpx; height: 32rpx; margin-right: 12rpx; }
.body { position: relative; z-index: 1; padding: 0 24rpx; padding-top: 560rpx; } /* hero headline ends ~520rpx */
.card { background: #fff; border-radius: 32rpx; box-shadow: 0 8rpx 28rpx rgba(113, 105, 72, .11); }
.grid { display: flex; flex-wrap: wrap; padding: 24rpx 8rpx 8rpx; }
.grid-item { width: 20%; display: flex; flex-direction: column; align-items: center; padding-bottom: 20rpx; }
.grid-icon-wrap { position: relative; display: flex; align-items: center; justify-content: center; }
.grid-icon { width: 100rpx; height: 100rpx; }
.is-soon .grid-icon { opacity: .62; }
.soon-badge { position: absolute; bottom: -2rpx; left: 50%; transform: translateX(-50%); padding: 2rpx 8rpx; border-radius: 12rpx; background: rgba(32, 33, 32, .82); color: #fff; font-size: 15rpx; line-height: 1.3; white-space: nowrap; }
.grid-name { font-size: 24rpx; color: #202120; margin-top: 8rpx; white-space: nowrap; }
.is-soon .grid-name { color: #8a8c88; }
.more-grid { width: 100%; display: flex; flex-wrap: wrap; border-top: 1rpx solid #f3eee8; padding-top: 20rpx; }
.more-icon { width: 84rpx; height: 84rpx; margin: 8rpx 0; border-radius: 26rpx; background: #f4fbd2; color: #202120; font-size: 36rpx; font-weight: 800; text-align: center; line-height: 84rpx; }
.entries { display: flex; gap: 20rpx; margin-top: 24rpx; }
.entry { position: relative; flex: 1; height: 180rpx; border-radius: 32rpx; padding: 30rpx 0 0 32rpx; overflow: visible; }
.entry-food { background: linear-gradient(135deg, #e7ffc4, #f9fff0); }
.entry-movie { background: linear-gradient(135deg, #d7fcfd, #f2fffd); }
.entry-title { display: block; font-size: 34rpx; font-weight: 800; }
.entry-sub { display: block; font-size: 20rpx; color: #8a8c88; margin-top: 4rpx; }
.entry-go { display: inline-block; margin-top: 14rpx; padding: 0 22rpx; height: 36rpx; line-height: 36rpx; border-radius: 18rpx; background: #202120; color: #fff; font-size: 22rpx; font-weight: 800; letter-spacing: 1rpx; }
.entry-art { position: absolute; right: -8rpx; top: -24rpx; width: 208rpx; height: 208rpx; }
.section-bar { display: flex; justify-content: space-between; align-items: center; margin-top: 40rpx; }
.section-name { display: flex; align-items: center; font-size: 34rpx; font-weight: 800; }
.section-icon { width: 48rpx; height: 48rpx; margin-right: 12rpx; }
.section-more { display: flex; align-items: center; font-size: 24rpx; color: #8a8c88; }
.chevron { width: 24rpx; height: 24rpx; margin-left: 4rpx; }
</style>
