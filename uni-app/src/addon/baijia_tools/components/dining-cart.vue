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
            <text v-else class="ph-txt">餐</text>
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

    <!-- Option picker sheet -->
    <view v-if="draft" class="overlay" @click.self="draft = null">
      <scroll-view scroll-y class="sheet">
        <view class="sheet-title">{{ draft.item.name }}</view>

        <template v-if="brand === 'starbucks'">
          <picker v-if="draft.skus.length" :range="draft.skus" range-key="label" :value="draft.skuIdx" @change="draft.skuIdx = Number($event.detail.value)">
            <view class="choice-row">杯型 / 温度 · {{ draft.skus[draft.skuIdx]?.label || '默认' }} ›</view>
          </picker>
        </template>

        <template v-else-if="brand === 'nayuki'">
          <picker v-if="draft.skus.length" :range="draft.skus" range-key="label" :value="draft.skuIdx" @change="draft.skuIdx = Number($event.detail.value)">
            <view class="choice-row">规格 · {{ draft.skus[draft.skuIdx]?.label || '默认' }} ›</view>
          </picker>
          <view v-for="attr in draft.attrs" :key="attr.key">
            <view class="choice-label">{{ attr.name }}</view>
            <view class="chips">
              <text
                v-for="v in attr.values"
                :key="v.code"
                :class="['chip', draft.selectedAttrs[attr.key] === v.code ? 'on' : '']"
                @click="draft.selectedAttrs[attr.key] = v.code"
              >{{ v.value }}</text>
            </view>
          </view>
        </template>

        <template v-else-if="brand === 'mcdonalds'">
          <view v-for="(round, rIdx) in draft.rounds" :key="rIdx">
            <view class="choice-label">{{ round.name }}（选 {{ round.min }} 至 {{ round.max }} 份）</view>
            <view v-for="opt in round.options" :key="opt.code" class="opt-row">
              <text class="opt-name">{{ opt.name }}</text>
              <view class="stepper">
                <button size="mini" class="step-btn" @click="changeRound(rIdx, opt.code, -1)">−</button>
                <text class="step-val">{{ roundCount(rIdx, opt.code) }}</text>
                <button size="mini" class="step-btn" @click="changeRound(rIdx, opt.code, 1)">＋</button>
              </view>
            </view>
          </view>
        </template>

        <template v-else-if="brand === 'pizzahut'">
          <view v-for="(round, rIdx) in draft.rounds" :key="round.id || rIdx">
            <view class="choice-label">{{ round.name }}（选 {{ round.min }} 至 {{ round.max }} 份）</view>
            <view v-for="opt in round.options" :key="opt.id" class="opt-row">
              <text class="opt-name">{{ opt.name }}</text>
              <view class="stepper">
                <button size="mini" class="step-btn" @click="changeRound(rIdx, opt.id, -1)">−</button>
                <text class="step-val">{{ roundCount(rIdx, opt.id) }}</text>
                <button size="mini" class="step-btn" :disabled="opt.disabled" @click="changeRound(rIdx, opt.id, 1)">＋</button>
              </view>
            </view>
          </view>
        </template>

        <view class="sheet-actions">
          <button class="btn-cancel" @click="draft = null">取消</button>
          <button class="btn-confirm" @click="confirmDraft">加入餐单</button>
        </view>
      </scroll-view>
    </view>

    <!-- Cart checkout drawer -->
    <view v-if="showCart && cart.length" class="overlay" @click.self="showCart = false">
      <view class="sheet">
        <view class="sheet-title">我的餐单 · 到店自取</view>
        <scroll-view scroll-y class="cart-scroll">
          <view v-for="(entry, i) in cart" :key="entry.key" class="opt-row">
            <text class="opt-name">{{ entry.label }}</text>
            <view class="stepper">
              <button size="mini" class="step-btn" @click="remove(i)">−</button>
              <text class="step-val">{{ entryQty(entry) }}</text>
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

const props = defineProps({ brand: String, source: String, items: Array, city: String, store: String, brandIcon: String, privacyReady: { type: Boolean, default: false } })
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

