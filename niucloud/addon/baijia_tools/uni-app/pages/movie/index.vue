<template>
  <view class="movie-page" :class="{ cinemaMode: subPage }">
    <view class="top-bg" :class="{ solid: subPage }">
      <BjNav :title="film && cinema ? '放映场次' : film ? '影院' : cinema ? '影院影片' : '特惠电影'" />
      <view v-if="!cinema" class="search-bar">
        <picker v-if="!film" :range="cities" range-key="name" :value="cityIndex" @change="changeCity">
          <view class="city-pick">
            <image class="loc-ico" src="/addon/baijia_tools/static/design/icon-location.png" />
            <text class="city-txt">{{ city.name }}</text>
            <text class="caret">▾</text>
          </view>
        </picker>
        <view class="search-box">
          <image class="search-ico" src="/addon/baijia_tools/static/design/icon-search.png" />
          <input v-model="keyword" class="search-in" :placeholder="mode === 'cinemas' ? '搜索影院名称或地址' : '请输入搜索关键词'" confirm-type="search" />
        </view>
      </view>

      <!-- 影院模式筛选条 -->
      <view v-if="film && !cinema" class="filter-row">
        <picker :range="cities" range-key="name" :value="cityIndex" @change="changeCity">
          <view class="f-tab">{{ city.name }} ▾</view>
        </picker>
        <view class="f-tab active">{{ filmName || '全城影院' }}</view>
      </view>

      <!-- 分类：热映 / 即将上映 / 附近影院 -->
      <view v-if="!subPage" class="quick-cards">
        <view v-for="t in TABS" :key="t.key" class="q-card" :class="[t.cls, { active: tab === t.key }]" @click="switchTab(t.key)">
          <text class="q-title">{{ t.title }}</text>
          <text class="q-sub">{{ tab === t.key && !loading && list.length ? t.count(list.length) : t.sub }}</text>
          <text class="q-badge">{{ t.badge }}</text>
        </view>
      </view>

      <!-- 场次 / 影院影片 面包屑 -->
      <view v-if="cinema" class="crumb-bar">
        <text class="crumb-film">{{ film ? filmName : cinemaName }}</text>
        <text class="crumb-cinema">{{ film ? cinemaName : '选择影片，查看本影院场次' }}</text>
      </view>
    </view>

    <view class="body">
      <!-- 1. 影片列表（热映 / 即将上映 / 影院在映） -->
      <template v-if="mode === 'films'">
        <view v-for="row in visible" :key="row.id" class="film-card" @click="next(row)">
          <view class="poster-wrap">
            <image v-if="row.poster" class="poster" :src="row.poster" mode="aspectFill" lazy-load />
            <view v-else class="poster poster-empty">影</view>
            <text v-if="row.genre" class="poster-tag">{{ row.genre.split(',')[0] }}</text>
          </view>
          <view class="film-info">
            <text class="film-name">{{ row.name }}</text>
            <view class="film-score">
              <template v-if="row.upcoming">
                <text class="score-label soon">{{ releaseText(row.release_date) }}</text>
              </template>
              <template v-else>
                <text class="star">★</text>
                <text class="score-label">热映推荐</text>
              </template>
              <text v-if="row.duration" class="duration">· {{ row.duration }}分钟</text>
            </view>
            <text v-if="row.genre" class="film-meta">类型：{{ row.genre }}</text>
          </view>
          <view class="buy-btn">{{ row.upcoming ? '查看排片' : '特惠购票' }}</view>
        </view>
      </template>

      <!-- 2. 影院列表（某影片的影院 / 附近影院） -->
      <template v-else-if="mode === 'cinemas'">
        <view v-if="!film && !located && !loading" class="loc-tip" @click="retryLocation">开启定位后按距离显示附近影院，点击重试</view>
        <view v-for="row in visible" :key="row.id" class="cinema-card" @click="next(row)">
          <view class="c-head">
            <text class="c-name">{{ row.name }}</text>
            <text v-if="row.distance" class="c-distance">{{ row.distance }}</text>
          </view>
          <view class="c-addr-row">
            <image class="c-pin" src="/addon/baijia_tools/static/design/icon-location.png" mode="aspectFit" />
            <text class="c-addr">{{ row.address || '查看影院排片与选座' }}</text>
          </view>
          <view class="c-foot">
            <view class="c-tags">
              <text class="tag pink">限量特惠</text>
              <text class="tag amber">超低折扣</text>
            </view>
            <text class="c-price">{{ film ? '特惠选座 ›' : '查看影片 ›' }}</text>
          </view>
        </view>
      </template>

      <!-- 3. 场次列表 -->
      <template v-else>
        <view v-for="row in visible" :key="row.id" class="show-card" @click="next(row)">
          <view class="s-info">
            <text class="s-time">{{ row.time }}</text>
            <text class="s-meta">{{ [row.name, row.version].filter(Boolean).join(' · ') }}</text>
          </view>
          <view class="buy-btn">选座</view>
        </view>
      </template>

      <rabbit-loading v-if="loading" text="正在加载…" :size="160" />
      <button v-else-if="error" class="retry-btn" @click="load">加载失败，点击重试</button>
      <view v-else-if="!visible.length" class="hint">{{ emptyText }}</view>
      <button v-if="more && !loading && !error" class="retry-btn" @click="load">{{ mode === 'shows' ? '加载更多场次' : mode === 'cinemas' ? '加载更多影院' : '加载更多影片' }}</button>
    </view>

    <!-- 底部黑色胶囊栏（特惠电影页） -->
    <view v-if="!subPage" class="dock-wrap">
      <view class="dock">
        <button class="dock-btn" open-type="contact">
          <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-service.png" mode="aspectFit" />
          <text>在线客服</text>
        </button>
        <view class="dock-div" />
        <view class="dock-btn" @click="goOrders">
          <image class="dock-ico" src="/addon/baijia_tools/static/design/dining/dock-orders.png" mode="aspectFit" />
          <text>我的订单</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup>
