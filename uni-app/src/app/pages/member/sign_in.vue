<template>
    <view :style="themeColor()">
        <view class="signin-page">
            <!-- #ifdef MP-WEIXIN || APP-PLUS -->
            <view class="nav-band" :class="{ 'nav-band-solid': loadError || (Object.values(info).length && !info.is_use) }" :style="{ paddingTop: `${navTop}px` }">
                <view class="nav-bar" :style="{ height: `${navHeight}px` }">
                    <view class="nav-back" @click="goBack">
                        <view class="chevron-left"></view>
                    </view>
                    <text class="nav-title">我的签到</text>
                    <view class="nav-back"></view>
                </view>
            </view>
            <!-- #endif -->

            <view v-if="loadError" class="disabled-wrap">
                <text class="nc-iconfont nc-icon-a-meiriqiandaoV6xx-36 disabled-ico"></text>
                <text class="disabled-txt">签到信息加载失败，请重试</text>
                <button class="retry-btn" @click="reloadSign">重新加载</button>
            </view>

            <template v-else-if="Object.values(info).length && info.is_use">
                <!-- Hero area matching Moonvy 我的签到 (df616eef) -->
                <view class="hero-wrap">
                    <image
                        class="hero-art"
                        src="/app/pages/member/static/signin-hero.png"
                        mode="widthFix"
                    />
                    <view class="hero-copy">
                        <text class="hero-title">每日签到</text>
                        <text class="hero-title">领好礼</text>
                        <view class="rule-pill" @click="signPopup = true">
                            <text class="nc-iconfont nc-icon-a-meiriqiandaoV6xx-36 rule-ico"></text>
                            <text class="rule-txt">签到规则</text>
                            <view class="rule-arrow"></view>
                        </view>
                    </view>
                </view>

                <!-- White content body -->
                <view class="content-body">
                    <!-- Streak bar / Month switcher -->
                    <view v-if="flag" class="streak-row">
                        <view class="month-nav">
                            <view class="month-btn" @click="changeMonth('prev')">
                                <view class="mini-arrow mini-left"></view>
                            </view>
                            <text class="month-label">{{ state.curYear }}年{{ state.curMonth + 1 }}月</text>
                            <view class="month-btn" @click="changeMonth('next')">
                                <view class="mini-arrow mini-right"></view>
                            </view>
                        </view>
                        <view class="toggle-btn" @click="handleChange">
                            <text class="nc-iconfont nc-icon-shangV6xx-1 toggle-ico"></text>
                        </view>
                    </view>
                    <view v-else class="streak-row">
                        <view class="streak-text">
                            <text class="streak-label">已连续签到</text>
                            <text class="streak-num">{{ info.days || 0 }}</text>
                            <text class="streak-label">天</text>
                        </view>
                        <view class="toggle-btn" @click="flag = true">
                            <text class="nc-iconfont nc-icon-xiaV6xx toggle-ico"></text>
                        </view>
                    </view>

                    <!-- Weekday headers -->
                    <view class="weekday-row">
                        <text v-for="w in WEEKDAYS" :key="w" class="weekday-cell">{{ w }}</text>
                    </view>

                    <!-- 7-day week view -->
                    <view v-if="!flag" class="days-grid">
                        <view v-for="cell in state.weekCells" :key="cell.iso" class="day-col">
                            <view
                                class="day-capsule"
                                :class="{
                                    'is-today': isToday(cell),
                                    'is-signed': isSigned(cell),
                                    'is-other': !cell.inMonth
                                }"
                                @click="getDayPackFn(cell)"
                            >
                                <text class="day-num" :class="{ 'is-muted-num': !cell.inMonth }">{{ cell.day }}</text>
                                <view class="coin-wrap">
                                    <image
                                        class="coin-img"
                                        :class="{ 'is-dim': isPastUnsigned(cell) }"
                                        src="/app/pages/member/static/signin-star.png"
                                        mode="aspectFit"
                                    />
                                    <view v-if="isSigned(cell)" class="signed-badge">
                                        <text class="nc-iconfont nc-icon-duihaoV6mm signed-check"></text>
                                    </view>
                                    <view v-else-if="isPackDate(cell)" class="pack-dot"></view>
                                </view>
                            </view>
                            <view v-if="isToday(cell)" class="today-dot"></view>
                            <view v-else class="today-dot-spacer"></view>
                        </view>
                    </view>

                    <!-- Expanded month view -->
                    <view v-else class="days-grid is-month">
                        <view v-for="(cell, index) in state.monthCells" :key="cell ? cell.iso : `pad-${index}`" class="day-col month-col">
                            <template v-if="cell">
                                <view
                                    class="day-capsule"
                                    :class="{
                                        'is-today': isToday(cell),
                                        'is-signed': active && isSigned(cell)
                                    }"
                                    @click="getDayPackFn(cell)"
                                >
                                    <text class="day-num">{{ cell.day }}</text>
                                    <view class="coin-wrap">
                                        <image
                                            class="coin-img"
                                            :class="{ 'is-dim': isPastUnsigned(cell) }"
                                            src="/app/pages/member/static/signin-star.png"
                                            mode="aspectFit"
                                        />
                                        <view v-if="active && isSigned(cell)" class="signed-badge">
                                            <text class="nc-iconfont nc-icon-duihaoV6mm signed-check"></text>
                                        </view>
                                        <view v-else-if="isPackDate(cell)" class="pack-dot"></view>
                                    </view>
                                </view>
                                <view v-if="isToday(cell)" class="today-dot"></view>
                                <view v-else class="today-dot-spacer"></view>
                            </template>
                        </view>
                    </view>

                    <!-- Primary CTA button -->
                    <view v-if="isViewingCurrentMonth" class="cta-wrap">
                        <button
                            v-if="!info.is_sign"
                            class="cta-btn"
                            :disabled="signing"
                            @click="setSignFn"
                        >
                            <text class="nc-iconfont nc-icon-a-meiriqiandaoV6xx-36 cta-ico"></text>
                            <text>{{ signing ? '签到中…' : '立即签到' }}</text>
                        </button>
                        <button v-else class="cta-btn is-done" disabled>
                            <text class="nc-iconfont nc-icon-duihaoV6mm cta-ico"></text>
                            <text>今日已签到</text>
                        </button>
                    </view>

                    <!-- Subtle divider -->
                    <view v-if="continueAwards.length" class="section-divider"></view>

                    <!-- 签到奖励 list -->
                    <view v-if="continueAwards.length" class="reward-section">
                        <text class="section-title">签到奖励</text>
                        <view
                            v-for="(item, index) in continueAwards"
                            :key="item.continue_sign || index"
                            class="reward-row"
                        >
                            <view class="reward-icon-box">
                                <text class="nc-iconfont nc-icon-a-meiriqiandaoV6xx-36 reward-ico"></text>
                            </view>
                            <view class="reward-info">
                                <text class="reward-name">连续签到{{ item.continue_sign }}天</text>
                                <view v-if="item.gift && item.gift.total" class="reward-sub">
                                    <image
                                        class="reward-star"
                                        src="/app/pages/member/static/signin-star.png"
                                        mode="aspectFit"
                                    />
                                    <text class="reward-pts">{{ item.gift.total.text }}</text>
                                </view>
                            </view>
                            <view
                                class="reward-badge"
                                :class="{ 'is-complete': Number(info.days || 0) >= Number(item.continue_sign || 0) }"
                            >
                                {{ Number(info.days || 0) >= Number(item.continue_sign || 0) ? '已完成' : '待完成' }}
                            </view>
                        </view>
                    </view>
                </view>
            </template>

            <view v-else-if="Object.values(info).length" class="disabled-wrap">
                <text class="nc-iconfont nc-icon-a-meiriqiandaoV6xx-36 disabled-ico"></text>
                <text class="disabled-txt">签到功能暂未开启</text>
            </view>

            <!-- 签到规则 bottom sheet -->
            <view v-if="signPopup" class="modal-overlay" @click="signPopup = false">
                <view class="rule-sheet" @click.stop>
                    <view class="sheet-handle"></view>
                    <view class="sheet-head">
                        <text class="sheet-title">签到规则</text>
                        <view class="sheet-close" @click="signPopup = false">
                            <text class="nc-iconfont nc-icon-cuohaoV6xx1 close-ico"></text>
                        </view>
                    </view>
                    <scroll-view scroll-y class="rule-scroll">
                        <view v-for="(line, idx) in ruleLines" :key="idx" class="rule-line">{{ line }}</view>
                    </scroll-view>
                    <view class="sheet-foot">
                        <button class="sheet-btn" @click="signPopup = false">我知道了</button>
                    </view>
                </view>
            </view>

            <!-- 签到成功奖励 card -->
            <view v-if="awardShow && Object.values(signAward).length" class="modal-overlay is-center" @click="awardShow = false">
                <view class="award-card" @click.stop>
                    <view class="award-badge-ring">
                        <image class="award-star" src="/app/pages/member/static/signin-star.png" mode="aspectFit" />
                    </view>
                    <text class="award-title">{{ signAward.title || '签到成功' }}</text>
                    <text v-if="signAward.info" class="award-info">{{ signAward.info }}</text>
                    <view v-if="awardItems.length" class="award-list">
                        <view v-for="(sub, idx) in awardItems" :key="idx" class="award-item">
                            <image class="award-item-star" src="/app/pages/member/static/signin-star.png" mode="aspectFit" />
                            <text class="award-item-txt">{{ sub.text }}</text>
                        </view>
                    </view>
                    <button class="sheet-btn" @click="awardShow = false">开心收下</button>
                </view>
            </view>

            <!-- 查看当日/连签礼包 card -->
            <view v-if="packShow && Object.values(packInfo).length" class="modal-overlay is-center" @click="packShow = false">
                <view class="award-card" @click.stop>
                    <view class="award-badge-ring">
                        <text class="nc-iconfont nc-icon-liwuV6xx award-gift-ico"></text>
                    </view>
                    <text class="award-title">{{ packInfo.title || '连签礼包' }}</text>
                    <text v-if="packInfo.info" class="award-info">{{ packInfo.info }}</text>
                    <view v-if="packItems.length" class="award-list">
                        <view v-for="(sub, idx) in packItems" :key="idx" class="award-item">
                            <image class="award-item-star" src="/app/pages/member/static/signin-star.png" mode="aspectFit" />
                            <text class="award-item-txt">{{ sub.text }}</text>
                        </view>
                    </view>
                    <button class="sheet-btn" @click="packShow = false">我知道了</button>
                </view>
            </view>
        </view>
        <loading-page :loading="loading"></loading-page>
    </view>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad, onShareAppMessage } from '@dcloudio/uni-app'
