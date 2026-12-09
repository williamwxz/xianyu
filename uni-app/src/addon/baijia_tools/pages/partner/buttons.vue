<template>
  <view class="btn-page">
    <view class="hero">
      <BjNav title="业务按钮" />
      <view class="preview-row">
        <image class="prev-icon" :src="form.icon" mode="aspectFit" />
        <view class="prev-copy">
          <text class="prev-name">{{ form.name || '未命名按钮' }}</text>
          <text class="prev-link">{{ form.link_title || '点击下方选择跳转链接' }}</text>
        </view>
        <view v-if="form.id" class="del-pill" @click="remove">删除</view>
      </view>
    </view>

    <view class="body">
      <!-- 已有按钮切换 -->
      <view v-if="list.length" class="existing">
        <scroll-view scroll-x class="chip-scroll">
          <view class="chips">
            <view class="chip" :class="{ active: !form.id }" @click="startNew">+ 新建</view>
            <view v-for="b in list" :key="b.id" class="chip" :class="{ active: form.id === b.id }" @click="editItem(b)">
              {{ b.name }}
            </view>
          </view>
        </scroll-view>
      </view>

      <text class="sec-h">按钮设置</text>
      <view class="row">
        <text class="label">按钮名称</text>
        <input v-model="form.name" maxlength="8" class="input" placeholder="如：卡券激活" />
        <text class="count">{{ form.name.length }}/8</text>
      </view>
      <view class="row">
        <text class="label">在店铺显示</text>
        <switch :checked="form.visible" color="#202120" @change="e => form.visible = e.detail.value" />
      </view>

      <text class="sec-h">按钮图标</text>
      <view class="icon-grid">
        <view v-for="ic in ICONS" :key="ic.src" class="ic-cell" :class="{ on: form.icon === ic.src }" @click="form.icon = ic.src">
          <image class="ic-img" :src="ic.src" mode="aspectFit" />
          <text class="ic-name">{{ ic.name }}</text>
        </view>
      </view>

      <text class="sec-h">跳转链接</text>
      <view class="row" @click="linkSheet = true">
        <text class="label">已选链接</text>
        <view class="picker-v">
          <text :class="{ empty: !form.link_title }">{{ form.link_title || '去选择' }}</text>
          <text class="arrow">›</text>
        </view>
      </view>
      <text class="hint">ⓘ 可选平台内置服务（美食点餐、电影票、美团到店、推广中心等），顾客点击后直接打开。</text>

      <button class="save-btn" :loading="saving" @click="save">保存</button>
    </view>

    <!-- 选择链接弹窗 -->
    <view v-if="linkSheet" class="mask" @click="linkSheet = false">
      <view class="sheet" @click.stop>
        <view class="s-head">
          <text class="s-title">选择链接</text>
          <text class="s-close" @click="linkSheet = false">×</text>
        </view>
        <input v-model="keyword" class="search" placeholder="搜索页面名称" />
        <scroll-view scroll-x class="cat-scroll">
          <view class="cats">
            <view v-for="c in LINK_CATS" :key="c" class="cat" :class="{ active: activeCat === c }" @click="activeCat = c">{{ c }}</view>
          </view>
        </scroll-view>
        <scroll-view scroll-y class="link-list">
          <view v-for="lk in filteredLinks" :key="lk.url" class="lk-row" @click="pickLink(lk)">
            <text class="lk-title">{{ lk.title }}</text>
            <text class="lk-url">{{ lk.url }}</text>
          </view>
        </scroll-view>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import BjNav from '../../components/bj-nav.vue'

const ICONS = [
  { name: '肯德基', src: '/addon/baijia_tools/static/design/grid/kfc.png' },
  { name: '麦当劳', src: '/addon/baijia_tools/static/design/grid/mcdonalds.png' },
  { name: '瑞幸', src: '/addon/baijia_tools/static/design/grid/luckin.png' },
  { name: '星巴克', src: '/addon/baijia_tools/static/design/grid/starbucks.png' },
  { name: '奈雪', src: '/addon/baijia_tools/static/design/grid/nayuki.png' },
  { name: '库迪', src: '/addon/baijia_tools/static/design/grid/cotti.png' },
  { name: '必胜客', src: '/addon/baijia_tools/static/design/grid/pizzahut.png' },
  { name: '闪购', src: '/addon/baijia_tools/static/design/grid/shangou.png' }
]

