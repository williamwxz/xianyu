<template>
    <view class="pd-page" :style="themeColor()">
        <view class="fixed left-0 right-0 top-0 z-10085 container">
            <view class="filter-bar">
                <view class="source-pill" @click="typePopup = !typePopup">
                    <text class="source-txt" :class="{ selected: from_type }">{{ from_type_name || '请选择来源用途' }}</text>
                    <text class="nc-iconfont !text-[24rpx] !text-[#8c8f88]" :class="typePopup ? 'nc-icon-shangV6xx-1' : 'nc-icon-xiaV6xx'"></text>
                </view>
            </view>
            <view class="type-class">
                <u-popup :show="typePopup" mode="top" @close="typePopup = false">
                    <view @touchmove.prevent.stop class="py-[20rpx]">
                        <view class="type-item-wrap" :class="{ selected: from_type == '' }" @click="searchTypeFn()">全部</view>
                        <view class="type-item-wrap" :class="{ selected: from_type == index }"
                              v-for="(item, index) in pointType" :key="index" @click="searchTypeFn(index, item)">{{ item.name }}</view>
                    </view>
                </u-popup>
            </view>
            <view class="tab-bar">
                <view
                    v-for="(item, index) in typeList"
                    :key="index"
                    class="tab-item"
                    :class="{ active: amount_type == item.status }"
                    @click="loadTypeFn(item.status)"
                >
                    <text>{{ item.name }}</text>
                    <view v-if="amount_type == item.status" class="tab-line" />
                </view>
            </view>
            <view class="time-bar">
                <text :class="['time-chip', timePreset === 'all' ? 'on' : '']" @click="pickPreset('all')">全部时间</text>
                <text :class="['time-chip', timePreset === '1m' ? 'on' : '']" @click="pickPreset('1m')">近一个月</text>
                <text :class="['time-chip', timePreset === '3m' ? 'on' : '']" @click="pickPreset('3m')">近三个月</text>
                <view :class="['time-chip', timePreset === 'custom' ? 'on' : '']" @click="handleSelect">
                    <text>时间筛选</text>
                    <text class="nc-iconfont nc-icon-xiaV6xx !text-[20rpx] ml-[4rpx]"></text>
                </view>
            </view>
        </view>

        <mescroll-body ref="mescrollRef" @init="mescrollInit" :down="{ use: false }" @up="getPointListFn" :top="mescrollTop">
            <view v-for="(item, index) in pointList" :key="index" class="month-card">
                <view class="month-head" @click="item.flag = !item.flag">
                    <text class="month-title">{{ item.month_info.year }}年{{ item.month_info.month }}月</text>
                    <text class="nc-iconfont !text-[24rpx] text-[#8c8f88]" :class="item.flag ? 'nc-icon-xiaV6xx' : 'nc-icon-shangV6xx-1'"></text>
                </view>
                <view v-show="item.flag">
                    <view v-for="(subItem, subIndex) in item.month_data" :key="subItem.id" class="log-row" :class="{ 'has-border': subIndex > 0 }">
                        <view class="log-ico">
                            <text class="nc-iconfont nc-icon-jifenduihuanV6xx1"></text>
                        </view>
                        <view class="log-mid">
                            <text class="log-name">{{ subItem.from_type_name }}</text>
                            <text class="log-time">{{ subItem.create_time }}</text>
                        </view>
                        <text class="log-val price-font" :class="{ pos: subItem.account_data > 0 }">
                            {{ subItem.account_data > 0 ? '+' + subItem.account_data : subItem.account_data }}
                        </text>
                    </view>
                </view>
            </view>
            <view class="empty-canvas" v-if="!pointList.length && loading">
                <image class="empty-img" src="/static/design/moonvy/empty-box.png" mode="aspectFit" />
                <text class="empty-tip">暂无相关数据</text>
            </view>
        </mescroll-body>
        <select-date ref="selectDateRef" @confirm="confirmFn" />
    </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { pxToRpx } from '@/utils/common';
import { getPointList, getPointType } from '@/app/api/member';
import MescrollBody from '@/components/mescroll/mescroll-body/mescroll-body.vue';
import MescrollEmpty from '@/components/mescroll/mescroll-empty/mescroll-empty.vue';
import useMescroll from '@/components/mescroll/hooks/useMescroll.js';
import { onPageScroll, onReachBottom } from '@dcloudio/uni-app';
import selectDate from '@/components/select-date/select-date.vue';

const { mescrollInit, getMescroll } = useMescroll(onPageScroll, onReachBottom);

const from_type = ref('');
const from_type_name = ref('')
const amount_type = ref('all');
const create_time = ref<any[]>([])
const timePreset = ref('all')
const pointList = ref<Array<any>>([]);
const mescrollRef = ref(null);
const loading = ref<boolean>(false);
const typeList = ref([
    { name: '全部', status: 'all' },
    { name: '收入', status: 'income' },
    { name: '支出', status: 'disburse' }
])

