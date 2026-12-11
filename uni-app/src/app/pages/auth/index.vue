<template>
    <view class="aw-page" :style="themeColor()">
        <!-- 设计稿背景：奶黄→浅绿渐变 + 金色纸卷 / 绿色斜纸 / 黄色便签（后台配置了登录背景图时以后台为准） -->
        <image v-if="!configStore.login.bg_url" class="aw-art" src="/static/design/auth/login-bg.jpg" mode="widthFix" />
        <view v-else class="aw-custom-bg" :style="warpStyle"></view>

        <!-- #ifdef MP-WEIXIN || APP-PLUS -->
        <view class="relative z-[2]" :style="{'height':headerHeight}">
            <top-tabbar :data="param" :scrollBool="topTabarObj.getScrollBool()" class="top-header" />
        </view>
        <!-- #endif -->

        <view class="aw-spacer-top"></view>

        <view class="aw-main">
            <view class="flex justify-center">
                <image class="aw-logo" src="/static/design/auth/logo.png" mode="aspectFit" />
            </view>
            <view class="aw-title">的确省</view>
            <view class="aw-desc">{{ loginConfig.desc || '一站式聚合返佣的省钱平台' }}</view>

            <view class="aw-actions">
                <!-- #ifdef H5 -->
                <!-- 微信公众号快捷登录，开启自动注册的情况下才能使用 -->
                <view v-if="isWeixinBrowser() && loginConfig.is_auth_register" class="aw-btn-row">
                    <button class="aw-btn aw-btn-primary" @click="oneClickLogin()">{{ t('quickLoginOrLogout') }}</button>
                </view>
                <!-- #endif -->

                <!-- #ifdef MP-WEIXIN -->
                <!-- 微信小程序快捷登录 -->

                <!-- 优先显示第三方登录/注册 -->
                <view class="aw-btn-row" v-if="loginConfig.is_auth_register">

                    <!-- 开启强制绑定手机号或者手机号登录的情况，排除强制获取用户信息的情况（is_force_access_user_info为0） -->
                    <template v-if="!wapMemberMobile && loginConfig.is_bind_mobile && !loginConfig.is_force_access_user_info">
                        <button v-if="!privacyAgreed" class="aw-btn aw-btn-primary" @click="callProtocolFn">{{ t('quickLoginOrLogout') }}</button>
                        <button v-else class="aw-btn aw-btn-primary" :open-type="openType" @getphonenumber="mobileAuth" @click="checkWxPrivacy">{{ t('quickLoginOrLogout') }}</button>
                    </template>

                    <!-- 授权登录/注册 -->
                    <button v-else class="aw-btn aw-btn-primary" @click="oneClickLogin()">{{ t('quickLoginOrLogout') }}</button>

                </view>

                <!-- 未开启第三方登录/注册，但是开启了手机号登录，则一键手机号登录/注册 -->
                <view class="aw-btn-row" v-else-if="!loginConfig.is_auth_register && loginConfig.is_mobile">
                    <template v-if="!wapMemberMobile">
                        <button v-if="!privacyAgreed" class="aw-btn aw-btn-primary" @click="callProtocolFn">{{ t('quickLoginOrLogout') }}</button>
                        <button v-else class="aw-btn aw-btn-primary" :open-type="openType" @getphonenumber="mobileAuth" @click="checkWxPrivacy('mobileAuth')">{{ t('quickLoginOrLogout') }}</button>
                    </template>
                    <button v-else class="aw-btn aw-btn-primary" @click="oneClickLogin()">{{ t('quickLoginOrLogout') }}</button>
                </view>

                <!-- 小程序隐私协议 -->
                <wx-privacy-popup ref="wxPrivacyPopupRef" @disagree="checkPrivacyStatus" @agree="checkPrivacyStatus"></wx-privacy-popup>

                <!-- #endif -->

                <!-- 手机号登录 -->
                <view v-if="loginConfig.is_mobile" class="aw-btn-row">
                    <!-- #ifndef MP -->
                    <button class="aw-btn aw-btn-secondary" @click="redirect({ url: '/app/pages/auth/login',param:{type:'mobile'}})">{{ t('mobileLogin') }}</button>
                    <!-- #endif -->

                    <!-- #ifdef MP -->
                    <button v-if="authRegisterLogin && loginConfig.is_mobile" class="aw-btn aw-btn-secondary" @click="redirect({ url: '/app/pages/auth/login',param:{type:'mobile'}})">
                        {{ t('otherMobileLogin') }}
                    </button>
                    <button v-else class="aw-btn aw-btn-secondary" @click="redirect({ url: '/app/pages/auth/login',param:{type:'mobile'}})">
                        {{ t('mobileLogin') }}
                    </button>
                    <!-- #endif -->
                </view>

                <view v-else-if="!loginConfig.is_mobile && loginConfig.is_username" class="aw-btn-row">
                    <button class="aw-btn aw-btn-secondary" @click="redirect({ url: '/app/pages/auth/login',param:{type:'username'}})">{{ t('accountLogin') }}</button>
                </view>
            </view>

            <view v-if="loginConfig.agreement_show" class="aw-agree" @click.stop="agreeChange">
                <view class="aw-check" :class="{ 'is-checked': isAgree }"></view>
                <view class="aw-agree-text">
                    <text>{{ t('agreeTips') }}</text>
                    <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=privacy' })" class="aw-link">《{{ t('privacyAgreement') }}》</text>
                    <text>{{ t('and') }}</text>
                    <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=service' })" class="aw-link">《{{ t('userAgreement') }}》</text>
                </view>
            </view>
        </view>

        <view class="aw-spacer-bottom"></view>

        <view class="aw-footer" v-if="loginConfig.is_mobile && loginConfig.is_username">
            <view class="aw-footer-title">其他登录方式</view>
            <view class="flex justify-center">
                <view class="aw-other-icon" @click="redirect({ url: '/app/pages/auth/login',param:{type:'username'}})">
                    <image class="aw-lock" src="/static/design/auth/lock.png" mode="aspectFit" />
                </view>
            </view>
        </view>
        <view class="aw-footer" v-else></view>

        <uni-popup ref="popupRef" type="dialog">
            <view class="bg-[#fff] flex flex-col justify-between w-[600rpx] min-h-[280rpx] rounded-[32rpx] box-border px-[40rpx] pt-[40rpx] pb-[12rpx] relative">
                <view class="flex justify-center">
                    <text class="text-[33rpx] font-600 text-[#191919]">用户协议及隐私保护</text>
                </view>
                <view class="flex items-center mb-[20rpx] mt-[20rpx] py-[20rpx]" @click.stop="agreeChange">
                    <view class="text-[26rpx] text-[#626262] flex items-center flex-wrap leading-[40rpx]">
                        <text>{{ t('agreeTips') }}</text>
                        <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=privacy' })" class="aw-link">《{{ t('privacyAgreement') }}》</text>
                        <text>{{ t('and') }}</text>
                        <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=service' })" class="aw-link">《{{ t('userAgreement') }}》</text>
                    </view>
                </view>
                <view>
                    <view class="w-[100%] flex justify-center bg-[#202020] h-[80rpx] leading-[80rpx] text-[#fff] text-[28rpx] font-500 rounded-[40rpx]" @click="dialogConfirm">同意并登录</view>
                    <view class="w-[100%] flex justify-center h-[72rpx] leading-[72rpx] text-[#999] text-[24rpx] font-500" @click="dialogClose">不同意</view>
                </view>
            </view>
        </uni-popup>

        <!-- #ifdef MP-WEIXIN -->
        <information-filling ref="infoFill"></information-filling>
        <!-- #endif -->

        <!-- 强制绑定手机号 -->
        <bind-mobile ref="bindMobileRef" />
    </view>
