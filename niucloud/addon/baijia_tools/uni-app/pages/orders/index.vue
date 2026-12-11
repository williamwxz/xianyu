<template>
  <view v-if="member.token" class="orders-page">
    <view class="tab-bar">
      <view
        v-for="item in sources"
        :key="item.id"
        class="tab-item"
        :class="{ active: source === item.id }"
        @click="source = item.id"
      >
        <text>{{ item.name }}</text>
        <view v-if="source === item.id" class="tab-line" />
      </view>
    </view>

    <view class="body">
      <view v-if="source === 'all' || source === 'cps'" class="summary-card">
        <view class="sum-col"><text class="sum-num">{{ money(summary.total_saved ?? (summary.credited !== undefined ? Number(summary.credited || 0) + Number(summary.pending || 0) : null)) }}</text><text class="sum-lbl">累计已省</text></view>
        <view class="sum-col"><text class="sum-num">{{ money(summary.credited) }}</text><text class="sum-lbl">已到账返利</text></view>
        <view class="sum-col"><text class="sum-num">{{ summary.order_count ?? '--' }}</text><text class="sum-lbl">有效订单</text></view>
      </view>

      <MemberOrderList v-if="source === 'all' || source === 'dining'" :key="refresh + 'kfc'" title="到店自取订单" kind="native-kfc" />
      <MemberOrderList v-if="source === 'all' || source === 'movie'" :key="refresh + 'native'" title="自选座影票" kind="native-movie" />
      <MemberOrderList v-for="item in visibleMayi" :key="refresh + item.id" :title="item.name + '订单'" :kind="item.id" />

      <template v-if="source === 'all' || source === 'cps'">
        <view class="sec-head">
          <text class="sec-title">美团及合作返利订单</text>
          <view class="sub-tabs">
            <text
              v-for="t in tabs"
              :key="t.key"
              :class="['sub-tab', tab === t.key ? 'on' : '']"
              @click="switchTab(t.key)"
            >{{ t.name }}</text>
          </view>
        </view>

        <view v-for="o in list" :key="o.id" class="order-card">
          <view class="order-top">
            <text class="order-source">{{ o.source_name }}{{ o.act_name && o.source !== 'meituan' ? ' · ' + o.act_name : '' }}</text>
            <text class="order-status" :class="'s' + o.status">{{ o.status_name }}</text>
          </view>
          <text class="order-title">{{ o.title || o.act_name || '订单' }}</text>
          <view class="order-bottom">
            <text class="order-meta">{{ o.pay_time }} · 实付 ¥{{ o.pay_amount }}</text>
            <text class="order-rebate" v-if="o.status != 4">{{ o.credited == 1 ? '已返' : '预计返' }} ¥{{ o.member_commission }}</text>
          </view>
        </view>

        <view v-if="loaded && !list.length" class="empty">
          <image class="empty-art" src="/static/design/moonvy/empty-box.png" mode="aspectFit" />
          <text class="empty-txt">暂无相关数据</text>
        </view>
        <button v-if="cpsError" class="more" @click="load(false)">返利订单加载失败，点击重试</button>
        <button v-else-if="hasMore" class="more" @click="load(false)">加载更多</button>
      </template>

      <view class="foot-notes">
        <text>1、评价类订单请在次日11点前完成评价</text>
        <text>2、订单完成后才会显示预计佣金/积分</text>
      </view>
    </view>
  </view>
</template>

<script setup>
import { ref, computed } from 'vue'
import { onLoad, onShow, onHide } from '@dcloudio/uni-app'
import request from '@/utils/request'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import MemberOrderList from '../../components/member-order-list.vue'

const member = useMemberStore()
const source = ref('all')
const refresh = ref(0)
const sources = [
  { id: 'all', name: '全部' },
  { id: 'dining', name: '餐饮' },
  { id: 'movie', name: '电影' },
  { id: 'cps', name: '返利' },
  { id: 'recharge', name: '充值' }
]
const visibleMayi = computed(() =>
  [{ id: 'dining', name: '餐饮' }, { id: 'movie', name: '电影' }, { id: 'recharge', name: '充值' }]
    .filter(item => source.value === 'all' || source.value === item.id)
)
let version = 0
const busy = ref(false)
const cpsError = ref(false)
const tabs = [{ key: '', name: '全部' }, { key: 'pending', name: '待结算' }, { key: 'settled', name: '已结算' }, { key: 'invalid', name: '已失效' }]
const tab = ref('')
const list = ref([])
const page = ref(1)
const hasMore = ref(false)
const loaded = ref(false)
const summary = ref({})
const money = (v) => (v === undefined || v === null) ? '--' : Number(v).toFixed(2)

