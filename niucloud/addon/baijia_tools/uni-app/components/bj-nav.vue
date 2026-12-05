<template>
  <view class="bj-nav" :class="{ solid }" :style="{ paddingTop: `${navTop}px` }">
    <view class="bj-nav-bar" :style="{ height: `${navHeight}px` }">
      <view v-if="showBack" class="bj-nav-back" @click="back">
        <text class="bj-nav-arrow">‹</text>
      </view>
      <view v-else class="bj-nav-back" />
      <text class="bj-nav-title">{{ title }}</text>
      <view class="bj-nav-back" />
    </view>
  </view>
</template>

<script setup>
const props = defineProps({
  title: { type: String, default: '' },
  showBack: { type: Boolean, default: true },
  solid: { type: Boolean, default: false }
})

const sys = uni.getSystemInfoSync()
const navTop = sys.statusBarHeight || 20
let navHeight = 44
// #ifdef MP-WEIXIN
const capsule = uni.getMenuButtonBoundingClientRect()
if (capsule && capsule.height) navHeight = capsule.height + (capsule.top - navTop) * 2
// #endif

function back() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/addon/baijia_tools/pages/home/index' })
}
</script>

<style scoped>
.bj-nav { width: 100%; box-sizing: border-box; }
.bj-nav.solid { background: #fff; }
.bj-nav-bar { display: flex; align-items: center; justify-content: space-between; padding: 0 24rpx; }
.bj-nav-back { width: 64rpx; height: 64rpx; display: flex; align-items: center; justify-content: flex-start; }
.bj-nav-arrow { font-size: 54rpx; line-height: 1; color: #202120; font-weight: 300; }
.bj-nav-title { font-size: 34rpx; font-weight: 700; color: #202120; text-align: center; flex: 1; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
</style>
