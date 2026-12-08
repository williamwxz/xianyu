<template>
    <view :style="themeColor()" class="level-page">
        <!-- 顶部渐变主视觉（精确匹配 Moonvy 5 档渐变色） -->
        <view class="hero" :style="{ background: activeTier.heroBg, paddingTop: `${navTop}px` }">
            <view class="nav-bar" :style="{ height: `${navHeight}px` }">
                <view class="nav-back" @click="goBack">
                    <text class="nc-iconfont nc-icon-zuoV6xx nav-back-icon"></text>
                </view>
                <text class="nav-title">会员等级</text>
                <view class="nav-right-spacer"></view>
            </view>

            <!-- 兔子 + 漂浮 3D 徽章轮播（透明抠图，零白底） -->
            <view class="stage-wrap">
                <view class="arrow-btn left" :class="{ disabled: currentIndex <= 0 }" @click="step(-1)">
                    <text class="nc-iconfont nc-icon-zuoV6xx arrow-ico"></text>
                </view>

                <swiper
                    class="tier-swiper"
                    :current="currentIndex"
                    @change="onSwiperChange"
                    :circular="false"
                    :duration="260"
                >
                    <swiper-item v-for="tier in tiers" :key="tier.key" class="tier-slide">
                        <image class="stage-img" :src="tier.stageImg" mode="aspectFit" />
                    </swiper-item>
                </swiper>

                <view class="arrow-btn right" :class="{ disabled: currentIndex >= tiers.length - 1 }" @click="step(1)">
                    <text class="nc-iconfont nc-icon-youV6xx arrow-ico"></text>
                </view>
            </view>

            <!-- 弧形节点进度条（三点对称，左右可点切换） -->
            <view class="arc-track">
                <view class="arc-curve" :style="{ borderColor: activeTier.arcColor }"></view>
                <view class="arc-nodes">
                    <view class="arc-side" @click="prevTier && selectTier(currentIndex - 1)">
                        <view class="arc-dot" :style="{ background: activeTier.dotColor }"></view>
                        <text class="arc-label">{{ prevTier ? prevTier.name : '' }}</text>
                    </view>

                    <view class="arc-center">
                        <view class="arc-dot active"></view>
                    </view>

                    <view class="arc-side right" @click="nextTier && selectTier(currentIndex + 1)">
                        <view class="arc-dot" :style="{ background: activeTier.dotColor }"></view>
                        <text class="arc-label">{{ nextTier ? nextTier.name : '' }}</text>
                    </view>
                </view>
            </view>

            <!-- 等级标题与副标题 -->
            <view class="tier-meta">
                <text class="tier-name">{{ activeTier.name }}</text>
                <text class="tier-sub">{{ tierSubText }}</text>
            </view>
        </view>

        <!-- 下半部分白色内容区 -->
        <view class="content-sheet">
            <!-- 会员权益 -->
            <view v-if="activeTier.benefits.length" class="section">
                <text class="sec-title">会员权益</text>
                <view class="benefits-grid">
                    <view
                        v-for="(b, idx) in activeTier.benefits"
                        :key="idx"
                        class="benefit-item"
                    >
                        <view class="benefit-ico" :style="{ background: activeTier.iconTint }">
                            <image v-if="b.imgUrl" class="benefit-img" :src="b.imgUrl" mode="aspectFit" />
                            <text v-else class="nc-iconfont benefit-font" :class="b.icon"></text>
                        </view>
                        <text class="benefit-text">{{ b.title }}</text>
                    </view>
                </view>
            </view>

            <!-- 升级礼包（票券缺口 + 虚线分割 + Moonvy 原版图标） -->
            <view v-if="activeTier.gifts.length" class="section">
                <text class="sec-title">升级礼包</text>
                <view class="gifts-row">
                    <view v-for="(g, idx) in activeTier.gifts" :key="idx" class="gift-ticket">
                        <view class="ticket-notch left"></view>
                        <view class="gift-left">
                            <text class="gift-label">{{ g.label }}</text>
                            <view class="gift-val-row">
                                <text class="gift-num price-font">{{ g.amount }}</text>
                                <text v-if="g.unit" class="gift-unit">{{ g.unit }}</text>
                            </view>
                        </view>
                        <view class="gift-divider"></view>
                        <view class="gift-right">
                            <image class="gift-img" :src="g.iconImg" mode="aspectFit" />
                        </view>
                        <view class="ticket-notch right"></view>
                    </view>
                </view>
            </view>

            <!-- 成长任务 -->
            <view class="section tasks-section">
                <text class="sec-title">成长任务</text>
                <view class="task-list">
                    <view
                        v-for="(task, idx) in displayTasks"
                        :key="task.key || idx"
                        class="task-row"
                        @click="runTask(task)"
                    >
                        <view class="task-ico-box">
                            <image v-if="task.imgUrl" class="task-img" :src="task.imgUrl" mode="aspectFit" />
                            <text v-else class="nc-iconfont task-ico" :class="task.icon"></text>
                        </view>
                        <view class="task-info">
                            <text class="task-title">{{ task.title }}</text>
                            <text class="task-desc">{{ task.desc }}</text>
                        </view>
                        <view class="task-btn">{{ task.cta }}</view>
                    </view>
                </view>
            </view>
        </view>
    </view>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { getMemberLevel, getTaskGrowth } from '@/app/api/member'