import { getSignInfo, getSignConfig, setSign, getDayPack } from '@/app/api/member'
import useMemberStore from '@/stores/member'
import { buildShareAppPayload } from '@/utils/shareConfig'

interface DayCell {
    year: number
    month: number
    day: number
    inMonth: boolean
    iso: string
}

const WEEKDAYS = ['周一', '周二', '周三', '周四', '周五', '周六', '周日']
const DEFAULT_RULE = '每日签到可领取积分奖励。\n连续签到达到指定天数后，还可额外解锁连签好礼。'

const pad2 = (n: number) => (n < 10 ? `0${n}` : `${n}`)
const toIso = (y: number, m: number, d: number) => `${y}-${pad2(m + 1)}-${pad2(d)}`

const sys = uni.getSystemInfoSync()
const navTop = sys.statusBarHeight || 20
let navHeight = 44
// #ifdef MP-WEIXIN
const capsule = uni.getMenuButtonBoundingClientRect()
if (capsule && capsule.height) {
    navHeight = capsule.height + (capsule.top - navTop) * 2
}
// #endif

const now = new Date()
const todayYear = now.getFullYear()
const todayMonth = now.getMonth()
const todayDate = now.getDate()
const todayIso = toIso(todayYear, todayMonth, todayDate)
const todayStartMs = new Date(todayYear, todayMonth, todayDate).getTime()