</template>

<script setup lang="ts">
import { ref, computed, nextTick } from 'vue'
import { img, isWeixinBrowser, getToken, redirect, pxToRpx } from '@/utils/common'
import { t } from '@/locale'
import { useLogin } from '@/hooks/useLogin'
import useConfigStore from '@/stores/config'
import useMemberStore from '@/stores/member'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { topTabar } from '@/utils/topTabbar'
import useSystemStore from '@/stores/system'

const systemStore = useSystemStore()
/********* 自定义头部 - start ***********/
const topTabarObj = topTabar()
let param = topTabarObj.setTopTabbarParam({ title: '', topStatusBar: { textColor: '#333' } })
/********* 自定义头部 - end ***********/
const headerHeight = computed(() => {
    return Object.keys(systemStore.menuButtonInfo).length ? pxToRpx(Number(systemStore.menuButtonInfo.height)) + pxToRpx(systemStore.menuButtonInfo.top) + pxToRpx(8) + 'rpx' : 'auto'
})
const wapMemberMobile = ref('');
const isAgree = ref(false)

const configStore = useConfigStore()
const loginConfig = computed(() => {
    return configStore.login
})
const login = useLogin()

const memberStore = useMemberStore()
const memberInfo: any = computed(() => {
    return useMemberStore().info;
})
const openType: any = computed(() => {
    if (!isAgree.value && configStore.login.agreement_show) return '';
    return 'getPhoneNumber';
})

