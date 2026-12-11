<template>
    <view :style="themeColor()">
        <scroll-view :scroll-y="true" class="w-screen h-screen bg-[#ffffff]" v-if="!pageLoading && config.is_open == 1">
            <view class="wd-body">
                <view class="wd-heading">提现金额</view>
                <view class="wd-amount-row">
                    <text class="wd-currency">¥</text>
                    <input type="digit" class="wd-input" v-model="applyData.apply_money" maxlength="7"
                           placeholder="0.00" placeholder-style="color:#e0e0e0;font-size:110rpx;font-weight:500"
                           :adjust-position="false" />
                    <text @click="clearMoney" v-if="applyData.apply_money" class="nc-iconfont nc-icon-cuohaoV6xx1 wd-clear"></text>
                    <text class="wd-all" @click="allMoney">全部提现</text>
                </view>
                <view class="wd-min">最低提现金额 ¥{{ moneyFormat(config.min) }}</view>
                <view class="wd-divider"></view>
                <view class="wd-meta">
                    <view>
                        <text class="wd-meta-label">可提现余额</text>
                        <text class="wd-meta-value">¥{{ moneyFormat(cashOutMoney) }}</text>
                    </view>
                    <view>
                        <text class="wd-meta-label">手续费</text>
                        <text class="wd-meta-value">{{ config.rate + '%' }}</text>
                        <text v-if="Number(serviceMoney)" class="wd-meta-fee">（¥{{ serviceMoney }}）</text>
                    </view>
                </view>

                <view class="wd-section-title">到账方式</view>
                <!-- 提现到微信零钱 -->
                <view class="wd-card" v-if="config.transfer_type.includes('wechatpay') && openId" @click="transferWeixin">
                    <image class="wd-card-icon" src="/static/design/wallet/wechat-pay.png" mode="aspectFill" />
                    <view class="wd-card-main">
                        <view class="wd-card-title">提现至微信零钱</view>
                    </view>
                    <view class="wd-radio" :class="{ 'is-checked': applyData.transfer_type == 'wechatpay' }"></view>
                </view>

                <!-- 提现到微信收款码 -->
                <view class="wd-card" v-if="config.transfer_type.includes('wechat_code')">
                    <image class="wd-card-icon" :src="img('static/resource/images/member/apply_withdrawal/wechat_code.png')" mode="aspectFit" @click="transferWechatCode" />
                    <view class="wd-card-main" @click="transferWechatCode">
                        <view class="wd-card-title">提现至微信</view>
                        <view class="wd-card-sub">
                            <view v-if="wechatCodeInfo" class="truncate">
                                <text>提现到微信号</text>
                                <text class="text-[#333]">{{ wechatCodeInfo.account_no }}</text>
                            </view>
                            <view v-else>请先添加微信号</view>
                        </view>
                    </view>
                    <button v-if="!wechatCodeInfo && !wechatCodeLoading" hover-class="none" class="wd-add"
                            @click="redirect({ url: '/app/pages/member/account', param: { type: 'wechat_code', mode: 'select' } , mode: 'redirectTo'})">添加</button>
                    <template v-else>
                        <text class="nc-iconfont nc-icon-youV6xx wd-change"
                              @click.stop="redirect({ url: '/app/pages/member/account', param: { type: 'wechat_code', mode: 'select' } , mode: 'redirectTo'})"></text>
                        <view class="wd-radio" :class="{ 'is-checked': applyData.transfer_type == 'wechat_code' && wechatCodeInfo }" @click="transferWechatCode"></view>
                    </template>
                </view>

                <!-- 提现到支付宝 -->
                <view class="wd-card" v-if="config.transfer_type.includes('alipay')">
                    <image class="wd-card-icon" :src="img('static/resource/images/member/apply_withdrawal/alipay-icon.png')" mode="aspectFit" @click="transferAlipay" />
                    <view class="wd-card-main" @click="transferAlipay">
                        <view class="wd-card-title">提现至支付宝</view>
                        <view class="wd-card-sub">
                            <view v-if="alipayAccountInfo" class="truncate">
                                <text>提现到支付宝账号</text>
                                <text class="text-[#333]">{{ alipayAccountInfo.account_no }}</text>
                            </view>
                            <view v-else>请先添加支付宝账号</view>
                        </view>
                    </view>
                    <button v-if="!alipayAccountInfo && !alipayLoading" hover-class="none" class="wd-add"
                            @click="redirect({ url: '/app/pages/member/account', param: { type: 'alipay', mode: 'select' } , mode: 'redirectTo'})">添加</button>
                    <template v-else>
                        <text class="nc-iconfont nc-icon-youV6xx wd-change"
                              @click.stop="redirect({ url: '/app/pages/member/account', param: { type: 'alipay', mode: 'select' } , mode: 'redirectTo'})"></text>
                        <view class="wd-radio" :class="{ 'is-checked': applyData.transfer_type == 'alipay' && alipayAccountInfo }" @click="transferAlipay"></view>
                    </template>
                </view>

                <!-- 提现到银行卡 -->
                <view class="wd-card" v-if="config.transfer_type.includes('bank')">
                    <image class="wd-card-icon" :src="img('static/resource/images/member/apply_withdrawal/bank-icon.png')" mode="aspectFit" @click="transferBank" />
                    <view class="wd-card-main" @click="transferBank">
                        <view class="wd-card-title">提现至银行卡</view>
                        <view class="wd-card-sub">
                            <view v-if="bankAccountInfo" class="truncate">
                                <text>提现到{{ bankAccountInfo.bank_name }}储蓄卡</text>
                                <text class="text-[#333]">{{ bankAccountInfo.account_no.substring(bankAccountInfo.account_no.length - 4) }}</text>
                            </view>
                            <view v-else>请先添加银行卡</view>
                        </view>
                    </view>
                    <button v-if="!bankAccountInfo && !bankLoading" hover-class="none" class="wd-add"
                            @click="redirect({ url: '/app/pages/member/account', param: { type: 'bank', mode: 'select' }, mode: 'redirectTo' })">添加</button>
                    <template v-else>
                        <text class="nc-iconfont nc-icon-youV6xx wd-change"
                              @click.stop="redirect({ url: '/app/pages/member/account', param: { type: 'bank', mode: 'select' }, mode: 'redirectTo' })"></text>
                        <view class="wd-radio" :class="{ 'is-checked': applyData.transfer_type == 'bank' && bankAccountInfo }" @click="transferBank"></view>
                    </template>
                </view>

                <view class="tab-bar-placeholder"></view>
                <view class="wd-footer">
                    <button class="wd-submit" :class="{ 'is-active': canSubmit }" :disabled="applyData.apply_money == '' || applyData.apply_money == 0" :loading="loading" @click="cashOut">立即提现</button>
                    <view class="wd-record" @click.stop="redirect({ url: '/app/pages/member/cash_out'})">提现记录</view>
                </view>
            </view>
        </scroll-view>
        <view class="h-[100vh] w-[100vw] bg-[var(--page-bg-color)] overflow-hidden" v-if="config.is_open == 0 && !pageLoading">
            <view class="empty-page">
                <image class="img" :src="img('addon/shop/cart-empty.png')" model="aspectFit" />
                <view class="desc">提现设置未开启</view>
            </view>
        </view>
        <loading-page :loading="pageLoading"></loading-page>
    </view>