const state = reactive({
    monthCells: [] as Array<DayCell | null>,
    weekCells: [] as DayCell[],
    curYear: todayYear,
    curMonth: todayMonth,
    signedByMonth: {} as Record<string, Record<string, boolean>>,
    packsByMonth: {} as Record<string, any[]>,
})

const monthReqVer: Record<string, number> = {}
const monthKeyOf = (y: number, m: number) => `${y}-${m}`

const loading = ref(false)
const loadError = ref(false)
const signing = ref(false)
const flag = ref(false)
const active = ref(false)
const info: any = ref({})
const signPopup = ref(false)
const signAward: any = ref({})
const awardShow = ref(false)
const packShow = ref(false)
const packInfo: any = ref({})
const memberStore = useMemberStore()

const isViewingCurrentMonth = computed(() => state.curYear === todayYear && state.curMonth === todayMonth)

const continueAwards = computed(() => {
    const raw = info.value?.continue_award
    if (!raw) return []
    return Array.isArray(raw) ? raw : Object.values(raw)
})

const ruleLines = computed(() => {
    const raw = String(info.value?.rule_explain || '').trim() || DEFAULT_RULE
    return raw.split('\n').map((s) => s.trim()).filter(Boolean)
})

const flattenAwards = (awards: any): Array<{ text: string; icon?: string }> => {
    if (!awards || typeof awards !== 'object') return []
    const out: Array<{ text: string; icon?: string }> = []
    Object.values(awards).forEach((item: any) => {
        if (Array.isArray(item?.content)) {
            item.content.forEach((sub: any) => {
                if (sub?.text) out.push(sub)
            })
        }
    })
    return out
}