import { img, redirect, getToken } from '@/utils/common'
import useMemberStore from '@/stores/member'

interface BenefitItem {
    title: string
    icon: string
    imgUrl?: string
}

interface GiftItem {
    label: string
    amount: string
    unit: string
    iconImg: string
}

interface TierSpec {
    key: string
    levelId?: number
    name: string
    roleLabel: string
    growth: number
    hidden?: boolean
    stageImg: string
    heroBg: string
    arcColor: string
    dotColor: string
    iconTint: string
    benefits: BenefitItem[]
    gifts: GiftItem[]
}

interface GrowthTaskItem {
    key: string
    title: string
    desc: string
    cta: string
    icon: string
    imgUrl?: string
    url?: string
    mode?: 'navigateTo' | 'switchTab' | 'redirectTo'
    toast?: string
}

const DEFAULT_TIERS: TierSpec[] = [
    {
        key: 'lv1',
        name: '干饭萌新',
        roleLabel: '普通会员',
        growth: 10,
        stageImg: '/app/pages/member/static/lv1-stage.png',
        heroBg: 'linear-gradient(135deg, #F7F68B 0%, #EEF982 55%, #E6FC7B 100%)',
        arcColor: 'rgba(132, 204, 22, 0.32)',
        dotColor: '#84CC16',
        iconTint: '#F2F6E1',
        benefits: [
            { title: '单单多返1元', icon: 'nc-icon-qianbaoV6xx' },
            { title: '快递分销', icon: 'nc-icon-cangkushangpinshuliang' }
        ],
        gifts: []
    },
    {
        key: 'lv2',
        name: '薅毛学徒',
        roleLabel: '铜牌会员',
        growth: 500,
        stageImg: '/app/pages/member/static/lv2-stage.png',
        heroBg: 'linear-gradient(135deg, #FDE0E5 0%, #FEE8E7 55%, #FFF0E9 100%)',
        arcColor: 'rgba(249, 115, 22, 0.24)',
        dotColor: '#FB9274',
        iconTint: '#FBF0EC',
        benefits: [
            { title: '可享9.8折', icon: 'nc-icon-biaoqianV6xx' },
            { title: '单单多返1元', icon: 'nc-icon-qianbaoV6xx' },
            { title: '快递分销', icon: 'nc-icon-cangkushangpinshuliang' },
            { title: 'VIP专属权益', icon: 'nc-icon-huiyuandengjiV6xx' }
        ],
        gifts: [
            { label: '红包', amount: '1', unit: '元', iconImg: '/app/pages/member/static/gift-hongbao.png' },
            { label: '积分', amount: '40', unit: '', iconImg: '/app/pages/member/static/gift-point.png' }
        ]
    },
    {
        key: 'lv3',
        name: '折扣猎人',
        roleLabel: '银牌会员',
        growth: 2000,
        stageImg: '/app/pages/member/static/lv3-stage.png',
        heroBg: 'linear-gradient(135deg, #CFEAFF 0%, #DFF0FF 55%, #EDF6FF 100%)',
        arcColor: 'rgba(59, 130, 246, 0.24)',
        dotColor: '#60A5FA',
        iconTint: '#EDF4FB',
        benefits: [
            { title: '可享9折', icon: 'nc-icon-biaoqianV6xx' },
            { title: '单单多返0.5元', icon: 'nc-icon-qianbaoV6xx' },
            { title: '快递分销', icon: 'nc-icon-cangkushangpinshuliang' },
            { title: 'VIP专属权益', icon: 'nc-icon-huiyuandengjiV6xx' }
        ],
        gifts: [
            { label: '红包', amount: '1', unit: '元', iconImg: '/app/pages/member/static/gift-hongbao.png' },
            { label: '积分', amount: '50', unit: '', iconImg: '/app/pages/member/static/gift-point.png' }
        ]
    },
    {
        key: 'lv4',
        name: '省钱卷王',
        roleLabel: '金牌会员',
        growth: 5000,
        stageImg: '/app/pages/member/static/lv4-stage.png',
        heroBg: 'linear-gradient(135deg, #FFEFBD 0%, #FEF4D2 55%, #FFF9E7 100%)',
        arcColor: 'rgba(245, 158, 11, 0.28)',
        dotColor: '#F5B82E',
        iconTint: '#FAF3DF',
        benefits: [
            { title: '可享8.5折', icon: 'nc-icon-biaoqianV6xx' },
            { title: '单单多返0.5元', icon: 'nc-icon-qianbaoV6xx' },
            { title: '快递分销', icon: 'nc-icon-cangkushangpinshuliang' },
            { title: 'VIP专属权益', icon: 'nc-icon-huiyuandengjiV6xx' }
        ],
        gifts: [
            { label: '红包', amount: '5', unit: '元', iconImg: '/app/pages/member/static/gift-hongbao.png' },
            { label: '积分', amount: '100', unit: '', iconImg: '/app/pages/member/static/gift-point.png' }
        ]
    },
    {
        key: 'hidden',
        name: '钱包守护神',
        roleLabel: '隐藏款等级兔',
        growth: 10000,
        hidden: true,
        stageImg: '/app/pages/member/static/lv5-stage.png',
        heroBg: 'linear-gradient(135deg, #E8D9FB 0%, #EFE4FD 55%, #F6EFFF 100%)',
        arcColor: 'rgba(139, 92, 246, 0.25)',
        dotColor: '#A78BFA',
        iconTint: '#F2ECFB',
        benefits: [],
        gifts: []
    }
]

