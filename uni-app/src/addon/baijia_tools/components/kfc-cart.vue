<template>
  <view class="split-root">
    <view class="split-body">
      <scroll-view scroll-y class="cat-nav">
        <view
          v-for="cat in categories"
          :key="cat"
          :class="['cat-item', activeCat === cat && !keyword.trim() ? 'is-active' : '']"
          @click="selectCat(cat)"
        >
          <text class="cat-name">{{ cat }}</text>
        </view>
      </scroll-view>

      <scroll-view scroll-y class="goods-pane">
        <view class="search-wrap">
          <view class="search-box">
            <image class="search-ico" src="/addon/baijia_tools/static/design/icon-search.png" mode="aspectFit" />
            <input v-model="keyword" class="search-input" placeholder="请输入商品关键词" confirm-type="search" />
          </view>
        </view>
        <view class="cat-heading">{{ keyword.trim() ? `搜索「${keyword.trim()}」` : activeCat }}</view>
        <view v-if="!displayed.length" class="empty-tip">暂无匹配餐品</view>
        <view v-for="item in displayed.slice(0, limit)" :key="item.id" class="prod-row">
          <image v-if="item.image" class="prod-img" :src="item.image" mode="aspectFill" lazy-load />
          <view v-else class="prod-img prod-placeholder">
            <image v-if="brandIcon" class="ph-ico" :src="`/addon/baijia_tools/static/design/${brandIcon}`" mode="aspectFit" />
            <text v-else class="ph-txt">K</text>
          </view>
          <view class="prod-info">
            <view class="prod-name">{{ item.name }}</view>
            <view v-if="saveYuan(item)" class="save-pill">已减{{ saveYuan(item) }}元</view>
            <view class="prod-foot">
              <view class="price-box">
                <text class="price-sym">¥</text>
                <text class="price-num">{{ (item.price_fen / 100).toFixed(2) }}</text>
                <text v-if="item.original_price_fen > item.price_fen" class="orig-price">原价{{ (item.original_price_fen / 100).toFixed(0) }}元</text>
              </view>
              <view class="add-wrap">
                <text v-if="itemQty(item.id)" class="in-cart-qty">{{ itemQty(item.id) }}</text>
                <button
                  :class="['add-btn', !item.available ? 'is-off' : '']"
                  :disabled="busy || !item.available"
                  @click="choose(item)"
                >{{ item.available ? '+' : '售罄' }}</button>
              </view>
            </view>
          </view>
        </view>
        <button v-if="displayed.length > limit" class="more-btn" @click="limit += 40">加载更多（{{ displayed.length - limit }}）</button>
        <view class="bottom-spacer" />
      </scroll-view>
    </view>

    <!-- KFC option sheet -->
    <view v-if="draft" class="overlay" @click.self="draft = null">
      <scroll-view scroll-y class="sheet">
        <view class="sheet-title">{{ draft.item.name }}</view>
        <picker v-if="children.length" :range="children" range-key="label" @change="chooseChild(Number($event.detail.value))">
          <view class="choice-row">规格 · {{ variant?.label || '请选择' }} ›</view>
        </picker>
        <view v-for="group in groups" :key="group.condimentLinkId">
          <view class="choice-label">{{ group.roundNameCn }}（选 {{ group.minItemCount }} 至 {{ group.itemCount }} 份）</view>
          <view v-for="option in group.condimentItemList" :key="option.linkId" class="opt-row">
            <text class="opt-name">{{ option.showNameCn || option.menuCn }}</text>
            <view class="stepper">
              <button size="mini" class="step-btn" @click="change(group,option,-1)">−</button>
              <text class="step-val">{{ count(group,option) }}</text>
              <button size="mini" class="step-btn" :disabled="Number(option.disabledStatus) === 1" @click="change(group,option,1)">＋</button>
            </view>
          </view>
        </view>
        <view class="sheet-actions">
          <button class="btn-cancel" @click="draft = null">取消</button>
          <button class="btn-confirm" @click="add">加入餐单</button>
        </view>
      </scroll-view>
    </view>

    <!-- Cart checkout drawer -->
    <view v-if="showCart && cart.length" class="overlay" @click.self="showCart = false">
      <view class="sheet">
        <view class="sheet-title">我的餐单 · 到店打包</view>
        <scroll-view scroll-y class="cart-scroll">
          <view v-for="(item,i) in cart" :key="item.key" class="opt-row">
            <text class="opt-name">{{ item.label }}</text>
            <view class="stepper">
              <button size="mini" class="step-btn" @click="remove(i)">−</button>
              <text class="step-val">{{ item.goods.quantity }}</text>
            </view>
          </view>
        </scroll-view>
        <view v-if="!phone" class="wx-phone-box">
          <text class="wx-phone-tip">未填写取餐手机号，是否使用微信绑定手机号？</text>
          <button v-if="privacyReady" class="wx-phone-btn" open-type="getPhoneNumber" @getphonenumber="onGetWechatPhone">使用微信手机号</button>
          <button v-else class="wx-phone-btn" @click="emit('need-privacy')">使用微信手机号</button>
        </view>
        <input v-model="phone" class="phone-input" type="number" maxlength="11" placeholder="或手动输入11位取餐手机号" />
        <button class="btn-confirm full" :disabled="busy" @click="checkout">确认餐单，查看应付金额</button>
      </view>
    </view>

    <!-- Floating dark cart bar -->
    <view v-if="cart.length" class="cart-bar">
      <view class="cart-left" @click="showCart = !showCart">
        <view class="bag-badge">
          <text class="nc-iconfont nc-icon-gouwucheV6xx1 bag-ico"></text>
          <text class="bag-num">{{ totalCount }}</text>
        </view>
        <view class="cart-total">
          <text class="cart-yuan">预估 ¥{{ (estTotalFen / 100).toFixed(2) }}</text>
          <text class="cart-tip">最终以门店核价为准</text>
        </view>
      </view>
      <button class="cart-go" :disabled="busy" @click="showCart = true">去结算</button>
    </view>
  </view>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import request from '@/utils/request'