</template>

<script lang="ts" setup>
import { ref, reactive, watch, computed } from 'vue'
import { moneyFormat, redirect, getToken, img, deepClone, getWinxinOpenId } from '@/utils/common'
import useMemberStore from '@/stores/member'
import { cashOutConfig, cashOutApply, getFirstCashOutAccountInfo, getCashoutAccountInfo } from '@/app/api/member'
import { onLoad, onShow } from '@dcloudio/uni-app'

const pageLoading = ref(true)
const loading = ref(false)
const memberStore = useMemberStore()

// 申请提现数据
const applyData = reactive({
    apply_money: '',
    transfer_type: '',
    account_type: 'money',
    account_id: 0,
    transfer_payee: {
        open_id: '',
        channel: ''
    }
})

// 可提现金额
const cashOutMoney = computed(() => {
    return memberStore.info ? memberStore.info[applyData.account_type] : 0
})

watch(() => applyData.transfer_type, (nval) => {
    switch (nval) {
        case 'bank':
            applyData.account_id = bankAccountInfo.value ? bankAccountInfo.value.account_id : 0
            break;
        case 'alipay':
            applyData.account_id = alipayAccountInfo.value ? alipayAccountInfo.value.account_id : 0
            break;
        case 'wechat_code':
            applyData.account_id = wechatCodeInfo.value ? wechatCodeInfo.value.account_id : 0
            break;
        default:
            applyData.account_id = 0
    }
}, { immediate: true })

