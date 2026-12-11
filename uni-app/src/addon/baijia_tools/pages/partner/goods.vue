<template>
  <view class="goods-page">
    <view class="search-wrap">
      <picker :range="cityNames" :value="cityIdx" @change="onCityChange">
        <view class="city-pill">{{ city.name }} ▾</view>
      </picker>
      <input v-model="keyword" class="search" placeholder="搜索供货小店商品" confirm-type="search" @confirm="search(true)" />
    </view>

    <view class="list">
      <view v-for="item in items" :key="item.item_id" class="row" @click="toggle(item)">
        <view class="check" :class="{ on: isSelected(item.item_id) }">
          <text v-if="isSelected(item.item_id)" class="tick">✓</text>
        </view>
        <image class="cover" :src="item.cover" mode="aspectFill" />
        <view class="info">
          <text class="title">{{ item.title }}</text>
          <text class="meta">已售 {{ item.sales || 0 }}</text>
        </view>
        <view class="price-col">
          <text class="price">¥{{ item.price }}</text>
          <text v-if="item.origin_price" class="origin">¥{{ item.origin_price }}</text>
        </view>
      </view>

      <rabbit-loading v-if="loading" text="加载商品中…" :size="160" />
      <text v-else-if="!items.length" class="tip">暂无可选商品，换个关键词或城市试试</text>
      <button v-else-if="hasMore" class="more-btn" @click="search(false)">加载更多</button>
    </view>

    <view class="bar">
      <view class="bar-left">
        <text class="sel-num">{{ selectedList.length }}</text>
        <text class="sel-txt">件已选</text>
      </view>
      <button class="confirm-btn" :loading="saving" @click="confirm">确定</button>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import cityData from '../../lib/meituan-cities.json'

const DEFAULT_CITY_ID = 'WKV2HMXUEK634WP64CUCUQGM64'
const savedCityId = String(uni.getStorageSync('baijia_meituan_city') || DEFAULT_CITY_ID)
const initialIdx = Math.max(0, cityData.findIndex((c) => String(c.id) === savedCityId))
const cityIdx = ref(initialIdx)
const cityNames = cityData.map((c) => c.name)
const city = computed(() => cityData[cityIdx.value] || cityData[0])

const keyword = ref('')
const items = ref([])
const cursor = ref('')
const hasMore = ref(false)
const selectedMap = ref({})
const loading = ref(false)
const saving = ref(false)
let version = 0

const selectedList = computed(() => Object.values(selectedMap.value))
const isSelected = (id) => !!selectedMap.value[id]

function onCityChange(e) {
  cityIdx.value = Number(e.detail?.value || 0)
  uni.setStorageSync('baijia_meituan_city', city.value.id)
  search(true)
}

function toggle(item) {
  const next = { ...selectedMap.value }
  if (next[item.item_id]) delete next[item.item_id]
  else next[item.item_id] = item
  selectedMap.value = next
}

function parseSales(val) {
  const n = parseInt(String(val || '').replace(/[^\d]/g, ''), 10)
  return Number.isFinite(n) ? n : 0
}

function normalizeProduct(p) {
  const itemId = String(p.id || '')
  return {
    source: 'meituan',
    item_id: itemId,
    title: p.name || '',
    cover: p.image || '',
    price: Number(p.price || 0).toFixed(2),
    origin_price: Number(p.original_price || 0) ? Number(p.original_price).toFixed(2) : '',
    sales: parseSales(p.sales),
    payload: { id: itemId, platform: p.platform, biz_line: p.biz_line ?? null }
  }
}

async function search(reset = true) {
  if (reset) {
    version++
    items.value = []
    cursor.value = ''
    hasMore.value = false
    loading.value = false
  }
  if (loading.value) return
  const v = version
  loading.value = true
  try {
    const kw = keyword.value.trim()
    const params = { city_id: city.value.id, keyword: kw, cursor: cursor.value }
    if (!kw) params.topic = 2
    const { data } = await request.get('baijia_tools/meituan/products', params, { showErrorMessage: false })
    if (v !== version) return
    const list = (data?.items || []).map(normalizeProduct).filter((x) => x.item_id && x.title)
    items.value.push(...list)
    cursor.value = data?.cursor || ''
    hasMore.value = !!data?.has_more
  } catch {
    if (v === version && reset) items.value = []
  } finally {
    if (v === version) loading.value = false
  }
}

