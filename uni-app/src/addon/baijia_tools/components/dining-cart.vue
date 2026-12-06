<template>
  <view>
    <input v-model="keyword" class="search" placeholder="搜索餐品名称或分类" confirm-type="search" />
    <view v-for="item in filtered.slice(0, limit)" :key="item.id" class="card">
      <view class="name">{{ item.name }}</view>
      <view v-if="item.spec" class="muted spec">{{ item.spec }}</view>
      <view class="line">
        <text>菜单价 ¥{{ (item.price_fen / 100).toFixed(2) }}</text>
        <button size="mini" :disabled="busy || !item.available" @click="choose(item)">{{ item.available ? '选餐' : '暂不可选' }}</button>
      </view>
    </view>
    <button v-if="filtered.length > limit" class="more" @click="limit += 40">加载更多餐品（{{ filtered.length - limit }}）</button>

    <view v-if="draft" class="overlay">
      <scroll-view scroll-y class="sheet">
        <view class="name">{{ draft.item.name }}</view>

        <!-- Starbucks: cup/temperature SKU + optional customizations -->
        <template v-if="brand === 'starbucks'">
          <picker v-if="draft.skus.length" :range="draft.skus" range-key="label" :value="draft.skuIdx" @change="draft.skuIdx = Number($event.detail.value)">
            <view class="choice">杯型 / 温度 · {{ draft.skus[draft.skuIdx]?.label || '默认' }} ›</view>
          </picker>
          <view v-for="group in draft.extras" :key="group.code">
            <view class="choice">{{ group.name }}{{ group.must ? '（必选）' : '（可选）' }}</view>
            <view class="chips">
              <text
                v-for="opt in group.list"
                :key="opt.code"
                :class="['chip', draft.selectedExtras[group.code] === opt.code ? 'on' : '']"
                @click="toggleExtra(group, opt.code)"
              >{{ opt.name }}</text>
            </view>
          </view>
        </template>

        <!-- Nayuki: SKU specs + spuAttrs (type 2 / type 4) -->
        <template v-else-if="brand === 'nayuki'">
          <picker v-if="draft.skus.length" :range="draft.skus" range-key="label" :value="draft.skuIdx" @change="draft.skuIdx = Number($event.detail.value)">
            <view class="choice">规格 · {{ draft.skus[draft.skuIdx]?.label || '默认' }} ›</view>
          </picker>
          <view v-for="attr in draft.attrs" :key="attr.key">
            <view class="choice">{{ attr.name }}</view>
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

        <!-- McDonald's: comboItems rounds -->
        <template v-else-if="brand === 'mcdonalds'">
          <view v-for="(round, rIdx) in draft.rounds" :key="rIdx">
            <view class="choice">{{ round.name }}（选 {{ round.min }} 至 {{ round.max }} 份）</view>
            <view v-for="opt in round.options" :key="opt.code" class="line">
              <text>{{ opt.name }}</text>
              <view>
                <button size="mini" @click="changeRound(rIdx, opt.code, -1)">−</button>
                {{ roundCount(rIdx, opt.code) }}
                <button size="mini" @click="changeRound(rIdx, opt.code, 1)">＋</button>
              </view>
            </view>
          </view>
        </template>

        <!-- Pizza Hut: roundList -->
        <template v-else-if="brand === 'pizzahut'">
          <view v-for="(round, rIdx) in draft.rounds" :key="round.id">
            <view class="choice">{{ round.name }}（选 {{ round.min }} 至 {{ round.max }} 份）</view>
            <view v-for="opt in round.options" :key="opt.id" class="line">
              <text>{{ opt.name }}</text>
              <view>
                <button size="mini" @click="changeRound(rIdx, opt.id, -1)">−</button>
                {{ roundCount(rIdx, opt.id) }}
                <button size="mini" :disabled="opt.disabled" @click="changeRound(rIdx, opt.id, 1)">＋</button>
              </view>
            </view>
          </view>
        </template>

        <view class="line actions">
          <button size="mini" @click="draft = null">取消</button>
          <button size="mini" class="confirm" @click="confirmDraft">加入餐单</button>
        </view>
      </scroll-view>
    </view>

    <view v-if="cart.length" class="card cart-card">
      <view class="name">我的餐单 · 到店自取</view>
      <view v-for="(entry, i) in cart" :key="entry.key" class="line">
        <text class="entry-label">{{ entry.label }} × {{ entryQty(entry) }}</text>
        <button size="mini" @click="remove(i)">减一份</button>
      </view>
      <input v-model="phone" type="number" maxlength="11" placeholder="请输入取餐手机号" />
      <button class="submit-btn" :disabled="busy" @click="checkout">确认餐单，查看应付金额</button>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import request from '@/utils/request'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const props = defineProps({ brand: String, source: String, items: Array, city: String, store: String })