function qtyKey() {
  if (props.brand === 'mcdonalds') return 'quantity'
  if (props.brand === 'starbucks') return 'num'
  return 'count'
}
function idKey() {
  if (props.brand === 'mcdonalds') return 'code'
  if (props.brand === 'starbucks') return 'productId'
  if (props.brand === 'nayuki') return 'itemId'
  return 'linkId'
}
const entryQty = entry => entry.goods[qtyKey()] || 1
const itemQty = id => cart.value.filter(e => e.goods[idKey()] === id).reduce((s, e) => s + entryQty(e), 0)
const totalCount = computed(() => cart.value.reduce((s, e) => s + entryQty(e), 0))
const estTotalFen = computed(() => cart.value.reduce((s, e) => s + entryQty(e) * (e.priceFen || 0), 0))

function vibrate() {
  try { uni.vibrateShort({ type: 'light' }) } catch {}
}

function pushCart(goods, label, priceFen) {
  const k = qtyKey()
  const base = { ...goods, [k]: 1 }
  const key = JSON.stringify(base)
  const existing = cart.value.find(e => e.key === key)
  if (existing && existing.goods[k] < 99) {
    existing.goods[k]++
    vibrate()
    toast('已加入餐单')
    return true
  }
  if (!existing && cart.value.length < 20) {
    cart.value.push({ key, goods: { ...goods }, label, priceFen: priceFen || 0 })
    vibrate()
    toast('已加入餐单')
    return true
  }
  toast('餐品数量已达上限')
  return false
}

function remove(i) {
  const k = qtyKey()
  if (--cart.value[i].goods[k] <= 0) cart.value.splice(i, 1)
  if (!cart.value.length) showCart.value = false
}

function roundCount(rIdx, code) {
  return draft.value?.rounds?.[rIdx]?.selected?.[code] || 0
}

function changeRound(rIdx, code, delta) {
  const round = draft.value.rounds[rIdx]
  const cur = round.selected[code] || 0
  const total = Object.values(round.selected).reduce((s, n) => s + n, 0)
  if (delta > 0 && total >= round.max) {
    if (round.max !== 1) return toast('已达本组份数上限')
    for (const k of Object.keys(round.selected)) delete round.selected[k]
  }
  const next = Math.max(0, cur + delta)
  if (next === 0) delete round.selected[code]
  else round.selected[code] = next
}