const LINK_CATS = ['基础服务', '美食点餐', '电影票务', '推广分销', '会员页面']
const LINKS = [
  { cat: '基础服务', title: '的确省首页', url: '/addon/baijia_tools/pages/home/index' },
  { cat: '基础服务', title: '生活街区地图', url: '/addon/baijia_tools/pages/map/index' },
  { cat: '基础服务', title: '美团到店团购', url: '/addon/baijia_tools/pages/catalog/index' },
  { cat: '基础服务', title: '蚂蚁星球充值卡券', url: '/addon/baijia_tools/pages/mayi/index' },
  { cat: '美食点餐', title: '肯德基到店自取', url: '/addon/baijia_tools/pages/dining/index?brand=kfc' },
  { cat: '美食点餐', title: '瑞幸咖啡点餐', url: '/addon/baijia_tools/pages/dining/index?brand=luckin' },
  { cat: '美食点餐', title: '星巴克点餐', url: '/addon/baijia_tools/pages/dining/index?brand=starbucks' },
  { cat: '电影票务', title: '特惠电影购票', url: '/addon/baijia_tools/pages/movie/index' },
  { cat: '推广分销', title: '推广收益中心', url: '/addon/baijia_tools/pages/promotion/index' },
  { cat: '推广分销', title: '邀请好友海报', url: '/addon/baijia_tools/pages/promotion/invite' },
  { cat: '推广分销', title: '我的团队', url: '/addon/baijia_tools/pages/promotion/team' },
  { cat: '会员页面', title: '我的订单', url: '/addon/baijia_tools/pages/orders/index' },
  { cat: '会员页面', title: '我的个人中心', url: '/addon/baijia_tools/pages/mine/index' }
]

const list = ref([])
const saving = ref(false)
const linkSheet = ref(false)
const keyword = ref('')
const activeCat = ref('基础服务')
const form = reactive({
  id: 0,
  name: '',
  icon: ICONS[0].src,
  link_title: '',
  link_url: '',
  visible: true
})

const filteredLinks = computed(() => {
  const kw = keyword.value.trim()
  return LINKS.filter((l) => (kw ? l.title.includes(kw) || l.url.includes(kw) : l.cat === activeCat.value))
})

function startNew() {
  Object.assign(form, { id: 0, name: '', icon: ICONS[0].src, link_title: '', link_url: '', visible: true })
}

function editItem(b) {
  Object.assign(form, {
    id: b.id,
    name: b.name || '',
    icon: b.icon || ICONS[0].src,
    link_title: b.link_title || '',
    link_url: b.link_url || '',
    visible: Number(b.visible) !== 0
  })
}

function pickLink(lk) {
  form.link_title = lk.title
  form.link_url = lk.url
  if (!form.name) form.name = lk.title.slice(0, 6)
  linkSheet.value = false
}

async function load() {
  const { data } = await request.get('baijia_tools/partner/buttons', {}, { showErrorMessage: false })
  list.value = data.list || []
}

async function save() {
  if (saving.value) return
  if (!form.name.trim()) return uni.showToast({ title: '请输入按钮名称', icon: 'none' })
  if (!form.link_url) return uni.showToast({ title: '请选择跳转链接', icon: 'none' })
  saving.value = true
  try {
    const { data } = await request.post('baijia_tools/partner/buttons', {
      id: form.id,
      name: form.name.trim(),
      icon: form.icon,
      link_title: form.link_title,
      link_url: form.link_url,
      visible: form.visible ? 1 : 0
    })
    list.value = data.list || []
    startNew()
    uni.showToast({ title: '已保存', icon: 'success' })
  } finally {
    saving.value = false
  }
}

async function remove() {
  if (!form.id) return
  const { data } = await request.post('baijia_tools/partner/buttons/delete', { id: form.id })
  list.value = data.list || []
  startNew()
  uni.showToast({ title: '已删除', icon: 'none' })
}

onShow(() => { load().catch(() => {}) })
</script>