const member = useMemberStore()
const busy = ref(false)
const keyword = ref('')
const limit = ref(40)
const draft = ref(null)
const cart = ref([])
const phone = ref(member.info?.mobile || '')
const toast = title => uni.showToast({ title, icon: 'none' })

const filtered = computed(() => {
  const q = keyword.value.trim()
  if (!q) return props.items || []
  return (props.items || []).filter(i => (i.name + ' ' + (i.spec || '')).includes(q))
})

function qtyKey() {
  if (props.brand === 'mcdonalds') return 'quantity'
  if (props.brand === 'starbucks') return 'num'
  return 'count'
}
const entryQty = entry => entry.goods[qtyKey()] || 1

function pushCart(goods, label) {
  const k = qtyKey()
  const base = { ...goods, [k]: 1 }
  const key = JSON.stringify(base)
  const existing = cart.value.find(e => e.key === key)
  if (existing && existing.goods[k] < 99) {
    existing.goods[k]++
    toast('已加入餐单')
    return true
  }
  if (!existing && cart.value.length < 20) {
    cart.value.push({ key, goods: { ...goods }, label })
    toast('已加入餐单')
    return true
  }
  toast('餐品数量已达上限')
  return false
}

function remove(i) {
  const k = qtyKey()
  if (--cart.value[i].goods[k] <= 0) cart.value.splice(i, 1)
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

function toggleExtra(group, code) {
  if (draft.value.selectedExtras[group.code] === code && !group.must) {
    delete draft.value.selectedExtras[group.code]
  } else {
    draft.value.selectedExtras[group.code] = code
  }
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
        const options = (c.comboProducts || []).map(p => ({ code: String(p.code), name: p.name || String(p.code), isDefault: !!p.isDefault }))
        const max = Math.max(1, Number(c.maxQuantity || c.quantity || 1))
        const min = Math.max(0, Math.min(max, Number(c.minQuantity ?? c.quantity ?? 1)))
        const selected = {}
        for (const o of options) {
          if (o.isDefault && Object.values(selected).reduce((s, n) => s + n, 0) < max) selected[o.code] = 1
        }
        if (Object.keys(selected).length === 0 && min > 0 && options.length) selected[options[0].code] = min
        return { choicesCode: String(c.choicesCode ?? ''), name: c.name || '套餐搭配', min, max, options, selected }
      }).filter(r => r.options.length > 0)
      if (!rounds.length) {
        pushCart({ code: item.id, quantity: 1 }, item.name)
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
      const extras = (detail.customization_data?.customizations || [])
        .filter(g => !g.hide && Array.isArray(g.extra_list) && g.extra_list.length)
        .map(g => ({
          code: String(g.code || ''),
          name: g.name || g.code,
          must: !!g.must,
          list: g.extra_list.filter(e => !e.hide && e.code).map(e => ({ code: String(e.code), name: e.name || e.code, isDefault: !!e.is_default }))
        }))
        .filter(g => g.list.length && g.must)
      const selectedExtras = {}
      for (const g of extras) {
        const def = g.list.find(e => e.isDefault) || g.list[0]
        if (def) selectedExtras[g.code] = def.code
      }
      if (!skus.length && !extras.length) {
        const skuId = item.sku_id || ''
        if (!skuId) return toast('该饮品暂缺规格信息，请选择其他饮品')
        pushCart({ productId: item.id, skuId, num: 1 }, item.name)
        return
      }
      const defIdx = Math.max(0, skus.findIndex(s => s.skuId === item.sku_id))
      draft.value = { item, skus, skuIdx: defIdx, extras, selectedExtras }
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
        pushCart({ itemId: item.id, count: 1, skuCode }, item.name)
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
        return { id: String(r.id || ''), name: r.name || '套餐搭配', min, max, options, selected }
      }).filter(r => r.id && r.options.length > 0)
      if (!rounds.length) {
        pushCart({ linkId: item.id, count: 1 }, item.name)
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
      const comboProducts = []
      for (const [code, qty] of Object.entries(r.selected)) {
        if (!qty) continue
        comboProducts.push(qty > 1 ? { code, quantity: qty } : { code })
        const opt = r.options.find(o => o.code === code)
        labels.push((opt?.name || code) + (qty > 1 ? '×' + qty : ''))
      }
      if (comboProducts.length) comboItems.push({ choicesCode: r.choicesCode, comboProducts })
    }
    const goods = { code: d.item.id, quantity: 1 }
    if (comboItems.length) goods.comboItems = comboItems
    if (pushCart(goods, labels.join(' · '))) draft.value = null
    return
  }

  if (props.brand === 'starbucks') {
    const sku = d.skus[d.skuIdx]
    const skuId = sku?.skuId || d.item.sku_id || ''
    if (!skuId) return toast('请选择杯型规格')
    const goods = { productId: d.item.id, skuId, num: 1 }
    const addExtra = []
    const labels = [d.item.name]
    if (sku?.label) labels.push(sku.label)
    for (const g of d.extras) {
      const code = d.selectedExtras[g.code]
      if (g.must && !code) return toast('请选择' + g.name)
      if (code) {
        addExtra.push({ extra_sku: code, qty: '1' })
        const opt = g.list.find(e => e.code === code)
        if (opt) labels.push(opt.name)
      }
    }
    if (addExtra.length) goods.addExtra = addExtra
    if (pushCart(goods, labels.join(' · '))) draft.value = null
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
    if (pushCart(goods, labels.join(' · '))) draft.value = null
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
    if (pushCart(goods, labels.join(' · '))) draft.value = null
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
    uni.navigateTo({ url: './order?sn=' + encodeURIComponent(data.id) })
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
@import "../pages/dining/style.css";
.search { background:#fff; border:2rpx solid #e4e3db; border-radius:36rpx; padding:14rpx 24rpx; margin-bottom:20rpx; font-size:26rpx }
.spec { font-size:22rpx; margin-top:4rpx }
.line { display:flex; align-items:center; justify-content:space-between; gap:16rpx; padding:12rpx 0 }
.line button { margin:0; flex-shrink:0 }
.entry-label { flex:1; min-width:0; font-size:25rpx }
.more { margin:16rpx auto; background:#f3f3ec; border-radius:36rpx; font-size:26rpx }
.overlay { position:fixed; inset:0; z-index:5; display:flex; align-items:flex-end; background:#0006 }
.sheet { max-height:75vh; background:#fff; border-radius:24rpx 24rpx 0 0; padding:32rpx; box-sizing:border-box; padding-bottom:calc(32rpx + env(safe-area-inset-bottom)) }
.choice, input { margin:18rpx 0 }
.chips { display:flex; flex-wrap:wrap; gap:12rpx; margin-bottom:12rpx }
.chip { padding:10rpx 22rpx; border-radius:28rpx; background:#f3f3ec; font-size:24rpx; color:#202120 }
.chip.on { background:#202120; color:#d4fa20; font-weight:600 }
.actions { margin-top:24rpx }
.confirm, .submit-btn { background:#d4fa20; color:#202120; font-weight:650; border-radius:36rpx }
.cart-card { margin-top:24rpx }
</style>
