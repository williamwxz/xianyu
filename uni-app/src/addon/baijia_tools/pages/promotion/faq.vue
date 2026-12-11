<template>
  <view class="faq-page">
    <view v-for="(item, i) in FAQS" :key="i" class="qa-item">
      <text class="q">问：{{ item.q }}</text>
      <text class="a">答：{{ item.a }}</text>
    </view>
  </view>
</template>

<script setup>
import { PROMOTION_RULES as FAQS } from '../../lib/promotion-rules.mjs'
</script>

<style scoped>
.faq-page { min-height: 100vh; background: #fff; color: #202120; padding: 16rpx 36rpx 60rpx; }
.qa-item { padding: 32rpx 0; border-bottom: 1rpx solid #f2f2ee; }
.q { display: block; font-size: 30rpx; font-weight: 700; color: #202120; margin-bottom: 12rpx; }
.a { display: block; font-size: 26rpx; color: #6e706b; line-height: 1.65; }
</style>