<style scoped>
.btn-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.hero { background: linear-gradient(180deg, #dffb63 0%, #ebfca0 80%, #fff 100%); padding-bottom: 24rpx; }
.preview-row { display: flex; align-items: center; padding: 16rpx 32rpx 12rpx; }
.prev-icon { width: 88rpx; height: 88rpx; border-radius: 20rpx; background: #fff; padding: 8rpx; box-sizing: border-box; flex-shrink: 0; }
.prev-copy { flex: 1; padding-left: 20rpx; }
.prev-name { display: block; font-size: 32rpx; font-weight: 800; }
.prev-link { display: block; font-size: 22rpx; color: #5b5e58; margin-top: 6rpx; }
.del-pill { padding: 8rpx 22rpx; border-radius: 24rpx; background: rgba(229, 57, 53, 0.12); color: #e53935; font-size: 24rpx; font-weight: 600; }

.body { padding: 12rpx 36rpx 0; }
.existing { margin-bottom: 16rpx; }
.chip-scroll { width: 100%; white-space: nowrap; }
.chips { display: inline-flex; gap: 14rpx; padding: 8rpx 0; }
.chip { padding: 10rpx 24rpx; border-radius: 28rpx; background: #f4f5f0; font-size: 24rpx; color: #5b5e58; }
.chip.active { background: #202120; color: #d4fa20; font-weight: 700; }

.sec-h { display: block; font-size: 30rpx; font-weight: 800; margin: 32rpx 0 14rpx; }
.row { display: flex; align-items: center; justify-content: space-between; min-height: 98rpx; border-bottom: 1rpx solid #f2f2ee; font-size: 28rpx; }
.label { width: 170rpx; flex-shrink: 0; }
.input { flex: 1; text-align: right; font-size: 28rpx; }
.count { font-size: 22rpx; color: #9a9c97; margin-left: 12rpx; }
.picker-v { display: flex; align-items: center; gap: 10rpx; }
.empty { color: #b5b7b2; }
.arrow { color: #b5b7b2; font-size: 32rpx; }

.icon-grid { display: flex; flex-wrap: wrap; gap: 16rpx; }
.ic-cell { width: calc(25% - 12rpx); padding: 16rpx 8rpx; border-radius: 18rpx; background: #f8f9f5; border: 3rpx solid transparent; box-sizing: border-box; display: flex; flex-direction: column; align-items: center; }
.ic-cell.on { border-color: #202120; background: #f2fbd0; }
.ic-img { width: 56rpx; height: 56rpx; }
.ic-name { font-size: 20rpx; color: #5b5e58; margin-top: 8rpx; }

.hint { display: block; font-size: 22rpx; color: #9a9c97; margin-top: 14rpx; line-height: 1.5; }
.save-btn { margin-top: 48rpx; height: 96rpx; line-height: 96rpx; border-radius: 48rpx; background: #1e1f1e; color: #fff; font-size: 30rpx; font-weight: 700; border: none; }
.save-btn::after { border: none; }

.mask { position: fixed; top: 0; right: 0; bottom: 0; left: 0; background: rgba(0, 0, 0, 0.45); z-index: 99; display: flex; align-items: flex-end; }
.sheet { width: 100%; height: 70vh; background: #fff; border-radius: 36rpx 36rpx 0 0; padding: 32rpx 32rpx calc(32rpx + env(safe-area-inset-bottom)); box-sizing: border-box; display: flex; flex-direction: column; }
.s-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20rpx; }
.s-title { font-size: 32rpx; font-weight: 800; }
.s-close { font-size: 48rpx; color: #8a8c88; line-height: 1; }
.search { height: 76rpx; padding: 0 28rpx; border-radius: 38rpx; background: #f4f5f0; font-size: 26rpx; margin-bottom: 20rpx; }
.cat-scroll { width: 100%; white-space: nowrap; margin-bottom: 12rpx; }
.cats { display: inline-flex; gap: 28rpx; }
.cat { font-size: 26rpx; color: #8a8c88; padding-bottom: 12rpx; border-bottom: 4rpx solid transparent; }
.cat.active { color: #202120; font-weight: 800; border-bottom-color: #202120; }
.link-list { flex: 1; }
.lk-row { padding: 24rpx 0; border-bottom: 1rpx solid #f2f2ee; }
.lk-title { display: block; font-size: 28rpx; font-weight: 700; }
.lk-url { display: block; font-size: 22rpx; color: #9a9c97; margin-top: 6rpx; }
</style>
