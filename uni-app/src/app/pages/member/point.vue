<template>
    <view class="pt-page" :style="themeColor()">
        <template v-if="!loading">
            <view class="pt-hero">
                <!-- #ifdef MP-WEIXIN || APP-PLUS -->
                <top-tabbar :data="param" :scrollBool="topTabarObj.getScrollBool()" class="top-header" />
                <!-- #endif -->
                <view class="hero-row">
                    <view class="hero-left">
                        <text class="hero-num price-font">{{ pointInfo.point || 0 }}</text>
                        <view class="hero-sub">
                            <text class="star-dot">★</text>
                            <text class="hero-label">我的积分</text>
                        </view>
                    </view>
                    <image class="hero-rabbit" src="/static/design/rabbits/lv1.png" mode="aspectFit" />
                </view>
            </view>

            <view class="pt-body">
                <view class="sec-card">
                    <view class="sec-head">
                        <text class="sec-title">积分详情</text>
                        <view class="sec-more" @click="toLink('/app/pages/member/point_detail')">
                            <text>积分明细</text>
                            <text class="sec-arr">›</text>
                        </view>
                    </view>
                    <view class="stat-row">
                        <view class="stat-col">
                            <text class="stat-num price-font">{{ pointInfo.point_get || 0 }}</text>
                            <text class="stat-lbl">累计积分</text>
                        </view>
                        <view class="stat-col">
                            <text class="stat-num price-font">{{ pointInfo.use || 0 }}</text>
                            <text class="stat-lbl">累计消耗</text>
                        </view>
                        <view class="stat-col">
                            <text class="stat-num price-font">{{ pointInfo.point || 0 }}</text>
                            <text class="stat-lbl">可用积分</text>
                        </view>
                    </view>
                </view>

                <view class="sec-card">
                    <view class="sec-head">
                        <text class="sec-title">热门活动</text>
                    </view>
                    <view class="act-grid">
                        <view class="act-item" @click="toLink('/app/pages/member/sign_in')">
                            <view class="act-ico"><text class="nc-iconfont nc-icon-a-riliV6xx-36 act-glyph"></text></view>
                            <text class="act-title">每日赚积分</text>
                            <text class="act-sub">每日签到</text>
                            <view class="act-pill">去签到</view>
                        </view>
                        <view class="act-item" @click="toLink('/addon/baijia_tools/pages/mine/tasks')">
                            <view class="act-ico"><text class="nc-iconfont nc-icon-jifenduihuanV6xx1 act-glyph"></text></view>
                            <text class="act-title">积分当钱花</text>
                            <text class="act-sub">抵扣部分费用</text>
                            <view class="act-pill">去兑换</view>
                        </view>
                        <view class="act-item" @click="toLink('/addon/baijia_tools/pages/home/index')">
                            <view class="act-ico"><text class="nc-iconfont nc-icon-gouwuV6xx1 act-glyph"></text></view>
                            <text class="act-title">购物返积分</text>
                            <text class="act-sub">下单得积分</text>
                            <view class="act-pill">去逛逛</view>
                        </view>
                    </view>
                </view>

                <view class="sec-card" v-if="pointList.length">
                    <view class="sec-head">
                        <text class="sec-title">做任务领积分</text>
                        <view class="sec-more" @click="toLink('/addon/baijia_tools/pages/mine/tasks')">
                            <text>全部任务</text>
                            <text class="sec-arr">›</text>
                        </view>
                    </view>
                    <view v-for="(item, index) in pointList" :key="index" class="task-row">
                        <image v-if="item.icon" class="task-ico" :src="img(item.icon)" mode="aspectFit" />
                        <view v-else class="task-ico task-ico-fallback"><text class="nc-iconfont nc-icon-jifenduihuanV6xx1"></text></view>
                        <view class="task-copy">
                            <text class="task-title">{{ item.title }}</text>
                            <text class="task-desc">{{ item.desc }}</text>
                        </view>
                        <button v-if="item.button" class="task-btn" @click="toLink(item.button.wap_redirect)">{{ item.button.text }}</button>
                    </view>
                </view>
            </view>
        </template>
        <loading-page :loading="loading"></loading-page>
    </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { redirect, img } from '@/utils/common';
