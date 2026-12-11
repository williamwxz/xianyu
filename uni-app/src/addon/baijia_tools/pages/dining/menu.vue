<template>
  <view class="menu-page">
    <!-- 自定义顶部导航：返回 + 圆形搜索按钮（对齐 Moonvy 自助点餐页） -->
    <view class="nav-bar" :style="{ paddingTop: `${navTop}px`, paddingRight: `${capsulePad}px` }">
      <view class="nav-inner" :style="{ height: `${navHeight}px` }">
        <view class="nav-back" @click="goBack">
          <text class="nc-iconfont nc-icon-zuoV6xx nav-back-ico"></text>
        </view>
        <view v-if="store && searchOpen" class="nav-search-box">
          <image class="nav-search-ico" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
          <input v-model="searchKeyword" class="nav-search-in" placeholder="搜索餐品" confirm-type="search" focus />
          <text class="nav-search-close" @click="closeSearch">×</text>
        </view>
        <view v-else class="nav-spacer"></view>
        <view v-if="store && !searchOpen" class="search-circle" @click="searchOpen = true">
          <image class="search-circle-ico" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
        </view>
      </view>
    </view>

    <rabbit-loading v-if="loading" text="正在加载门店菜单…" :size="160" />
    <view v-else-if="error" class="state-box">
      <text>菜单加载失败</text>
      <button class="retry" @click="load">点击重试</button>
    </view>
    <template v-else-if="store">
      <view class="store-head" @click="changeStore">
        <view class="store-meta">
          <view class="store-title-row">
            <image class="store-pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
            <text class="store-title">{{ store.name }}</text>
            <text class="store-arr">›</text>
          </view>
          <text v-if="store.address" class="store-addr">{{ store.address }}</text>
        </view>
        <text :class="['meal-pill', !store.open ? 'is-off' : '']">{{ store.open ? '正餐' : '休息中' }}</text>
      </view>

      <view v-if="!store.open" class="state-box">门店休息中，请返回选择其他门店</view>
      <view v-else-if="!items.length" class="state-box">暂无可选餐品</view>
      <view v-else-if="params.brand === 'kfc'" class="cart-shell">
        <KfcCart
          class="cart-host-el"
          ref="kfcCartRef"
          :items="items"
          :source="source"
          :city="params.city"
          :store="store.id"
          :store-name="store.name"
          :store-address="store.address || ''"
          :brand-name="brandName || '肯德基'"
          :brand-icon="brandInfo?.img || ''"
          :search-keyword="searchKeyword"
          :nav-top="navTop"
          :nav-height="navHeight"
          :pane-height="paneHeight"
          :privacy-ready="privacyReady"
          @need-privacy="openPrivacy"
          @clear-search="closeSearch"
        />
      </view>
      <view v-else-if="isNativeBrand" class="cart-shell">
        <DiningCart
          class="cart-host-el"
          ref="diningCartRef"
          :brand="params.brand"
          :items="items"
          :source="source"
          :city="params.city"
          :store="store.id"
          :store-name="store.name"
          :store-address="store.address || ''"
          :brand-name="brandName"
          :brand-icon="brandInfo?.img || ''"
          :search-keyword="searchKeyword"
          :nav-top="navTop"
          :nav-height="navHeight"
          :pane-height="paneHeight"
          :privacy-ready="privacyReady"
          @need-privacy="openPrivacy"
          @clear-search="closeSearch"
        />
      </view>
      <view v-else class="state-box">当前品牌暂不支持在线点餐</view>
    </template>
    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="privacyReady = true" @disagree="privacyReady = false" @phone="onPrivacyPhone" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import KfcCart from '../../components/kfc-cart.vue'
import DiningCart from '../../components/dining-cart.vue'
import { getCurrentInstance, nextTick, ref } from 'vue'
import { onLoad, onResize, onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import { getService } from '../../lib/services.mjs'
import { markReopenStoreSheet } from '../../lib/dining-ui.mjs'
import { checkNeedPrivacyPrompt, clearPrivacyAccepted } from '@/utils/privacyConsent'

const NATIVE_BRANDS = new Set(['kfc', 'mcdonalds', 'starbucks', 'nayuki', 'pizzahut'])
const store = ref(null)
const source = ref('')
const items = ref([])
const loading = ref(true)
const error = ref(false)
const brandName = ref('')
const brandInfo = ref(null)
const isNativeBrand = ref(false)
const searchOpen = ref(false)
const searchKeyword = ref('')
const wxPrivacyPopupRef = ref(null)
const kfcCartRef = ref(null)
const diningCartRef = ref(null)
const privacyReady = ref(false)
let params = {}

const instance = getCurrentInstance()
const sys = uni.getSystemInfoSync()
const navTop = ref(sys.statusBarHeight || 20)
const navHeight = ref(44)
const capsulePad = ref(16)
// #ifdef MP-WEIXIN
try {
  const rect = uni.getMenuButtonBoundingClientRect()
  if (rect && rect.height) {
    navTop.value = rect.top
    navHeight.value = rect.height
    capsulePad.value = Math.max(16, (sys.windowWidth || 375) - rect.left + 10)
  }
} catch {}
// #endif
const paneHeight = ref(Math.max(360, (sys.windowHeight || 667) - (navTop.value + navHeight.value + 72)))

function measurePaneHeight() {
  nextTick(() => {
    try {
      const q = instance?.proxy ? uni.createSelectorQuery().in(instance.proxy) : uni.createSelectorQuery()
      q.select('.cart-shell').boundingClientRect((rect) => {
        if (rect && rect.height > 120) {
          paneHeight.value = Math.floor(rect.height)
        }
      }).exec()
    } catch {}
  })
}

function closeSearch() {
  searchKeyword.value = ''
  searchOpen.value = false
}

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/addon/baijia_tools/pages/home/index' })
}