import { bindMobile } from '@/app/api/member'
import { explainPhoneError } from '../lib/wechat-phone.mjs'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const props = defineProps({ source: String, items: Array, city: String, store: String, brandIcon: String, privacyReady: { type: Boolean, default: false } })
const emit = defineEmits(['need-privacy'])
const privacyProxy = { value: { openForPhone: () => emit('need-privacy'), proactive: () => emit('need-privacy') } }
const member = useMemberStore()
const busy = ref(false)
const keyword = ref('')
const limit = ref(40)
const draft = ref(null)
const cart = ref([])
const showCart = ref(false)
const phone = ref(member.info?.mobile || '')
watch(() => member.info?.mobile, m => { if (m && !phone.value) phone.value = m })
const toast = title => uni.showToast({ title, icon: 'none' })

async function onGetWechatPhone(e) {
  const err = explainPhoneError(e.detail, privacyProxy, true)
  if (err) {
    if (!err.includes('隐私')) toast(err)
    return
  }
  uni.showLoading({ title: '获取中' })
  try {
    const res = await bindMobile({ mobile_code: e.detail.code })
    await member.getMemberInfo()
    const fetched = res?.data?.mobile || member.info?.mobile || ''
    if (fetched) {
      phone.value = fetched
      toast('已自动填入微信手机号')
    } else {
      toast('未能获取微信手机号，请手动输入')
    }
  } catch (ex) {
    toast(ex?.msg ? `${ex.msg}，请手动输入手机号` : '获取失败，请手动输入手机号')
  } finally {
    uni.hideLoading()
  }
}

const categories = computed(() => {
  const seen = new Set()
  const list = []
  for (const item of props.items || []) {
    const c = (item.spec || '').trim() || '全部餐品'
    if (!seen.has(c)) { seen.add(c); list.push(c) }
  }
  return list.length ? list : ['全部餐品']
})
const activeCat = ref('')
watch(categories, list => {
  if (!list.includes(activeCat.value)) activeCat.value = list[0] || '全部餐品'
}, { immediate: true })

function selectCat(cat) {
  keyword.value = ''
  activeCat.value = cat
  limit.value = 40
}

const displayed = computed(() => {
  const q = keyword.value.trim()
  if (q) return (props.items || []).filter(i => (i.name + ' ' + (i.spec || '')).includes(q))
  return (props.items || []).filter(i => ((i.spec || '').trim() || '全部餐品') === activeCat.value)
})

function saveYuan(item) {
  if (!item.original_price_fen || item.original_price_fen <= item.price_fen) return ''
  return ((item.original_price_fen - item.price_fen) / 100).toFixed(2)
}

