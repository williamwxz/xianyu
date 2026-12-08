<template>
    <view class="comm-page" :style="themeColor()" v-if="memberStore.info">
        <view class="fixed w-full z-2 container">
            <view class="comm-hero">
                <!-- #ifdef MP-WEIXIN || APP-PLUS -->
                <top-tabbar :data="param" class="top-header" />
                <!-- #endif -->
                <view class="hero-center">
                    <text class="hero-lbl">当前佣金（元）</text>
                    <text class="hero-amt price-font">{{ memberStore.info ? moneyFormat(memberStore.info.commission) : '0.00' }}</text>
                    <button @click="applyCashOut" hover-class="none" class="cashout-btn">提现</button>
                </view>
            </view>

            <view class="stat-row">
                <view class="stat-col border-r">
                    <text class="stat-num price-font">{{ moneyFormat(memberStore.info?.commission_get) || '0.00' }}</text>
                    <text class="stat-lbl">累计佣金（元）</text>
                </view>
                <view class="stat-col">
                    <text class="stat-num price-font">{{ moneyFormat(memberStore.info?.commission_cash_outing) || '0.00' }}</text>
                    <text class="stat-lbl">提现中佣金（元）</text>
                </view>
            </view>

            <view class="tab-bar">
                <view class="tabs-left">
                    <view
                        v-for="(item, index) in accountTypeList"
                        :key="item.name"
                        class="tab-item"
                        :class="{ active: fromType.from_type === item.from_type && fromType.account_data_gt === item.account_data_gt }"
                        @click="fromTypeFn(item, index)"
                    >
                        <text>{{ item.name }}</text>
                        <view v-if="fromType.from_type === item.from_type && fromType.account_data_gt === item.account_data_gt" class="tab-line" />
                    </view>
                </view>
                <view class="tab-date" @click="handleSelect">
                    <text>日期</text>
                    <text class="nc-iconfont nc-icon-a-riliV6xx-36 date-ico"></text>
                </view>
            </view>
        </view>

        <mescroll-body ref="mescrollRef" @init="mescrollInit" :down="{ use: false }" @up="geCommissionListFn" :top="mescrollTop">
            <view class="list-wrap" v-if="list.length">
                <view v-for="(item, index) in list" :key="item.id" class="log-card">
                    <view class="log-left">
                        <view class="log-badge" :class="item.account_data > 0 ? 'b-in' : 'b-wd'">
                            {{ item.account_data > 0 ? '收' : '提' }}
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
import { ref } from 'vue'
import { moneyFormat, redirect, pxToRpx } from '@/utils/common';
import useMemberStore from '@/stores/member'
import { getMemberCommission } from '@/app/api/member';
import MescrollBody from '@/components/mescroll/mescroll-body/mescroll-body.vue';
import MescrollEmpty from '@/components/mescroll/mescroll-empty/mescroll-empty.vue';
import useMescroll from '@/components/mescroll/hooks/useMescroll.js';
import { onShow, onPageScroll, onReachBottom } from '@dcloudio/uni-app';
import { topTabar } from '@/utils/topTabbar'
import selectDate from '@/components/select-date/select-date.vue';

const { mescrollInit, getMescroll } = useMescroll(onPageScroll, onReachBottom);
const memberStore = useMemberStore();

const applyCashOut = () => {
    uni.setStorageSync('cashOutAccountType', 'commission')
    redirect({ url: '/app/pages/member/apply_cash_out' })
}

const topTabarObj = topTabar()
let param = topTabarObj.setTopTabbarParam({ title: '我的佣金', topStatusBar: { textColor: '#202120', rollTextColor: '#202120' } })

const mescrollTop = ref('620rpx');
const calculateMescrollTop = () => {
    const query = uni.createSelectorQuery()
    query.select('.container').boundingClientRect((rect: any) => {
        if (rect) mescrollTop.value = pxToRpx(rect.height) + 'rpx';
        else mescrollTop.value = '620rpx';
    }).exec();
};

onShow(() => {
    memberStore.getMemberInfo()
    setTimeout(() => calculateMescrollTop(), 200);
})