const wxPrivacyPopupRef: any = ref(null)
const authRegisterLogin: any = computed(() => {
    return !configStore.login.is_auth_register;
});
const loginLoading = ref(false)

const infoFill: any = ref(false)

const popupRef = ref()

const dialogClose = () => {
    popupRef.value.close();
}

const dialogConfirm = () => {
    isAgree.value = true
    popupRef.value.close();
    oneClickLogin()
}

// 强制绑定手机号
const bindMobileRef: any = ref(null)
const bindMobileFn = () => {
    bindMobileRef.value.open()
}

onLoad(async() => {
    await systemStore.getSiteInfoFn()
	await systemStore.getMemberMobileExistFn()
    await configStore.getLoginConfig()
    let normalLogin = !configStore.login.is_username && !configStore.login.is_mobile && !configStore.login.is_bind_mobile; // 未开启普通登录

    // #ifdef H5
    if (isWeixinBrowser()) {
        // 微信浏览器
        if (!getToken() && normalLogin && authRegisterLogin.value) {
            uni.showToast({ title: '商家未开启登录注册', icon: 'none' })
            setTimeout(() => {
                redirect({ url: '/app/pages/index/index', mode: 'reLaunch' })
            }, 100)
        }
    } else {
        // 普通浏览器
        if (!getToken() && normalLogin) {
            uni.showToast({ title: '商家未开启登录注册', icon: 'none' })
            setTimeout(() => {
                redirect({ url: '/app/pages/index/index', mode: 'reLaunch' })
            }, 100)
        }
    }
    // #endif

    // #ifdef MP
    if (!getToken() && normalLogin && authRegisterLogin.value) {
        uni.showToast({ title: '商家未开启登录注册', icon: 'none' })
        setTimeout(() => {
            redirect({ url: '/app/pages/index/index', mode: 'reLaunch' })
        }, 100)
        return;
    }

    wapMemberMobile.value = uni.getStorageSync('member_mobile_exist');

    nextTick(() => {
        if (wxPrivacyPopupRef.value) wxPrivacyPopupRef.value.proactive();
    })

    // #endif
})

onShow(() => {
    loginLoading.value = false;
})

// 是否同意隐私协议
const privacyAgreed = ref(true)
const checkPrivacyStatus = () => {
    // 微信小程序隐私协议校验（uniapp 兼容写法）
    wx.getPrivacySetting({
        success(res) {
            privacyAgreed.value = !res.needAuthorization;
        },
        fail(err) {
            console.error('检查隐私协议失败：', err);
        }
    });
}

const warpStyle = computed(() => {
    let style = '';
    if (configStore.login.bg_url) {
        style += 'background-image:url(' + img(configStore.login.bg_url) + ');';
        style += 'background-size: 100%;';
        style += 'background-position: top;';
        style += 'background-repeat: no-repeat;';
    }
    return style
})

// 检测是否同意小程序隐私协议和登录政策协议

const checkWxPrivacy = (status: any = '') => {
    if (!isAgree.value && configStore.login.agreement_show) {
        // 针对微信小程序获取手机号特殊处理
        if (status) {
            uni.showToast({ title: t('isAgreeTips'), icon: 'none' })
        } else {
            popupRef.value.open();
        }
        return true;
    }
    return false;
}

const callProtocolFn = ()=>{
    // #ifdef MP
    if (wxPrivacyPopupRef.value) {
        wxPrivacyPopupRef.value.proactive();
        return true
    }
    // #endif
}