const awardItems = computed(() => flattenAwards(signAward.value?.awards))
const packItems = computed(() => flattenAwards(packInfo.value?.awards))

const buildWeekCells = (y: number, m: number, d: number): DayCell[] => {
    const base = new Date(y, m, d)
    const dow = base.getDay() === 0 ? 7 : base.getDay() // Mon=1 .. Sun=7
    const cells: DayCell[] = []
    for (let i = 1; i <= 7; i++) {
        const dt = new Date(y, m, d + (i - dow))
        const cy = dt.getFullYear()
        const cm = dt.getMonth()
        const cd = dt.getDate()
        cells.push({
            year: cy,
            month: cm,
            day: cd,
            inMonth: cy === y && cm === m,
            iso: toIso(cy, cm, cd),
        })
    }
    return cells
}

const buildMonthCells = (y: number, m: number): Array<DayCell | null> => {
    const daysInMonth = new Date(y, m + 1, 0).getDate()
    const rawDow = new Date(y, m, 1).getDay()
    const firstWeekDay = rawDow === 0 ? 7 : rawDow // Mon=1 .. Sun=7
    const cells: Array<DayCell | null> = []
    for (let i = 1; i < firstWeekDay; i++) cells.push(null)
    for (let d = 1; d <= daysInMonth; d++) {
        cells.push({ year: y, month: m, day: d, inMonth: true, iso: toIso(y, m, d) })
    }
    return cells
}

const setMonthSignInfo = (year: number, monthIndex: number, data: any) => {
    const key = monthKeyOf(year, monthIndex)
    const monthSigned: Record<string, boolean> = {}
    const days = Array.isArray(data?.days) ? data.days : []
    days.forEach((el: any) => {
        const num = Number(el)
        if (num > 0) monthSigned[toIso(year, monthIndex, num)] = true
    })
    state.signedByMonth[key] = monthSigned
    state.packsByMonth[key] = Array.isArray(data?.period) ? data.period : []
}

const getSignInfoFn = (year: number, monthIndex: number) => {
    const key = monthKeyOf(year, monthIndex)
    const ver = (monthReqVer[key] || 0) + 1
    monthReqVer[key] = ver
    getSignInfo({ year, month: monthIndex + 1 })
        .then((res: any) => {
            if (monthReqVer[key] !== ver) return
            setMonthSignInfo(year, monthIndex, res?.data || {})
            if (year === state.curYear && monthIndex === state.curMonth) {
                active.value = true
            }
        })
        .catch(() => {
            if (monthReqVer[key] === ver && year === state.curYear && monthIndex === state.curMonth) {
                active.value = true
            }
        })
}

