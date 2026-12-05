<template>
  <view class="page-wrap">
    <button v-if="!member.token" class="primary" @click="login">登录查看合伙人店铺</button>
    <text v-else-if="state === 'loading'" class="note">加载中…</text>
    <button v-else-if="state === 'error'" @click="refresh">加载失败，点击重试</button>
    <view v-else-if="!shop" class="card">
      <view class="title">还没有开通合伙人店铺</view>
      <text class="note">店铺由平台在后台为合伙人开通。开通后，顾客从你的店铺链接或店铺码进入下单，订单会记在你的店铺。</text>
    </view>
    <template v-else>
      <view class="card">
        <view class="title">{{ shop.shop_name }}</view>
        <text class="note">{{ shop.status === 1 ? '营业中' : '已停用，不再产生新订单归属' }} · 开通于 {{ shop.bound_at }}</text>
      </view>
      <view class="tabs">
        <text v-for="item in TABS" :key="item.key" class="tab" :class="{ active: tab === item.key }" @click="tab = item.key">{{ item.name }}</text>
      </view>

      <view v-if="tab === 'orders'">
        <view class="filters">
          <text v-for="item in FILTERS" :key="item.key" class="filter" :class="{ active: filter === item.key }" @click="setFilter(item.key)">{{ item.name }}</text>
        </view>
        <text class="note">只显示顾客从本店链接或店铺码进入后下的订单，不含你邀请好友的订单。</text>
        <view v-for="order in orders" :key="order.id" class="card entry">
          <view class="line"><text class="name">{{ order.title }}</text><text>{{ order.status_name }}</text></view>
          <text class="note">{{ order.source_name }} · {{ order.pay_time }} · 实付 ¥{{ order.pay_amount }}</text>
          <text v-if="order.reward && order.reward.state !== 'none'" class="note">店铺奖励：{{ order.reward.text }}{{ ['credited', 'pending'].includes(order.reward.state) ? ' ¥' + order.reward.amount : '' }}</text>
        </view>
        <text v-if="listLoading" class="note">加载中…</text>
        <button v-else-if="listError" @click="loadOrders">加载失败，点击重试</button>
        <button v-else-if="more" @click="loadOrders">加载更多</button>
        <text v-else-if="!orders.length" class="note">暂无店铺订单</text>
      </view>

      <view v-else-if="tab === 'income'">
        <text v-if="!income" class="note">加载中…</text>
        <template v-else>
          <view class="card stats">
            <view class="stat"><text class="num">{{ income.pending.orders }}</text><text class="note">待结算 · ¥{{ income.pending.turnover }}</text></view>
            <view class="stat"><text class="num">{{ income.settled.orders }}</text><text class="note">已结算 · ¥{{ income.settled.turnover }}</text></view>
            <view class="stat"><text class="num">{{ income.invalid.orders }}</text><text class="note">已失效 · ¥{{ income.invalid.turnover }}</text></view>
          </view>
          <view class="card">
            <view class="line"><text class="name">店铺奖励已入账</text><text>¥{{ income.revenue.credited }}</text></view>
            <view v-if="Number(income.revenue.pending) > 0" class="line"><text>待结算</text><text>¥{{ income.revenue.pending }}</text></view>
            <view v-if="income.revenue.reconcile_orders" class="line"><text>待对账订单</text><text>{{ income.revenue.reconcile_orders }} 笔</text></view>
            <view v-if="income.revenue.self_orders" class="line"><text>自购订单（待平台确认）</text><text>{{ income.revenue.self_orders }} 笔</text></view>
            <text class="note">{{ income.revenue.note }}。上方笔数和金额为顾客实付，退款或失效的订单计入已失效。已入账奖励可在佣金中提现。</text>
          </view>
        </template>
      </view>

      <view v-else class="card poster">
        <text class="note">把店铺分享给顾客，或保存店铺码张贴。顾客从这里进入后下的订单归本店。</text>
        <button class="primary" open-type="share" :disabled="shop.status !== 1">分享店铺</button>
        <image v-if="qrcode" class="qrcode" :src="qrcode" mode="widthFix" show-menu-by-longpress />
        <button v-else :disabled="shop.status !== 1 || qrLoading" :loading="qrLoading" @click="loadQrcode">生成店铺码</button>
        <text v-if="qrcode" class="note">长按店铺码保存到相册</text>
      </view>
    </template>
  </view>