async function choose(item) {
  if (!member.token) {
    return useLogin().setLoginBack({
      url: '/addon/baijia_tools/pages/dining/menu',
      param: { brand: props.brand, source: props.source, city: props.city, store: props.store }
    })
  }
  busy.value = true
  try {
    const { data } = await request.get('baijia_tools/native/dining-item', {
      brand: props.brand, store: props.store, item: item.id
    })
    const detail = data && typeof data === 'object' ? data : {}

    if (props.brand === 'mcdonalds') {
      const rounds = (detail.comboItems || []).map(c => {
        const options = (c.comboProducts || []).map(p => ({ code: String(p.code), name: p.name || String(p.code), isDefault: !!Number(p.isDefault) }))
        const max = Math.max(1, Number(c.maxQuantity || c.quantity || 1))
        const fixed = Number(c.isChoices) === 0 || options.length === 1
        const min = fixed ? max : Math.max(0, Math.min(max, Number(c.minQuantity ?? c.quantity ?? 1)))
        const selected = {}
        for (const o of options) {
          if (o.isDefault && Object.values(selected).reduce((s, n) => s + n, 0) < max) selected[o.code] = 1
        }
        if (Object.keys(selected).length === 0 && min > 0 && options.length) selected[options[0].code] = min
        return { choicesCode: String(c.choicesCode ?? ''), name: c.name || '套餐搭配', min, max, fixed, options, selected }
      }).filter(r => r.options.length > 0)
      if (!rounds.length) {
        pushCart({ code: item.id, quantity: 1 }, item.name, item.price_fen)
        return
      }
      // If every combo round is fixed (1 option each, e.g. 板烧两份), add directly in 1 tap.
      if (rounds.every(r => r.options.length === 1)) {
        const comboItems = []
        for (const r of rounds) {
          for (const [code, qty] of Object.entries(r.selected)) {
            if (!qty) continue
            const entry = { choicesCode: r.choicesCode, code }
            if (qty > 1) entry.quantity = qty
            comboItems.push(entry)
          }
        }
        const goods = { code: item.id, quantity: 1 }
        if (comboItems.length) goods.comboItems = comboItems
        pushCart(goods, item.name, item.price_fen)
        return
      }
      draft.value = { item, rounds }
      return
    }

    if (props.brand === 'starbucks') {
      const mapping = detail.coffee_sku_mapping && typeof detail.coffee_sku_mapping === 'object' ? detail.coffee_sku_mapping : {}
      const skus = Object.entries(mapping).map(([k, v]) => ({
        skuId: String(v?.sku_id || ''),
        label: (v?.key || k) + (v?.salePrice || v?.price ? ` ¥${v.salePrice || v.price}` : '')
      })).filter(s => s.skuId)
      if (!skus.length) {
        const skuId = item.sku_id || ''
        if (!skuId) return toast('该饮品暂缺规格信息，请选择其他饮品')
        pushCart({ productId: item.id, skuId, num: 1 }, item.name, item.price_fen)
        return
      }
      const defIdx = Math.max(0, skus.findIndex(s => s.skuId === item.sku_id))
      draft.value = { item, skus, skuIdx: defIdx }
      return
    }

    if (props.brand === 'nayuki') {
      const skus = (detail.skuInfos || []).map(s => {
        const specText = (s.specs || []).map(sp => sp.value).filter(Boolean).join(' / ')
        const p = s.discountPrice || s.amount
        return { skuCode: String(s.skuCode || ''), label: (specText || s.skuCode) + (p ? ` ¥${p}` : '') }
      }).filter(s => s.skuCode)
      const attrs = (detail.spuAttrs || [])
        .filter(a => (Number(a.type) === 2 || Number(a.type) === 4) && Array.isArray(a.values) && a.values.length)
        .map(a => ({
          key: Number(a.type) === 2 ? 'spuAttrsType2' : 'spuAttrsType4',
          name: a.attrName || '饮品选项',
          values: a.values.filter(v => v.code).map(v => ({ code: String(v.code), value: v.value || v.code, checked: !!v.checked }))
        }))
      const selectedAttrs = {}
      for (const a of attrs) {
        const def = a.values.find(v => v.checked) || a.values[0]
        if (def) selectedAttrs[a.key] = def.code
      }
      if (skus.length <= 1 && !attrs.length) {
        const skuCode = skus[0]?.skuCode || String(detail.skuCode || item.sku_code || '')
        if (!skuCode) return toast('该饮品暂缺规格信息，请选择其他饮品')
        pushCart({ itemId: item.id, count: 1, skuCode }, item.name, item.price_fen)
        return
      }
      draft.value = { item, skus, skuIdx: 0, attrs, selectedAttrs }
      return
    }

    if (props.brand === 'pizzahut') {
      const rounds = (detail.roundList || []).map(r => {
        const options = (r.itemList || []).map(o => ({
          id: String(o.linkId || ''),
          name: o.showNameCn || o.nameCn || String(o.linkId),
          defaultSelected: !!Number(o.defaultSelected),
          disabled: !!Number(o.disabledStatus)
        })).filter(o => o.id)
        const max = Math.max(1, Number(r.itemCount || 1))
        const min = Math.max(0, Math.min(max, Number(r.minItemCount ?? r.itemCount ?? 1)))
        const selected = {}
        for (const o of options) {
          if (o.defaultSelected && !o.disabled && Object.values(selected).reduce((s, n) => s + n, 0) < max) selected[o.id] = 1
        }
        if (Object.keys(selected).length === 0 && min > 0) {
          const first = options.find(o => !o.disabled)
          if (first) selected[first.id] = min
        }
        return { id: String(r.id ?? ''), name: r.name || '套餐搭配', min, max, options, selected }
      }).filter(r => r.options.length > 0)
      if (!rounds.length) {
        pushCart({ linkId: item.id, count: 1 }, item.name, item.price_fen)
        return
      }
      draft.value = { item, rounds }
    }
  } finally {
    busy.value = false
  }
}