import { getMemberAccountPointcount, getTaskPoint } from '@/app/api/member';
import { topTabar } from '@/utils/topTabbar'

const topTabarObj = topTabar()
let param = topTabarObj.setTopTabbarParam({ title: '我的积分', topStatusBar: { textColor: '#202120', rollTextColor: '#202120' } })

const pointInfo = ref<any>({});
const pointList = ref<any[]>([]);
const loading = ref(true)
onLoad(async () => {
    let pointInfoRes: any = await getMemberAccountPointcount()
    let pointListRes: any = await getTaskPoint()
    pointInfo.value = pointInfoRes.data || {}
    pointList.value = pointListRes.data || []
    loading.value = false
})
const toLink = (url = '', param = {}) => {
    redirect({ url, param })
}
</script>

<style lang="scss" scoped>
.pt-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.pt-hero { background: linear-gradient(180deg, #dffb63 0%, #f1ffc0 72%, #fff 100%); padding-bottom: 24rpx; }
.hero-row { display: flex; align-items: center; justify-content: space-between; padding: 36rpx 40rpx 20rpx; }
.hero-left { display: flex; flex-direction: column; }
.hero-num { font-size: 72rpx; font-weight: 800; line-height: 1.1; color: #202120; }
.hero-sub { display: flex; align-items: center; gap: 8rpx; margin-top: 12rpx; }
.star-dot { width: 32rpx; height: 32rpx; line-height: 32rpx; text-align: center; border-radius: 50%; background: #ffd43b; color: #fff; font-size: 20rpx; }
.hero-label { font-size: 25rpx; color: #5b6052; }
.hero-rabbit { width: 164rpx; height: 164rpx; flex-shrink: 0; }

.pt-body { padding: 0 32rpx; }
.sec-card { padding: 28rpx 0; border-bottom: 1rpx solid #f3f3f0; }
.sec-card:last-child { border-bottom: none; }
.sec-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 28rpx; }
.sec-title { font-size: 32rpx; font-weight: 800; color: #202120; }
.sec-more { display: flex; align-items: center; gap: 4rpx; font-size: 24rpx; color: #8c8f88; }
.sec-arr { font-size: 28rpx; }

.stat-row { display: flex; align-items: center; padding: 8rpx 0; }
.stat-col { flex: 1; text-align: center; display: flex; flex-direction: column; }
.stat-num { font-size: 40rpx; font-weight: 800; color: #202120; }
.stat-lbl { margin-top: 8rpx; font-size: 23rpx; color: #8c8f88; }

.act-grid { display: flex; gap: 16rpx; }
.act-item { flex: 1; display: flex; flex-direction: column; align-items: center; text-align: center; padding: 20rpx 10rpx; border-radius: 20rpx; background: #fafbf7; }
.act-ico { width: 72rpx; height: 72rpx; border-radius: 20rpx; background: #f0f9d4; display: flex; align-items: center; justify-content: center; margin-bottom: 12rpx; }
.act-glyph { font-size: 36rpx; color: #202120; }
.act-title { font-size: 26rpx; font-weight: 700; color: #202120; }
.act-sub { margin-top: 6rpx; font-size: 21rpx; color: #8c8f88; }
.act-pill { margin-top: 16rpx; padding: 8rpx 26rpx; border-radius: 24rpx; background: #d4fa20; color: #202120; font-size: 22rpx; font-weight: 700; }

.task-row { display: flex; align-items: center; gap: 20rpx; padding: 20rpx 0; border-bottom: 1rpx solid #f5f5f2; }
.task-row:last-child { border-bottom: none; }
.task-ico { width: 64rpx; height: 64rpx; border-radius: 50%; background: #f6f7f2; flex-shrink: 0; }
.task-ico-fallback { display: flex; align-items: center; justify-content: center; color: #202120; font-size: 32rpx; }
.task-copy { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.task-title { font-size: 28rpx; font-weight: 700; color: #202120; }
.task-desc { margin-top: 6rpx; font-size: 22rpx; color: #8c8f88; }
.task-btn { margin: 0; padding: 0 28rpx; height: 56rpx; line-height: 56rpx; border-radius: 28rpx; background: #202120; color: #fff; font-size: 23rpx; font-weight: 600; flex-shrink: 0; }
.task-btn::after { border: none; }
</style>
