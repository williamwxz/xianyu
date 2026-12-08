<template>
    <view class="bal-page" :style="themeColor()" v-if="memberStore.info">
        <view class="fixed w-full z-2 container">
            <view class="bal-hero">
                <!-- #ifdef MP-WEIXIN || APP-PLUS -->
                <top-tabbar :data="param" class="top-header" />
                <!-- #endif -->
                <view class="hero-center">
                    <text class="hero-lbl">{{ t('accountBalance') }}</text>
                    <view class="hero-amt price-font">
                        <text class="amt-sym">¥</text>
                        <text class="amt-num">{{ moneyFormat((parseFloat(memberStore.info.balance || '0') + parseFloat(memberStore.info.money || '0')).toString()) }}</text>
                    </view>
                </view>
            </view>

            <view class="withdrawable-row" @click="cashOutConfigObj.is_open == 1 ? applyCashOut() : redirect({ url: '/app/pages/member/detailed_account', param: { type: 'money' } })">
                <text class="wd-lbl">可提现余额（元）</text>
                <view class="wd-right">
                    <text class="wd-amt price-font">¥{{ moneyFormat(memberStore.info?.money || '0') }}</text>
                    <text v-if="cashOutConfigObj.is_open == 1" class="wd-pill">提现</text>
                </view>
            </view>

            <view class="tab-bar">
                <view
                    v-for="(item, index) in accountTypeList"
                    :key="item.key"
                    class="tab-item"
                    :class="{ active: fromType === item.key }"
                    @click="fromTypeFn(item.key, index)"
                >
                    <text>{{ item.name }}</text>
                    <view v-if="fromType === item.key" class="tab-line" />
                </view>
                <view class="tab-date" @click="handleSelect">
                    <text>日期</text>
                    <text class="nc-iconfont nc-icon-a-riliV6xx-36 date-ico"></text>
                </view>
            </view>
        </view>

        <mescroll-body ref="mescrollRef" @init="mescrollInit" :down="{ use: false }" height="auto" @up="getListFn" :top="mescrollTop">
            <view class="list-wrap" v-if="list.length">
                <view v-for="(item, index) in list" :key="item.id" class="log-card">
                    <view class="log-left">
                        <view class="log-badge" :class="item.account_type == 'money' ? 'b-wd' : (item.account_data > 0 ? 'b-in' : 'b-out')">
                            {{ item.account_type == 'money' ? '提' : item.account_data > 0 ? '收' : '支' }}
                        </view>
                        <view class="log-copy">
                            <text class="log-name">{{ item.from_type_name }}</text>
                            <text class="log-time">{{ item.create_time }}</text>
                        </view>
                    </view>
                    <text class="log-val price-font" :class="{ pos: item.account_data > 0 }">
                        {{ item.account_data > 0 ? '+' + item.account_data : item.account_data }}
                    </text>
                </view>
            </view>
            <view class="empty-canvas" v-if="!list.length && !loading && !listLoading">
                <image class="empty-img" src="/static/design/moonvy/empty-box.png" mode="aspectFit" />
                <text class="empty-tip">暂无相关数据</text>
            </view>
        </mescroll-body>
        <loading-page :loading="loading"></loading-page>
        <select-date ref="selectDateRef" @confirm="confirmFn" />
    </view>
</template>

<script setup lang="ts">
import { ref, reactive, watch } from 'vue'
import { t } from '@/locale'
import { moneyFormat, redirect, pxToRpx } from '@/utils/common';
import { cashOutConfig, getBalanceListAll, rechargeConfig } from '@/app/api/member';
import MescrollBody from '@/components/mescroll/mescroll-body/mescroll-body.vue';
import MescrollEmpty from '@/components/mescroll/mescroll-empty/mescroll-empty.vue';
import useMescroll from '@/components/mescroll/hooks/useMescroll.js';
import { onShow, onPageScroll, onReachBottom } from '@dcloudio/uni-app';
import useMemberStore from '@/stores/member'
import useSystemStore from '@/stores/system'
import { topTabar } from '@/utils/topTabbar'
import selectDate from '@/components/select-date/select-date.vue';

const { mescrollInit, getMescroll } = useMescroll(onPageScroll, onReachBottom);
const memberStore = useMemberStore()
const systemStore = useSystemStore()

const topTabarObj = topTabar()
let param = topTabarObj.setTopTabbarParam({ title: '我的余额', topStatusBar: { textColor: '#202120', rollTextColor: '#202120' } })

const cashOutConfigObj: any = reactive({})
const rechargeConfigObj: any = reactive({})

watch(
    () => systemStore.siteAddons,
    (newAddons, oldAddons) => {
        if (newAddons !== oldAddons && systemStore.siteAddons.includes('recharge')) {
            rechargeConfig().then((res: any) => {
                for (let key in res.data) rechargeConfigObj[key] = res.data[key];
            })
        }
    }
);

const mescrollTop = ref('500rpx');
const calculateMescrollTop = () => {
    const query = uni.createSelectorQuery()
    query.select('.container').boundingClientRect((rect: any) => {
        if (rect) mescrollTop.value = pxToRpx(rect.height) + 'rpx';
        else mescrollTop.value = '500rpx';
    }).exec();
};

