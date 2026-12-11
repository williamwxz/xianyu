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

    <!-- 全屏商品/套餐/饮品规格页（对齐 Moonvy 03 & 04） -->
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
        <text class="spec-brand">{{ brandName || '在线点餐' }}</text>
        <text v-if="draft.desc" class="spec-desc">{{ draft.desc }}</text>

        <view v-if="draft.loading" class="spec-loading">
          <rabbit-loading text="正在加载规格选项…" :size="160" />
        </view>
        <view v-else-if="draft.loadError" class="spec-loading">
          <text class="spec-loading-txt">规格加载失败，请重试</text>
          <button class="spec-retry" @click="choose(draft.item, true)">重新加载</button>
        </view>
        <!-- 星巴克规格（按杯型 / 温度分组，非二维则回退扁平胶囊） -->
        <template v-else-if="brand === 'starbucks' && draft.skus.length">
          <template v-if="draft.specGroups?.length">
            <view v-for="group in draft.specGroups" :key="group.key" class="spec-group">
              <view class="spec-ghead">
                <text class="spec-gtitle">{{ group.name }}</text>
                <text class="spec-gsub">(必选)</text>
              </view>
              <view class="chip-grid">
                <view
                  v-for="opt in group.options"
                  :key="opt.code"
                  :class="['chip-pill', isWideChipGroup(group.options.map(x => x.label)) ? 'is-wide' : '', draft.selectedSpecs[group.key] === opt.code ? 'on' : '']"
                  @click="pickSpec(group.key, opt.code)"
                >{{ opt.label }}</view>
              </view>
            </view>
          </template>
          <view v-else class="spec-group">
            <view class="spec-ghead">
              <text class="spec-gtitle">杯型 / 温度</text>
              <text class="spec-gsub">(必选)</text>
            </view>
            <view class="chip-grid">
              <view
                v-for="(s, idx) in draft.skus"
                :key="s.skuId"
                :class="['chip-pill', isWideChipGroup(draft.skus.map(x => x.label)) ? 'is-wide' : '', draft.skuIdx === idx ? 'on' : '']"
                @click="pickSku(idx)"
              >{{ s.label }}</view>
            </view>
          </view>
        </template>

        <!-- 奈雪规格（按杯型 / 甜度 / 温度分组，对齐 Moonvy 03_nayuki_spec） -->
        <template v-else-if="brand === 'nayuki'">
          <template v-if="draft.specGroups?.length">
            <view v-for="group in draft.specGroups" :key="group.key" class="spec-group">
              <view class="spec-ghead">
                <text class="spec-gtitle">{{ group.name }}</text>
                <text class="spec-gsub">(必选)</text>
              </view>
              <view class="chip-grid">
                <view
                  v-for="opt in group.options"
                  :key="opt.code"
                  :class="['chip-pill', isWideChipGroup(group.options.map(x => x.label)) ? 'is-wide' : '', draft.selectedSpecs[group.key] === opt.code ? 'on' : '']"
                  @click="pickSpec(group.key, opt.code)"
                >{{ opt.label }}</view>
              </view>
            </view>
          </template>
          <view v-else-if="draft.skus.length" class="spec-group">
            <view class="spec-ghead">
              <text class="spec-gtitle">杯型</text>
              <text class="spec-gsub">(必选)</text>
            </view>
            <view class="chip-grid">
              <view
                v-for="(s, idx) in draft.skus"
                :key="s.skuCode"
                :class="['chip-pill', isWideChipGroup(draft.skus.map(x => x.label)) ? 'is-wide' : '', draft.skuIdx === idx ? 'on' : '']"
                @click="pickSku(idx)"
              >{{ s.label }}</view>
            </view>
          </view>
          <view v-for="attr in draft.attrs" :key="attr.key" class="spec-group">
            <view class="spec-ghead">
              <text class="spec-gtitle">{{ attr.name }}</text>
              <text class="spec-gsub">(必选)</text>
            </view>
            <view class="chip-grid">
              <view
                v-for="v in attr.values"
                :key="v.code"
                :class="['chip-pill', isWideChipGroup(attr.values.map(x => x.value)) ? 'is-wide' : '', draft.selectedAttrs[attr.key] === v.code ? 'on' : '']"
                @click="pickAttr(attr.key, v.code)"
              >{{ v.value }}</view>
            </view>
          </view>
        </template>

        <!-- 麦当劳套餐规格 -->
        <template v-else-if="brand === 'mcdonalds' && draft.rounds?.length">
          <view v-if="allRoundsFixed" class="spec-group">
            <view class="spec-ghead"><text class="spec-gtitle">已包含</text></view>
            <view v-for="(round, rIdx) in draft.rounds" :key="rIdx">
              <view v-for="opt in round.options" :key="opt.code" class="inc-row">
                <view class="inc-left">
                  <view class="inc-thumb">
                    <image v-if="opt.image" :src="opt.image" mode="aspectFit" />
                    <view v-else class="inc-thumb-dot" />
                  </view>
                  <text class="inc-name">{{ opt.name }}</text>
                </view>
                <text class="inc-qty">×{{ (roundCount(rIdx, opt.code) || round.min || 1) * draft.qty }}</text>
              </view>
            </view>
          </view>
          <template v-else>
            <view v-for="(round, rIdx) in draft.rounds" :key="rIdx" class="spec-group">
              <view class="spec-ghead">
                <text class="spec-gtitle">{{ round.fixed ? '已包含' : round.name }}</text>
                <text v-if="!round.fixed" class="spec-gsub">（每份选 {{ round.min }}–{{ round.max }} 份{{ draft.qty > 1 ? `，当前 ×${draft.qty} 份` : '' }}）</text>
              </view>
              <view v-for="opt in round.options" :key="opt.code" class="inc-row">
                <view class="inc-left">
                  <view class="inc-thumb">
                    <image v-if="opt.image" :src="opt.image" mode="aspectFit" />
                    <view v-else class="inc-thumb-dot" />
                  </view>
                  <text class="inc-name">{{ opt.name }}</text>
                </view>
                <text v-if="round.fixed" class="inc-qty">×{{ (roundCount(rIdx, opt.code) || round.min || 1) * draft.qty }}</text>
                <view v-else class="stepper">
                  <view :class="['step-circ minus', !roundCount(rIdx, opt.code) ? 'is-dis' : '']" @click="changeRound(rIdx, opt.code, -1)">−</view>
                  <text class="step-val">{{ roundCount(rIdx, opt.code) }}</text>
                  <view class="step-circ plus" @click="changeRound(rIdx, opt.code, 1)">+</view>
                </view>
              </view>
            </view>
          </template>
        </template>

        <!-- 必胜客套餐规格 -->
        <template v-else-if="brand === 'pizzahut' && draft.rounds?.length">
          <view v-for="(round, rIdx) in draft.rounds" :key="round.id || rIdx" class="spec-group">
            <view class="spec-ghead">
              <text class="spec-gtitle">{{ round.fixed ? '已包含' : round.name }}</text>
              <text v-if="!round.fixed" class="spec-gsub">（每份选 {{ round.min }}–{{ round.max }} 份{{ draft.qty > 1 ? `，当前 ×${draft.qty} 份` : '' }}）</text>
            </view>
            <view v-for="opt in round.options" :key="opt.id" class="inc-row">
              <view class="inc-left">
                <view class="inc-thumb">
                  <image v-if="opt.image" :src="opt.image" mode="aspectFit" />
                  <view v-else class="inc-thumb-dot" />
                </view>
                <text class="inc-name">{{ opt.name }}</text>
              </view>
              <text v-if="round.fixed" class="inc-qty">×{{ (roundCount(rIdx, opt.id) || round.min || 1) * draft.qty }}</text>
              <view v-else class="stepper">
                <view :class="['step-circ minus', !roundCount(rIdx, opt.id) ? 'is-dis' : '']" @click="changeRound(rIdx, opt.id, -1)">−</view>
                <text class="step-val">{{ roundCount(rIdx, opt.id) }}</text>
                <view :class="['step-circ plus', opt.disabled ? 'is-dis' : '']" @click="!opt.disabled && changeRound(rIdx, opt.id, 1)">+</view>
              </view>
            </view>
          </view>
        </template>
        <view style="height: 48rpx;" />
      </scroll-view>

      <view class="spec-foot">
        <view class="spec-price-row">
          <view class="spec-price-wrap">
            <text class="spec-price">¥{{ formatYuan(draftUnitPriceFen * draft.qty) }}</text>
            <text v-if="draftPriceEstimated" class="spec-price-tag">起</text>
          </view>
          <view class="stepper">
            <view :class="['step-circ minus', draft.qty <= 1 ? 'is-dis' : '']" @click="stepDraftQty(-1)">−</view>
            <text class="step-val">{{ draft.qty }}</text>
            <view class="step-circ plus" @click="stepDraftQty(1)">+</view>
          </view>
        </view>
        <view class="spec-actions">
          <button class="spec-reset" :disabled="draft.loading" @click="resetDraft">恢复默认</button>
          <button :class="['spec-add', draft.loading || draft.loadError ? 'is-disabled' : '']" :disabled="draft.loading || draft.loadError" @click="confirmDraft">{{ draft.loading ? '加载规格中…' : '加入购物车' }}</button>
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
                <text class="cd-price">¥{{ formatYuan(entry.priceFen * entryQty(entry)) }}</text>
                <view class="stepper">
                  <view class="step-circ minus" @click="stepCart(i, -1)">−</view>
                  <text class="step-val">{{ entryQty(entry) }}</text>
                  <view class="step-circ plus" @click="stepCart(i, 1)">+</view>
                </view>
              </view>
            </view>
          </view>
        </scroll-view>
      </view>
    </view>

    <!-- 底部悬浮黑色胶囊购物车条（对齐 Moonvy 02_cart） -->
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
            <text>{{ brand === 'starbucks' ? '到店自取' : (dineMode === 'dine' ? '店内堂食' : '打包带走') }}</text>
            <text v-if="brand !== 'starbucks'" class="co-mode-arr">›</text>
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
                <text class="step-val">{{ entryQty(entry) }}</text>
                <view class="step-circ plus" @click="stepCart(i, 1)">+</view>
              </view>
            </view>
            <view v-if="entry.parts.length" class="co-parts">
              <text v-for="(part, pIdx) in entry.parts" :key="pIdx" class="co-part">{{ formatPartLine(part, entryQty(entry)) }}</text>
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
import { categoryIcon, formatYuan, formatOrigYuan, localizeDiningText, buildStarbucksSpecGroups, buildNayukiSpecGroups, resolveSkuBySpecs } from '../lib/dining-ui.mjs'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const props = defineProps({
  brand: String,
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

function isWideChipGroup(labels) {
  if (!Array.isArray(labels) || !labels.length) return false
  return labels.length <= 2 || labels.some(l => String(l || '').length > 6)
}

function formatPartLine(part, mult = 1) {
  const mQty = Math.max(1, Number(mult) || 1)
  if (/×\d+$/.test(part)) {
    const m = part.match(/^(.*?)\s*×(\d+)$/)
    return m ? `×${Number(m[2]) * mQty} ${m[1].trim()}` : part
  }
  return `×${mQty} ${part}`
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
const estOrigFen = computed(() => cart.value.reduce((s, e) => s + entryQty(e) * Math.max(e.origPriceFen || 0, e.priceFen || 0), 0))
const savedFen = computed(() => Math.max(0, estOrigFen.value - estTotalFen.value))
const allRoundsFixed = computed(() => Boolean(draft.value?.rounds?.length) && draft.value.rounds.every(r => r.fixed))

function parseSkuPriceFen(sku) {
  if (!sku || typeof sku !== 'object') return null
  if (sku.price_fen != null && sku.price_fen !== '') {
    const fen = Number(sku.price_fen)
    if (Number.isFinite(fen) && fen > 0) return Math.round(fen)
  }
  const rawYuan = sku.salePrice ?? sku.amount ?? sku.discountPrice ?? sku.price
  if (rawYuan == null || rawYuan === '') return null
  const yuan = Number(rawYuan)
  if (!Number.isFinite(yuan) || yuan <= 0) return null
  return Math.round(yuan * 100)
}

const draftSelectedSku = computed(() => {
  const d = draft.value
  if (!d || !Array.isArray(d.skus) || !d.skus.length) return null
  return d.skus[d.skuIdx] || d.skus[0] || null
})
const draftUnitPriceFen = computed(() => {
  const d = draft.value
  if (!d) return 0
  const base = d.item?.price_fen || 0
  return draftSelectedSku.value?.priceFen || base
})
const draftPriceEstimated = computed(() => {
  const d = draft.value
  if (!d || !Array.isArray(d.skus) || d.skus.length <= 1) return false
  return !draftSelectedSku.value?.priceFen
})

function vibrate() {
  try { uni.vibrateShort({ type: 'light', fail: () => {} }) } catch {}
}

const detailCache = new Map()
let chooseSeq = 0
watch(() => `${props.brand}:${props.store}`, () => detailCache.clear())

function closeDraft() {
  chooseSeq++
  draft.value = null
}
function pickSku(idx) {
  if (!draft.value) return
  vibrate()
  draft.value.skuIdx = idx
}
function pickSpec(groupKey, optCode) {
  if (!draft.value || !Array.isArray(draft.value.skus)) return
  vibrate()
  const { skuIdx, syncedSpecs } = resolveSkuBySpecs(draft.value.skus, draft.value.selectedSpecs, groupKey, optCode)
  draft.value.skuIdx = skuIdx
  draft.value.selectedSpecs = syncedSpecs
}
function pickAttr(key, code) {
  if (!draft.value) return
  vibrate()
  draft.value.selectedAttrs[key] = code
}
function stepDraftQty(delta) {
  if (!draft.value) return
  const next = draft.value.qty + delta
  if (next < 1 || next > 99) return
  vibrate()
  draft.value.qty = next
}

function pushCart(goods, item, parts = [], addQty = 1) {
  const k = qtyKey()
  const base = { ...goods, [k]: 1 }
  const key = JSON.stringify(base)
  const existing = cart.value.find(e => e.key === key)
  if (existing) {
    if (existing.goods[k] + addQty > 99) return toast('餐品数量已达上限'), false
    existing.goods[k] += addQty
    vibrate()
    toast('已加入购物车')
    return true
  }
  if (cart.value.length >= 20) return toast('餐品数量已达上限'), false
  cart.value.push({
    key,
    goods: { ...goods, [k]: addQty },
    title: item.name,
    image: item.image || '',
    parts: parts.filter(Boolean),
    priceFen: item.price_fen || 0,
    origPriceFen: item.original_price_fen || item.price_fen || 0,
  })
  vibrate()
  toast('已加入购物车')
  return true
}

function stepCart(i, delta) {
  vibrate()
  const k = qtyKey()
  const next = (cart.value[i].goods[k] || 1) + delta
  if (next > 99) return
  if (next <= 0) cart.value.splice(i, 1)
  else cart.value[i].goods[k] = next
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

function roundCount(rIdx, code) {
  return draft.value?.rounds?.[rIdx]?.selected?.[code] || 0
}

function changeRound(rIdx, code, delta) {
  vibrate()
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

function cloneSnapshot(snap) {
  return JSON.parse(JSON.stringify(snap))
}

function resetDraft() {
  if (!draft.value?.defaultSnap || draft.value.loading) return
  vibrate()
  const snap = cloneSnapshot(draft.value.defaultSnap)
  draft.value.qty = 1
  if (snap.skuIdx !== undefined) draft.value.skuIdx = snap.skuIdx
  if (snap.selectedSpecs) draft.value.selectedSpecs = snap.selectedSpecs
  if (snap.selectedAttrs) draft.value.selectedAttrs = snap.selectedAttrs
  if (snap.rounds) {
    draft.value.rounds.forEach((r, idx) => { r.selected = snap.rounds[idx] || {} })
  }
  toast('已恢复默认')
}

function applyDetail(item, detail, forceOpen) {
  const desc = String(detail.description || detail.desc || detail.productDesc || detail.spuDesc || '').trim()
  const keepQty = draft.value?.item?.id === item.id ? (draft.value.qty || 1) : 1

  if (props.brand === 'mcdonalds') {
    const rounds = (detail.comboItems || []).map(c => {
      const options = (c.comboProducts || []).map(p => ({
        code: String(p.code),
        name: p.name || String(p.code),
        image: p.image || p.imageUrl || p.img || '',
        isDefault: !!Number(p.isDefault)
      }))
      const max = Math.max(1, Number(c.maxQuantity || c.quantity || 1))
      const fixed = Number(c.isChoices) === 0 || options.length === 1
      const min = fixed ? max : Math.max(0, Math.min(max, Number(c.minQuantity ?? c.quantity ?? 1)))
      const selected = {}
      let total = 0
      for (const o of options) {
        if (o.isDefault && total < max) {
          selected[o.code] = 1
          total += 1
        }
      }
      if (total < min && options.length) {
        for (const o of options) {
          if (total >= min) break
          if (selected[o.code]) continue
          const take = options.length === 1 ? (min - total) : 1
          selected[o.code] = take
          total += take
        }
        if (total < min) selected[options[0].code] = (selected[options[0].code] || 0) + (min - total)
      }
      return { choicesCode: String(c.choicesCode ?? ''), name: c.name || '套餐搭配', min, max, fixed, options, selected }
    }).filter(r => r.options.length > 0)
    if (!forceOpen && !rounds.length) {
      draft.value = null
      pushCart({ code: item.id, quantity: 1 }, item, [])
      return
    }
    if (!forceOpen && rounds.every(r => r.options.length === 1)) {
      const comboItems = []
      const parts = []
      for (const r of rounds) {
        for (const [code, qty] of Object.entries(r.selected)) {
          if (!qty) continue
          const entry = { choicesCode: r.choicesCode, code }
          if (qty > 1) entry.quantity = qty
          comboItems.push(entry)
          const opt = r.options.find(o => o.code === code)
          parts.push((opt?.name || code) + (qty > 1 ? '×' + qty : ''))
        }
      }
      const goods = { code: item.id, quantity: 1 }
      if (comboItems.length) goods.comboItems = comboItems
      draft.value = null
      pushCart(goods, item, parts)
      return
    }
    draft.value = { item, desc, qty: keepQty, loading: false, loadError: false, rounds, defaultSnap: { rounds: cloneSnapshot(rounds.map(r => r.selected)) } }
    return
  }

  if (props.brand === 'starbucks') {
    const mapping = detail.coffee_sku_mapping && typeof detail.coffee_sku_mapping === 'object' ? detail.coffee_sku_mapping : {}
    const skus = Object.entries(mapping).map(([k, v]) => ({
      skuId: String(v?.sku_id || ''),
      rawKey: String(v?.key || k),
      label: localizeDiningText(v?.key || k),
      priceFen: parseSkuPriceFen(v),
    })).filter(s => s.skuId)
    if (!skus.length) {
      const skuId = item.sku_id || ''
      if (!skuId) {
        draft.value = null
        return toast('该饮品暂缺规格信息，请选择其他饮品')
      }
      if (!forceOpen) {
        draft.value = null
        pushCart({ productId: item.id, skuId, num: 1 }, item, [])
        return
      }
    }
    const defIdx = Math.max(0, skus.findIndex(s => s.skuId === item.sku_id))
    const { specGroups, defaultSpecs } = buildStarbucksSpecGroups(skus, defIdx)
    draft.value = {
      item, desc, qty: keepQty, loading: false, loadError: false, skus, skuIdx: defIdx,
      specGroups, selectedSpecs: defaultSpecs,
      defaultSnap: { skuIdx: defIdx, selectedSpecs: cloneSnapshot(defaultSpecs) }
    }
    return
  }

  if (props.brand === 'nayuki') {
    const skus = (detail.skuInfos || []).map(s => {
      const specText = (s.specs || []).map(sp => localizeDiningText(sp.value)).filter(Boolean).join(' · ')
      return {
        skuCode: String(s.skuCode || ''),
        label: specText || localizeDiningText(s.skuCode),
        priceFen: parseSkuPriceFen(s),
        specs: s.specs || [],
      }
    }).filter(s => s.skuCode)
    const { specGroups, defaultSpecs, defaultSkuIdx } = buildNayukiSpecGroups(skus, detail.spuAttrs || [])
    const attrs = (detail.spuAttrs || [])
      .filter(a => (Number(a.type) === 2 || Number(a.type) === 4) && Array.isArray(a.values) && a.values.length)
      .map(a => ({
        key: Number(a.type) === 2 ? 'spuAttrsType2' : 'spuAttrsType4',
        name: localizeDiningText(a.attrName || '饮品选项'),
        values: a.values.filter(v => v.code).map(v => ({ code: String(v.code), value: localizeDiningText(v.value || v.code), checked: !!v.checked }))
      }))
    const selectedAttrs = {}
    for (const a of attrs) {
      const def = a.values.find(v => v.checked) || a.values[0]
      if (def) selectedAttrs[a.key] = def.code
    }
    if (!forceOpen && skus.length <= 1 && !attrs.length) {
      const skuCode = skus[0]?.skuCode || String(detail.skuCode || item.sku_code || '')
      if (!skuCode) {
        draft.value = null
        return toast('该饮品暂缺规格信息，请选择其他饮品')
      }
      draft.value = null
      pushCart({ itemId: item.id, count: 1, skuCode }, item, skus[0]?.label ? [skus[0].label] : [])
      return
    }
    draft.value = {
      item, desc, qty: keepQty, loading: false, loadError: false, skus, skuIdx: defaultSkuIdx,
      specGroups, selectedSpecs: defaultSpecs, attrs, selectedAttrs,
      fallbackSkuCode: String(detail.skuCode || item.sku_code || ''),
      defaultSnap: { skuIdx: defaultSkuIdx, selectedSpecs: cloneSnapshot(defaultSpecs), selectedAttrs: cloneSnapshot(selectedAttrs) }
    }
    return
  }

  if (props.brand === 'pizzahut') {
    const rounds = (detail.roundList || []).map(r => {
      const options = (r.itemList || []).map(o => ({
        id: String(o.linkId || ''),
        name: o.showNameCn || o.nameCn || String(o.linkId),
        image: o.imageUrl || o.imgUrl || '',
        defaultSelected: !!Number(o.defaultSelected),
        disabled: !!Number(o.disabledStatus)
      })).filter(o => o.id)
      const max = Math.max(1, Number(r.itemCount || 1))
      const min = Math.max(0, Math.min(max, Number(r.minItemCount ?? r.itemCount ?? 1)))
      const enabled = options.filter(o => !o.disabled)
      const fixed = enabled.length === 1 && min > 0 && min === max
      const selected = {}
      let total = 0
      for (const o of enabled) {
        if (o.defaultSelected && total < max) {
          selected[o.id] = 1
          total += 1
        }
      }
      if (total < min && enabled.length) {
        for (const o of enabled) {
          if (total >= min) break
          if (selected[o.id]) continue
          const take = enabled.length === 1 ? (min - total) : 1
          selected[o.id] = take
          total += take
        }
        if (total < min) selected[enabled[0].id] = (selected[enabled[0].id] || 0) + (min - total)
      }
      return { id: String(r.id ?? ''), name: r.name || '套餐搭配', min, max, fixed, options, selected }
    }).filter(r => r.options.length > 0)
    if (!forceOpen && !rounds.length) {
      draft.value = null
      pushCart({ linkId: item.id, count: 1 }, item, [])
      return
    }
    draft.value = { item, desc, qty: keepQty, loading: false, loadError: false, rounds, defaultSnap: { rounds: cloneSnapshot(rounds.map(r => r.selected)) } }
  }
}

async function choose(item, forceOpen = false) {
  if (!member.token) {
    return useLogin().setLoginBack({
      url: '/addon/baijia_tools/pages/dining/menu',
      param: { brand: props.brand, source: props.source, city: props.city, store: props.store }
    })
  }
  vibrate()
  const cacheKey = `${props.brand}:${props.store}:${item.id}`
  const cached = detailCache.get(cacheKey)
  if (cached) {
    applyDetail(item, cached, forceOpen)
    return
  }
  const seq = ++chooseSeq
  const openImmediately = forceOpen || item.has_options || props.brand === 'starbucks' || props.brand === 'nayuki'
  if (openImmediately) {
    // Open spec sheet at 0ms with hero/title/price while fetching upstream specs
    draft.value = { item, desc: '', qty: 1, loading: true, loadError: false, skus: [], skuIdx: 0, specGroups: [], selectedSpecs: {}, attrs: [], selectedAttrs: {}, rounds: [] }
  } else {
    uni.showLoading({ title: '加载中' })
  }
  try {
    const { data } = await request.get('baijia_tools/native/dining-item', {
      brand: props.brand, store: props.store, item: item.id
    })
    if (seq !== chooseSeq || (openImmediately && !draft.value)) return
    const detail = data && typeof data === 'object' ? data : {}
    detailCache.set(cacheKey, detail)
    applyDetail(item, detail, forceOpen)
  } catch {
    if (openImmediately && seq === chooseSeq && draft.value) {
      draft.value.loading = false
      draft.value.loadError = true
    }
  } finally {
    if (!openImmediately) uni.hideLoading()
  }
}

function confirmDraft() {
  const d = draft.value
  if (!d || d.loading || d.loadError) return
  if (props.brand === 'mcdonalds') {
    const comboItems = []
    const parts = []
    for (const r of d.rounds || []) {
      const total = Object.values(r.selected).reduce((s, n) => s + n, 0)
      if (!r.fixed && (total < r.min || total > r.max)) return toast('请核对' + r.name)
      for (const [code, qty] of Object.entries(r.selected)) {
        if (!qty) continue
        const entry = { choicesCode: r.choicesCode, code }
        if (qty > 1) entry.quantity = qty
        comboItems.push(entry)
        const opt = r.options.find(o => o.code === code)
        parts.push((opt?.name || code) + (qty > 1 ? '×' + qty : ''))
      }
    }
    const goods = { code: d.item.id, quantity: d.qty }
    if (comboItems.length) goods.comboItems = comboItems
    if (pushCart(goods, d.item, parts, d.qty)) draft.value = null
    return
  }

  if (props.brand === 'starbucks') {
    const sku = d.skus[d.skuIdx]
    const skuId = sku?.skuId || d.item.sku_id || ''
    if (!skuId) return toast('请选择杯型规格')
    const goods = { productId: d.item.id, skuId, num: d.qty }
    const pricedItem = sku?.priceFen ? { ...d.item, price_fen: sku.priceFen } : d.item
    if (pushCart(goods, pricedItem, sku?.label ? [sku.label] : [], d.qty)) draft.value = null
    return
  }

  if (props.brand === 'nayuki') {
    const sku = d.skus[d.skuIdx]
    const skuCode = sku?.skuCode || d.fallbackSkuCode || d.item.sku_code || ''
    if (!skuCode) return toast('请选择饮品规格')
    const goods = { itemId: d.item.id, count: d.qty, skuCode }
    const parts = []
    if (sku?.label) parts.push(sku.label)
    for (const a of d.attrs || []) {
      const code = d.selectedAttrs[a.key]
      if (code) {
        goods[a.key] = code
        const v = a.values.find(x => x.code === code)
        if (v) parts.push(v.value)
      }
    }
    const pricedItem = sku?.priceFen ? { ...d.item, price_fen: sku.priceFen } : d.item
    if (pushCart(goods, pricedItem, parts, d.qty)) draft.value = null
    return
  }

  if (props.brand === 'pizzahut') {
    const mealRoundList = []
    const parts = []
    for (const r of d.rounds || []) {
      const total = Object.values(r.selected).reduce((s, n) => s + n, 0)
      if (!r.fixed && (total < r.min || total > r.max)) return toast('请核对' + r.name)
      const mealItemList = []
      for (const [linkId, quantity] of Object.entries(r.selected)) {
        if (!quantity) continue
        mealItemList.push({ linkId, quantity })
        const opt = r.options.find(o => o.id === linkId)
        parts.push((opt?.name || linkId) + (quantity > 1 ? '×' + quantity : ''))
      }
      if (mealItemList.length) mealRoundList.push({ mealRoundId: r.id, mealItemList })
    }
    const goods = { linkId: d.item.id, count: d.qty }
    if (mealRoundList.length) goods.mealRoundList = mealRoundList
    if (pushCart(goods, d.item, parts, d.qty)) draft.value = null
  }
}

// 星巴克 has no packFlag in the supplier order, so it stays 到店自取.
const dineMode = ref('pack')
function pickDineMode() {
  if (props.brand === 'starbucks') return
  uni.showActionSheet({
    itemList: ['店内堂食', '打包带走'],
    success: ({ tapIndex }) => { dineMode.value = tapIndex === 0 ? 'dine' : 'pack' }
  })
}
let last = '', requestKey = ''
async function checkout() {
  if (busy.value) return
  if (!/^1\d{10}$/.test(phone.value)) return toast('请输入11位取餐手机号')
  const args = {
    brand: props.brand,
    source: props.source,
    city: props.city,
    store: props.store,
    phone: phone.value,
    goods: cart.value.map(e => e.goods),
    dine: props.brand === 'starbucks' ? 'pack' : dineMode.value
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
    showConfirm.value = false
    uni.navigateTo({ url: './order?sn=' + encodeURIComponent(data.id) })
  } finally {
    busy.value = false
  }
}

defineExpose({ onGetWechatPhone })
</script>

<style scoped>
@import "../styles/dining-flow.css";
</style>