function confirmDraft() {
  const d = draft.value
  if (!d) return
  if (props.brand === 'mcdonalds') {
    const comboItems = []
    const labels = [d.item.name]
    for (const r of d.rounds) {
      const total = Object.values(r.selected).reduce((s, n) => s + n, 0)
      if (total < r.min || total > r.max) return toast('请核对' + r.name)
      for (const [code, qty] of Object.entries(r.selected)) {
        if (!qty) continue
        const entry = { choicesCode: r.choicesCode, code }
        if (qty > 1) entry.quantity = qty
        comboItems.push(entry)
        const opt = r.options.find(o => o.code === code)
        labels.push((opt?.name || code) + (qty > 1 ? '×' + qty : ''))
      }
    }
    const goods = { code: d.item.id, quantity: 1 }
    if (comboItems.length) goods.comboItems = comboItems
    if (pushCart(goods, labels.join(' · '), d.item.price_fen)) draft.value = null
    return
  }

  if (props.brand === 'starbucks') {
    const sku = d.skus[d.skuIdx]
    const skuId = sku?.skuId || d.item.sku_id || ''
    if (!skuId) return toast('请选择杯型规格')
    const goods = { productId: d.item.id, skuId, num: 1 }
    const labels = [d.item.name]
    if (sku?.label) labels.push(sku.label)
    if (pushCart(goods, labels.join(' · '), d.item.price_fen)) draft.value = null
    return
  }

  if (props.brand === 'nayuki') {
    const sku = d.skus[d.skuIdx]
    const skuCode = sku?.skuCode || d.item.sku_code || ''
    if (!skuCode) return toast('请选择饮品规格')
    const goods = { itemId: d.item.id, count: 1, skuCode }
    const labels = [d.item.name]
    if (sku?.label) labels.push(sku.label)
    for (const a of d.attrs) {
      const code = d.selectedAttrs[a.key]
      if (code) {
        goods[a.key] = code
        const v = a.values.find(x => x.code === code)
        if (v) labels.push(v.value)
      }
    }
    if (pushCart(goods, labels.join(' · '), d.item.price_fen)) draft.value = null
    return
  }

  if (props.brand === 'pizzahut') {
    const mealRoundList = []
    const labels = [d.item.name]
    for (const r of d.rounds) {
      const total = Object.values(r.selected).reduce((s, n) => s + n, 0)
      if (total < r.min || total > r.max) return toast('请核对' + r.name)
      const mealItemList = []
      for (const [linkId, quantity] of Object.entries(r.selected)) {
        if (!quantity) continue
        mealItemList.push({ linkId, quantity })
        const opt = r.options.find(o => o.id === linkId)
        labels.push((opt?.name || linkId) + (quantity > 1 ? '×' + quantity : ''))
      }
      if (mealItemList.length) mealRoundList.push({ mealRoundId: r.id, mealItemList })
    }
    const goods = { linkId: d.item.id, count: 1 }
    if (mealRoundList.length) goods.mealRoundList = mealRoundList
    if (pushCart(goods, labels.join(' · '), d.item.price_fen)) draft.value = null
  }
}

let last = '', requestKey = ''
async function checkout() {
  if (busy.value) return
  if (!/^1\d{10}$/.test(phone.value)) return toast('请输入有效手机号')
  const args = {
    brand: props.brand,
    source: props.source,
    city: props.city,
    store: props.store,
    phone: phone.value,
    goods: cart.value.map(e => e.goods)
  }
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
  } finally {
    busy.value = false
  }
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
.chips { display: flex; flex-wrap: wrap; gap: 12rpx; }
.chip { padding: 10rpx 24rpx; border-radius: 28rpx; background: #f4f5f0; font-size: 24rpx; color: #202120; }
.chip.on { background: #202120; color: #d4fa20; font-weight: 700; }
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
