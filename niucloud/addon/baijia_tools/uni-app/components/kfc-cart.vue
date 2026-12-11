<template>
  <view class="split-root" :style="paneStyle">
    <view class="split-body" :style="paneStyle">
      <scroll-view scroll-y enhanced :show-scrollbar="false" class="cat-nav" :style="paneStyle">
        <view
          v-for="(cat, cIdx) in categories"
          :key="cat"
          :class="['cat-item', activeCat === cat && !activeQuery ? 'is-active' : '']"
          @click="selectCat(cat)"
        >
          <image class="cat-ico" :src="categoryIcon(cat, cIdx)" mode="aspectFit" />
          <text class="cat-name">{{ cat }}</text>
        </view>
      </scroll-view>

      <scroll-view scroll-y enhanced :show-scrollbar="false" :scroll-top="goodsScrollTop" class="goods-pane" :style="paneStyle">
        <view class="cat-head-row">
          <text class="cat-heading">{{ activeQuery ? `搜索「${activeQuery}」` : activeCat }}</text>
          <text v-if="activeQuery" class="clear-search" @click="emit('clear-search')">清除</text>
        </view>
        <view v-if="!displayed.length" class="empty-tip">暂无匹配餐品</view>
        <view v-else class="prod-grid">
          <view
            v-for="item in displayed.slice(0, limit)"
            :key="item.id"
            :class="['prod-card', !item.available ? 'is-off' : '']"
            @click="item.available && !busy && choose(item, true)"
          >
            <view>
              <view class="prod-media">
                <view class="prod-halo"></view>
                <image v-if="item.image" class="prod-img" :src="item.image" mode="aspectFit" lazy-load />
                <image v-else-if="brandIcon" class="prod-ph-ico" :src="`/addon/baijia_tools/static/design/${brandIcon}`" mode="aspectFit" />
                <text v-else class="prod-ph-txt">餐</text>
              </view>
              <text class="prod-name">{{ item.name }}</text>
              <text class="prod-sub">{{ cardSub(item) }}</text>
            </view>
            <view class="prod-foot">
              <view class="price-col">
                <view class="price-main">
                  <text class="price-sym">¥</text>
                  <text class="price-num">{{ formatYuan(item.price_fen) }}</text>
                </view>
                <text v-if="item.original_price_fen > item.price_fen" class="orig-price">原价 ¥{{ formatOrigYuan(item.original_price_fen) }}</text>
              </view>
              <view class="add-wrap" @click.stop>
                <text v-if="itemQty(item.id)" class="qty-dot">{{ itemQty(item.id) }}</text>
                <button
                  :class="['add-btn', !item.available ? 'is-off' : '']"
                  :disabled="busy || !item.available"
                  @click="choose(item, false)"
                >{{ item.available ? '+' : '售罄' }}</button>
              </view>
            </view>
          </view>
        </view>
        <button v-if="displayed.length > limit" class="more-btn" @click="limit += 40">加载更多（{{ displayed.length - limit }}）</button>
        <view class="bottom-spacer" />
      </scroll-view>
    </view>

    <!-- 全屏肯德基规格/套餐页（对齐 Moonvy 03 & 04） -->
    <view v-if="draft" class="full-sheet">
      <view class="fs-nav" :style="{ paddingTop: `${navTop}px` }">
        <view class="fs-nav-inner" :style="{ height: `${navHeight}px` }">
          <view class="fs-back" @click="closeDraft">
            <text class="nc-iconfont nc-icon-zuoV6xx fs-back-ico"></text>
          </view>
          <view class="fs-spacer"></view>
        </view>
      </view>
      <scroll-view scroll-y class="spec-scroll">
        <view class="spec-hero">
          <image v-if="draft.item.image" class="spec-hero-img" :src="draft.item.image" mode="aspectFit" />
          <view v-else class="spec-hero-ph">
            <image v-if="brandIcon" class="spec-hero-ico" :src="`/addon/baijia_tools/static/design/${brandIcon}`" mode="aspectFit" />
          </view>
        </view>
        <text class="spec-name">{{ draft.item.name }}</text>
        <text class="spec-brand">{{ brandName || '肯德基' }}</text>
        <text v-if="draft.desc" class="spec-desc">{{ draft.desc }}</text>

        <view v-if="draft.loading" class="spec-loading">
          <rabbit-loading text="正在加载规格选项…" :size="160" />
        </view>
        <view v-else-if="draft.loadError" class="spec-loading">
          <text class="spec-loading-txt">规格加载失败，请重试</text>
          <button class="spec-retry" @click="choose(draft.item, true)">重新加载</button>
        </view>
        <template v-else>
        <view v-if="children.length" class="spec-group">
          <view class="spec-ghead">
            <text class="spec-gtitle">规格</text>
            <text class="spec-gsub">(必选)</text>
          </view>
          <view class="chip-grid">
            <view
              v-for="(c, idx) in children"
              :key="c.linkId"
              :class="['chip-pill', childrenWide ? 'is-wide' : '', draft.child === idx ? 'on' : '']"
              @click="selectChild(idx)"
            >{{ c.label }}</view>
          </view>
        </view>

        <view v-if="groups.length && allGroupsFixed" class="spec-group">
          <view class="spec-ghead"><text class="spec-gtitle">已包含</text></view>
          <view v-for="group in groups" :key="group._key">
            <view v-for="option in fixedOptions(group)" :key="option.linkId" class="inc-row">
              <view class="inc-left">
                <view class="inc-thumb">
                  <image v-if="option.imageUrl" :src="option.imageUrl" mode="aspectFit" />
                  <view v-else class="inc-thumb-dot" />
                </view>
                <text class="inc-name">{{ option.showNameCn || option.menuCn }}</text>
              </view>
              <text class="inc-qty">×{{ (count(group, option) || Number(group.minItemCount) || 1) * draft.qty }}</text>
            </view>
          </view>
        </view>

        <template v-else>
          <view v-for="group in groups" :key="group._key" class="spec-group">
            <view class="spec-ghead">
              <text class="spec-gtitle">{{ isFixedGroup(group) ? '已包含' : (group.roundNameCn || '套餐搭配') }}</text>
              <text v-if="!isFixedGroup(group)" class="spec-gsub">（每份选 {{ group.minItemCount }}–{{ group.itemCount }} 份{{ draft.qty > 1 ? `，当前 ×${draft.qty} 份` : '' }}）</text>
            </view>
            <view v-for="option in (isFixedGroup(group) ? fixedOptions(group) : group.condimentItemList)" :key="option.linkId" class="inc-row">
              <view class="inc-left">
                <view class="inc-thumb">
                  <image v-if="option.imageUrl" :src="option.imageUrl" mode="aspectFit" />
                  <view v-else class="inc-thumb-dot" />
                </view>
                <text class="inc-name">{{ option.showNameCn || option.menuCn }}</text>
              </view>
              <text v-if="isFixedGroup(group)" class="inc-qty">×{{ (count(group, option) || Number(group.minItemCount) || 1) * draft.qty }}</text>
              <view v-else class="stepper">
                <view :class="['step-circ minus', !count(group, option) ? 'is-dis' : '']" @click="change(group, option, -1)">−</view>
                <text class="step-val">{{ count(group, option) }}</text>
                <view :class="['step-circ plus', Number(option.disabledStatus) === 1 ? 'is-dis' : '']" @click="Number(option.disabledStatus) !== 1 && change(group, option, 1)">+</view>
              </view>
            </view>
          </view>
        </template>
        </template>
        <view style="height: 48rpx;" />
      </scroll-view>

      <view class="spec-foot">
        <view class="spec-price-row">
          <view class="spec-price-wrap">
            <text class="spec-price">¥{{ formatYuan((draft.item.price_fen || 0) * draft.qty) }}</text>
            <text v-if="children.length > 1" class="spec-price-tag">起</text>
          </view>
          <view class="stepper">
            <view :class="['step-circ minus', draft.qty <= 1 ? 'is-dis' : '']" @click="stepDraftQty(-1)">−</view>
            <text class="step-val">{{ draft.qty }}</text>
            <view class="step-circ plus" @click="stepDraftQty(1)">+</view>
          </view>
        </view>
        <view class="spec-actions">
          <button class="spec-reset" :disabled="draft.loading" @click="resetDraft">恢复默认</button>
          <button :class="['spec-add', draft.loading || draft.loadError ? 'is-disabled' : '']" :disabled="draft.loading || draft.loadError" @click="add">{{ draft.loading ? '加载规格中…' : '加入购物车' }}</button>
        </view>
      </view>
    </view>

    <!-- 已选商品半屏抽屉（对齐 Moonvy 02_cart） -->
    <view v-if="showCart && cart.length" class="cart-overlay">
      <view class="cart-backdrop" @click="showCart = false" @touchmove.stop.prevent></view>
      <view class="cart-drawer" @click.stop>
        <view class="cd-head">
          <text class="cd-title">餐品详情</text>
          <view class="cd-clear" @click="clearCart">
            <text class="nc-iconfont nc-icon-a-shanchu-fanggai2V6xx-36 cd-clear-ico"></text>
            <text>清空</text>
          </view>
        </view>
        <scroll-view scroll-y class="cd-scroll">
          <view v-for="(entry, i) in cart" :key="entry.key" class="cd-row">
            <view class="cd-img">
              <image v-if="entry.image" :src="entry.image" mode="aspectFit" />
              <image v-else-if="brandIcon" :src="`/addon/baijia_tools/static/design/${brandIcon}`" mode="aspectFit" style="width:64rpx;height:64rpx;" />
            </view>
            <view class="cd-info">
              <view>
                <text class="cd-name">{{ entry.title }}</text>
                <text v-if="entry.parts.length" class="cd-sub">{{ entry.parts.join(' · ') }}</text>
              </view>
              <view class="cd-foot">
                <text class="cd-price">¥{{ formatYuan(entry.priceFen * entry.goods.quantity) }}</text>
                <view class="stepper">
                  <view class="step-circ minus" @click="stepCart(i, -1)">−</view>
                  <text class="step-val">{{ entry.goods.quantity }}</text>
                  <view class="step-circ plus" @click="stepCart(i, 1)">+</view>
                </view>
              </view>
            </view>
          </view>
        </scroll-view>
      </view>
    </view>

    <!-- 底部悬浮黑色胶囊购物车条 -->
    <view v-if="cart.length && !draft && !showConfirm" class="cart-bar">
      <view class="cart-left" @click="showCart = !showCart">
        <view class="bag-badge">
          <text class="nc-iconfont nc-icon-gouwudaiV6xx1 bag-ico"></text>
          <text class="bag-num">{{ totalCount }}</text>
        </view>
        <view class="cart-vdiv"></view>
        <view class="cart-total">
          <text class="cart-yuan">¥{{ formatYuan(estTotalFen) }}</text>
          <text v-if="estOrigFen > estTotalFen" class="cart-orig">¥{{ formatYuan(estOrigFen) }}</text>
          <text v-else class="cart-tip">以门店核价为准</text>
        </view>
      </view>
      <button class="dock-go" :disabled="busy" @click="openConfirm">
        <text>选好了</text>
        <text class="dock-arr">›</text>
      </button>
    </view>

    <!-- 全屏确认订单页（对齐 Moonvy 01_confirm_order） -->
    <view v-if="showConfirm && cart.length" class="confirm-sheet">
      <view class="co-head" :style="{ paddingTop: `${navTop}px` }">
        <view class="co-nav" :style="{ height: `${navHeight}px` }">
          <view class="fs-back" @click="showConfirm = false">
            <text class="nc-iconfont nc-icon-zuoV6xx fs-back-ico"></text>
          </view>
          <text class="fs-title">确认订单</text>
          <view class="fs-spacer"></view>
        </view>
        <view class="co-store">
          <view class="co-store-row">
            <image class="co-pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
            <text class="co-store-name">{{ storeName || '已选门店' }}</text>
          </view>
          <text v-if="storeAddress" class="co-store-addr">{{ storeAddress }}</text>
        </view>
      </view>

      <scroll-view scroll-y class="co-body">
        <view class="co-field">
          <text class="co-label">就餐方式</text>
          <view class="co-mode-val" @click="pickDineMode">
            <text class="nc-iconfont nc-icon-gouwudaiV6xx1 co-mode-ico"></text>
            <text>{{ dineMode === 'dine' ? '店内堂食' : '打包带走' }}</text>
            <text class="co-mode-arr">›</text>
          </view>
        </view>

        <view class="co-field">
          <text class="co-label">联系方式</text>
          <view class="co-phone-right">
            <input v-model="phone" class="co-phone-in" type="number" maxlength="11" placeholder="用于生成订单" placeholder-style="color:#b0b2ac;" />
            <button v-if="!phone && privacyReady" class="wx-mini-btn" open-type="getPhoneNumber" @getphonenumber="onGetWechatPhone">微信获取</button>
            <button v-else-if="!phone" class="wx-mini-btn" @click="emit('need-privacy')">微信获取</button>
          </view>
        </view>

        <view class="co-sec-title">餐品详情</view>
        <view v-for="(entry, i) in cart" :key="entry.key" class="co-item">
          <view class="co-item-img">
            <image v-if="entry.image" :src="entry.image" mode="aspectFit" />
            <image v-else-if="brandIcon" :src="`/addon/baijia_tools/static/design/${brandIcon}`" mode="aspectFit" style="width:64rpx;height:64rpx;" />
          </view>
          <view class="co-item-info">
            <view class="co-item-top">
              <text class="co-item-name">{{ entry.title }}</text>
              <view class="stepper">
                <view class="step-circ minus" @click="stepCart(i, -1)">−</view>
                <text class="step-val">{{ entry.goods.quantity }}</text>
                <view class="step-circ plus" @click="stepCart(i, 1)">+</view>
              </view>
            </view>
            <view v-if="entry.parts.length" class="co-parts">
              <text v-for="(part, pIdx) in entry.parts" :key="pIdx" class="co-part">{{ formatPartLine(part, entry.goods.quantity) }}</text>
            </view>
          </view>
        </view>

        <view class="co-summary">
          <view v-if="estOrigFen > estTotalFen" class="co-sum-row">
            <text>原价</text>
            <text class="co-sum-val co-sum-orig">¥{{ formatYuan(estOrigFen) }}</text>
          </view>
          <view v-if="savedFen > 0" class="co-sum-row">
            <text>本单已省</text>
            <text class="co-sum-save">-¥{{ formatYuan(savedFen) }}</text>
          </view>
          <view class="co-sum-row">
            <text>折扣价</text>
            <text class="co-sum-val co-sum-final">¥{{ formatYuan(estTotalFen) }}</text>
          </view>
        </view>
        <view class="co-note">提前 3–10 分钟下单，提交后按门店实时价格核价并拉起微信支付；出餐失败自动原路退款，已出取餐码不支持自助退换。</view>
        <view class="co-spacer" />
      </scroll-view>

      <view class="co-foot-wrap">
        <view class="co-pill">
          <view class="co-pill-left">
            <text class="co-pill-price">¥{{ formatYuan(estTotalFen) }}</text>
            <text v-if="savedFen > 0" class="co-pill-save">已省 ¥{{ formatYuan(savedFen) }}</text>
          </view>
          <view class="co-pill-div"></view>
          <button class="submit-btn" :disabled="busy" @click="checkout">{{ busy ? '核价中…' : '提交订单' }}</button>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import request from '@/utils/request'
