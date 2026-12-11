<template>
  <view class="orders-page">
    <view class="hero">
      <BjNav title="分销单位" />
      <view class="hero-stat">
        <text class="hero-label">订单总数</text>
        <text class="hero-num">{{ total }}</text>
        <text class="hero-tip">下级会员成交后，佣金会自动结算</text>
      </view>
    </view>

    <view class="level-tabs">
      <view class="l-tab" :class="{ active: level === 1 }" @click="setLevel(1)">一级单位</view>
      <view class="l-tab" :class="{ active: level === 2 }" @click="setLevel(2)">二级单位</view>
    </view>

    <view class="filter-bar">
      <view v-for="f in FILTERS" :key="f.key" class="f-item" :class="{ active: tab === f.key }" @click="setTab(f.key)">
        {{ f.name }}
      </view>
    </view>

    <view class="list-wrap">
      <view v-for="order in list" :key="order.id" class="order-card">
        <view class="o-head">
          <text class="o-source">{{ order.source_name }} · {{ order.level === 2 ? '二级' : '一级' }}</text>
          <text class="o-status">{{ order.status_name }}</text>
        </view>
        <text class="o-title">{{ order.title || order.act_name || '优惠订单' }}</text>
        <view class="o-foot">
          <text class="o-meta">{{ order.pay_time }} · 实付 ¥{{ order.pay_amount }}</text>
          <text class="o-comm">预计佣金 ¥{{ order.promoter_commission }}</text>
        </view>
      </view>

      <rabbit-loading v-if="loading" text="加载中…" :size="160" />
      <view v-else-if="!list.length" class="empty">
        <image class="empty-img" src="/addon/baijia_tools/static/design/empty-order.png" mode="aspectFit" />
        <text class="empty-tip">暂无分销订单</text>
      </view>
      <button v-else-if="hasMore" class="more-btn" @click="load">加载更多</button>
    </view>
  </view>
</template>

<script setup>
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import BjNav from '../../components/bj-nav.vue'

const FILTERS = [
  { key: '', name: '全部' },
  { key: 'pending', name: '待结算' },
  { key: 'settled', name: '已结算' },
  { key: 'invalid', name: '已失效' }
]

const member = useMemberStore()
const level = ref(1)
const tab = ref('')
const list = ref([])
const total = ref(0)
const page = ref(1)
const hasMore = ref(false)
const loading = ref(false)
let version = 0

function setLevel(lv) {
  if (level.value === lv) return
  level.value = lv
  resetAndLoad()
}

function setTab(k) {
  if (tab.value === k) return
  tab.value = k
  resetAndLoad()
}

function resetAndLoad() {
  version++
  list.value = []
  page.value = 1
  hasMore.value = false
  loading.value = false
  load()
}

async function load() {
  if (loading.value || !member.token) return
  const v = version
  loading.value = true
  try {
    const { data } = await request.get('baijia_tools/distribution/orders', {
      page: page.value,
      tab: tab.value,
      level: level.value
    })
    if (v !== version) return
    list.value.push(...(data.list || []))
    total.value = Number(data.total || 0)
    hasMore.value = !!data.has_more
    page.value++
  } finally {
    if (v === version) loading.value = false
  }
}

onShow(() => {
  if (!member.token) {
    useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/promotion/orders' })
    return
  }
  resetAndLoad()
})
</script>

<style scoped>
.orders-page { min-height: 100vh; background: #f8f9f5; color: #202120; }
.hero { background: linear-gradient(180deg, #dffb63 0%, #ebfca0 80%, #f8f9f5 100%); padding-bottom: 36rpx; }
.hero-stat { text-align: center; padding: 20rpx 36rpx 8rpx; }
.hero-label { display: block; font-size: 24rpx; color: #5b5e58; }
.hero-num { display: block; font-size: 64rpx; font-weight: 800; margin: 10rpx 0; }
.hero-tip { display: block; font-size: 22rpx; color: #6e7267; }

.level-tabs { display: flex; background: #fff; border-bottom: 1rpx solid #f1f0eb; }
.l-tab { flex: 1; text-align: center; padding: 28rpx 0; font-size: 28rpx; color: #8a8c88; position: relative; }
.l-tab.active { color: #202120; font-weight: 800; }
.l-tab.active::after { content: ''; position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 64rpx; height: 6rpx; border-radius: 3rpx; background: #202120; }

.filter-bar { display: flex; background: #fff; padding: 18rpx 24rpx; }
.f-item { flex: 1; text-align: center; font-size: 26rpx; color: #8a8c88; padding: 8rpx 0; }
.f-item.active { color: #202120; font-weight: 700; }

.list-wrap { padding: 24rpx 28rpx; }
.order-card { background: #fff; border-radius: 20rpx; padding: 24rpx; margin-bottom: 18rpx; }
.o-head { display: flex; justify-content: space-between; font-size: 22rpx; color: #8a8c88; margin-bottom: 10rpx; }
.o-status { color: #202120; font-weight: 600; }
.o-title { display: block; font-size: 28rpx; font-weight: 700; line-height: 1.4; }
.o-foot { display: flex; justify-content: space-between; align-items: center; margin-top: 14rpx; font-size: 22rpx; }
.o-meta { color: #8a8c88; }
.o-comm { color: #e53935; font-weight: 700; font-size: 26rpx; }

.empty { padding: 120rpx 0; text-align: center; }
.empty-img { width: 200rpx; height: 160rpx; margin-bottom: 20rpx; }
.empty-tip { display: block; font-size: 26rpx; color: #9a9c97; }
.status-tip { display: block; text-align: center; padding: 48rpx 0; color: #8a8c88; font-size: 26rpx; }
.more-btn { margin-top: 20rpx; background: #fff; color: #202120; border-radius: 40rpx; font-size: 26rpx; }
</style>