// 一键登录
const oneClickLogin = (callback: any = null, data: any = null) => {
    if (checkWxPrivacy()) return;

    if (loginLoading.value) return
	uni.showLoading({
	    title: '正在登录中',
	    mask: true
	});
    loginLoading.value = true

    if (!callback) {
        callback = () => {
            loginLoading.value = false
			uni.hideLoading();
        }
    }

    // #ifdef H5
    wechatLogin();
    // #endif

    // 第三方平台自动登录
    // #ifdef MP
    weappLogin(callback, data)
    // #endif
}

// 微信公众登录
const wechatLogin = () => {
    if (isWeixinBrowser()) {
        let loginConfig = uni.getStorageSync('login_config')
        // 账号被锁定后不进行请求，直接返回首页
        let member_lock = uni.getStorageSync('member_lock')
        if (member_lock) {
            uni.showToast({ title: t('memberLock'), icon: 'none' })
            setTimeout(() => {
                uni.removeStorageSync('member_lock')
                redirect({ url: '/app/pages/index/index', mode: 'reLaunch' })
            }, 1000)
            return;
        }
        if (loginConfig.wechat_error) {
            loginLoading.value = false
			uni.hideLoading();
            uni.showToast({ title: loginConfig.wechat_error, icon: 'none' })
            return;
        }

		wapMemberMobile.value = uni.getStorageSync('member_mobile_exist');
		let member_exist = uni.getStorageSync('member_exist')

        if (loginConfig.is_auth_register) {
            if(!wapMemberMobile.value && loginConfig.is_bind_mobile && !member_exist && loginConfig.is_force_access_user_info){
                // 先进行微信授权获取基础信息，然后绑定手机号
                if(uni.getStorageSync('openid') && uni.getStorageSync('nickname') && uni.getStorageSync('avatar')){
                    bindMobileFn();
                    uni.removeStorageSync('mandatory_Mobile')
                }else{
                    uni.setStorageSync('mandatory_Mobile', true)
                    login.getAuthCode({ scopes: 'snsapi_userinfo' })
                }
            }else
            // 开启强制绑定手机号，必须填写才能注册
            if (!wapMemberMobile.value && loginConfig.is_bind_mobile && !member_exist) {
                bindMobileFn();
            } else if (loginConfig.is_force_access_user_info) {
                // 开启强制获取用户信息
                login.getAuthCode({ scopes: 'snsapi_userinfo' }) // 强制获取用户信息
            } else if (!loginConfig.is_force_access_user_info) {
                // 关闭强制获取用户信息，昵称随机生成
                login.getAuthCode({ scopes: 'snsapi_base' }) // 静默获取
            }
        }else{
            if (!wapMemberMobile.value && loginConfig.is_bind_mobile && !member_exist) {
                bindMobileFn();
            }else {
                login.getAuthCode({ scopes: 'snsapi_base' }) // 静默获取
            }
        }
        loginLoading.value = false
		uni.hideLoading();
    }
}

// 微信小程序登录
const weappLogin = (successCallback: any, data: any) => {
    let loginConfig = uni.getStorageSync('login_config')
    let member_exist = uni.getStorageSync('member_exist')
    if (loginConfig.is_auth_register && loginConfig.is_force_access_user_info && !member_exist) {
        infoFill.value.show = true
        loginLoading.value = false
		uni.hideLoading();
    } else {
        data = data || {};
        login.getAuthCode({ backFlag: true, successCallback, ...data })
    }
}

const agreeChange = () => {
    isAgree.value = !isAgree.value
}

const mobileAuth = (e: any) => {
    if (e.detail.errMsg == 'getPhoneNumber:ok') {
        oneClickLogin((data: any) => {
            if (!data.mobile) {
                memberStore.bindMobile(e);
            } else {
                uni.setStorageSync('wap_member_mobile', memberInfo.value.mobile) // 存储会员手机号，防止重复请求微信获取手机号接口
            }
            loginLoading.value = false
			uni.hideLoading();
        }, { mobile_code: e.detail.code });
    }

    if (e.detail.errno == 104) {
        let msg = '用户未授权隐私权限';
        uni.showToast({ title: msg, icon: 'none' })
    }
    if (e.detail.errMsg == "getPhoneNumber:fail user deny") {
        let msg = '用户拒绝获取手机号码';
        uni.showToast({ title: msg, icon: 'none' })
    }
}
</script>