const loadCurrentWeekMonths = () => {
    const months = new Map<string, { year: number; month: number }>()
    months.set(monthKeyOf(state.curYear, state.curMonth), { year: state.curYear, month: state.curMonth })
    state.weekCells.forEach((c) => {
        const k = monthKeyOf(c.year, c.month)
        if (!months.has(k)) months.set(k, { year: c.year, month: c.month })
    })
    months.forEach(({ year, month }) => getSignInfoFn(year, month))
}

const getSignConfigFn = (showLoader = true) => {
    if (showLoader) {
        loading.value = true
        loadError.value = false
    }
    getSignConfig()
        .then((res: any) => {
            info.value = res?.data || {}
            loadError.value = false
            loading.value = false
        })
        .catch(() => {
            loading.value = false
            if (!Object.values(info.value || {}).length) {
                loadError.value = true
            }
        })
}

const reloadSign = () => {
    loadCurrentWeekMonths()
    getSignConfigFn(true)
}

onLoad(() => {
    state.weekCells = buildWeekCells(todayYear, todayMonth, todayDate)
    state.monthCells = buildMonthCells(state.curYear, state.curMonth)
    loadCurrentWeekMonths()
    getSignConfigFn(true)
})

const goBack = () => {
    const pages = getCurrentPages()
    if (pages.length > 1) {
        uni.navigateBack()
    } else {
        uni.reLaunch({ url: '/addon/baijia_tools/pages/home/index' })
    }
}

const handleChange = () => {
    if (state.curYear !== todayYear || state.curMonth !== todayMonth) {
        state.curYear = todayYear
        state.curMonth = todayMonth
        state.monthCells = buildMonthCells(state.curYear, state.curMonth)
        loadCurrentWeekMonths()
    }
    flag.value = false
}

const changeMonth = (type: 'prev' | 'next') => {
    if (type === 'prev') {
        state.curMonth--
        if (state.curMonth < 0) {
            state.curMonth = 11
            state.curYear--
        }
    } else {
        state.curMonth++
        if (state.curMonth > 11) {
            state.curMonth = 0
            state.curYear++
        }
    }
    active.value = false
    state.monthCells = buildMonthCells(state.curYear, state.curMonth)
    getSignInfoFn(state.curYear, state.curMonth)
}

const setSignFn = () => {
    if (signing.value || info.value?.is_sign) return
    signing.value = true
    setSign()
        .then((res: any) => {
            const data = res?.data || {}
            if (Object.values(data).length) {
                signAward.value = { ...data }
                const awards = data.awards ? Object.values(data.awards) : []
                const hasContent = awards.some((item: any) => Array.isArray(item?.content) && item.content.length > 0)
                if (!hasContent) signAward.value.info = ''
                awardShow.value = true
            } else {
                uni.showToast({ title: '签到成功', icon: 'success' })
            }
            loadCurrentWeekMonths()
            getSignConfigFn(false)
            memberStore.getMemberInfo()
        })
        .catch(() => {})
        .finally(() => {
            signing.value = false
        })
}

const getDayPackFn = (cell: DayCell) => {
    const packs = state.packsByMonth[monthKeyOf(cell.year, cell.month)] || []
    const hasPack = packs.some((el: any) => el?.day === cell.iso)
    if (!hasPack) return
    getDayPack({ year: cell.year, month: cell.month + 1, day: cell.day })
        .then((res: any) => {
            if (res?.data && JSON.stringify(res.data) !== '[]') {
                packInfo.value = res.data
                packShow.value = true
            }
        })
        .catch(() => {})
}

const isToday = (cell: DayCell) => cell.iso === todayIso
const isSigned = (cell: DayCell) => Boolean(state.signedByMonth[monthKeyOf(cell.year, cell.month)]?.[cell.iso])
const isPastUnsigned = (cell: DayCell) =>
    new Date(cell.year, cell.month, cell.day).getTime() < todayStartMs && !isSigned(cell)