const load = async (reset) => {
  if (!reset && busy.value) return
  if (reset) { version++; page.value = 1; list.value = []; hasMore.value = false; loaded.value = false }
  const current = version
  busy.value = true
  cpsError.value = false
  try {
    const { data } = await request.get('baijia_tools/cps/orders', { tab: tab.value, page: page.value }, { showErrorMessage: false })
    if (current !== version) return
    const ids = new Set(list.value.map(order => order.id))
    list.value.push(...data.list.filter(order => !ids.has(order.id)))
    hasMore.value = data.has_more
    page.value++
    loaded.value = true
  } catch {
    if (current === version) cpsError.value = true
  } finally {
    if (current === version) busy.value = false
  }
}
const switchTab = (key) => { tab.value = key; load(true) }

onLoad((query) => {
  const tab = String(query?.tab || '')
  if (sources.some(item => item.id === tab)) source.value = tab
})

onShow(() => {
  refresh.value++
  const cycle = refresh.value
  summary.value = {}
  if (!member.token) { useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/orders/index', param: source.value === 'all' ? {} : { tab: source.value } }); return }
  request.get('baijia_tools/cps/summary', {}, { showErrorMessage: false }).then((res) => { if (cycle === refresh.value) summary.value = res.data || {} }).catch(() => {})
  load(true)
})
onHide(() => { version++ })
</script>

<style scoped>
.orders-page { min-height: 100vh; background: #f7f8f7; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.tab-bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; background: #fff; border-bottom: 1rpx solid #efefef; padding: 0 12rpx; }
.tab-item { flex: 1; position: relative; text-align: center; height: 84rpx; line-height: 84rpx; font-size: 27rpx; color: #8c8f88; }
.tab-item.active { color: #202120; font-weight: 700; }
.tab-line { position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 40rpx; height: 6rpx; border-radius: 3rpx; background: #202120; }

.body { padding: 20rpx 24rpx 0; }
.summary-card { display: flex; padding: 28rpx 0; margin-bottom: 20rpx; border-radius: 20rpx; background: #fff; }
.sum-col { flex: 1; text-align: center; }
.sum-col + .sum-col { border-left: 1rpx solid #f2f2f0; }
.sum-num { display: block; font-size: 36rpx; font-weight: 800; color: #202120; }
.sum-lbl { display: block; margin-top: 6rpx; font-size: 22rpx; color: #8c8f88; }

.sec-head { display: flex; align-items: center; justify-content: space-between; margin: 24rpx 4rpx 16rpx; gap: 12rpx; }
.sec-title { font-size: 28rpx; font-weight: 800; color: #202120; }
.sub-tabs { display: flex; gap: 16rpx; }
.sub-tab { font-size: 23rpx; color: #8c8f88; }
.sub-tab.on { color: #202120; font-weight: 700; }

.order-card { padding: 24rpx; margin-bottom: 16rpx; border-radius: 20rpx; background: #fff; }
.order-top { display: flex; justify-content: space-between; font-size: 23rpx; }
.order-source { color: #8c8f88; }
.order-status { color: #b86e00; font-weight: 600; }
.order-status.s3 { color: #51691f; }
.order-status.s4 { color: #aaa; }
.order-title { display: block; font-size: 28rpx; font-weight: 700; color: #202120; margin: 12rpx 0; }
.order-bottom { display: flex; justify-content: space-between; align-items: center; }
.order-meta { font-size: 22rpx; color: #999; }
.order-rebate { font-size: 26rpx; color: #e53935; font-weight: 800; }

.empty { display: flex; flex-direction: column; align-items: center; color: #9c9e99; font-size: 25rpx; padding: 140rpx 40rpx 60rpx; }
.empty-art { width: 214rpx; height: 188rpx; margin-bottom: 20rpx; }
.empty-txt { color: #9c9e99; font-size: 25rpx; }
.more { margin: 12rpx 0 24rpx; background: #fff; color: #666; font-size: 25rpx; border-radius: 36rpx; }
.more::after { border: none; }

.foot-notes { margin-top: 64rpx; padding: 0 24rpx; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 10rpx; font-size: 22rpx; color: #a4a6a0; line-height: 1.6; }
</style>
