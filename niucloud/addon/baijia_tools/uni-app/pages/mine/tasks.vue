<template>
  <view class="tasks-page">
    <view class="hero">
      <BjNav title="任务中心" />
      <view class="summary">
        <view class="s-box">
          <text class="s-label">当前成长值</text>
          <text class="s-num">{{ info?.growth ?? 0 }}</text>
        </view>
        <view class="s-box border-l">
          <text class="s-label">我的积分</text>
          <text class="s-num">{{ info?.point ?? 0 }}</text>
        </view>
      </view>
    </view>

    <view class="body">
      <text class="sec-h">每日签到</text>
      <view class="task-card" @click="need('/app/pages/member/sign_in')">
        <view class="t-ico"><image class="t-img" src="/addon/baijia_tools/static/design/mine/point.png" mode="aspectFit" /></view>
        <view class="t-copy">
          <text class="t-title">每日签到领积分与成长值</text>
          <text class="t-sub">连续签到解锁更高等级兔与权益</text>
        </view>
        <view class="t-btn">去签到</view>
      </view>

      <text class="sec-h">省钱与成长任务</text>
      <view v-for="task in TASKS" :key="task.title" class="task-card" @click="run(task)">
        <view class="t-ico"><image class="t-img" :src="task.icon" mode="aspectFit" /></view>
        <view class="t-copy">
          <text class="t-title">{{ task.title }}</text>
          <text class="t-sub">{{ task.sub }}</text>
        </view>
        <view class="t-btn dark">{{ task.cta }}</view>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import BjNav from '../../components/bj-nav.vue'

const memberStore = useMemberStore()
const info = computed(() => memberStore.info)

const TASKS = [
  { icon: '/addon/baijia_tools/static/design/grid/kfc.png', title: '大牌餐饮在线点单', sub: '肯德基/麦当劳/星巴克到店自取免排队', cta: '去点单', url: '/addon/baijia_tools/pages/dining/index?brand=kfc' },
  { icon: '/addon/baijia_tools/static/design/card-movie.png', title: '特惠电影在线选座', sub: '热映大片特惠购票，边省边涨成长值', cta: '看排片', url: '/addon/baijia_tools/pages/movie/index' },
  { icon: '/addon/baijia_tools/static/design/mine/invite.png', title: '邀请好友一起省', sub: '好友首单结算享 5% 推广佣金，二级另得 1%', cta: '去邀请', url: '/addon/baijia_tools/pages/promotion/invite', needLogin: true },
  { icon: '/addon/baijia_tools/static/design/mine/help.png', title: '完善个人资料', sub: '补充微信号与生日信息，方便导师联系', cta: '去完善', url: '/addon/baijia_tools/pages/profile/index', needLogin: true }
]

const login = () => useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/mine/tasks' })
const need = (url) => (memberStore.token ? uni.navigateTo({ url }) : login())
const run = (task) => (task.needLogin ? need(task.url) : uni.navigateTo({ url: task.url }))

onShow(() => {
  if (memberStore.token) memberStore.getMemberInfo()
})
</script>

<style scoped>
.tasks-page { min-height: 100vh; background: #f8f9f5; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.hero { background: linear-gradient(180deg, #dffb63 0%, #ebfca0 80%, #f8f9f5 100%); padding-bottom: 32rpx; }
.summary { display: flex; padding: 24rpx 32rpx 8rpx; }
.s-box { flex: 1; text-align: center; }
.s-box.border-l { border-left: 1rpx solid rgba(32, 33, 32, 0.12); }
.s-label { display: block; font-size: 24rpx; color: #5b5e58; }
.s-num { display: block; font-size: 48rpx; font-weight: 800; margin-top: 8rpx; }

.body { padding: 8rpx 28rpx; }
.sec-h { display: block; font-size: 30rpx; font-weight: 800; margin: 28rpx 0 16rpx 8rpx; }
.task-card { display: flex; align-items: center; gap: 20rpx; background: #fff; border-radius: 24rpx; padding: 26rpx 24rpx; margin-bottom: 16rpx; }
.t-ico { width: 76rpx; height: 76rpx; border-radius: 20rpx; background: #f5fce0; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.t-img { width: 44rpx; height: 44rpx; }
.t-copy { flex: 1; min-width: 0; }
.t-title { display: block; font-size: 28rpx; font-weight: 700; }
.t-sub { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 6rpx; line-height: 1.4; }
.t-btn { flex-shrink: 0; padding: 12rpx 26rpx; border-radius: 30rpx; background: #d4fa20; color: #202120; font-size: 24rpx; font-weight: 700; }
.t-btn.dark { background: #202120; color: #fff; }
</style>