const isPackDate = (cell: DayCell) =>
    (state.packsByMonth[monthKeyOf(cell.year, cell.month)] || []).some((el: any) => el?.day === cell.iso && el?.award)

onShareAppMessage(() => buildShareAppPayload('/app/pages/member/sign_in'))
</script>

<style lang="scss" scoped>
.signin-page {
    min-height: 100vh;
    background: #ffffff;
    display: flex;
    flex-direction: column;
    color: #161716;
}

.nav-band {
    width: 100%;
    box-sizing: border-box;
    background: linear-gradient(180deg, #d7fa63 0%, #e7fca3 100%);
    flex-shrink: 0;
}

.nav-band-solid {
    background: #ffffff;
}

.nav-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 28rpx;
}

.nav-back {
    width: 68rpx;
    height: 68rpx;
    display: flex;
    align-items: center;
    justify-content: flex-start;
}

.chevron-left {
    width: 20rpx;
    height: 20rpx;
    margin-left: 8rpx;
    border-left: 4rpx solid #161716;
    border-bottom: 4rpx solid #161716;
    transform: rotate(45deg);
    border-radius: 2rpx;
}

.nav-title {
    flex: 1;
    text-align: center;
    font-size: 34rpx;
    font-weight: 700;
    color: #161716;
}

.hero-wrap {
    position: relative;
    width: 750rpx;
    background: #e7fca3;
    overflow: hidden;
    flex-shrink: 0;
}

.hero-art {
    display: block;
    width: 750rpx;
    height: 302rpx;
}

.hero-copy {
    position: absolute;
    left: 48rpx;
    top: 34rpx;
    z-index: 2;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}

.hero-title {
    font-size: 56rpx;
    font-weight: 800;
    color: #161716;
    line-height: 1.24;
    letter-spacing: 1rpx;
}

.rule-pill {
    margin-top: 24rpx;
    height: 48rpx;
    padding: 0 20rpx 0 16rpx;
    border-radius: 999rpx;
    background: #e2f65a;
    box-shadow: 0 2rpx 0 rgba(255, 255, 255, 0.85);
    display: inline-flex;
    align-items: center;
    gap: 8rpx;
}

.rule-ico {
    font-size: 24rpx;
    color: #1d1e1d;
    line-height: 1;
}

.rule-txt {
    font-size: 22rpx;
    font-weight: 600;
    color: #1d1e1d;
    line-height: 1;
}

.rule-arrow {
    width: 10rpx;
    height: 10rpx;
    margin-left: 2rpx;
    border-top: 2.5rpx solid #1d1e1d;
    border-right: 2.5rpx solid #1d1e1d;
    transform: rotate(45deg);
}

.content-body {
    flex: 1;
    background: #ffffff;
    padding: 46rpx 0 calc(60rpx + env(safe-area-inset-bottom));
    box-sizing: border-box;
}

.streak-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 46rpx 36rpx;
}

.streak-text {
    display: flex;
    align-items: baseline;
}

.streak-label {
    font-size: 32rpx;
    font-weight: 700;
    color: #161716;
    line-height: 1.3;
}

.streak-num {
    margin: 0 10rpx;
    font-size: 48rpx;
    font-weight: 800;
    color: #bed411;
    line-height: 1;
}

.month-nav {
    display: flex;
    align-items: center;
    gap: 20rpx;
}

.month-btn {
    width: 48rpx;
    height: 48rpx;
    border-radius: 50%;
    background: #f4f5f3;
    display: flex;
    align-items: center;
    justify-content: center;
}

.mini-arrow {
    width: 12rpx;
    height: 12rpx;
    border-top: 3rpx solid #1d1e1d;
    border-right: 3rpx solid #1d1e1d;
}

.mini-left {
    margin-left: 4rpx;
    transform: rotate(-135deg);
}

.mini-right {
    margin-right: 4rpx;
    transform: rotate(45deg);
}

.month-label {
    font-size: 32rpx;
    font-weight: 700;
    color: #161716;
}