const DEFAULT_TASKS: GrowthTaskItem[] = [
    {
        key: 'compare',
        title: '比价订单',
        desc: '订单完成后 +10 成长值',
        cta: '去购物',
        icon: 'nc-icon-gouwuV6xx1',
        url: '/addon/baijia_tools/pages/catalog/index',
        mode: 'navigateTo'
    },
    {
        key: 'bawangcan',
        title: '霸王餐订单',
        desc: '订单完成后 +10 成长值',
        cta: '去下单',
        icon: 'nc-icon-youhuiV6xx',
        url: '/addon/baijia_tools/pages/service/index?id=bawangcan',
        mode: 'navigateTo'
    },
    {
        key: 'cps',
        title: 'CPS 订单',
        desc: '订单完成结算后 +10 成长值',
        cta: '去下单',
        icon: 'nc-icon-dingdanliebiao',
        url: '/addon/baijia_tools/pages/dining/index?brand=kfc',
        mode: 'navigateTo'
    },
    {
        key: 'express',
        title: '快递寄件',
        desc: '寄件完成后 +10 成长值',
        cta: '去寄件',
        icon: 'nc-icon-cangkushangpinshuliang',
        toast: '快递寄件即将上线，敬请期待'
    }
]

const memberStore = useMemberStore()
const memberInfo = computed(() => memberStore.info)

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