const mescrollTop = ref('240rpx');
const calculateMescrollTop = () => {
    const query = uni.createSelectorQuery()
    query.select('.container').boundingClientRect((rect: any) => {
        if (rect) mescrollTop.value = pxToRpx(rect.height) + 'rpx';
        else mescrollTop.value = '240rpx';
    }).exec();
};

const getPointListFn = (mescroll: any) => {
    let data = {
        page: mescroll.num,
        page_size: mescroll.size,
        from_type: from_type.value,
        amount_type: amount_type.value,
        create_time: create_time.value
    };
    loading.value = false;
    getPointList(data).then((res: any) => {
        let newArr = res.data.data || [];
        mescroll.endSuccess(newArr.length);
        if (mescroll.num == 1) pointList.value = [];
        pointList.value = pointList.value.concat(newArr).map(item => ({ ...item, flag: true }));
        loading.value = true;
    }).catch(() => {
        loading.value = true;
        mescroll.endErr();
    })
}

const pointType = ref<any>({})
const getPointTypeFn = () => {
    getPointType('point').then((res: any) => {
        pointType.value = res.data || {}
    })
    setTimeout(() => calculateMescrollTop(), 200);
}
getPointTypeFn()

const typePopup = ref(false)
const searchTypeFn = (index: string = '', item: any = {}) => {
    from_type.value = index
    from_type_name.value = item.name || ''
    typePopup.value = false
    pointList.value = [];
    getMescroll().resetUpScroll();
}
const loadTypeFn = (type: string) => {
    amount_type.value = type;
    pointList.value = [];
    getMescroll().resetUpScroll();
}

function fmtDate(d: Date) {
    const pad = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}
function pickPreset(key: string) {
    timePreset.value = key
    if (key === 'all') {
        create_time.value = []
    } else {
        const end = new Date()
        const start = new Date()
        start.setMonth(start.getMonth() - (key === '1m' ? 1 : 3))
        create_time.value = [fmtDate(start) + ' 00:00:00', fmtDate(end) + ' 23:59:59']
    }
    pointList.value = []
    getMescroll().resetUpScroll()
}

const selectDateRef = ref<any>()
const handleSelect = () => {
    selectDateRef.value.show = true
}
const confirmFn = (data: any) => {
    timePreset.value = 'custom'
    create_time.value = data;
    pointList.value = []
    getMescroll().resetUpScroll();
}
</script>

<style lang="scss" scoped>
.pd-page { min-height: 100vh; background: #f7f8f7; color: #202120; }
.container { background: #fff; }
.filter-bar { padding: 16rpx 28rpx 16rpx; background: #fff; border-bottom: 1rpx solid #f3f4f2; }
.source-pill { display: flex; align-items: center; justify-content: space-between; height: 72rpx; padding: 0 28rpx; border-radius: 36rpx; background: #f5f6f5; }
.source-txt { font-size: 26rpx; color: #a0a29e; &.selected { color: #1d1e1d; font-weight: 600; } }

.tab-bar { display: flex; align-items: center; border-bottom: 1rpx solid #f2f3f0; background: #fff; }
.tab-item { flex: 1; position: relative; text-align: center; height: 84rpx; line-height: 84rpx; font-size: 28rpx; color: #8c8f88; &.active { color: #1d1e1d; font-weight: 700; } }
.tab-line { position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 88rpx; height: 5rpx; border-radius: 3rpx; background: #1d1e1d; }

.time-bar { display: flex; align-items: center; justify-content: space-between; padding: 22rpx 32rpx; background: #fff; border-bottom: 1rpx solid #f1f2ef; }
.time-chip { display: flex; align-items: center; font-size: 24rpx; color: #8c8f88; &.on { color: #1d1e1d; font-weight: 700; } }

.empty-canvas { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 180rpx 0 120rpx; }
.empty-img { width: 214rpx; height: 188rpx; display: block; }
.empty-tip { margin-top: 20rpx; font-size: 25rpx; color: #9c9e99; }

.type-item-wrap { line-height: 82rpx; font-size: 26rpx; color: #333; padding: 0 40rpx; &.selected { background: #f4fce0; color: #202120; font-weight: 700; } }

.month-card { margin: 16rpx 24rpx; padding: 24rpx 28rpx; border-radius: 20rpx; background: #fff; }
.month-head { display: flex; align-items: center; justify-content: space-between; padding-bottom: 12rpx; }
.month-title { font-size: 28rpx; font-weight: 700; color: #202120; }
.log-row { display: flex; align-items: center; gap: 20rpx; padding: 22rpx 0; &.has-border { border-top: 1rpx solid #f3f3f1; } }
.log-ico { width: 64rpx; height: 64rpx; border-radius: 50%; background: #f4f5f2; display: flex; align-items: center; justify-content: center; color: #202120; font-size: 30rpx; flex-shrink: 0; }
.log-mid { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.log-name { font-size: 27rpx; font-weight: 600; color: #202120; }
.log-time { margin-top: 8rpx; font-size: 22rpx; color: #999; }
.log-val { font-size: 32rpx; font-weight: 800; color: #202120; flex-shrink: 0; &.pos { color: #202120; } }
</style>