const itemQty = id => cart.value.filter(e => e.goods.linkId === id).reduce((s, e) => s + (e.goods.quantity || 1), 0)
const totalCount = computed(() => cart.value.reduce((s, e) => s + (e.goods.quantity || 1), 0))
const estTotalFen = computed(() => cart.value.reduce((s, e) => s + (e.goods.quantity || 1) * (e.priceFen || 0), 0))

function vibrate() {
  try { uni.vibrateShort({ type: 'light' }) } catch {}
}

const children = computed(() => (draft.value?.detail.groupItemList || []).filter(o => !Number(o.disabledStatus)).map(o => ({ ...o, label: o.showNameCn || o.nameCn || o.menuCn || o.name || o.linkId })))
const variant = computed(() => children.value[draft.value?.child])
const roots = computed(() => variant.value?.condimentRoundList || draft.value?.detail.condimentRoundList || [])
const count = (g, o) => draft.value?.choices[g.condimentLinkId]?.[o.linkId] || 0
const groups = computed(() => {
  const result = []
  function visit(rounds) {
    for (const g of rounds) {
      result.push(g)
      for (const o of g.condimentItemList || []) if (count(g, o)) visit(o.modifyRoundList || [])
    }
  }
  visit(roots.value)
  return result
})
function defaults(rounds) {
  for (const g of rounds) {
    const selected = {}
    for (const o of g.condimentItemList || []) {
      if (Number(o.defaultSelected) && !Number(o.disabledStatus)) {
        selected[o.linkId] = Number(o.quantity) || 1
        defaults(o.modifyRoundList || [])
      }
    }
    draft.value.choices[g.condimentLinkId] = selected
  }
}
function chooseChild(i) {
  draft.value.child = i
  draft.value.choices = {}
  defaults(roots.value)
}
function change(g, o, delta) {
  const current = draft.value.choices[g.condimentLinkId] ||= {}
  const total = Object.values(current).reduce((s, n) => s + n, 0)
  if (delta > 0 && total >= Number(g.itemCount)) {
    if (Number(g.itemCount) !== 1) return toast('已达本组份数上限')
    for (const id of Object.keys(current)) delete current[id]
  }
  if (delta > 0 && !count(g, o)) defaults(o.modifyRoundList || [])
  current[o.linkId] = Math.max(0, count(g, o) + delta)
}
async function choose(item) {
  if (!member.token) return useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/dining/menu', param: { brand: 'kfc', source: props.source, city: props.city, store: props.store } })
  busy.value = true
  try {
    const { data } = await request.get('baijia_tools/native/kfc-item', { store: props.store, source: props.source, item: item.id })
    if (!data || String(data.linkId) !== item.id) return toast('餐品已更新，请刷新')
    draft.value = { item, detail: data, choices: {}, child: 0 }
    chooseChild(0)
    // Simple items with no variants/rounds can be added directly.
    if (!children.value.length && !groups.value.length && String(data.menuFlag) !== '3') {
      add()
    }
  } finally { busy.value = false }
}
function add() {
  const { item, detail } = draft.value
  const goods = { linkId: item.id, quantity: 1, condimentItems: [] }
  const labels = [item.name]
  if (String(detail.menuFlag) === '3' && !variant.value) return toast('暂无可选规格')
  if (variant.value) { goods.childLinkId = String(variant.value.linkId); labels.push(variant.value.label) }
  for (const g of groups.value) {
    let total = 0
    for (const o of g.condimentItemList || []) {
      const n = count(g, o)
      if (!n) continue
      total += n
      goods.condimentItems.push({ condimentLinkId: String(g.condimentLinkId), linkId: String(o.linkId), quantity: n })
      labels.push((o.showNameCn || o.menuCn) + '×' + n)
    }
    if (total < Number(g.minItemCount) || total > Number(g.itemCount)) return toast('请核对' + g.roundNameCn)
  }
  const key = JSON.stringify(goods)
  const existing = cart.value.find(i => i.key === key)
  if (existing && existing.goods.quantity < 99) { existing.goods.quantity++; vibrate(); toast('已加入餐单') }
  else if (!existing && cart.value.length < 20) { cart.value.push({ key, goods, label: labels.join(' · '), priceFen: item.price_fen || 0 }); vibrate(); toast('已加入餐单') }
  else return toast('餐品数量已达上限')
  draft.value = null
}
function remove(i) {
  if (--cart.value[i].goods.quantity === 0) cart.value.splice(i, 1)
  if (!cart.value.length) showCart.value = false
}
let last = '', requestKey = ''
async function checkout() {
  if (busy.value) return
  if (!/^1\d{10}$/.test(phone.value)) return toast('请输入有效手机号')
  const args = { source: props.source, city: props.city, store: props.store, phone: phone.value, goods: cart.value.map(i => i.goods) }
  const payload = JSON.stringify(args)
  if (last !== payload) {
    last = payload
    requestKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + '-' + Math.random().toString(36).slice(2)
  }
  busy.value = true
  try {
    const { data } = await request.post('baijia_tools/kfc/checkout', { ...args, request_key: requestKey })
    last = ''
    if (data.state === 'expired') return toast('报价已过期，请重新确认')
    showCart.value = false
    uni.navigateTo({ url: './order?sn=' + encodeURIComponent(data.id) })
  } finally { busy.value = false }
}