const tiers = ref<TierSpec[]>(DEFAULT_TIERS.map((t) => ({ ...t })))
const backendTasks = ref<GrowthTaskItem[]>([])
const currentIndex = ref(0)

const userGrowth = computed(() => Number(memberInfo.value?.growth || 0))

const myTierIndex = computed(() => {
    const info = memberInfo.value
    if (info?.member_level) {
        const byId = tiers.value.findIndex((t) => t.levelId && t.levelId == info.member_level)
        if (byId >= 0) return byId
    }
    const g = userGrowth.value
    let matched = 0
    for (let i = 0; i < tiers.value.length; i++) {
        if (!tiers.value[i].hidden && g >= tiers.value[i].growth) {
            matched = i
        }
    }
    return matched
})

const activeTier = computed(() => tiers.value[currentIndex.value] || tiers.value[0])
const prevTier = computed(() => (currentIndex.value > 0 ? tiers.value[currentIndex.value - 1] : null))
const nextTier = computed(() => (currentIndex.value < tiers.value.length - 1 ? tiers.value[currentIndex.value + 1] : null))

const tierSubText = computed(() => {
    const t = activeTier.value
    if (t.hidden) return t.roleLabel
    const target = Number(t.growth || 0).toLocaleString('en-US')
    return `${t.roleLabel} · 成长值 ${target}`
})

const displayTasks = computed(() => {
    if (!backendTasks.value.length) return DEFAULT_TASKS
    const seen = new Set(DEFAULT_TASKS.map((t) => t.title))
    const extras = backendTasks.value.filter((t) => !seen.has(t.title))
    return [...DEFAULT_TASKS, ...extras]
})

const onSwiperChange = (e: any) => {
    currentIndex.value = e.detail.current
}

const selectTier = (idx: number) => {
    if (idx >= 0 && idx < tiers.value.length) {
        currentIndex.value = idx
    }
}

const step = (delta: number) => {
    selectTier(currentIndex.value + delta)
}

const goBack = () => {
    const pages = getCurrentPages()
    if (pages.length > 1) {
        uni.navigateBack()
    } else {
        uni.switchTab({ url: '/addon/baijia_tools/pages/mine/index' })
    }
}

const runTask = (task: GrowthTaskItem) => {
    if (task.toast) {
        uni.showToast({ title: task.toast, icon: 'none' })
        return
    }
    if (!task.url) return
    if (task.mode === 'switchTab') {
        uni.switchTab({ url: task.url })
    } else if (task.mode === 'redirectTo') {
        redirect({ url: task.url, param: {}, mode: 'redirectTo' })
    } else {
        uni.navigateTo({ url: task.url })
    }
}

const loadBackendData = () => {
    if (!getToken()) return
    memberStore.getMemberInfo()

    getMemberLevel()
        .then((res: any) => {
            const rows = Array.isArray(res?.data) ? res.data : []
            if (!rows.length) {
                currentIndex.value = myTierIndex.value
                return
            }
            const merged = DEFAULT_TIERS.map((base, idx) => {
                const row = rows[idx]
                if (!row || base.hidden) return { ...base }
                const benefits: BenefitItem[] = []
                if (row.level_benefits && typeof row.level_benefits === 'object') {
                    Object.values(row.level_benefits).forEach((item: any) => {
                        if (item?.content) {
                            benefits.push({
                                title: item.content.title || '',
                                icon: 'nc-icon-huiyuandengjiV6xx',
                                imgUrl: item.content.icon ? img(item.content.icon) : ''
                            })
                        }
                    })
                }
                return {
                    ...base,
                    levelId: row.level_id,
                    name: row.level_name || base.name,
                    growth: Number(row.growth ?? base.growth),
                    benefits: benefits.length ? benefits : base.benefits
                }
            })
            tiers.value = merged
            currentIndex.value = myTierIndex.value
        })
        .catch(() => {
            currentIndex.value = myTierIndex.value
        })

    getTaskGrowth()
        .then((res: any) => {
            const rows = Array.isArray(res?.data) ? res.data : []
            backendTasks.value = rows
                .filter((r: any) => r?.title)
                .map((r: any, i: number) => ({
                    key: `remote-${i}`,
                    title: r.title,
                    desc: r.desc || '',
                    cta: r.button?.text || '去完成',
                    icon: 'nc-icon-dingdanliebiao',
                    imgUrl: r.icon ? img(r.icon) : '',
                    url: r.button?.wap_redirect || '',
                    mode: 'redirectTo' as const
                }))
        })
        .catch(() => {})
}