<style lang="scss" scoped>
/* Moonvy「的确省 · 欢迎登录」 750 设计稿：1px = 1rpx */
.aw-page {
    position: relative;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background-color: #fefefe;
    /* 右下角浅绿光晕 */
    background-image: radial-gradient(444rpx 398rpx at 738rpx 100%, rgba(240, 252, 208, 1) 0%, rgba(240, 252, 208, .77) 35%, rgba(240, 252, 208, .34) 65%, rgba(240, 252, 208, 0) 100%);
    background-repeat: no-repeat;
}

.aw-art {
    position: absolute;
    top: 0;
    left: 0;
    width: 750rpx;
    height: 720rpx;
    z-index: 0;
    pointer-events: none;
}

.aw-custom-bg {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 0;
    pointer-events: none;
}

/* 812pt 高的设计稿：导航底(~176rpx) → logo 顶(548rpx) 372rpx；协议底 → 其他登录方式 160rpx；矮屏按比例压缩 */
.aw-spacer-top {
    flex: 372 1 0;
    min-height: 60rpx;
}

.aw-spacer-bottom {
    flex: 160 1 0;
    min-height: 48rpx;
}

.aw-main {
    position: relative;
    z-index: 1;
    flex-shrink: 0;
}

.aw-logo {
    width: 144rpx;
    height: 144rpx;
    border-radius: 32rpx;
}

.aw-title {
    margin-top: 40rpx;
    text-align: center;
    font-size: 48rpx;
    font-weight: 600;
    line-height: 64rpx;
    color: #191919;
}

.aw-desc {
    margin-top: 15rpx;
    min-height: 46rpx;
    text-align: center;
    font-size: 32rpx;
    line-height: 46rpx;
    color: #9a9a9a;
}

.aw-actions {
    margin-top: 44rpx;
}

.aw-btn-row {
    display: flex;
    justify-content: center;
    margin-bottom: 30rpx;
}

.aw-btn {
    width: 642rpx;
    height: 90rpx;
    margin: 0;
    padding: 0;
    border: 0;
    border-radius: 28rpx;
    font-size: 34rpx;
    font-weight: 500;
    line-height: 90rpx;
    text-align: center;

    &::after {
        border: none;
    }
}

.aw-btn-primary {
    background-color: #202020 !important;
    color: #ffffff !important;
}

.aw-btn-secondary {
    background-color: #f1fbc6 !important;
    color: #171916 !important;
}

.aw-agree {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-top: 12rpx;
    padding: 0 40rpx;
}

.aw-check {
    flex-shrink: 0;
    position: relative;
    width: 29rpx;
    height: 29rpx;
    margin-right: 16rpx;
    border-radius: 50%;
    border: 2rpx solid #bbbbbc;
    box-sizing: border-box;

    &.is-checked {
        background-color: #202020;
        border-color: #202020;

        &::after {
            content: '';
            position: absolute;
            left: 9rpx;
            top: 5rpx;
            width: 6rpx;
            height: 11rpx;
            border: solid #fff;
            border-width: 0 3rpx 3rpx 0;
            transform: rotate(45deg);
        }
    }
}

.aw-agree-text {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    font-size: 25rpx;
    line-height: 38rpx;
    color: #626262;
}

.aw-link {
    font-weight: 500;
    color: #486700;
    margin: 0 6rpx;
}

.aw-footer {
    position: relative;
    z-index: 1;
    flex-shrink: 0;
    padding-bottom: calc(58rpx + constant(safe-area-inset-bottom));
    padding-bottom: calc(58rpx + env(safe-area-inset-bottom));
}

.aw-footer-title {
    font-size: 26rpx;
    line-height: 36rpx;
    color: #686868;
    text-align: center;
    margin-bottom: 22rpx;
}

.aw-other-icon {
    width: 79rpx;
    height: 79rpx;
    border-radius: 50%;
    border: 2rpx solid #dedede;
    box-sizing: border-box;
    background: rgba(255, 255, 255, .6);
    display: flex;
    align-items: center;
    justify-content: center;
}

.aw-lock {
    width: 30rpx;
    height: 34rpx;
}
</style>
