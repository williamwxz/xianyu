<template>
  <view class="goods-page">
    <view class="search-wrap">
      <input v-model="keyword" class="search" placeholder="搜索供货小店商品" confirm-type="search" @confirm="search" />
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

      <text v-if="loading" class="tip">加载商品中…</text>
      <text v-else-if="!items.length" class="tip">暂无可选商品，换个关键词试试</text>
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

const keyword = ref('')
const items = ref([])
const selectedMap = ref({})
const loading = ref(false)
const saving = ref(false)

const selectedList = computed(() => Object.values(selectedMap.value))
const isSelected = (id) => !!selectedMap.value[id]

function toggle(item) {
  const next = { ...selectedMap.value }
  if (next[item.item_id]) delete next[item.item_id]
  else next[item.item_id] = item
  selectedMap.value = next
}

function normalizeProduct(p) {
  const itemId = String(p.skuViewId || p.item_id || p.id || '')
  return {
    source: 'meituan',
    item_id: itemId,
    title: p.title || p.name || '',
    cover: p.headUrl || p.pic || p.cover || '',
    price: Number(p.sellPrice || p.price || 0).toFixed(2),
    origin_price: Number(p.originalPrice || p.origin_price || 0) ? Number(p.originalPrice || p.origin_price).toFixed(2) : '',
    sales: Number(p.saled || p.sales || 0),
    payload: p
  }
}

async function search() {
  loading.value = true
  try {
    const { data } = await request.get('baijia_tools/meituan/products', {
      keyword: keyword.value.trim(),
      page: 1,
      pageSize: 30
    }, { showErrorMessage: false })
    const raw = data?.list || data?.data || []
    items.value = raw.map(normalizeProduct).filter((x) => x.item_id && x.title)
  } catch {
    items.value = []
  } finally {
    loading.value = false
  }
}

async function loadSaved() {
  try {
    const { data } = await request.get('baijia_tools/partner/goods', {}, { showErrorMessage: false })
    const map = {}
    for (const g of data.list || []) {
      map[String(g.item_id)] = {
        source: g.source || 'meituan',
        item_id: String(g.item_id),
        title: g.title,
        cover: g.cover,
        price: Number(g.price || 0).toFixed(2),
        origin_price: Number(g.origin_price || 0) ? Number(g.origin_price).toFixed(2) : '',
        sales: Number(g.sales || 0),
        payload: g.payload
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
  search()
})
</script>

<style scoped>
.goods-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(140rpx + env(safe-area-inset-bottom)); }
.search-wrap { padding: 20rpx 32rpx; background: #fff; position: sticky; top: 0; z-index: 10; }
.search { height: 76rpx; padding: 0 28rpx; border-radius: 38rpx; background: #f4f5f0; font-size: 26rpx; }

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

.bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1rpx solid #f1f0eb; padding: 20rpx 32rpx calc(20rpx + env(safe-area-inset-bottom)); display: flex; align-items: center; justify-content: space-between; z-index: 20; }
.bar-left { display: flex; align-items: baseline; gap: 8rpx; }
.sel-num { color: #e53935; font-size: 36rpx; font-weight: 800; }
.sel-txt { font-size: 26rpx; color: #5b5e58; }
.confirm-btn { margin: 0; width: 240rpx; height: 84rpx; line-height: 84rpx; border-radius: 42rpx; background: #1e1f1e; color: #fff; font-size: 28rpx; font-weight: 700; border: none; }
.confirm-btn::after { border: none; }
</style>