const config = reactive<AnyObject>({
    is_auto_transfer: 0, // 是否自动转账
    is_auto_verify: 0, // 是否自动审核
    is_open: 0, // 是否启用提现
    min: 0, // 最低提现金额
    rate: 0, // 手续费比率
    transfer_type: [] // 提现方式
})

let query: any = {}
let openId = ''
onLoad(async(data) => {
    // #ifndef H5
    uni.setNavigationBarColor({ frontColor: '#000000', backgroundColor: '#ffffff' })
    // #endif
    query = data
    openId = uni.getStorageSync('openid') || ''
    uni.getStorageSync('cashOutAccountType') && (applyData.account_type = uni.getStorageSync('cashOutAccountType'))

    if (!['money', 'commission'].includes(applyData.account_type)) {
        uni.showToast({
            title: '异常操作',
            icon: 'none',
            success() {
                setTimeout(() => {
                    if (getCurrentPages().length > 1) {
                        uni.navigateBack({
                            delta: 1
                        });
                    } else {
                        redirect({
                            url: '/app/pages/member/index',
                            mode: 'reLaunch'
                        });
                    }
                }, 1500)
            }
        })
        return
    }

    // 提现配置
    await cashOutConfig().then((res: any) => {
        for (let key in deepClone(res.data)) {
            config[key] = deepClone(res.data[key]);
        }
        if (config.transfer_type.includes('wechatpay') && !openId) {
            config.transfer_type.splice(config.transfer_type.indexOf('wechatpay'), 1)
        } else {
            config.transfer_type.includes('wechatpay') && transferWeixin()
        }
        config.transfer_type.includes('bank') && getBankAccountInfo()
        config.transfer_type.includes('alipay') && getAlipayAccountInfo()
        config.transfer_type.includes('wechat_code') && getWechatCodeInfo()
        applyData.transfer_type = config.transfer_type[0]
        if (query.type) {
            applyData.transfer_type = query.type
        }
        pageLoading.value = false
    })
})

onShow(() => {
    if (getToken()) {
        memberStore.getMemberInfo()
    }
})
// 手续费
const serviceMoney = computed(() => {
    let money = 0
    if (applyData.apply_money && Number(config.rate)) {
        money = Number(applyData.apply_money) * Number(config.rate) / 100
    }
    return money.toFixed(2);
})

// 金额有效（> 0、不低于最低金额、不超过可提现余额）且有到账方式时，按钮高亮；无效时仍可点击以提示原因
const canSubmit = computed(() => {
    const money = parseFloat(applyData.apply_money)
    if (!applyData.transfer_type || !money || money <= 0) return false
    if (!uni.$u.test.amount(applyData.apply_money)) return false
    return money >= parseFloat(config.min || 0) && money <= parseFloat(cashOutMoney.value || 0)
})

//全部提现
const allMoney = () => {
    if (parseFloat(cashOutMoney.value)) applyData.apply_money = moneyFormat(cashOutMoney.value)
}

// 清空提现金额
const clearMoney = () => {
    applyData.apply_money = '';
}

const verify = () => {
    if (!applyData.transfer_type) {
        uni.showToast({ title: '没有可用的提现方式', icon: 'none' })
        return false
    }
    if (uni.$u.test.isEmpty(applyData.apply_money)) {
        uni.showToast({ title: '请输入提现金额', icon: 'none' })
        return false
    }
    if (!uni.$u.test.amount(applyData.apply_money)) {
        uni.showToast({ title: '提现金额格式错误', icon: 'none' })
        return false
    }
    if (parseFloat(applyData.apply_money) > parseFloat(cashOutMoney.value)) {
        uni.showToast({ title: '提现金额超出可提现金额', icon: 'none' })
        return false
    }
    if (parseFloat(applyData.apply_money) < parseFloat(config.min)) {
        uni.showToast({ title: '提现金额小于最低提现金额', icon: 'none' })
        return false
    }
    return true;
}

/**
 * 获取支付宝提现账号信息
 */