async function loadSaved() {
  try {
    const { data } = await request.get('baijia_tools/partner/goods', {}, { showErrorMessage: false })
    const map = {}
    for (const g of data.list || []) {
      let payload = {}
      try { payload = typeof g.payload === 'string' ? JSON.parse(g.payload) : (g.payload || {}) } catch {}
      map[String(g.item_id)] = {
        source: g.source || 'meituan',
        item_id: String(g.item_id),
        title: g.title,
        cover: g.cover,
        price: Number(g.price || 0).toFixed(2),
        origin_price: Number(g.origin_price || 0) ? Number(g.origin_price).toFixed(2) : '',
        sales: Number(g.sales || 0),
        payload: { id: payload.id || String(g.item_id), platform: payload.platform, biz_line: payload.biz_line ?? null }
      }
    }
    selectedMap.value = map
  } catch {}
}

async function confirm() {
  if (saving.value) return
  saving.value = true
  try {
    await request.post('baijia_tools/partner/goods', { items: selectedList.value })
    uni.showToast({ title: '已更新小店商品', icon: 'success' })
    setTimeout(() => uni.navigateBack(), 500)
  } finally {
    saving.value = false
  }
}

onShow(() => {
  loadSaved()
  search(true)
})
</script>

<style scoped>
.goods-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(140rpx + env(safe-area-inset-bottom)); }
.search-wrap { display: flex; align-items: center; gap: 16rpx; padding: 20rpx 32rpx; background: #fff; position: sticky; top: 0; z-index: 10; }
.city-pill { height: 76rpx; line-height: 76rpx; padding: 0 24rpx; border-radius: 38rpx; background: #f4f5f0; font-size: 26rpx; font-weight: 600; flex-shrink: 0; }
.search { flex: 1; height: 76rpx; padding: 0 28rpx; border-radius: 38rpx; background: #f4f5f0; font-size: 26rpx; }

.list { padding: 0 32rpx; }
.row { display: flex; align-items: center; padding: 24rpx 0; border-bottom: 1rpx solid #f2f2ee; gap: 20rpx; }
.check { width: 40rpx; height: 40rpx; border-radius: 50%; border: 3rpx solid #d4d6d1; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
.check.on { background: #202120; border-color: #202120; color: #d4fa20; }
.tick { font-size: 24rpx; font-weight: 800; }
.cover { width: 120rpx; height: 120rpx; border-radius: 16rpx; background: #f4f5f0; flex-shrink: 0; }
.info { flex: 1; min-width: 0; }
.title { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: 26rpx; font-weight: 700; line-height: 1.4; }
.meta { display: block; font-size: 22rpx; color: #9a9c97; margin-top: 10rpx; }
.price-col { text-align: right; flex-shrink: 0; }
.price { display: block; color: #e53935; font-size: 30rpx; font-weight: 800; }
.origin { display: block; color: #b5b7b2; font-size: 22rpx; text-decoration: line-through; margin-top: 4rpx; }
.tip { display: block; text-align: center; padding: 80rpx 0; font-size: 26rpx; color: #9a9c97; }
.more-btn { margin: 24rpx 0; background: #f4f5f0; color: #202120; border-radius: 40rpx; font-size: 26rpx; }

.bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1rpx solid #f1f0eb; padding: 20rpx 32rpx calc(20rpx + env(safe-area-inset-bottom)); display: flex; align-items: center; justify-content: space-between; z-index: 20; }
.bar-left { display: flex; align-items: baseline; gap: 8rpx; }
.sel-num { color: #e53935; font-size: 36rpx; font-weight: 800; }
.sel-txt { font-size: 26rpx; color: #5b5e58; }
.confirm-btn { margin: 0; width: 240rpx; height: 84rpx; line-height: 84rpx; border-radius: 42rpx; background: #1e1f1e; color: #fff; font-size: 28rpx; font-weight: 700; border: none; }
.confirm-btn::after { border: none; }
</style>
