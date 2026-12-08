<template>
    <view class="pt-page" :style="themeColor()">
        <template v-if="!loading">
            <view class="pt-hero">
                <!-- #ifdef MP-WEIXIN || APP-PLUS -->
                <top-tabbar :data="param" :scrollBool="topTabarObj.getScrollBool()" class="top-header" />
                <!-- #endif -->
                <view class="hero-row">
                    <view class="hero-left">
                        <text class="hero-num price-font">{{ formattedPoint }}</text>
                        <view class="hero-sub">
                            <text class="star-dot">★</text>
                            <text class="hero-label">我的积分</text>
                        </view>
                    </view>
                    <image class="hero-rabbit" src="/app/pages/member/static/point-rabbit.png" mode="aspectFit" />
                </view>
            </view>

            <view class="pt-body">
                <!-- 积分详情 -->
                <view class="sec-block">
                    <view class="sec-head">
                        <text class="sec-title">积分详情</text>
                        <view class="sec-more" @click="toLink('/app/pages/member/point_detail')">
                            <text>积分明细</text>
                            <text class="sec-arr">›</text>
                        </view>
                    </view>
                    <view class="stat-row">
                        <view class="stat-col border-r">
                            <text class="stat-num price-font">{{ fmtNum(pointInfo.point_get) }}</text>
                            <text class="stat-lbl">累计积分</text>
                        </view>
                        <view class="stat-col border-r">
                            <text class="stat-num price-font">{{ fmtNum(pointInfo.use) }}</text>
                            <text class="stat-lbl">累计消耗</text>
                        </view>
                        <view class="stat-col">
                            <text class="stat-num price-font">{{ fmtNum(pointInfo.point) }}</text>
                            <text class="stat-lbl">可用积分</text>
                        </view>
                    </view>
                </view>

                <!-- 热门活动（无灰底卡片，原版手绘插画） -->
                <view class="sec-block no-border">
                    <view class="sec-head tight">
                        <text class="sec-title">热门活动</text>
                    </view>
                    <view class="act-grid">
                        <view class="act-item" @click="toLink('/app/pages/member/sign_in')">
                            <image class="act-img" src="/app/pages/member/static/point-act-sign.png" mode="aspectFit" />
                            <text class="act-title">每日赚积分</text>
                            <text class="act-sub">每日签到</text>
                            <view class="act-pill">去签到</view>
                        </view>
                        <view class="act-item" @click="toLink('/app/pages/member/level')">
                            <image class="act-img" src="/app/pages/member/static/point-act-coupon.png" mode="aspectFit" />
                            <text class="act-title">积分当钱花</text>
                            <text class="act-sub">抵扣部分费用</text>
                            <view class="act-pill">去兑换</view>
                        </view>
                        <view class="act-item" @click="goTab('/addon/baijia_tools/pages/home/index')">
                            <image class="act-img" src="/app/pages/member/static/point-act-shop.png" mode="aspectFit" />
                            <text class="act-title">购物返积分</text>
                            <text class="act-sub">下单得积分</text>
                            <view class="act-pill">去逛逛</view>
                        </view>
                    </view>
                </view>

                <!-- 做任务领积分（始终展示，优先合并后台任务） -->
                <view class="sec-block no-border">
                    <view class="sec-head">
                        <text class="sec-title">做任务领积分</text>
                        <view class="sec-more" @click="toLink('/app/pages/member/level')">
                            <text>全部任务</text>
                            <text class="sec-arr">›</text>
                        </view>
                    </view>
                    <view v-for="(item, index) in displayTasks" :key="index" class="task-row" @click="runTask(item)">
                        <image v-if="item.imgUrl" class="task-ico-img" :src="item.imgUrl" mode="aspectFit" />
                        <view v-else class="task-ico"><text class="nc-iconfont" :class="item.icon"></text></view>
                        <view class="task-copy">
                            <text class="task-title">{{ item.title }}</text>
                            <text class="task-desc">{{ item.desc }}</text>
                        </view>
                        <view class="task-btn">{{ item.cta }}</view>
                    </view>
                </view>
            </view>
        </template>
        <loading-page :loading="loading"></loading-page>
    </view>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { redirect, img } from '@/utils/common'
import { getMemberAccountPointcount, getTaskPoint } from '@/app/api/member'
import { topTabar } from '@/utils/topTabbar'

const topTabarObj = topTabar()
const param = topTabarObj.setTopTabbarParam({
    title: '我的积分',
    topStatusBar: { textColor: '#202120', rollTextColor: '#202120' }
})

const DEFAULT_POINT_TASKS = [
    { title: '比价订单', desc: '比价订单完成后赠送1积分', cta: '去购物', icon: 'nc-icon-youhuiquanV6xx', url: '/addon/baijia_tools/pages/catalog/index' },
    { title: '霸王餐下单', desc: '霸王餐订单完成后赠送1积分', cta: '去购物', icon: 'nc-icon-youhuiV6xx', url: '/addon/baijia_tools/pages/service/index?id=bawangcan' },
    { title: 'CPS活动下单', desc: 'CPS活动订单结算完成赠送1积分', cta: '去购物', icon: 'nc-icon-biaoqianV6xx', url: '/addon/baijia_tools/pages/dining/brand?brand=kfc' },
    { title: '快递下单', desc: '快递订单完成后赠送1积分', cta: '去下单', icon: 'nc-icon-cangkushangpinshuliang', toast: '快递寄件即将上线，敬请期待' },
    { title: '商户团购下单', desc: '购买商户团购商品核销后可获得积分', cta: '去购物', icon: 'nc-icon-dianpuV6xx', url: '/addon/baijia_tools/pages/catalog/index' }
]