defineExpose({ onGetWechatPhone })
</script>

<style scoped>
.split-root { flex: 1; min-height: 0; display: flex; flex-direction: column; position: relative; }
.split-body { flex: 1; min-height: 0; display: flex; }
.cat-nav { width: 168rpx; height: 100%; flex-shrink: 0; background: #f8f9f5; padding: 14rpx 12rpx; box-sizing: border-box; }
.cat-item { padding: 22rpx 12rpx; margin-bottom: 10rpx; border-radius: 20rpx; text-align: center; font-size: 24rpx; color: #5b6052; line-height: 1.35; }
.cat-item.is-active { background: #e6ff73; color: #202120; font-weight: 700; }
.cat-name { word-break: break-all; }

.goods-pane { flex: 1; min-width: 0; height: 100%; background: #fff; padding: 0 24rpx; box-sizing: border-box; }
.search-wrap { padding: 16rpx 0 8rpx; background: #fff; }
.search-box { display: flex; align-items: center; gap: 10rpx; height: 64rpx; padding: 0 22rpx; border-radius: 32rpx; background: #f5f5f5; }
.search-ico { width: 26rpx; height: 26rpx; flex-shrink: 0; opacity: .5; }
.search-input { flex: 1; min-width: 0; height: 100%; font-size: 24rpx; color: #202120; }
.cat-heading { padding: 16rpx 0 10rpx; font-size: 30rpx; font-weight: 800; color: #202120; }
.empty-tip { padding: 80rpx 0; text-align: center; color: #999; font-size: 25rpx; }

.prod-row { display: flex; gap: 20rpx; padding: 20rpx 0; border-bottom: 1rpx solid #f3f3f1; }
.prod-img { width: 144rpx; height: 144rpx; border-radius: 16rpx; background: #f7f7f4; flex-shrink: 0; }
.prod-placeholder { display: flex; align-items: center; justify-content: center; }
.ph-ico { width: 72rpx; height: 72rpx; opacity: .75; }
.ph-txt { font-size: 40rpx; font-weight: 700; color: #bbb; }
.prod-info { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: space-between; }
.prod-name { font-size: 28rpx; font-weight: 700; color: #202120; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.save-pill { align-self: flex-start; margin-top: 8rpx; padding: 3rpx 12rpx; border-radius: 8rpx; background: #fff0f0; color: #e53935; font-size: 20rpx; font-weight: 600; }
.prod-foot { margin-top: 12rpx; display: flex; align-items: flex-end; justify-content: space-between; gap: 10rpx; }
.price-box { display: flex; align-items: baseline; flex-wrap: wrap; gap: 4rpx; }
.price-sym { font-size: 22rpx; font-weight: 700; color: #e53935; }
.price-num { font-size: 32rpx; font-weight: 800; color: #e53935; line-height: 1; }
.orig-price { margin-left: 6rpx; font-size: 21rpx; color: #9e9e9e; text-decoration: line-through; }
.add-wrap { display: flex; align-items: center; gap: 10rpx; flex-shrink: 0; }
.in-cart-qty { font-size: 24rpx; font-weight: 800; color: #202120; min-width: 24rpx; text-align: center; }
.add-btn { margin: 0; padding: 0; width: 46rpx; height: 46rpx; line-height: 44rpx; text-align: center; border-radius: 50%; background: #202120; color: #fff; font-size: 32rpx; font-weight: 700; flex-shrink: 0; }
.add-btn.is-off { width: auto; padding: 0 14rpx; border-radius: 22rpx; background: #e8e8e6; color: #999; font-size: 20rpx; }
.add-btn::after, .more-btn::after, .btn-cancel::after, .btn-confirm::after, .cart-go::after { border: none; }
.more-btn { margin: 20rpx auto; padding: 0 28rpx; width: fit-content; height: 60rpx; line-height: 60rpx; border-radius: 30rpx; background: #f4f5f0; color: #555; font-size: 24rpx; }
.bottom-spacer { height: calc(140rpx + env(safe-area-inset-bottom)); }

.overlay { position: fixed; inset: 0; z-index: 20; display: flex; align-items: flex-end; background: rgba(0, 0, 0, .45); }
.sheet { width: 100%; max-height: 76vh; background: #fff; border-radius: 28rpx 28rpx 0 0; padding: 32rpx 28rpx calc(32rpx + env(safe-area-inset-bottom)); box-sizing: border-box; }
.sheet-title { font-size: 32rpx; font-weight: 800; color: #202120; margin-bottom: 18rpx; }
.choice-row { padding: 20rpx 24rpx; border-radius: 16rpx; background: #f7f8f4; font-size: 27rpx; font-weight: 600; color: #202120; margin: 14rpx 0; }
.choice-label { font-size: 26rpx; font-weight: 700; color: #202120; margin: 20rpx 0 12rpx; }
.opt-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 16rpx 0; border-bottom: 1rpx solid #f3f3f1; }
.opt-name { flex: 1; min-width: 0; font-size: 26rpx; color: #202120; }
.stepper { display: flex; align-items: center; gap: 12rpx; flex-shrink: 0; }
.step-btn { margin: 0; padding: 0; width: 48rpx; height: 48rpx; line-height: 46rpx; border-radius: 50%; background: #f3f3f0; color: #202120; font-size: 26rpx; }
.step-val { min-width: 32rpx; text-align: center; font-size: 26rpx; font-weight: 700; }
.cart-scroll { max-height: 36vh; }
.wx-phone-box { margin-top: 20rpx; padding: 18rpx 20rpx; border-radius: 16rpx; background: #f6fde0; display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.wx-phone-tip { flex: 1; min-width: 0; font-size: 23rpx; color: #3c4520; line-height: 1.4; }
.wx-phone-btn { margin: 0; padding: 0 22rpx; height: 56rpx; line-height: 56rpx; border-radius: 28rpx; background: #202120; color: #d4fa20; font-size: 22rpx; font-weight: 700; flex-shrink: 0; }
.wx-phone-btn::after { border: none; }
.phone-input { margin: 16rpx 0 18rpx; height: 80rpx; padding: 0 24rpx; border-radius: 16rpx; background: #f6f6f4; font-size: 28rpx; }
.sheet-actions { display: flex; gap: 16rpx; margin-top: 28rpx; }
.btn-cancel { flex: 1; height: 84rpx; line-height: 84rpx; border-radius: 42rpx; background: #f3f3f0; color: #555; font-size: 28rpx; font-weight: 600; }
.btn-confirm { flex: 2; height: 84rpx; line-height: 84rpx; border-radius: 42rpx; background: #d4fa20; color: #202120; font-size: 28rpx; font-weight: 800; }
.btn-confirm.full { width: 100%; }

.cart-bar { position: fixed; left: 24rpx; right: 24rpx; bottom: calc(20rpx + env(safe-area-inset-bottom)); z-index: 15; display: flex; align-items: center; justify-content: space-between; padding: 12rpx 14rpx 12rpx 24rpx; border-radius: 48rpx; background: #202120; color: #fff; box-shadow: 0 12rpx 32rpx rgba(0, 0, 0, .2); }
.cart-left { display: flex; align-items: center; gap: 16rpx; flex: 1; min-width: 0; }
.bag-badge { position: relative; font-size: 42rpx; line-height: 1; }
.bag-num { position: absolute; top: -10rpx; right: -14rpx; min-width: 32rpx; height: 32rpx; line-height: 32rpx; padding: 0 6rpx; text-align: center; border-radius: 16rpx; background: #e53935; color: #fff; font-size: 20rpx; font-weight: 700; }
.cart-total { display: flex; flex-direction: column; }
.cart-yuan { font-size: 28rpx; font-weight: 800; color: #fff; }
.cart-tip { font-size: 19rpx; color: #b5b7b1; }
.cart-go { margin: 0; padding: 0 34rpx; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: #d4fa20; color: #202120; font-size: 27rpx; font-weight: 800; flex-shrink: 0; }
</style>