onShow(() => {
    loadBackendData()
})
</script>

<style lang="scss" scoped>
.level-page {
    min-height: 100vh;
    background: #ffffff;
    color: #202120;
    padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
}

.hero {
    position: relative;
    padding-bottom: 42rpx;
    transition: background 0.25s ease;
}

.nav-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 24rpx;
}

.nav-back {
    width: 64rpx;
    height: 64rpx;
    display: flex;
    align-items: center;
    justify-content: flex-start;
}

.nav-back-icon {
    font-size: 38rpx;
    color: #202120;
    font-weight: 600;
}

.nav-title {
    font-size: 34rpx;
    font-weight: 700;
    color: #202120;
}

.nav-right-spacer {
    width: 64rpx;
}

.stage-wrap {
    position: relative;
    display: flex;
    align-items: center;
    margin-top: 8rpx;
    height: 292rpx;
}

.arrow-btn {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 5;
    width: 64rpx;
    height: 96rpx;
    display: flex;
    align-items: center;
    justify-content: center;
}

.arrow-btn.left {
    left: 10rpx;
}

.arrow-btn.right {
    right: 10rpx;
}

.arrow-btn.disabled {
    opacity: 0.35;
}

.arrow-ico {
    font-size: 30rpx;
    color: #202120;
    font-weight: 600;
}

.tier-swiper {
    width: 100%;
    height: 292rpx;
}

.tier-slide {
    display: flex;
    align-items: center;
    justify-content: center;
}

.stage-img {
    width: 565rpx;
    height: 290rpx;
    display: block;
}

/* 弧形节点轨 */
.arc-track {
    position: relative;
    padding: 0 46rpx;
    margin-top: -12rpx;
}

.arc-curve {
    position: absolute;
    left: 88rpx;
    right: 88rpx;
    top: -18rpx;
    height: 44rpx;
    border-bottom: 2rpx solid;
    border-radius: 0 0 50% 50% / 0 0 100% 100%;
    pointer-events: none;
}

.arc-nodes {
    position: relative;
    z-index: 2;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
}

