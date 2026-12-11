<template>
  <view class="team-page">
    <view class="hero">
      <BjNav title="我的团队" />
      <view class="hero-row">
        <view>
          <text class="hero-title">我的团队</text>
          <text class="hero-sub">团队越大，赚得越多</text>
        </view>
        <view class="invite-pill" @click="go('/addon/baijia_tools/pages/promotion/invite')">邀请好友</view>
      </view>
    </view>

    <view class="metrics">
      <view class="m-cell">
        <text class="m-label">一级成员</text>
        <text class="m-num">{{ summary?.level1_fans ?? 0 }}</text>
      </view>
      <view class="m-cell border-l">
        <text class="m-label">二级成员</text>
        <text class="m-num">{{ summary?.level2_fans ?? 0 }}</text>
      </view>
      <view class="m-cell border-t">
        <text class="m-label">一级分销商</text>
        <text class="m-num">{{ summary?.level1_distributors ?? 0 }}</text>
      </view>
      <view class="m-cell border-l border-t">
        <text class="m-label">二级分销商</text>
        <text class="m-num">{{ summary?.level2_distributors ?? 0 }}</text>
      </view>
    </view>

    <view class="tabs">
      <view class="tab" :class="{ active: level === 1 }" @click="switchLevel(1)">
        一级单位 ({{ summary?.level1_fans ?? 0 }})
      </view>
      <view class="tab" :class="{ active: level === 2 }" @click="switchLevel(2)">
        二级单位 ({{ summary?.level2_fans ?? 0 }})
      </view>
    </view>

    <view class="list-wrap">
      <view v-for="item in list" :key="item.member_id" class="member-row">
        <image class="m-avatar" :src="item.headimg && !brokenIds[item.member_id] ? img(item.headimg) : DEFAULT_AVATAR" mode="aspectFill" @error="brokenIds[item.member_id] = true" />
        <view class="m-info">
          <text class="m-name">{{ item.nickname || item.member_no || '的确省用户' }}</text>
          <text class="m-date">加入于 {{ item.create_time }}</text>
        </view>
        <text class="m-level">{{ level === 1 ? '一级' : '二级' }}</text>
      </view>

      <rabbit-loading v-if="loading" text="加载中…" :size="160" />
      <view v-else-if="!list.length" class="empty">
        <image class="empty-img" src="/addon/baijia_tools/static/design/empty-order.png" mode="aspectFit" />
        <text class="empty-tip">还没有团队成员，快去邀请好友</text>
      </view>
      <button v-else-if="hasMore" class="more-btn" @click="load">加载更多</button>
    </view>
  </view>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import { img } from '@/utils/common'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import BjNav from '../../components/bj-nav.vue'

const DEFAULT_AVATAR = '/addon/baijia_tools/static/design/rabbits/lv1.png'
const brokenIds = reactive({})

const member = useMemberStore()
const summary = ref(null)
const level = ref(1)
const list = ref([])
const page = ref(1)
const hasMore = ref(false)
const loading = ref(false)
let version = 0

const go = (url) => uni.navigateTo({ url })

function switchLevel(lv) {
  if (level.value === lv) return
  level.value = lv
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
    const { data } = await request.get('baijia_tools/distribution/fans', { page: page.value, level: level.value })
    if (v !== version) return
    list.value.push(...(data.list || []))
    hasMore.value = !!data.has_more
    page.value++
  } finally {
    if (v === version) loading.value = false
  }
}

onShow(() => {
  if (!member.token) {
    useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/promotion/team' })
    return
  }
  request.get('baijia_tools/distribution/summary', {}, { showErrorMessage: false })
    .then(({ data }) => { summary.value = data })
    .catch(() => {})
  resetAndLoad()
})
</script>

<style scoped>
.team-page { min-height: 100vh; background: #f8f9f5; color: #202120; }
.hero { background: linear-gradient(180deg, #dffb63 0%, #ebfca0 80%, #f8f9f5 100%); padding-bottom: 32rpx; }
.hero-row { display: flex; align-items: center; justify-content: space-between; padding: 24rpx 36rpx 12rpx; }
.hero-title { display: block; font-size: 38rpx; font-weight: 800; }
.hero-sub { display: block; font-size: 24rpx; color: #5b5e58; margin-top: 6rpx; }
.invite-pill { padding: 14rpx 32rpx; border-radius: 36rpx; background: #1e1f1e; color: #fff; font-size: 24rpx; font-weight: 600; }

.metrics { display: flex; flex-wrap: wrap; background: #fff; padding: 12rpx 0; }
.m-cell { width: 50%; box-sizing: border-box; padding: 26rpx 36rpx; display: flex; align-items: center; justify-content: space-between; }
.m-cell.border-l { border-left: 1rpx solid #f1f0eb; }
.m-cell.border-t { border-top: 1rpx solid #f1f0eb; }
.m-label { font-size: 26rpx; color: #8a8c88; }
.m-num { font-size: 36rpx; font-weight: 800; }

.tabs { display: flex; background: #fff; margin-top: 20rpx; border-bottom: 1rpx solid #f1f0eb; }
.tab { flex: 1; text-align: center; padding: 28rpx 0; font-size: 28rpx; color: #8a8c88; position: relative; }
.tab.active { color: #202120; font-weight: 800; }
.tab.active::after { content: ''; position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 64rpx; height: 6rpx; border-radius: 3rpx; background: #202120; }

.list-wrap { padding: 24rpx 28rpx; }
.member-row { display: flex; align-items: center; background: #fff; border-radius: 20rpx; padding: 24rpx; margin-bottom: 16rpx; }
.m-avatar { width: 80rpx; height: 80rpx; border-radius: 50%; flex-shrink: 0; background: #f6f7f2; }
.m-info { flex: 1; padding-left: 20rpx; }
.m-name { display: block; font-size: 28rpx; font-weight: 700; }
.m-date { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 6rpx; }
.m-level { padding: 6rpx 16rpx; border-radius: 20rpx; background: #f2f9d2; color: #3c4520; font-size: 22rpx; font-weight: 600; }

.empty { padding: 120rpx 0; text-align: center; }
.empty-img { width: 200rpx; height: 160rpx; margin-bottom: 20rpx; }
.empty-tip { display: block; font-size: 26rpx; color: #9a9c97; }
.status-tip { display: block; text-align: center; padding: 48rpx 0; color: #8a8c88; font-size: 26rpx; }
.more-btn { margin-top: 20rpx; background: #fff; color: #202120; border-radius: 40rpx; font-size: 26rpx; }
</style>