.toggle-btn {
    width: 56rpx;
    height: 56rpx;
    display: flex;
    align-items: center;
    justify-content: flex-end;
}

.toggle-ico {
    font-size: 26rpx;
    color: #6e706b;
}

.weekday-row {
    display: flex;
    align-items: center;
    padding: 0 32rpx;
    margin-bottom: 18rpx;
}

.weekday-cell {
    width: 14.2857%;
    text-align: center;
    font-size: 24rpx;
    color: #8c8f88;
    line-height: 34rpx;
}

.days-grid {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    padding: 0 32rpx;
}

.day-col {
    width: 14.2857%;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.month-col {
    margin-bottom: 14rpx;
}

.day-capsule {
    width: 72rpx;
    height: 112rpx;
    border-radius: 18rpx;
    padding: 14rpx 0 12rpx;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    background: transparent;
}

.day-capsule.is-today {
    background: #f5ffce;
}

.day-capsule.is-signed:not(.is-today) {
    background: #fafcf2;
}

.day-num {
    font-size: 28rpx;
    font-weight: 500;
    color: #1b1c1b;
    line-height: 32rpx;
}

.day-num.is-muted-num {
    color: #b4b7b0;
}

.coin-wrap {
    position: relative;
    width: 42rpx;
    height: 42rpx;
    display: flex;
    align-items: center;
    justify-content: center;
}

.coin-img {
    width: 42rpx;
    height: 42rpx;
    display: block;
}

.coin-img.is-dim {
    opacity: 0.45;
}

.signed-badge {
    position: absolute;
    right: -4rpx;
    bottom: -4rpx;
    width: 22rpx;
    height: 22rpx;
    border-radius: 50%;
    background: #1d1e1d;
    border: 2rpx solid #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
}

.signed-check {
    font-size: 13rpx;
    color: #d7fa63;
    line-height: 1;
}

.pack-dot {
    position: absolute;
    right: -2rpx;
    top: -2rpx;
    width: 12rpx;
    height: 12rpx;
    border-radius: 50%;
    background: #bed411;
    border: 2rpx solid #ffffff;
}

.today-dot {
    width: 9rpx;
    height: 9rpx;
    border-radius: 50%;
    background: #1d1e1d;
    margin-top: 10rpx;
}

.today-dot-spacer {
    height: 19rpx;
}

.cta-wrap {
    padding: 40rpx 46rpx 0;
}

.cta-btn {
    width: 100%;
    height: 98rpx;
    border-radius: 999rpx;
    background: #1d1e1d;
    color: #ffffff;
    font-size: 30rpx;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14rpx;
    border: none;
    margin: 0;
    padding: 0;
    line-height: 1;
}

.cta-btn::after {
    border: none;
}

.cta-btn.is-done {
    background: #f2f3ef;
    color: #8c8f88;
}

.cta-ico {
    font-size: 32rpx;
    line-height: 1;
}

.section-divider {
    height: 1rpx;
    background: #f0f1ee;
    margin: 52rpx 46rpx 44rpx;
}

.reward-section {
    padding: 0 46rpx;
}

.section-title {
    display: block;
    font-size: 32rpx;
    font-weight: 700;
    color: #161716;
    margin-bottom: 24rpx;
}

.reward-row {
    display: flex;
    align-items: center;
    padding: 24rpx 0;
    border-bottom: 1rpx solid #f3f4f1;
}

.reward-icon-box {
    width: 84rpx;
    height: 84rpx;
    border-radius: 50%;
    background: #f4f5f3;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.reward-ico {
    font-size: 38rpx;
    color: #1d1e1d;
    line-height: 1;
}

.reward-info {
    flex: 1;
    min-width: 0;
    margin: 0 22rpx;
}

.reward-name {
    display: block;
    font-size: 29rpx;
    font-weight: 600;
    color: #161716;
    line-height: 1.35;
}

.reward-sub {
    display: flex;
    align-items: center;
    gap: 8rpx;
    margin-top: 8rpx;
}

.reward-star {
    width: 26rpx;
    height: 26rpx;
    flex-shrink: 0;
}

.reward-pts {
    font-size: 24rpx;
    color: #8c8f88;
    line-height: 1.3;
}

.reward-badge {
    min-width: 136rpx;
    height: 58rpx;
    padding: 0 24rpx;
    border-radius: 999rpx;
    background: #f4f5f3;
    color: #8c8f88;
    font-size: 24rpx;
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    box-sizing: border-box;
}

.reward-badge.is-complete {
    background: #1d1e1d;
    color: #eafb9d;
    font-weight: 600;
}

.disabled-wrap {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 20rpx;
    padding-bottom: 120rpx;
}

.disabled-ico {
    font-size: 88rpx;
    color: #d4d7cf;
}

.disabled-txt {
    font-size: 28rpx;
    color: #8c8f88;
}

.retry-btn {
    margin-top: 12rpx;
    padding: 0 44rpx;
    height: 76rpx;
    line-height: 76rpx;
    border-radius: 999rpx;
    background: #1d1e1d;
    color: #eafb9d;
    font-size: 26rpx;
    font-weight: 700;
    border: none;
}

.retry-btn::after {
    border: none;
}

.modal-overlay {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 10020;
    background: rgba(0, 0, 0, 0.45);
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
}

.modal-overlay.is-center {
    justify-content: center;
    align-items: center;
    padding: 0 64rpx;
}

.rule-sheet {
    width: 100%;
    background: #ffffff;
    border-radius: 36rpx 36rpx 0 0;
    padding: 0 36rpx calc(32rpx + env(safe-area-inset-bottom));
    box-sizing: border-box;
}

.sheet-handle {
    width: 72rpx;
    height: 8rpx;
    border-radius: 999rpx;
    background: #e1e3dc;
    margin: 18rpx auto 10rpx;
}

.sheet-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12rpx 0 20rpx;
    border-bottom: 1rpx solid #f1f2ee;
}

