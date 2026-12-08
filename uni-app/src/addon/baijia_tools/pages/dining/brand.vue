<template>
  <view class="brand-page">
    <!-- 顶部透明返回栏 -->
    <view class="nav-bar" :style="{ paddingTop: `${navTop}px`, height: `${navHeight}px` }">
      <view class="nav-back" @click="goBack">
        <text class="nc-iconfont nc-icon-zuoV6xx nav-back-ico"></text>
      </view>
    </view>

    <!-- 品牌全幅主视觉（含标题 + 3D 品牌袋 + 高清美食主图，从服务器远程加载，不占分包体积） -->
    <view class="hero-wrap">
      <image class="hero-img" :src="heroUrl" mode="widthFix" />
      <view class="hero-fade"></view>
    </view>

    <!-- 底部票券风交互卡片 -->
    <view class="bottom-area">
      <view class="ticket-card">
        <!-- 必胜客：到店自取 + 扫码点餐双列 -->
        <view v-if="isPizzaHut" class="ticket-top dual">
          <view class="dual-item" @click="enterOrder">
            <text class="nc-iconfont nc-icon-gouwuV6xx1 dual-ico"></text>
            <view class="dual-label-row">
              <text class="dual-title">到店自取</text>
              <text class="nc-iconfont nc-icon-youV6xx dual-arrow"></text>
            </view>
          </view>
          <view class="dual-sep"></view>
          <view class="dual-item" @click="enterOrder">
            <text class="nc-iconfont nc-icon-saotiaoxingmaV6xx dual-ico"></text>
            <view class="dual-label-row">
              <text class="dual-title">扫码点餐</text>
              <text class="nc-iconfont nc-icon-youV6xx dual-arrow"></text>
            </view>
          </view>
        </view>

        <!-- 即将上线品牌（库迪/瑞幸/汉堡王/喜茶/百果园） -->
        <view v-else-if="isComingSoon" class="ticket-top single" @click="onComingSoon">
          <view class="top-left">
            <view class="bag-box muted">
              <text class="nc-iconfont nc-icon-gouwuV6xx1 bag-ico"></text>
            </view>
            <view class="top-copy">
              <text class="top-title">即将上线</text>
              <text class="top-sub">正在对接官方直连点餐，敬请期待</text>
            </view>
          </view>
          <view class="soon-pill">敬请期待</view>
        </view>

        <!-- 常规可点餐品牌（麦当劳/肯德基/星巴克/奈雪的茶） -->
        <view v-else class="ticket-top single" @click="enterOrder">
          <view class="top-left">
            <view class="bag-box">
              <text class="nc-iconfont nc-icon-gouwuV6xx1 bag-ico"></text>
            </view>
            <view class="top-copy">
              <text class="top-title">到店自取</text>
              <text class="top-sub">营业时间 08:20-22:00</text>
            </view>
          </view>
          <view class="go-circle">
            <text class="nc-iconfont nc-icon-youV6xx go-ico"></text>
          </view>
        </view>

        <!-- 票券虚线分割 + 左右缺口 -->
        <view class="ticket-split">
          <view class="notch left"></view>
          <view class="dash-line"></view>
          <view class="notch right"></view>
        </view>

        <!-- 底部：我的订单 | 在线客服 -->
        <view class="ticket-foot">
          <view class="foot-item" @click="goOrders">
            <text class="nc-iconfont nc-icon-dingdanliebiao foot-ico"></text>
            <text class="foot-text">我的订单</text>
          </view>
          <view class="foot-sep"></view>
          <!-- #ifdef MP-WEIXIN -->
          <button class="foot-item foot-btn" open-type="contact">
            <image class="foot-img" src="/addon/baijia_tools/static/design/mine/help.png" mode="aspectFit" />
            <text class="foot-text">在线客服</text>
          </button>
          <!-- #endif -->
          <!-- #ifndef MP-WEIXIN -->
          <view class="foot-item" @click="goService">
            <image class="foot-img" src="/addon/baijia_tools/static/design/mine/help.png" mode="aspectFit" />
            <text class="foot-text">在线客服</text>
          </view>
          <!-- #endif -->
        </view>
      </view>

      <text class="disclaimer">第三方代点餐服务，与品牌官方无关</text>
    </view>
  </view>
</template>

<script setup>
import { ref, computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { img } from '@/utils/common'
import { getService } from '../../lib/services.mjs'

const brandId = ref('mcdonalds')
const navTop = ref(44)
const navHeight = ref(44)

// #ifdef MP-WEIXIN
try {
  const rect = uni.getMenuButtonBoundingClientRect()
  if (rect && rect.top) {
    navTop.value = rect.top
    navHeight.value = rect.height
  }
} catch (e) {}
// #endif

const service = computed(() => getService(brandId.value) || getService('mcdonalds'))
const isComingSoon = computed(() => Boolean(service.value?.comingSoon))
const isPizzaHut = computed(() => brandId.value === 'pizzahut')
const heroUrl = computed(() => img(`static/baijia_tools/dining-hero/${brandId.value}.jpg`))

onLoad((opts) => {
  if (opts?.brand && getService(opts.brand)) {
    brandId.value = opts.brand
  }
})

const goBack = () => {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
  } else {
    uni.switchTab({ url: '/addon/baijia_tools/pages/home/index' })
  }
}