import { bindMobile } from '@/app/api/member'
import { explainPhoneError } from '../lib/wechat-phone.mjs'
import { categoryIcon, formatYuan, formatOrigYuan, localizeDiningText } from '../lib/dining-ui.mjs'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const props = defineProps({
  source: String,
  items: Array,
  city: String,
  store: String,
  storeName: String,
  storeAddress: String,
  brandName: String,
  brandIcon: String,
  searchKeyword: { type: String, default: '' },
  navTop: { type: Number, default: 44 },
  navHeight: { type: Number, default: 44 },
  paneHeight: { type: Number, default: 0 },
  privacyReady: { type: Boolean, default: false },
})
const paneStyle = computed(() => (props.paneHeight > 0 ? { height: `${props.paneHeight}px` } : {}))
const emit = defineEmits(['need-privacy', 'clear-search'])
const privacyProxy = { value: { openForPhone: () => emit('need-privacy'), proactive: () => emit('need-privacy') } }
const member = useMemberStore()
const busy = ref(false)
const limit = ref(40)
const draft = ref(null)
const cart = ref([])
const showCart = ref(false)
const showConfirm = ref(false)
const phone = ref(member.info?.mobile || '')
watch(() => member.info?.mobile, m => { if (m && !phone.value) phone.value = m })
const toast = title => uni.showToast({ title, icon: 'none' })
const activeQuery = computed(() => String(props.searchKeyword || '').trim())