.sheet-title {
    font-size: 32rpx;
    font-weight: 800;
    color: #161716;
}

.sheet-close {
    padding: 6rpx;
}

.close-ico {
    font-size: 36rpx;
    color: #8c8f88;
}

.rule-scroll {
    max-height: 420rpx;
    padding: 24rpx 0;
    box-sizing: border-box;
}

.rule-line {
    font-size: 26rpx;
    color: #4a4d46;
    line-height: 1.7;
    margin-bottom: 14rpx;
}

.sheet-foot {
    padding-top: 12rpx;
}

.sheet-btn {
    width: 100%;
    height: 86rpx;
    line-height: 86rpx;
    border-radius: 999rpx;
    background: #1d1e1d;
    color: #eafb9d;
    font-size: 28rpx;
    font-weight: 700;
    border: none;
    margin: 0;
    padding: 0;
}

.sheet-btn::after {
    border: none;
}

.award-card {
    width: 100%;
    max-width: 580rpx;
    background: #ffffff;
    border-radius: 36rpx;
    padding: 44rpx 40rpx 38rpx;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}

.award-badge-ring {
    width: 112rpx;
    height: 112rpx;
    border-radius: 50%;
    background: #f5ffce;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 22rpx;
}

.award-star {
    width: 60rpx;
    height: 60rpx;
}

.award-gift-ico {
    font-size: 52rpx;
    color: #1d1e1d;
}

.award-title {
    font-size: 36rpx;
    font-weight: 800;
    color: #161716;
    line-height: 1.3;
}

.award-info {
    margin-top: 10rpx;
    font-size: 24rpx;
    color: #7c8077;
    line-height: 1.5;
}

.award-list {
    width: 100%;
    margin: 28rpx 0 32rpx;
    padding: 20rpx 24rpx;
    border-radius: 22rpx;
    background: #fafbf7;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    gap: 16rpx;
}

.award-item {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12rpx;
}

.award-item-star {
    width: 32rpx;
    height: 32rpx;
    flex-shrink: 0;
}

.award-item-txt {
    font-size: 28rpx;
    font-weight: 600;
    color: #161716;
}
</style>