const enterOrder = () => {
  uni.navigateTo({ url: `/addon/baijia_tools/pages/dining/index?brand=${brandId.value}` })
}

const onComingSoon = () => {
  uni.showToast({ title: `${service.value?.name || '该品牌'}点餐即将上线，敬请期待`, icon: 'none' })
}

const goOrders = () => {
  uni.navigateTo({ url: '/addon/baijia_tools/pages/orders/index' })
}

const goService = () => {
  uni.navigateTo({ url: '/app/pages/member/contact' })
}
</script>

<style scoped>
.brand-page {
  min-height: 100vh;
  background: linear-gradient(180deg, #eafb9d 0%, #f4fbd2 44%, #fbfaeb 100%);
  color: #202120;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding-bottom: calc(36rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
}

.nav-bar {
  display: flex;
  align-items: center;
  padding-left: 24rpx;
  padding-right: 24rpx;
  position: relative;
  z-index: 5;
}

.nav-back {
  width: 64rpx;
  height: 64rpx;
  display: flex;
  align-items: center;
  justify-content: flex-start;
}

.nav-back-ico {
  font-size: 40rpx;
  color: #202120;
  font-weight: 600;
}

.hero-wrap {
  position: relative;
  width: 100%;
  flex-shrink: 0;
}

.hero-img {
  width: 100%;
  display: block;
}

.hero-fade {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 120rpx;
  background: linear-gradient(180deg, rgba(251, 250, 235, 0) 0%, #fbfaeb 100%);
  pointer-events: none;
}

.bottom-area {
  padding: 0 30rpx;
  margin-top: -36rpx;
  position: relative;
  z-index: 4;
}

.ticket-card {
  background: #ffffff;
  border-radius: 32rpx;
  box-shadow: 0 12rpx 32rpx rgba(32, 33, 32, 0.06);
  overflow: hidden;
}

.ticket-top.single {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 36rpx 36rpx 32rpx;
}

.top-left {
  display: flex;
  align-items: center;
  gap: 24rpx;
  flex: 1;
  min-width: 0;
}

.bag-box {
  width: 84rpx;
  height: 84rpx;
  border-radius: 22rpx;
  background: #f8faef;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.bag-box.muted {
  background: #f4f5f2;
}

.bag-ico {
  font-size: 44rpx;
  color: #202120;
}

.top-copy {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.top-title {
  font-size: 40rpx;
  font-weight: 800;
  color: #202120;
  line-height: 1.2;
}

.top-sub {
  font-size: 22rpx;
  color: #8a8c88;
  margin-top: 8rpx;
}

.go-circle {
  width: 68rpx;
  height: 68rpx;
  border-radius: 50%;
  background: #d4fa20;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.go-ico {
  font-size: 32rpx;
  color: #202120;
  font-weight: 700;
}

.soon-pill {
  padding: 12rpx 24rpx;
  border-radius: 999rpx;
  background: #f2f3ef;
  color: #6b6e66;
  font-size: 24rpx;
  font-weight: 600;
  flex-shrink: 0;
}

/* 必胜客双列 */
.ticket-top.dual {
  display: flex;
  align-items: center;
  padding: 36rpx 16rpx 32rpx;
}

.dual-item {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 14rpx;
}

.dual-ico {
  font-size: 52rpx;
  color: #202120;
}

.dual-label-row {
  display: flex;
  align-items: center;
  gap: 4rpx;
}

.dual-title {
  font-size: 32rpx;
  font-weight: 800;
  color: #202120;
}

.dual-arrow {
  font-size: 26rpx;
  color: #8a8c88;
}

.dual-sep {
  width: 2rpx;
  height: 88rpx;
  background: #f0f1ed;
}

/* 票券虚线分割 */
.ticket-split {
  position: relative;
  height: 28rpx;
  display: flex;
  align-items: center;
  padding: 0 32rpx;
}

.dash-line {
  width: 100%;
  border-top: 2rpx dashed #ebece6;
}

.notch {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  width: 28rpx;
  height: 28rpx;
  border-radius: 50%;
  background: #fbfaeb;
}

.notch.left {
  left: -14rpx;
}

.notch.right {
  right: -14rpx;
}

/* 底部双栏 */
.ticket-foot {
  display: flex;
  align-items: center;
  height: 104rpx;
}

.foot-item {
  flex: 1;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12rpx;
}

.foot-btn {
  background: transparent;
  border: none;
  margin: 0;
  padding: 0;
  line-height: normal;
}

.foot-btn::after {
  border: none;
}

.foot-ico {
  font-size: 34rpx;
  color: #202120;
}

.foot-img {
  width: 34rpx;
  height: 34rpx;
}

.foot-text {
  font-size: 28rpx;
  font-weight: 600;
  color: #202120;
}

.foot-sep {
  width: 2rpx;
  height: 36rpx;
  background: #efefe9;
}

.disclaimer {
  display: block;
  text-align: center;
  font-size: 22rpx;
  color: #a4a6a0;
  margin-top: 24rpx;
}
</style>