async function onGetWechatPhone(e) {
  const err = explainPhoneError(e.detail, privacyProxy, true)
  if (err) {
    if (e?.detail?.errno === 112 || !err.includes('请先同意隐私')) toast(err)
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
const goodsScrollTop = ref(0)
watch(categories, list => {
  if (!list.includes(activeCat.value)) activeCat.value = list[0] || '全部餐品'
}, { immediate: true })

function selectCat(cat) {
  vibrate()
  if (activeQuery.value) emit('clear-search')
  activeCat.value = cat
  limit.value = 40
  goodsScrollTop.value = goodsScrollTop.value === 0 ? 1 : 0
  nextTick(() => { goodsScrollTop.value = 0 })
}

const displayed = computed(() => {
  const q = activeQuery.value
  if (q) return (props.items || []).filter(i => (i.name + ' ' + (i.spec || '')).includes(q))
  return (props.items || []).filter(i => ((i.spec || '').trim() || '全部餐品') === activeCat.value)
})

function cardSub(item) {
  if (item.desc) return item.desc
  if (item.original_price_fen > item.price_fen) {
    const save = ((item.original_price_fen - item.price_fen) / 100).toFixed(2).replace(/\.00$/, '')
    return `限时特价 · 立减 ${save} 元`
  }
  return '到店自取 · 现点现做'
}

function formatPartLine(part, mult = 1) {
  const mQty = Math.max(1, Number(mult) || 1)
  if (/×\d+$/.test(part)) {
    const m = part.match(/^(.*?)\s*×(\d+)$/)
    return m ? `×${Number(m[2]) * mQty} ${m[1].trim()}` : part
  }
  return `×${mQty} ${part}`
}

const itemQty = id => cart.value.filter(e => e.goods.linkId === id).reduce((s, e) => s + (e.goods.quantity || 1), 0)
const totalCount = computed(() => cart.value.reduce((s, e) => s + (e.goods.quantity || 1), 0))
const estTotalFen = computed(() => cart.value.reduce((s, e) => s + (e.goods.quantity || 1) * (e.priceFen || 0), 0))
const estOrigFen = computed(() => cart.value.reduce((s, e) => s + (e.goods.quantity || 1) * Math.max(e.origPriceFen || 0, e.priceFen || 0), 0))
const savedFen = computed(() => Math.max(0, estOrigFen.value - estTotalFen.value))

function vibrate() {
  try { uni.vibrateShort({ type: 'light', fail: () => {} }) } catch {}
}

const detailCache = new Map()
let chooseSeq = 0
watch(() => props.store, () => detailCache.clear())

function closeDraft() {
  chooseSeq++
  draft.value = null
}
function stepDraftQty(delta) {
  if (!draft.value) return
  const next = draft.value.qty + delta
  if (next < 1 || next > 99) return
  vibrate()
  draft.value.qty = next
}

const children = computed(() => (draft.value?.detail.groupItemList || []).filter(o => !Number(o.disabledStatus)).map(o => ({ ...o, label: localizeDiningText(o.showNameCn || o.nameCn || o.menuCn || o.name || o.linkId) })))
const childrenWide = computed(() => children.value.length <= 2 || children.value.some(c => c.label.length > 6))
const variant = computed(() => children.value[draft.value?.child])
const roots = computed(() => variant.value?.condimentRoundList || draft.value?.detail.condimentRoundList || [])
const count = (g, o) => draft.value?.choices[g._key]?.[o.linkId] || 0
function tagRounds(rounds, prefix = 'r') {
  if (!Array.isArray(rounds)) return
  rounds.forEach((g, idx) => {
    if (!g || typeof g !== 'object') return
    const key = `${prefix}_${idx}`
    g._key = key
    for (const o of g.condimentItemList || []) {
      if (o?.modifyRoundList?.length) tagRounds(o.modifyRoundList, `${key}_${o.linkId}`)
    }
  })
}
const fixedOptions = (g) => {
  const enabled = (g.condimentItemList || []).filter(o => !Number(o.disabledStatus))
  return enabled.length ? enabled : (g.condimentItemList || [])
}
function isFixedGroup(g) {
  const enabled = (g.condimentItemList || []).filter(o => !Number(o.disabledStatus))
  const min = Number(g.minItemCount) || 0
  const max = Number(g.itemCount) || 0
  return enabled.length === 1 && min > 0 && min === max
}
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
const allGroupsFixed = computed(() => groups.value.length > 0 && groups.value.every(isFixedGroup))
function defaults(rounds) {
  for (const g of rounds) {
    const selected = {}
    const enabled = (g.condimentItemList || []).filter(o => !Number(o.disabledStatus))
    const min = Math.max(0, Number(g.minItemCount) || 0)
    const max = Math.max(min, Number(g.itemCount) || 0)
    let total = 0
    for (const o of enabled) {
      if (Number(o.defaultSelected)) {
        const q = Math.max(1, Number(o.quantity) || 1)
        const take = max > 0 ? Math.min(q, max - total) : q
        if (take > 0) {
          selected[o.linkId] = take
          total += take
          defaults(o.modifyRoundList || [])
        }
      }
    }
    // Auto-fill required minItemCount when upstream omits defaultSelected (common on fixed 已包含 rounds)
    if (total < min && enabled.length) {
      for (const o of enabled) {
        if (total >= min) break
        if (selected[o.linkId]) continue
        const need = min - total
        const take = enabled.length === 1 ? need : 1
        selected[o.linkId] = take
        total += take
        defaults(o.modifyRoundList || [])
      }
      if (total < min) {
        const first = enabled[0]
        selected[first.linkId] = (selected[first.linkId] || 0) + (min - total)
      }
    }
    draft.value.choices[g._key] = selected
  }
}
function chooseChild(i) {
  draft.value.child = i
  draft.value.choices = {}
  defaults(roots.value)
}
function selectChild(i) {
  vibrate()
  chooseChild(i)
}
function resetDraft() {
  if (!draft.value || draft.value.loading) return
  vibrate()
  draft.value.qty = 1
  chooseChild(0)
  toast('已恢复默认')
}
function change(g, o, delta) {
  vibrate()
  const current = draft.value.choices[g._key] ||= {}
  const total = Object.values(current).reduce((s, n) => s + n, 0)
  if (delta > 0 && total >= Number(g.itemCount)) {
    if (Number(g.itemCount) !== 1) return toast('已达本组份数上限')
    for (const id of Object.keys(current)) delete current[id]
  }
  if (delta > 0 && !count(g, o)) defaults(o.modifyRoundList || [])
  current[o.linkId] = Math.max(0, count(g, o) + delta)
}
function applyKfcDetail(item, rawData, forceOpen) {
  const data = JSON.parse(JSON.stringify(rawData))
  const desc = String(data.descCn || data.description || data.desc || '').trim()
  tagRounds(data.condimentRoundList, 'root')
  ;(data.groupItemList || []).forEach((c, ci) => tagRounds(c?.condimentRoundList, `child${ci}`))
  draft.value = { item, detail: data, desc, qty: draft.value?.item?.id === item.id ? (draft.value.qty || 1) : 1, loading: false, loadError: false, choices: {}, child: 0 }
  chooseChild(0)
  if (!forceOpen && !children.value.length && !groups.value.length && String(data.menuFlag) !== '3') {
    if (!add()) draft.value = null
  }
}
async function choose(item, forceOpen = false) {
  if (!member.token) return useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/dining/menu', param: { brand: 'kfc', source: props.source, city: props.city, store: props.store } })
  vibrate()
  const cacheKey = `${props.store}:${item.id}`
  const cached = detailCache.get(cacheKey)
  if (cached) {
    applyKfcDetail(item, cached, forceOpen)
    return
  }
  const seq = ++chooseSeq
  // Open spec sheet immediately at 0ms so user sees hero/title/price while options load
  draft.value = { item, detail: {}, desc: '', qty: 1, loading: true, loadError: false, choices: {}, child: 0 }
  try {
    const { data } = await request.get('baijia_tools/native/kfc-item', { store: props.store, source: props.source, item: item.id })
    if (seq !== chooseSeq || !draft.value) return
    if (!data || String(data.linkId) !== item.id) {
      draft.value = null
      return toast('餐品已更新，请刷新')
    }
    detailCache.set(cacheKey, data)
    applyKfcDetail(item, data, forceOpen)
  } catch {
    if (seq === chooseSeq && draft.value) {
      draft.value.loading = false
      draft.value.loadError = true
    }
  }
}
function add() {
  if (!draft.value || draft.value.loading || draft.value.loadError) return false
  const { item, detail, qty } = draft.value
  const goods = { linkId: item.id, quantity: 1, condimentItems: [] }
  const parts = []
  if (String(detail.menuFlag) === '3' && !variant.value) return toast('暂无可选规格'), false
  if (variant.value) { goods.childLinkId = String(variant.value.linkId); parts.push(variant.value.label) }
  for (const g of groups.value) {
    let total = 0
    const cid = String(g.condimentLinkId || '').trim()
    for (const o of g.condimentItemList || []) {
      const n = count(g, o)
      if (!n) continue
      total += n
      // Fixed 已包含 rounds have empty condimentLinkId and are built into the combo; only send real condiment choices.
      if (cid) goods.condimentItems.push({ condimentLinkId: cid, linkId: String(o.linkId), quantity: n })
      parts.push((o.showNameCn || o.menuCn) + '×' + n)
    }
    // Only validate selectable rounds (non-empty condimentLinkId); display-only 已包含 rounds never block cart.
    if (cid && (total < Number(g.minItemCount || 0) || total > Number(g.itemCount || 99))) return toast('请核对' + (g.roundNameCn || '套餐搭配')), false
  }
  const key = JSON.stringify(goods)
  const existing = cart.value.find(i => i.key === key)
  if (existing && existing.goods.quantity + qty <= 99) {
    existing.goods.quantity += qty
    vibrate()
    toast('已加入购物车')
  } else if (!existing && cart.value.length < 20) {
    cart.value.push({
      key,
      goods: { ...goods, quantity: qty },
      title: item.name,
      image: item.image || '',
      parts,
      priceFen: item.price_fen || 0,
      origPriceFen: item.original_price_fen || item.price_fen || 0,
    })
    vibrate()
    toast('已加入购物车')
  } else return toast('餐品数量已达上限'), false
  draft.value = null
  return true
}
function stepCart(i, delta) {
  vibrate()
  const next = (cart.value[i].goods.quantity || 1) + delta
  if (next > 99) return
  if (next <= 0) cart.value.splice(i, 1)
  else cart.value[i].goods.quantity = next
  if (!cart.value.length) {
    showCart.value = false
    showConfirm.value = false
  }
}
function clearCart() {
  cart.value = []
  showCart.value = false
  showConfirm.value = false
}
function openConfirm() {
  showCart.value = false
  showConfirm.value = true
}
const dineMode = ref('pack')
function pickDineMode() {
  uni.showActionSheet({
    itemList: ['店内堂食', '打包带走'],
    success: ({ tapIndex }) => { dineMode.value = tapIndex === 0 ? 'dine' : 'pack' }
  })
}
let last = '', requestKey = ''
async function checkout() {
  if (busy.value) return
  if (!/^1\d{10}$/.test(phone.value)) return toast('请输入11位取餐手机号')
  const args = { source: props.source, city: props.city, store: props.store, phone: phone.value, goods: cart.value.map(i => i.goods), dine: dineMode.value }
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
    showConfirm.value = false
    uni.navigateTo({ url: './order?sn=' + encodeURIComponent(data.id) })
  } finally { busy.value = false }
}

defineExpose({ onGetWechatPhone })
</script>

<style scoped>
@import "../styles/dining-flow.css";
</style>