const pointInfo = ref<any>({})
const pointList = ref<any[]>([])
const loading = ref(true)

const fmtNum = (val: any) => Number(val || 0).toLocaleString('en-US')
const formattedPoint = computed(() => fmtNum(pointInfo.value.point))

const displayTasks = computed(() => {
    if (!pointList.value.length) return DEFAULT_POINT_TASKS
    return pointList.value.map((item: any) => ({
        title: item.title,
        desc: item.desc,
        cta: item.button?.text || '去完成',
        icon: 'nc-icon-jifenduihuanV6xx1',
        imgUrl: item.icon ? img(item.icon) : '',
        url: item.button?.wap_redirect || ''
    }))
})

onLoad(async () => {
    try {
        const pointInfoRes: any = await getMemberAccountPointcount()
        const pointListRes: any = await getTaskPoint()
        pointInfo.value = pointInfoRes?.data || {}
        pointList.value = Array.isArray(pointListRes?.data) ? pointListRes.data : []
    } catch (e) {}
    loading.value = false
})

const toLink = (url = '', p = {}) => {
    if (!url) return
    redirect({ url, param: p })
}

const goTab = (url: string) => {
    uni.switchTab({ url })
}

const runTask = (task: any) => {
    if (task.toast) {
        uni.showToast({ title: task.toast, icon: 'none' })
        return
    }
    if (task.url) redirect({ url: task.url })
}
</script>

<style lang="scss" scoped>
.pt-page {
    min-height: 100vh;
    background: #ffffff;
    color: #202120;
    padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
}

.pt-hero {
    background: linear-gradient(180deg, #d8fa67 0%, #e6fc9f 42%, #f4fdde 76%, #ffffff 100%);
    padding-bottom: 16rpx;
}

.hero-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 20rpx 36rpx 12rpx 44rpx;
}

.hero-left {
    display: flex;
    flex-direction: column;
}

.hero-num {
    font-size: 76rpx;
    font-weight: 800;
    line-height: 1.08;
    color: #1d1e1d;
    letter-spacing: -1rpx;
}

.hero-sub {
    display: flex;
    align-items: center;
    gap: 10rpx;
    margin-top: 14rpx;
}

.star-dot {
    width: 34rpx;
    height: 34rpx;
    line-height: 34rpx;
    text-align: center;
    border-radius: 50%;
    background: #ffd84d;
    color: #ffffff;
    font-size: 20rpx;
}

.hero-label {
    font-size: 26rpx;
    color: #6b7064;
}

.hero-rabbit {
    width: 236rpx;
    height: 222rpx;
    flex-shrink: 0;
}

.pt-body {
    padding: 0 32rpx;
}

.sec-block {
    padding: 28rpx 0;
    border-bottom: 1rpx solid #f2f3f0;
}

.sec-block.no-border {
    border-bottom: none;
}

.sec-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 24rpx;
}

.sec-head.tight {
    margin-bottom: 20rpx;
}

.sec-title {
    font-size: 32rpx;
    font-weight: 800;
    color: #1d1e1d;
}

.sec-more {
    display: flex;
    align-items: center;
    gap: 6rpx;
    font-size: 24rpx;
    color: #8c8f88;
}

.sec-arr {
    font-size: 28rpx;
}

.stat-row {
    display: flex;
    align-items: center;
    padding: 28rpx 0 12rpx;
    border-top: 1rpx solid #f4f5f2;
}

.stat-col {
    flex: 1;
    text-align: center;
    display: flex;
    flex-direction: column;
}

.stat-col.border-r {
    border-right: 1rpx solid #f1f2ef;
}

.stat-num {
    font-size: 40rpx;
    font-weight: 800;
    color: #1d1e1d;
}

.stat-lbl {
    margin-top: 10rpx;
    font-size: 23rpx;
    color: #8c8f88;
}

/* 热门活动：纯白底三列 + 原版手绘插画 */
.act-grid {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    padding: 8rpx 0 12rpx;
}

.act-item {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}

.act-img {
    width: 112rpx;
    height: 92rpx;
    margin-bottom: 12rpx;
    display: block;
}

.act-title {
    font-size: 26rpx;
    font-weight: 700;
    color: #1d1e1d;
}

.act-sub {
    margin-top: 6rpx;
    font-size: 21rpx;
    color: #8c8f88;
}

.act-pill {
    margin-top: 16rpx;
    min-width: 122rpx;
    height: 48rpx;
    line-height: 48rpx;
    padding: 0 24rpx;
    border-radius: 999rpx;
    background: #e7fc72;
    color: #1d1e1d;
    font-size: 22rpx;
    font-weight: 700;
    box-sizing: border-box;
}

/* 做任务领积分 */
.task-row {
    display: flex;
    align-items: center;
    gap: 20rpx;
    padding: 24rpx 0;
}

.task-ico {
    width: 72rpx;
    height: 72rpx;
    border-radius: 50%;
    background: #f5f6f4;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #202120;
    font-size: 34rpx;
    flex-shrink: 0;
}

.task-ico-img {
    width: 72rpx;
    height: 72rpx;
    border-radius: 50%;
    flex-shrink: 0;
}

.task-copy {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.task-title {
    font-size: 28rpx;
    font-weight: 700;
    color: #1d1e1d;
}

.task-desc {
    margin-top: 8rpx;
    font-size: 22rpx;
    color: #8c8f88;
}

.task-btn {
    min-width: 124rpx;
    height: 56rpx;
    line-height: 56rpx;
    text-align: center;
    padding: 0 26rpx;
    border-radius: 999rpx;
    background: #202120;
    color: #ffffff;
    font-size: 23rpx;
    font-weight: 600;
    flex-shrink: 0;
    box-sizing: border-box;
}
</style>
