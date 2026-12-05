<template>
  <view class="faq-page">
    <view v-for="(item, i) in FAQS" :key="i" class="qa-item">
      <text class="q">问：{{ item.q }}</text>
      <text class="a">答：{{ item.a }}</text>
    </view>
  </view>
</template>

<script setup>
const FAQS = [
  {
    q: '佣金什么时候到账？',
    a: '下级订单完成后进入待结算，上游平台结算完成后会自动入账，可在「我的佣金」中申请提现。'
  },
  {
    q: '如何查看下级？',
    a: '在「推广管理 → 我的粉丝 / 我的团队」或「收益明细 → 数据明细」中可查看团队成员和分销订单。'
  },
  {
    q: '返佣比例如何计算？',
    a: '依据平台当前分销规则结算，收益明细页顶部会展示您当前的一级返佣比例。'
  },
  {
    q: '合伙人小店和邀请好友有什么区别？',
    a: '顾客通过您的小店链接或店铺码进入下单的订单归属小店统计；好友通过您的邀请注册后的消费归属推广团队统计。'
  }
]
</script>

<style scoped>
.faq-page { min-height: 100vh; background: #fff; color: #202120; padding: 16rpx 36rpx 60rpx; }
.qa-item { padding: 32rpx 0; border-bottom: 1rpx solid #f2f2ee; }
.q { display: block; font-size: 30rpx; font-weight: 700; color: #202120; margin-bottom: 12rpx; }
.a { display: block; font-size: 26rpx; color: #6e706b; line-height: 1.65; }
</style>