onShow(() => {
    cashOutConfig().then((res: any) => {
        for (let key in res.data) cashOutConfigObj[key] = res.data[key];
        setTimeout(() => calculateMescrollTop(), 200);
    })
    setTimeout(() => calculateMescrollTop(), 200);
})

const accountTypeList = ref([
    { name: '全部', key: '' },
    { name: '收入', key: 'income' },
    { name: '支出', key: 'disburse' },
    { name: '提现', key: 'cash_out' },
])
const fromType = ref('')
const create_time = ref([])
const subActive = ref(0)
const fromTypeFn = (key: any, index: any) => {
    fromType.value = key
    subActive.value = index
    getMescroll().resetUpScroll();
}

const applyCashOut = () => {
    uni.setStorageSync('cashOutAccountType', 'money')
    redirect({ url: '/app/pages/member/apply_cash_out' })
}

const list = ref<Array<any>>([])
const loading = ref<boolean>(true)
const listLoading = ref<boolean>(true)
const mescrollRef = ref(null)

const getListFn = (mescroll: any) => {
    listLoading.value = true;
    getBalanceListAll({
        page: mescroll.num,
        limit: mescroll.size,
        trade_type: fromType.value,
        create_time: create_time.value
    }).then((res: any) => {
        let newArr = res.data.data || [];
        mescroll.endSuccess(newArr.length);
        if (mescroll.num == 1) list.value = [];
        list.value = list.value.concat(newArr);
        listLoading.value = false;
        loading.value = false;
    }).catch(() => {
        listLoading.value = false;
        loading.value = false;
        mescroll.endErr();
    })
}

const selectDateRef = ref<any>()
const handleSelect = () => { selectDateRef.value.show = true }
const confirmFn = (data: any) => {
    create_time.value = data;
    list.value = []
    getMescroll().resetUpScroll();
}
</script>

<style lang="scss" scoped>
.bal-page { min-height: 100vh; background: #f7f8f7; color: #202120; }
.container { background: #fff; }
.bal-hero { background: linear-gradient(180deg, #d8fa67 0%, #e4fa9b 50%, #f2fad8 100%); padding-bottom: 52rpx; }
.hero-center { text-align: center; padding-top: 32rpx; }
.hero-lbl { display: block; font-size: 25rpx; color: #52574a; }
.hero-amt { margin-top: 14rpx; display: flex; align-items: baseline; justify-content: center; color: #1d1e1d; }
.amt-sym { font-size: 40rpx; font-weight: 800; margin-right: 4rpx; }
.amt-num { font-size: 68rpx; font-weight: 800; line-height: 1.1; }

.withdrawable-row { display: flex; align-items: center; justify-content: space-between; padding: 30rpx 36rpx; background: #fff; border-bottom: 1rpx solid #f2f3f0; }
.wd-lbl { font-size: 26rpx; color: #6b6e66; }
.wd-right { display: flex; align-items: center; gap: 14rpx; }
.wd-amt { font-size: 36rpx; font-weight: 800; color: #1d1e1d; }
.wd-pill { padding: 6rpx 22rpx; border-radius: 999rpx; background: #202120; color: #fff; font-size: 22rpx; font-weight: 600; }

.tab-bar { display: flex; align-items: center; padding: 0 28rpx; background: #fff; border-bottom: 1rpx solid #f1f2ef; }
.tab-item { flex: 1; position: relative; text-align: center; height: 88rpx; line-height: 88rpx; font-size: 28rpx; color: #8c8f88; &.active { color: #1d1e1d; font-weight: 700; } }
.tab-line { position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 52rpx; height: 6rpx; border-radius: 3rpx; background: #1d1e1d; }
.tab-date { display: flex; align-items: center; gap: 8rpx; padding-left: 20rpx; font-size: 26rpx; color: #1d1e1d; flex-shrink: 0; }
.date-ico { font-size: 30rpx; }

.empty-canvas { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 200rpx 0 120rpx; }
.empty-img { width: 214rpx; height: 188rpx; display: block; }
.empty-tip { margin-top: 20rpx; font-size: 25rpx; color: #9c9e99; }

.list-wrap { padding: 20rpx 24rpx calc(32rpx + env(safe-area-inset-bottom)); }
.log-card { display: flex; align-items: center; justify-content: space-between; padding: 26rpx 24rpx; margin-bottom: 16rpx; border-radius: 20rpx; background: #fff; }
.log-left { display: flex; align-items: center; gap: 18rpx; }
.log-badge { width: 68rpx; height: 68rpx; line-height: 68rpx; text-align: center; border-radius: 50%; font-size: 28rpx; font-weight: 700; }
.b-in { background: #eefad0; color: #202120; }
.b-out { background: #f4f4f2; color: #666; }
.b-wd { background: #202120; color: #d4fa20; }
.log-copy { display: flex; flex-direction: column; }
.log-name { font-size: 28rpx; font-weight: 600; color: #202120; }
.log-time { margin-top: 8rpx; font-size: 22rpx; color: #999; }
.log-val { font-size: 32rpx; font-weight: 800; color: #202120; &.pos { color: #e53935; } }
</style>