const alipayLoading = ref(false)
const alipayAccountInfo: any = ref(null)
const getAlipayAccountInfo = () => {
    const data = { account_type: 'alipay', account_id: 0 }
    let request = getFirstCashOutAccountInfo

    if (query.type && query.type == 'alipay' && query.account_id) {
        request = getCashoutAccountInfo
        data.account_id = query.account_id
    }
    alipayLoading.value = true
    request(data).then((res: any) => {
        if (res.data && res.data.account_id) {
            alipayAccountInfo.value = res.data
            // 初始化赋值
            if (applyData.transfer_type == 'alipay' && !applyData.account_id) {
                applyData.account_id = alipayAccountInfo.value.account_id;
            }
        }
        alipayLoading.value = false
    })
}

/**
 * 获取银行卡提现账号信息
 */
const bankLoading = ref(false)
const bankAccountInfo: any = ref(null)
const getBankAccountInfo = () => {
    const data = { account_type: 'bank', account_id: 0 }
    let request = getFirstCashOutAccountInfo

    if (query.type && query.type == 'bank' && query.account_id) {
        request = getCashoutAccountInfo
        data.account_id = query.account_id
    }
    bankLoading.value = true
    request(data).then((res: any) => {
        if (res.data && res.data.account_id) {
            bankAccountInfo.value = res.data
            // 初始化赋值
            if (applyData.transfer_type == 'bank' && !applyData.account_id) {
                applyData.account_id = bankAccountInfo.value.account_id;
            }
        }
        bankLoading.value = false
    })
}


/**
 * 获取微信收款码提现账号信息
 */
const wechatCodeLoading = ref(false)
const wechatCodeInfo: any = ref(null)
const getWechatCodeInfo = () => {
    const data = { account_type: 'wechat_code', account_id: 0 }
    let request = getFirstCashOutAccountInfo

    if (query.type && query.type == 'wechat_code' && query.account_id) {
        request = getCashoutAccountInfo
        data.account_id = query.account_id
    }
    wechatCodeLoading.value = true
    request(data).then((res: any) => {
        if (res.data && res.data.account_id) {
            wechatCodeInfo.value = res.data
            // 初始化赋值
            if (applyData.transfer_type == 'wechat_code' && !applyData.account_id) {
                applyData.account_id = wechatCodeInfo.value.account_id;
            }
        }
        wechatCodeLoading.value = false
    })
}

/**
 * 申请提现
 */
const cashOut = () => {
    if (verify()) {
        if (loading.value) return
        loading.value = true

        cashOutApply(applyData).then((res: any) => {
            loading.value = false
            memberStore.getMemberInfo(() => {
                redirect({ url: '/app/pages/member/cash_out_detail', param: { id: res.data } })
            })

        }).catch(() => {
            loading.value = false
        })
    }
}

// 选中提现到支付宝
const transferAlipay = () => {
    if (!alipayAccountInfo.value) {
        uni.showToast({ title: '请先添加支付宝账号', icon: 'none' })
        return false
    }
    applyData.transfer_type = 'alipay'
}
// 选中提现到银行卡
const transferBank = () => {
    if (!bankAccountInfo.value) {
        uni.showToast({ title: '请先添加银行卡', icon: 'none' })
        return false
    }
    applyData.transfer_type = 'bank'
}
// 选中提现到微信
const transferWeixin = () => {
    // let data = getWinxinOpenId();

    // applyData.transfer_payee.open_id = data.wechat ? data.wechat : data.weapp;
    // applyData.transfer_payee.channel = data.wechat ? 'wechat' : 'weapp';

    applyData.transfer_type = 'wechatpay'
}

// 选中提现到微信收款码
const transferWechatCode = () => {
    if (!wechatCodeInfo.value) {
        uni.showToast({ title: '请先添加微信号', icon: 'none' })
        return false
    }
    applyData.transfer_type = 'wechat_code'
}
</script>

<style lang="scss" scoped>
/* Moonvy「申请提现」 750 设计稿：1px = 1rpx */
.wd-body {
    padding: 58rpx 48rpx 0;
}

.wd-heading {
    font-size: 50rpx;
    font-weight: 600;
    line-height: 68rpx;
    color: #191919;
}

.wd-amount-row {
    display: flex;
    align-items: center;
    margin-top: 58rpx;
    height: 124rpx;
}

.wd-currency {
    flex-shrink: 0;
    margin-top: 14rpx;
    font-size: 60rpx;
    font-weight: 500;
    line-height: 80rpx;
    color: #171717;
}

.wd-input {
    flex: 1;
    min-width: 0;
    height: 124rpx;
    min-height: 124rpx;
    margin-left: 12rpx;
    font-size: 110rpx;
    font-weight: 500;
    color: #171717;
}

