<template>
  <view class="menu-page">
    <view v-if="loading" class="state-box">正在加载门店菜单…</view>
    <view v-else-if="error" class="state-box">
      <text>菜单加载失败</text>
      <button class="retry" @click="load">点击重试</button>
    </view>
    <template v-else-if="store">
      <view class="notice-bar">
        <text class="nc-iconfont nc-icon-xiaoxiV6xx notice-ico"></text>
        <text class="notice-txt">提前10分钟下单，凭取餐码到店取餐，本服务为第三方点餐，如有问题请联系客服</text>
      </view>
      <view class="store-head" @click="changeStore">
        <image v-if="brandInfo?.img" class="brand-ico" :src="`/addon/baijia_tools/static/design/${brandInfo.img}`" mode="aspectFit" />
        <text v-else class="brand-fallback">{{ brandName.slice(0, 1) }}</text>
        <view class="store-meta">
          <view class="store-title-row">
            <text class="store-title">{{ store.name }}</text>
            <text class="store-arr">›</text>
          </view>
          <text v-if="store.address" class="store-addr">{{ store.address }}</text>
        </view>
        <text class="meal-pill">{{ store.open ? '正餐' : '休息中' }}</text>
      </view>

      <view v-if="!store.open" class="state-box">门店休息中，请返回选择其他门店</view>
      <view v-else-if="!items.length" class="state-box">暂无可选餐品</view>
      <KfcCart
        v-else-if="params.brand === 'kfc'"
        ref="kfcCartRef"
        :items="items"
        :source="source"
        :city="params.city"
        :store="store.id"
        :brand-icon="brandInfo?.img || ''"
        :privacy-ready="privacyReady"
        @need-privacy="openPrivacy"
      />
      <DiningCart
        v-else-if="isNativeBrand"
        ref="diningCartRef"
        :brand="params.brand"
        :items="items"
        :source="source"
        :city="params.city"
        :store="store.id"
        :brand-icon="brandInfo?.img || ''"
        :privacy-ready="privacyReady"
        @need-privacy="openPrivacy"
      />
    </template>
    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="privacyReady = true" @disagree="privacyReady = false" @phone="onPrivacyPhone" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import KfcCart from '../../components/kfc-cart.vue'
import DiningCart from '../../components/dining-cart.vue'
import { ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import { getService } from '../../lib/services.mjs'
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
const wxPrivacyPopupRef = ref(null)
const kfcCartRef = ref(null)
const diningCartRef = ref(null)
const privacyReady = ref(false)
let params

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
  } catch { error.value = true }
  finally { loading.value = false }
}

function changeStore() {
  uni.navigateBack()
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
  uni.setNavigationBarTitle({ title: '自助点餐' })
  load()
})
</script>

<style scoped>
.menu-page { height: 100vh; display: flex; flex-direction: column; background: #fff; color: #202120; overflow: hidden; }
.notice-bar { flex-shrink: 0; display: flex; align-items: center; gap: 10rpx; padding: 14rpx 24rpx; background: #fef8d6; }
.notice-ico { font-size: 26rpx; color: #a67c2e; flex-shrink: 0; }
.notice-txt { flex: 1; min-width: 0; font-size: 22rpx; color: #a67c2e; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.store-head { flex-shrink: 0; display: flex; align-items: center; gap: 18rpx; padding: 22rpx 24rpx; background: #fff; border-bottom: 1rpx solid #f2f2f0; }
.brand-ico { width: 76rpx; height: 76rpx; border-radius: 18rpx; background: #fffbe6; padding: 8rpx; box-sizing: border-box; flex-shrink: 0; }
.brand-fallback { width: 68rpx; height: 68rpx; line-height: 68rpx; text-align: center; border-radius: 18rpx; background: #f4f5f0; font-size: 30rpx; font-weight: 800; flex-shrink: 0; }
.store-meta { flex: 1; min-width: 0; }
.store-title-row { display: flex; align-items: center; gap: 6rpx; }
.store-title { font-size: 31rpx; font-weight: 800; color: #202120; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.store-arr { font-size: 30rpx; color: #999; flex-shrink: 0; }
.store-addr { display: block; margin-top: 4rpx; font-size: 22rpx; color: #8c8f88; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.meal-pill { flex-shrink: 0; padding: 8rpx 20rpx; border-radius: 24rpx; background: #d4fa20; color: #202120; font-size: 22rpx; font-weight: 700; }
.state-box { padding: 120rpx 32rpx; text-align: center; color: #8c8f88; font-size: 26rpx; }
.retry { margin: 24rpx auto 0; padding: 0 36rpx; width: fit-content; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: #202120; color: #d4fa20; font-size: 26rpx; font-weight: 600; }
.retry::after { border: none; }
</style>