import { ref, computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import cities from '../../lib/meituan-cities.json'
import request from '@/utils/request'
import BjNav from '../../components/bj-nav.vue'
import { markManualCity, syncCityFromCoords } from '../../lib/location.js'

const cityIndex = ref(0)
const city = computed(() => cities[cityIndex.value])
const film = ref('')
const cinema = ref('')
const filmName = ref('')
const cinemaName = ref('')
const keyword = ref('')
const list = ref([])
const loading = ref(false)
const more = ref(false)
const error = ref(false)
const tab = ref('hot')
const located = ref(false)
const TABS = [
  { key: 'hot', title: '热映', sub: '正在热映影片', badge: '热映', cls: 'q-hot', count: n => `共 ${n} 部热映` },
  { key: 'soon', title: '即将上映', sub: '新片抢先看', badge: '预售', cls: 'q-soon', count: n => `${n} 部即将上映` },
  { key: 'cinema', title: '附近影院', sub: '按距离排序', badge: '去选座', cls: 'q-near', count: n => `附近 ${n} 家影院` }
]
let locationParams = {}
let version = 0
let page = 1

const subPage = computed(() => !!film.value || !!cinema.value)
const mode = computed(() => {
  if (film.value && cinema.value) return 'shows'
  if (film.value) return 'cinemas'
  if (cinema.value) return 'films'
  return tab.value === 'cinema' ? 'cinemas' : 'films'
})
const emptyText = computed(() => {
  if (keyword.value.trim() && list.value.length) return '暂无匹配结果'
  if (mode.value === 'shows') return '暂无放映场次'
  if (film.value) return '暂无可选影院'
  if (cinema.value) return '该影院暂无可售影片'
  if (tab.value === 'soon') return '暂无即将上映影片，敬请期待'
  if (tab.value === 'cinema') return '附近暂无可售影院，试试切换城市'
  return '暂无匹配影片'
})

function releaseText(date) {
  const m = /^\d{4}-(\d{2})-(\d{2})$/.exec(date || '')
  return m ? `${Number(m[1])}月${Number(m[2])}日上映` : '即将上映'
}

const visible = computed(() => {
  const kw = keyword.value.trim()
  if (!kw) return list.value
  return list.value.filter(row => (row.name || '').includes(kw) || (row.address || '').includes(kw))
})

async function load() {
  if (loading.value) return
  const current = version
  loading.value = true
  error.value = false
  try {
    const { data } = await request.get('baijia_tools/native/movies', { city: city.value.name, film: film.value, cinema: cinema.value, tab: tab.value, page, ...locationParams }, { showErrorMessage: false })
    if (current !== version) return
    const ids = new Set(list.value.map(row => row.id))
    list.value.push(...(data.list || []).filter(row => !ids.has(row.id)))
    more.value = !!data.has_more
    page++
  } catch { if (current === version) error.value = true }
  finally { if (current === version) loading.value = false }
}

function changeCity({ detail }) {
  if (!cities[detail.value]) return
  cityIndex.value = Number(detail.value)
  markManualCity(city.value.id)
  reload()
}

function reload() {
  version++
  list.value = []
  page = 1
  more.value = false
  loading.value = false
  load()
}

function switchTab(key) {
  if (tab.value === key) return
  tab.value = key
  if (key === 'cinema' && !located.value) {
    version++
    list.value = []
    more.value = false
    error.value = false
    loading.value = true
    return locate(true)
  }
  reload()
}

function next(row) {
  if (mode.value === 'shows') {
    return uni.navigateTo({
      url: './seats?cinema=' + encodeURIComponent(cinema.value) + '&film=' + encodeURIComponent(film.value) + '&show=' + encodeURIComponent(row.id)
    })
  }
  let args
  if (film.value) args = { film: film.value, filmName: filmName.value, cinema: row.id, cinemaName: row.name }
  else if (cinema.value) args = { film: row.id, filmName: row.name, cinema: cinema.value, cinemaName: cinemaName.value }
  else if (mode.value === 'cinemas') args = { cinema: row.id, cinemaName: row.name }
  else args = { film: row.id, filmName: row.name }
  args = { city: city.value.id, ...args }
  uni.navigateTo({ url: './index?' + Object.entries(args).map(([key, value]) => key + '=' + encodeURIComponent(value)).join('&') })
}

function goOrders() {
  uni.navigateTo({ url: '/addon/baijia_tools/pages/orders/index?tab=movie' })
}

function queryText(text) {
  // #ifdef MP-WEIXIN
  try { return decodeURIComponent(text || '') } catch { return '' }
  // #endif
  return text || ''
}

function validLocation(point) {
  return Number.isFinite(point?.latitude) && Number.isFinite(point?.longitude) &&
    point.latitude !== 0 && point.longitude !== 0
}

onLoad(query => {
  const id = query?.city || uni.getStorageSync('baijia_meituan_city') || 'WKV2HMXUEK634WP64CUCUQGM64'
  cityIndex.value = Math.max(0, cities.findIndex(c => c.id === id))
  film.value = query?.film || ''
  cinema.value = query?.cinema || ''
  keyword.value = queryText(query?.q)
  filmName.value = queryText(query?.filmName)
  cinemaName.value = queryText(query?.cinemaName)
  if (['hot', 'soon', 'cinema'].includes(query?.tab) && !subPage.value) tab.value = query.tab
  if (mode.value === 'cinemas') locate(false)
  load()
})

// Uses a fresh cached fix when available; otherwise asks for GPS and reloads once it arrives.
// `reloadAlways` also reloads when location is unavailable (e.g. user switched to 附近影院 and denied).
function locate(reloadAlways) {
  const cached = uni.getStorageSync('baijia_last_location')
  if (validLocation(cached) && Date.now() - cached.ts < 300000) {
    locationParams = { lat: cached.latitude, lng: cached.longitude }
    located.value = true
    if (reloadAlways) reload()
    return
  }
  uni.getLocation({
    type: 'gcj02',
    success: async point => {
      if (!validLocation(point)) { if (reloadAlways) reload(); return }
      locationParams = { lat: point.latitude, lng: point.longitude }
      located.value = true
      const matched = await syncCityFromCoords(point.latitude, point.longitude)
      if (matched) {
        const idx = cities.findIndex(c => c.id === matched.id)
        if (idx >= 0) cityIndex.value = idx
      }
      reload()
    },
    fail: () => { if (reloadAlways) reload() }
  })
}

function retryLocation() {
  locate(true)
}
</script>

<style scoped>
.movie-page { min-height: 100vh; background: #fffdf7; color: #202120; padding-bottom: calc(150rpx + env(safe-area-inset-bottom)); }
.movie-page.cinemaMode { background: #f8f9f5; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.top-bg { background: linear-gradient(180deg, #f3fc9a 0%, #fafce0 60%, #fffdf7 100%); padding-bottom: 16rpx; }
.top-bg.solid { background: #fff; border-bottom: 1rpx solid #f1f0eb; }

.search-bar { display: flex; align-items: center; gap: 16rpx; padding: 12rpx 28rpx 16rpx; }
.city-pick { display: flex; align-items: center; gap: 6rpx; flex-shrink: 0; }
.loc-ico { width: 28rpx; height: 28rpx; }
.city-txt { font-size: 28rpx; font-weight: 700; }
.caret { font-size: 20rpx; color: #5b5e58; }
.search-box { flex: 1; height: 70rpx; border-radius: 35rpx; background: rgba(255, 255, 255, 0.92); padding: 0 24rpx; display: flex; align-items: center; gap: 12rpx; }
.top-bg.solid .search-box { background: #f4f5f0; }
.search-ico { width: 28rpx; height: 28rpx; flex-shrink: 0; }
.search-in { flex: 1; font-size: 26rpx; }

.filter-row { display: flex; align-items: center; justify-content: space-around; padding: 12rpx 24rpx 18rpx; font-size: 26rpx; color: #6e706b; }
.f-tab.active { color: #202120; font-weight: 700; }

.quick-cards { display: flex; gap: 18rpx; padding: 8rpx 28rpx 16rpx; }
.q-card { flex: 1; min-width: 0; border-radius: 24rpx; padding: 20rpx 18rpx; box-sizing: border-box; position: relative; border: 3rpx solid transparent; }
.q-card.active { border-color: #202120; }
.q-hot { background: linear-gradient(135deg, #fff1eb 0%, #ffe6dc 100%); }
.q-soon { background: linear-gradient(135deg, #f3edff 0%, #e8dcff 100%); }
.q-near { background: linear-gradient(135deg, #e7f6ff 0%, #d8f0ff 100%); }
.q-title { display: block; font-size: 28rpx; font-weight: 800; }
.q-sub { display: block; font-size: 22rpx; color: #6e706b; margin-top: 6rpx; }
.q-badge { display: inline-block; margin-top: 12rpx; padding: 2rpx 14rpx; border-radius: 16rpx; background: #202120; color: #d4fa20; font-size: 18rpx; font-weight: 800; }

.crumb-bar { padding: 12rpx 32rpx 18rpx; }
.crumb-film { display: block; font-size: 34rpx; font-weight: 800; }
.crumb-cinema { display: block; font-size: 24rpx; color: #6e706b; margin-top: 6rpx; }

.body { padding: 16rpx 28rpx; }
.film-card { display: flex; align-items: center; gap: 22rpx; background: #fff; border-radius: 26rpx; padding: 22rpx; margin-bottom: 20rpx; box-shadow: 0 6rpx 20rpx rgba(113, 105, 72, 0.06); }
.poster-wrap { position: relative; width: 152rpx; height: 208rpx; border-radius: 16rpx; overflow: hidden; flex-shrink: 0; background: #f2f1e9; }
.poster { width: 100%; height: 100%; }
.poster-empty { display: flex; align-items: center; justify-content: center; font-size: 48rpx; font-weight: 800; color: #9a9c97; }
.poster-tag { position: absolute; left: 10rpx; top: 10rpx; padding: 4rpx 12rpx; border-radius: 8rpx; background: rgba(32, 33, 32, 0.72); color: #fff; font-size: 18rpx; font-weight: 600; }
.film-info { flex: 1; min-width: 0; }
.film-name { display: block; font-size: 32rpx; font-weight: 800; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.film-score { display: flex; align-items: center; gap: 6rpx; margin-top: 14rpx; font-size: 24rpx; }
.star { color: #ff9900; font-size: 26rpx; }
.score-label { color: #ff7a00; font-weight: 700; }
.score-label.soon { color: #7a4dff; }
.duration { color: #8a8c88; }
.film-meta { display: block; margin-top: 12rpx; font-size: 22rpx; color: #8a8c88; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.buy-btn { flex-shrink: 0; padding: 14rpx 28rpx; border-radius: 34rpx; background: #d4fa20; color: #202120; font-size: 24rpx; font-weight: 800; }

.cinema-card { background: #fff; border-radius: 24rpx; padding: 28rpx; margin-bottom: 18rpx; }
.c-head { display: flex; align-items: baseline; justify-content: space-between; gap: 16rpx; }
.c-distance { flex-shrink: 0; color: #666; font-size: 24rpx; }
.c-name { font-size: 30rpx; font-weight: 800; }
.c-addr-row { margin-top: 12rpx; display: flex; align-items: flex-start; gap: 8rpx; }
.c-pin { width: 24rpx; height: 24rpx; flex-shrink: 0; margin-top: 6rpx; opacity: 0.65; }
.c-addr { flex: 1; min-width: 0; font-size: 24rpx; color: #8a8c88; line-height: 1.5; }
.c-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 18rpx; }
.c-tags { display: flex; gap: 12rpx; }
.tag { padding: 4rpx 14rpx; border-radius: 8rpx; font-size: 20rpx; font-weight: 600; }
.tag.pink { background: #ffecec; color: #e53935; }
.tag.amber { background: #fff3e0; color: #ef6c00; }
.c-price { color: #e53935; font-size: 28rpx; font-weight: 800; }

.show-card { display: flex; align-items: center; justify-content: space-between; background: #fff; border-radius: 24rpx; padding: 26rpx 28rpx; margin-bottom: 16rpx; }
.s-time { display: block; font-size: 32rpx; font-weight: 800; }
.s-meta { display: block; font-size: 24rpx; color: #8a8c88; margin-top: 8rpx; }

.loc-tip { margin-bottom: 18rpx; padding: 18rpx 24rpx; border-radius: 18rpx; background: #fff8e1; color: #8a6d00; font-size: 24rpx; }
.hint { text-align: center; padding: 60rpx 0; color: #8a8c88; font-size: 26rpx; }
.retry-btn { margin-top: 16rpx; background: #fff; color: #202120; border-radius: 40rpx; font-size: 26rpx; }

.dock-wrap { position: fixed; left: 0; right: 0; bottom: calc(28rpx + env(safe-area-inset-bottom)); display: flex; justify-content: center; z-index: 30; pointer-events: none; }
.dock { pointer-events: auto; display: inline-flex; align-items: center; height: 92rpx; padding: 0 28rpx; background: #1c1d1c; border-radius: 999rpx; box-shadow: 0 12rpx 32rpx rgba(0, 0, 0, 0.22); }
.dock-btn { display: inline-flex; align-items: center; gap: 10rpx; padding: 0 24rpx; height: 100%; background: transparent; color: #fff; font-size: 27rpx; font-weight: 600; border: none; line-height: 1; margin: 0; }
.dock-btn::after { border: none; }
.dock-ico { width: 48rpx; height: 48rpx; flex-shrink: 0; }
.dock-div { width: 1rpx; height: 30rpx; background: rgba(255, 255, 255, 0.2); }
</style>