.wd-clear {
    flex-shrink: 0;
    padding: 10rpx;
    margin-right: 12rpx;
    font-size: 32rpx !important;
    color: #c4c4c4;
}

.wd-all {
    flex-shrink: 0;
    margin-top: 20rpx;
    font-size: 26rpx;
    font-weight: 500;
    line-height: 36rpx;
    color: #191919;
    text-decoration: underline;
    text-underline-offset: 6rpx;
}

.wd-min {
    margin-top: 24rpx;
    font-size: 26rpx;
    line-height: 36rpx;
    color: #737373;
}

.wd-divider {
    margin-top: 38rpx;
    height: 2rpx;
    background-color: #dedede;
}

.wd-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 32rpx;
    font-size: 26rpx;
    line-height: 36rpx;
}

.wd-meta-label {
    color: #777777;
    margin-right: 12rpx;
}

.wd-meta-value {
    font-weight: 500;
    color: #222222;
}

.wd-meta-fee {
    color: #777777;
}

.wd-section-title {
    margin-top: 78rpx;
    font-size: 34rpx;
    font-weight: 600;
    line-height: 48rpx;
    color: #191919;
}

.wd-card {
    display: flex;
    align-items: center;
    min-height: 136rpx;
    margin-top: 32rpx;
    padding: 24rpx 30rpx 24rpx 32rpx;
    border: 2rpx solid #dedede;
    border-radius: 30rpx;
    background-color: #ffffff;
    box-sizing: border-box;

    & + & {
        margin-top: 24rpx;
    }
}

.wd-card-icon {
    flex-shrink: 0;
    width: 66rpx;
    height: 66rpx;
    border-radius: 18rpx;
    overflow: hidden;
}

.wd-card-main {
    flex: 1;
    min-width: 0;
    padding: 0 24rpx;
}

.wd-card-title {
    font-size: 30rpx;
    font-weight: 500;
    line-height: 40rpx;
    color: #242424;
}

.wd-card-sub {
    margin-top: 6rpx;
    font-size: 24rpx;
    line-height: 34rpx;
    color: #9a9a9a;
}

.wd-radio {
    flex-shrink: 0;
    position: relative;
    width: 36rpx;
    height: 36rpx;
    border-radius: 50%;
    border: 2rpx solid #d0d0d0;
    box-sizing: border-box;

    &.is-checked {
        background-color: #151515;
        border-color: #151515;

        &::after {
            content: '';
            position: absolute;
            left: 11rpx;
            top: 6rpx;
            width: 8rpx;
            height: 14rpx;
            border: solid #ffffff;
            border-width: 0 3.4rpx 3.4rpx 0;
            transform: rotate(45deg);
        }
    }
}

.wd-change {
    flex-shrink: 0;
    padding: 10rpx;
    margin-right: 8rpx;
    font-size: 26rpx;
    color: #b0b0b0;
}

.wd-add {
    flex-shrink: 0;
    width: 110rpx;
    height: 54rpx;
    margin: 0;
    padding: 0;
    border-radius: 27rpx;
    border: 2rpx solid #111111;
    background: transparent;
    color: #111111;
    font-size: 24rpx;
    line-height: 50rpx;
    text-align: center;

    &::after {
        border: none;
    }
}

.wd-footer {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    padding: 24rpx 48rpx;
    padding-bottom: calc(42rpx + constant(safe-area-inset-bottom));
    padding-bottom: calc(42rpx + env(safe-area-inset-bottom));
    background-color: #ffffff;
}

.wd-submit {
    width: 100%;
    height: 104rpx;
    margin: 0;
    padding: 0;
    border: 0;
    border-radius: 52rpx;
    background-color: #dfdfdf !important;
    color: #ffffff !important;
    opacity: 1 !important;
    font-size: 32rpx;
    font-weight: 500;
    line-height: 104rpx;

    &::after {
        border: none;
    }

    &.is-active {
        background-color: #111111 !important;
    }
}

.wd-record {
    margin-top: 34rpx;
    text-align: center;
    font-size: 26rpx;
    font-weight: 500;
    line-height: 36rpx;
    color: #343434;
    text-decoration: underline;
    text-underline-offset: 6rpx;
}

.tab-bar-placeholder {
    padding-bottom: calc(constant(safe-area-inset-bottom) + 260rpx);
    padding-bottom: calc(env(safe-area-inset-bottom) + 260rpx);
}
</style>