</template>
<script setup>
import { ref, watch } from 'vue'
import { onLoad, onShow, onShareAppMessage } from '@dcloudio/uni-app'
import request from '@/utils/request'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const TABS = [{ key: 'orders', name: '店铺订单' }, { key: 'income', name: '店铺收益' }, { key: 'poster', name: '店铺海报' }]
const FILTERS = [{ key: '', name: '全部' }, { key: 'pending', name: '待结算' }, { key: 'settled', name: '已结算' }, { key: 'invalid', name: '已失效' }]
const member = useMemberStore()
const state = ref('loading')
const shop = ref(null)
const tab = ref('orders')
const filter = ref('')
const orders = ref([])
const more = ref(false)
const listLoading = ref(false)
const listError = ref(false)
const income = ref(null)
const qrcode = ref('')
const qrLoading = ref(false)
let version = 0
let page = 1

onLoad(query => { if (TABS.some(item => item.key === query?.tab)) tab.value = query.tab })
const login = () => useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/partner/index?tab=' + tab.value })

async function refresh() {
  const current = ++version
  state.value = 'loading'
  shop.value = null
  income.value = null
  if (!member.token) return
  try {
    const { data } = await request.get('baijia_tools/partner/shop', {}, { showErrorMessage: false })
    if (current !== version) return
    shop.value = data.shop
    state.value = 'ready'
    if (shop.value) resetOrders()
    if (shop.value && tab.value === 'income') loadIncome()
  } catch { if (current === version) state.value = 'error' }
}

function resetOrders() {
  version++
  page = 1
  orders.value = []
  more.value = false
  listError.value = false
  listLoading.value = false
  loadOrders()
}
function setFilter(key) {
  if (filter.value === key) return
  filter.value = key
  resetOrders()
}
async function loadOrders() {
  if (listLoading.value || !shop.value) return
  const current = version
  listLoading.value = true
  listError.value = false
  try {
    const { data } = await request.get('baijia_tools/partner/orders', { page, tab: filter.value }, { showErrorMessage: false })
    if (current !== version) return
    const ids = new Set(orders.value.map(row => row.id))
    orders.value.push(...data.list.filter(row => !ids.has(row.id)))
    more.value = data.has_more
    page++
  } catch { if (current === version) listError.value = true }
  finally { if (current === version) listLoading.value = false }
}
async function loadIncome() {
  const current = version
  try {
    const { data } = await request.get('baijia_tools/partner/income', {}, { showErrorMessage: false })
    if (current === version && data.shop) income.value = data
  } catch { /* the tab shows 加载中 until the next show */ }
}
async function loadQrcode() {
  qrLoading.value = true
  try {
    const { data } = await request.get('baijia_tools/partner/qrcode')
    qrcode.value = data.qrcode
  } catch { /* request shows the error */ }
  finally { qrLoading.value = false }
}
watch(tab, value => { if (value === 'income' && shop.value && !income.value) loadIncome() })
onShow(refresh)
onShareAppMessage(() => ({
  title: shop.value ? `${shop.value.shop_name} · 的确省` : '的确省 · 吃喝玩乐先省一笔',
  path: '/addon/baijia_tools/pages/home/index' + (shop.value && shop.value.status === 1 ? '?shop=' + shop.value.id : '')
}))
</script>
<style scoped>
@import "../../styles/base.css";
.card { background: #fff; border-radius: 22rpx; padding: 24rpx; margin-bottom: 20rpx; }
.title { font-size: 34rpx; font-weight: 800; margin-bottom: 8rpx; }
.note { display: block; color: #60645d; font-size: 24rpx; line-height: 1.65; }
.primary { background: #202120; color: #d4fa20; border-radius: 40rpx; margin: 16rpx 0; }
.tabs, .filters { display: flex; gap: 16rpx; margin: 8rpx 0 20rpx; }
.tab { flex: 1; text-align: center; padding: 16rpx 0; border-radius: 30rpx; background: #f5f5ef; font-weight: 650; }
.filter { padding: 8rpx 22rpx; border-radius: 26rpx; background: #f5f5ef; font-size: 24rpx; }
.tab.active, .filter.active { background: #202120; color: #d4fa20; }
.entry { margin-bottom: 14rpx; }
.line { display: flex; justify-content: space-between; gap: 16rpx; font-size: 26rpx; }
.name { font-weight: 650; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.stats { display: flex; }
.stat { flex: 1; text-align: center; }
.num { display: block; font-size: 38rpx; font-weight: 800; }
.poster { text-align: center; }
.qrcode { width: 360rpx; margin: 20rpx auto; display: block; }
button { font-size: 26rpx; border-radius: 32rpx; background: #f5f5ef; margin: 10rpx 0; }
</style>
