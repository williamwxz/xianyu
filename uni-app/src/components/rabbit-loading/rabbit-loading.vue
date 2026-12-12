<template>
  <!-- 小兔溜购物车 loading, used for every loading state in the mini program.
       inline: in-flow block (lists, sheets). page: fills the screen over a page that is still loading. -->
  <view v-if="show && blocking" :class="['rabbit-loading', `rabbit-loading--${mode}`]" :style="mode === 'page' && bgColor ? { background: bgColor } : {}" @touchmove.stop.prevent>
    <view class="rabbit-loading__box">
      <image class="rabbit-loading__gif" :style="{ width: `${size}rpx`, height: `${Math.round(size * 264 / 320)}rpx` }" :src="RABBIT_GIF" mode="aspectFit" />
      <text v-if="text" class="rabbit-loading__text">{{ text }}</text>
    </view>
  </view>
  <!-- overlay without mask: shown on top but lets taps and scrolling reach the page -->
  <view v-else-if="show" class="rabbit-loading rabbit-loading--overlay rabbit-loading--passthrough">
    <view class="rabbit-loading__box">
      <image class="rabbit-loading__gif" :style="{ width: `${size}rpx`, height: `${Math.round(size * 264 / 320)}rpx` }" :src="RABBIT_GIF" mode="aspectFit" />
      <text v-if="text" class="rabbit-loading__text">{{ text }}</text>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { RABBIT_GIF } from '@/utils/rabbitLoading'
const props = defineProps({
  show: { type: Boolean, default: true },
  mode: { type: String, default: 'inline' }, // inline | page | overlay
  size: { type: Number, default: 200 },
  text: { type: String, default: '' },
  bgColor: { type: String, default: '' },
  mask: { type: Boolean, default: true } // overlay only: false = touches pass through
})
const blocking = computed(() => props.mode !== 'overlay' || props.mask)
</script>

<style lang="scss" scoped>
.rabbit-loading { display: flex; align-items: center; justify-content: center; }
.rabbit-loading--inline { width: 100%; padding: 24rpx 0; }
.rabbit-loading--page { position: fixed; left: 0; top: 0; right: 0; bottom: 0; z-index: 9998; background: #fff; }
.rabbit-loading--overlay { position: fixed; left: 0; top: 0; right: 0; bottom: 0; z-index: 99999; background: rgba(255, 255, 255, .55); }
.rabbit-loading--overlay .rabbit-loading__box { padding: 24rpx 36rpx 28rpx; border-radius: 32rpx; background: #fff; box-shadow: 0 12rpx 40rpx rgba(32, 33, 32, .12); }
.rabbit-loading--passthrough { background: transparent; pointer-events: none; }
.rabbit-loading__box { display: flex; flex-direction: column; align-items: center; }
.rabbit-loading__gif { display: block; }
.rabbit-loading__text { margin-top: 8rpx; font-size: 24rpx; color: #8a8b86; }
</style>