function openPrivacy() {
  clearPrivacyAccepted()
  privacyReady.value = false
  wxPrivacyPopupRef.value?.openForPhone?.()
}

function onPrivacyPhone(e) {
  kfcCartRef.value?.onGetWechatPhone?.(e)
  diningCartRef.value?.onGetWechatPhone?.(e)
}

onShow(() => {
  checkNeedPrivacyPrompt((need) => { privacyReady.value = !need })
})

onResize(() => {
  measurePaneHeight()
})

async function load() {
  loading.value = true
  error.value = false
  try {
    if (!params.store) throw new Error('缺少门店编号')
    const endpoint = params.brand === 'kfc'
      ? 'baijia_tools/native/kfc'
      : (NATIVE_BRANDS.has(params.brand) ? 'baijia_tools/native/dining' : 'baijia_tools/dining/catalog')
    const { data } = await request.get(endpoint, params, { showErrorMessage: false })
    if (!data.store || !Array.isArray(data.items)) throw new Error('门店菜单无效')
    source.value = data.source || ''
    store.value = data.store
    items.value = data.items
    measurePaneHeight()
  } catch { error.value = true }
  finally { loading.value = false }
}

function changeStore() {
  const pages = getCurrentPages()
  const prev = pages.length > 1 ? pages[pages.length - 2] : null
  const prevRoute = String(prev?.route || prev?.$page?.fullPath || '')
  if (prevRoute.includes('pages/dining/brand')) {
    markReopenStoreSheet(params.brand || '')
    uni.navigateBack()
  } else if (pages.length > 1) {
    uni.navigateBack()
  } else {
    uni.redirectTo({ url: `/addon/baijia_tools/pages/dining/brand?brand=${params.brand || 'mcdonalds'}&choose=1` })
  }
}

onLoad(query => {
  params = { brand: query?.brand, source: query?.source || '', city: query?.city, store: query?.store }
  // The WeChat page receives the raw query. The H5 router decodes it itself.
  // #ifdef MP-WEIXIN
  try { params.store = decodeURIComponent(params.store || '') }
  catch { params.store = '' }
  // #endif
  isNativeBrand.value = NATIVE_BRANDS.has(params.brand)
  brandInfo.value = getService(params.brand)
  brandName.value = brandInfo.value?.name || ''
  load()
})
</script>

<style scoped>
.menu-page { height: 100vh; display: flex; flex-direction: column; background: #ffffff; color: #202120; overflow: hidden; }
.nav-bar { flex-shrink: 0; background: #ffffff; padding-left: 20rpx; padding-bottom: 10rpx; box-sizing: border-box; }
.nav-inner { display: flex; align-items: center; gap: 14rpx; }
.nav-back { width: 64rpx; height: 64rpx; display: flex; align-items: center; justify-content: flex-start; flex-shrink: 0; }
.nav-back-ico { font-size: 38rpx; color: #161716; font-weight: 600; }
.nav-spacer { flex: 1; }
.search-circle { width: 62rpx; height: 62rpx; border-radius: 50%; border: 1.5rpx solid #e4e5e2; background: #ffffff; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.search-circle-ico { width: 28rpx; height: 28rpx; opacity: 0.72; }
.nav-search-box { flex: 1; min-width: 0; height: 60rpx; padding: 0 18rpx; border-radius: 30rpx; background: #f4f5f4; display: flex; align-items: center; gap: 10rpx; }
.nav-search-ico { width: 26rpx; height: 26rpx; opacity: 0.45; flex-shrink: 0; }
.nav-search-in { flex: 1; min-width: 0; height: 100%; font-size: 25rpx; color: #202120; }
.nav-search-close { padding: 0 6rpx; font-size: 32rpx; color: #8c8f88; line-height: 1; }

.store-head { flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; gap: 20rpx; padding: 14rpx 28rpx 22rpx; background: #ffffff; }
.store-meta { flex: 1; min-width: 0; }
.store-title-row { display: flex; align-items: center; gap: 8rpx; }
.store-pin { width: 28rpx; height: 28rpx; flex-shrink: 0; }
.store-title { font-size: 33rpx; font-weight: 800; color: #161716; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.store-arr { font-size: 30rpx; color: #8c8f88; flex-shrink: 0; line-height: 1; }
.store-addr { display: block; margin-top: 6rpx; padding-left: 36rpx; font-size: 22rpx; color: #8c8f88; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.meal-pill { flex-shrink: 0; padding: 12rpx 28rpx; border-radius: 999rpx; background: #d4fa20; color: #161716; font-size: 24rpx; font-weight: 700; line-height: 1; }
.meal-pill.is-off { background: #eff0ec; color: #8c8f88; }

.state-box { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 20rpx; color: #8c8f88; font-size: 26rpx; }
.cart-shell { position: relative; flex: 1; min-height: 0; height: 0; width: 100%; overflow: hidden; display: flex; flex-direction: column; }
.cart-host-el { display: block; width: 100%; height: 100%; }
.retry { padding: 0 34rpx; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: #202120; color: #eafb9d; font-size: 25rpx; font-weight: 700; }
.retry::after { border: none; }
</style>