const fromType = ref<any>({
    from_type: '',
    account_data_gt: ''
})
const accountTypeList = ref([
    { name: '全部', from_type: '', account_data_gt: '' },
    { name: '佣金', from_type: '', account_data_gt: 0 },
    { name: '提现', from_type: 'cash_out', account_data_gt: '' },
])
const create_time = ref([])
const list = ref<Array<any>>([])
const loading = ref<boolean>(true)
const listLoading = ref<boolean>(true)
const mescrollRef = ref(null);

const fromTypeFn = (data: any, _index: number) => {
    fromType.value.from_type = data.from_type
    fromType.value.account_data_gt = data.account_data_gt
    getMescroll().resetUpScroll();
}
const geCommissionListFn = (mescroll: any) => {
    listLoading.value = true;
    getMemberCommission({
        page: mescroll.num,
        limit: mescroll.size,
        from_type: fromType.value.from_type,
        account_data_gt: fromType.value.account_data_gt,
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
.comm-page { min-height: 100vh; background: #f7f8f7; color: #202120; }
.container { background: #fff; }
.comm-hero { background: linear-gradient(180deg, #d8fa66 0%, #e3f99a 50%, #f0fad3 100%); padding-bottom: 44rpx; }
.hero-center { display: flex; flex-direction: column; align-items: center; padding-top: 24rpx; }
.hero-lbl { font-size: 25rpx; color: #52574a; }
.hero-amt { margin-top: 12rpx; font-size: 68rpx; font-weight: 800; line-height: 1.1; color: #1d1e1d; }
.cashout-btn { margin: 26rpx 0 0; padding: 0; width: 176rpx; height: 68rpx; line-height: 68rpx; border-radius: 34rpx; background: #202120; color: #fff; font-size: 26rpx; font-weight: 600; border: none; }
.cashout-btn::after { border: none; }

.stat-row { display: flex; align-items: center; padding: 30rpx 24rpx; background: #fff; border-bottom: 1rpx solid #f1f2ef; }
.stat-col { flex: 1; display: flex; flex-direction: column; align-items: center; }
.stat-col.border-r { border-right: 1rpx solid #f0f1ed; }
.stat-num { font-size: 40rpx; font-weight: 800; color: #1d1e1d; }
.stat-lbl { margin-top: 8rpx; font-size: 23rpx; color: #8c8f88; }

.tab-bar { display: flex; align-items: center; justify-content: space-between; padding: 0 36rpx; background: #fff; border-bottom: 1rpx solid #f1f2ef; }
.tabs-left { display: flex; align-items: center; gap: 56rpx; }
.tab-item { position: relative; text-align: center; height: 88rpx; line-height: 88rpx; font-size: 28rpx; color: #8c8f88; &.active { color: #1d1e1d; font-weight: 700; } }
.tab-line { position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 52rpx; height: 6rpx; border-radius: 3rpx; background: #1d1e1d; }
.tab-date { display: flex; align-items: center; gap: 8rpx; font-size: 26rpx; color: #1d1e1d; flex-shrink: 0; }
.date-ico { font-size: 30rpx; }

.empty-canvas { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 180rpx 0 120rpx; }
.empty-img { width: 214rpx; height: 188rpx; display: block; }
.empty-tip { margin-top: 20rpx; font-size: 25rpx; color: #9c9e99; }

.list-wrap { padding: 20rpx 24rpx calc(32rpx + env(safe-area-inset-bottom)); }
.log-card { display: flex; align-items: center; justify-content: space-between; padding: 26rpx 24rpx; margin-bottom: 16rpx; border-radius: 20rpx; background: #fff; }
.log-left { display: flex; align-items: center; gap: 18rpx; }
.log-badge { width: 68rpx; height: 68rpx; line-height: 68rpx; text-align: center; border-radius: 50%; font-size: 28rpx; font-weight: 700; }
.b-in { background: #eefad0; color: #202120; }
.b-wd { background: #202120; color: #d4fa20; }
.log-copy { display: flex; flex-direction: column; }
.log-name { font-size: 28rpx; font-weight: 600; color: #202120; }
.log-time { margin-top: 8rpx; font-size: 22rpx; color: #999; }
.log-val { font-size: 32rpx; font-weight: 800; color: #202120; &.pos { color: #e53935; } }
</style>