.arc-side {
    width: 160rpx;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.arc-side:first-child {
    align-items: flex-start;
}

.arc-side.right {
    align-items: flex-end;
}

.arc-center {
    padding-top: 14rpx;
    display: flex;
    justify-content: center;
}

.arc-dot {
    width: 16rpx;
    height: 16rpx;
    border-radius: 50%;
    border: 5rpx solid #ffffff;
    box-shadow: 0 2rpx 8rpx rgba(0, 0, 0, 0.06);
}

.arc-dot.active {
    width: 20rpx;
    height: 20rpx;
    background: #202120;
    border: 5rpx solid #ffffff;
}

.arc-label {
    margin-top: 12rpx;
    font-size: 22rpx;
    color: #4f524c;
    min-height: 30rpx;
}

/* 等级标题 */
.tier-meta {
    text-align: center;
    margin-top: -12rpx;
}

.tier-name {
    display: block;
    font-size: 50rpx;
    font-weight: 800;
    color: #202120;
    letter-spacing: 2rpx;
    line-height: 1.25;
}

.tier-sub {
    display: block;
    margin-top: 10rpx;
    font-size: 24rpx;
    color: #6b6e66;
}

/* 白色主体内容区 */
.content-sheet {
    background: #ffffff;
    padding: 40rpx 32rpx 0;
}

.section {
    padding-bottom: 36rpx;
    margin-bottom: 36rpx;
    border-bottom: 1rpx solid #f1f2ef;
}

.tasks-section {
    border-bottom: none;
    margin-bottom: 0;
    padding-bottom: 0;
}

.sec-title {
    display: block;
    font-size: 32rpx;
    font-weight: 800;
    color: #202120;
    margin-bottom: 28rpx;
}

/* 会员权益 2 列 */
.benefits-grid {
    display: flex;
    flex-wrap: wrap;
    row-gap: 28rpx;
}

.benefit-item {
    width: 50%;
    display: flex;
    align-items: center;
    gap: 18rpx;
    box-sizing: border-box;
    padding-right: 16rpx;
}

.benefit-ico {
    width: 64rpx;
    height: 64rpx;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.benefit-img {
    width: 34rpx;
    height: 34rpx;
}

.benefit-font {
    font-size: 30rpx;
    color: #202120;
}

.benefit-text {
    font-size: 27rpx;
    color: #202120;
    font-weight: 500;
}

/* 升级礼包 票券卡（带左右半圆缺口 + 边框） */
.gifts-row {
    display: flex;
    gap: 20rpx;
}

.gift-ticket {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #f9fde9;
    border: 2rpx solid #e8f0d0;
    border-radius: 20rpx;
    padding: 24rpx 28rpx;
    position: relative;
    overflow: visible;
    box-sizing: border-box;
}

.ticket-notch {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    width: 22rpx;
    height: 22rpx;
    border-radius: 50%;
    background: #ffffff;
    border: 2rpx solid #e8f0d0;
    box-sizing: border-box;
}

.ticket-notch.left {
    left: -13rpx;
    border-left-color: #ffffff;
    border-top-color: #e8f0d0;
    border-bottom-color: #e8f0d0;
}

.ticket-notch.right {
    right: -13rpx;
    border-right-color: #ffffff;
    border-top-color: #e8f0d0;
    border-bottom-color: #e8f0d0;
}

.gift-left {
    display: flex;
    flex-direction: column;
    min-width: 96rpx;
}

.gift-label {
    font-size: 22rpx;
    color: #7c8077;
}

.gift-val-row {
    display: flex;
    align-items: baseline;
    margin-top: 10rpx;
}

.gift-num {
    font-size: 46rpx;
    font-weight: 800;
    color: #202120;
    line-height: 1;
}

.gift-unit {
    font-size: 22rpx;
    color: #5b5e58;
    margin-left: 4rpx;
}

.gift-divider {
    width: 2rpx;
    height: 82rpx;
    border-left: 2rpx dashed rgba(32, 33, 32, 0.14);
    margin: 0 8rpx;
}

.gift-right {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 1;
}

.gift-img {
    width: 92rpx;
    height: 92rpx;
    display: block;
}

/* 成长任务列表 */
.task-list {
    display: flex;
    flex-direction: column;
}

.task-row {
    display: flex;
    align-items: center;
    gap: 20rpx;
    padding: 26rpx 0;
    border-bottom: 1rpx solid #f2f3f0;
}

.task-row:last-child {
    border-bottom: none;
}

.task-ico-box {
    width: 78rpx;
    height: 78rpx;
    border-radius: 20rpx;
    background: #f5f6f4;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.task-img {
    width: 40rpx;
    height: 40rpx;
}

.task-ico {
    font-size: 36rpx;
    color: #202120;
}

.task-info {
    flex: 1;
    min-width: 0;
}

.task-title {
    display: block;
    font-size: 29rpx;
    font-weight: 700;
    color: #202120;
}

.task-desc {
    display: block;
    font-size: 22rpx;
    color: #8a8c88;
    margin-top: 8rpx;
}

.task-btn {
    flex-shrink: 0;
    min-width: 128rpx;
    height: 58rpx;
    line-height: 58rpx;
    text-align: center;
    border-radius: 999rpx;
    background: #202120;
    color: #ffffff;
    font-size: 24rpx;
    font-weight: 600;
    padding: 0 26rpx;
    box-sizing: border-box;
}
</style>
