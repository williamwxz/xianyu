<template>
    <view class="af-page" :style="themeColor()" v-if="type">
        <!-- #ifdef MP-WEIXIN || APP-PLUS -->
        <view :style="{'height':headerHeight}">
            <top-tabbar :data="param" :scrollBool="topTabarObj.getScrollBool()" class="top-header" />
        </view>
        <!-- #endif -->
        <view class="af-body">
            <view class="af-title">{{ type == 'username' ? t('accountLogin') : t('mobileLogin') }}</view>
            <view class="af-switch" @click="redirect({ url: '/app/pages/auth/register',param:{type} })">
                <text>{{ t('noAccount') }}，</text>
                <text class="af-switch-link">{{ t('toRegister') }}</text>
            </view>
            <u-form labelPosition="left" :model="formData" errorType='toast' :rules="rules" ref="formRef" class="af-form">
                <template v-if="type == 'username'">
                    <view class="af-row">
                        <text class="af-label">账号</text>
                        <u-form-item label="" prop="username" :border-bottom="false">
                            <u-input v-model="formData.username" border="none" maxlength="40"
                                     :placeholder="t('usernamePlaceholder')" autocomplete="off" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020"
                                     placeholderStyle="color:#a0a0a0;font-size:30rpx" />
                        </u-form-item>
                    </view>
                    <view class="af-row">
                        <text class="af-label">密码</text>
                        <u-form-item label="" prop="password" :border-bottom="false">
                            <u-input v-model="formData.password" border="none" :password="isPassword" maxlength="40"
                                     :placeholder="t('passwordPlaceholder')" autocomplete="new-password"
                                     class="!bg-transparent" :disabled="real_name_input" fontSize="30rpx" color="#202020"
                                     placeholderStyle="color:#a0a0a0;font-size:30rpx">
                                <template #suffix>
                                    <!-- #ifndef APP-PLUS -->
                                    <view @click="changePassword" v-if="formData.password">
                                        <u-icon name="eye-off" color="#b9b9b9" size="20" v-if="isPassword"></u-icon>
                                        <u-icon name="eye-fill" color="#b9b9b9" size="20" v-else></u-icon>
                                    </view>
                                    <!-- #endif -->
                                </template>
                            </u-input>
                        </u-form-item>
                    </view>
                </template>
                <template v-if="type == 'mobile'">
                    <view class="af-row">
                        <text class="af-label">手机号</text>
                        <u-form-item label="" prop="mobile" :border-bottom="false">
                            <u-input v-model="formData.mobile" type="number" maxlength="11" border="none"
                                     :placeholder="t('mobilePlaceholder')" autocomplete="off" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020"
                                     placeholderStyle="color:#a0a0a0;font-size:30rpx" />
                        </u-form-item>
                    </view>
                    <view class="af-row">
                        <text class="af-label">验证码</text>
                        <u-form-item label="" prop="mobile_code" :border-bottom="false">
                            <u-input v-model="formData.mobile_code" type="number" maxlength="4" border="none"
                                     class="!bg-transparent" fontSize="30rpx" color="#202020" :disabled="real_name_input"
                                     :placeholder="t('codePlaceholder')"
                                     placeholderStyle="color:#a0a0a0;font-size:30rpx">
                                <template #suffix>
                                    <sms-code v-if="configStore.login.agreement_show" :mobile="formData.mobile" type="login" v-model="formData.mobile_key" :isAgree="isAgree"></sms-code>
                                    <sms-code v-else :mobile="formData.mobile" type="login" v-model="formData.mobile_key"></sms-code>
                                </template>
                            </u-input>
                        </u-form-item>
                    </view>
                </template>
            </u-form>
            <view class="af-forget" @click="toResetpwd">{{ type == 'username' ? t('resetpwd') : '' }}</view>
            <view class="af-submit-wrap">
                <button class="af-submit" :loadingText="t('logining')" @click="handleLogin">{{ t('login') }}</button>
                <view v-if="configStore.login.agreement_show" class="af-agree" @click.stop="agreeChange">
                    <view class="af-check" :class="{ 'is-checked': isAgree }"></view>
                    <view class="af-agree-text">
                        <text>{{ t('agreeTips') }}</text>
                        <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=privacy' })" class="af-link">《{{ t('privacyAgreement') }}》</text>
                        <text>{{ t('and') }}</text>
                        <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=service' })" class="af-link">《{{ t('userAgreement') }}》</text>
                    </view>
                </view>
            </view>
        </view>
        <uni-popup ref="popupRef" type="dialog">
            <view class="bg-[#fff] flex flex-col justify-between w-[600rpx] min-h-[280rpx] rounded-[32rpx] box-border px-[40rpx] pt-[40rpx] pb-[12rpx] relative">
                <view class="flex justify-center">
                    <text class="text-[33rpx] font-600 text-[#191919]">用户协议及隐私保护</text>
                </view>
                <view class="flex items-center mb-[20rpx] mt-[20rpx] py-[20rpx]" @click.stop="agreeChange">
                    <view class="text-[26rpx] text-[#626262] flex items-center flex-wrap leading-[40rpx]">
                        <text>{{ t('agreeTips') }}</text>
                        <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=privacy' })" class="af-link">《{{ t('privacyAgreement') }}》</text>
                        <text>{{ t('and') }}</text>
                        <text @click.stop="redirect({ url: '/app/pages/auth/agreement?key=service' })" class="af-link">《{{ t('userAgreement') }}》</text>
                    </view>
                </view>
                <view>
                    <view class="w-[100%] flex justify-center bg-[#111111] h-[80rpx] leading-[80rpx] text-[#fff] text-[28rpx] font-500 rounded-[40rpx]" @click="dialogConfirm">同意并登录</view>
                    <view class="w-[100%] flex justify-center h-[72rpx] leading-[72rpx] text-[#999] text-[24rpx] font-500" @click="dialogClose">不同意</view>
                </view>
            </view>
        </uni-popup>
        <view class="af-footer" v-if="type == 'mobile' && configStore.login.is_username || type == 'username' && configStore.login.is_mobile || isShowQuickLogin">
            <view class="af-footer-title">
                <view class="af-footer-line"></view>
                <text>其他登录方式</text>
                <view class="af-footer-line"></view>
            </view>
            <view class="flex justify-center gap-[40rpx]">
                <view v-if="type == 'mobile' && configStore.login.is_username" @click="setType" class="af-other-icon">
                    <image class="af-lock" src="/static/design/auth/lock.png" mode="aspectFit" />
                </view>
                <view v-if="type == 'username' && configStore.login.is_mobile" @click="setType" class="af-other-icon">
                    <text class="iconfont iconshouji6Vmm !text-[34rpx] text-[#111]"></text>
                </view>
                <view v-if="isShowQuickLogin" @click="toLink" class="af-other-icon">
                    <image class="af-wechat" src="/static/design/auth/wechat.png" mode="aspectFit" />
                </view>
            </view>
        </view>
    </view>
</template>
<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { usernameLogin, mobileLogin } from '@/app/api/auth'
import useMemberStore from '@/stores/member'
import useConfigStore from '@/stores/config'
import { useLogin } from '@/hooks/useLogin'
import { t } from '@/locale'
import { redirect, getToken, pxToRpx, isWeixinBrowser } from '@/utils/common'
import { onLoad } from '@dcloudio/uni-app';
import { topTabar } from '@/utils/topTabbar'
import useSystemStore from "@/stores/system";

const systemStore = useSystemStore()
/********* 自定义头部 - start ***********/
const topTabarObj = topTabar()
const param = topTabarObj.setTopTabbarParam({ title: '', topStatusBar: { bgColor: '#fff', textColor: '#333' } })
/********* 自定义头部 - end ***********/
const headerHeight = computed(() => {
    return Object.keys(systemStore.menuButtonInfo).length ? pxToRpx(Number(systemStore.menuButtonInfo.height)) + pxToRpx(systemStore.menuButtonInfo.top) + pxToRpx(8) + 'rpx' : 'auto'
})
const real_name_input = ref(true);
const memberStore = useMemberStore()
const configStore = useConfigStore()
const type = ref('')
const isAgree = ref(false)
const isShowQuickLogin = ref(false) // 是否显示快捷登录
const popupRef = ref()
const isPassword = ref(true)

const changePassword = () => {
    isPassword.value = !isPassword.value
}

const dialogClose = () => {
    popupRef.value.close();
}

const dialogConfirm = () => {
    isAgree.value = true
    popupRef.value.close();
    handleLogin()
}

onLoad(async(option: any) => {
    await configStore.getLoginConfig()
    if (!getToken() && !configStore.login.is_username && !configStore.login.is_mobile) {
        uni.showToast({ title: '商家未开启普通账号登录', icon: 'none' })
        setTimeout(() => {
            redirect({ url: '/app/pages/index/index', mode: 'reLaunch' })
        }, 100)
    }
	// #ifdef H5
    uni.getStorageSync('openid') && (Object.assign(formData, { wx_openid: uni.getStorageSync('openid') }))
    // #endif

    // #ifdef MP-WEIXIN
    uni.getStorageSync('openid') && (Object.assign(formData, { weapp_openid: uni.getStorageSync('openid') }))
    // #endif

    if (option.type) {
        if (option.type == 'mobile') {
            if (configStore.login.is_mobile) {
                type.value = option.type
                uni.getStorageSync('pid') && (Object.assign(formData, { pid: uni.getStorageSync('pid') }))
            }
        } else if (option.type == 'username' && configStore.login.is_username) {
            type.value = option.type
        }
    } else {
        if (configStore.login.is_username) {
            type.value = 'username'
        } else if (configStore.login.is_mobile) {
            type.value = 'mobile'
        }

    }

    // 如果只开启了账号密码登录，那么就不需要跳转到登录中间页了

    // #ifdef MP-WEIXIN
    if (!configStore.login.is_auth_register) {
        isShowQuickLogin.value = false;
    } else {
        isShowQuickLogin.value = true;
    }
    // #endif

    // #ifdef H5
    if (isWeixinBrowser()) {
        // 微信浏览器
        if (!configStore.login.is_auth_register) {
            isShowQuickLogin.value = false;
        } else {
            isShowQuickLogin.value = true;
        }
    } else {
        // 普通浏览器
        isShowQuickLogin.value = false;
    }
    // #endif

    // #ifdef APP-PLUS
    if (systemStore.appConfig.wechat_app_id) {
        isShowQuickLogin.value = true;
    }
    // #endif
})

const formData = reactive({
    username: '',
    password: '',
    mobile: '',
    mobile_code: '',
    mobile_key: ''
})

onMounted(() => {
    // 防止浏览器自动填充
    setTimeout(() => {
        real_name_input.value = false;
    }, 800)
});

const agreeChange = () => {
    isAgree.value = !isAgree.value
}

const setType = () => {
    type.value = type.value == 'username' ? 'mobile' : 'username'
}

const loading = ref(false)

const rules = computed(() => {
    return {
        'username': {
            type: 'string',
            required: type.value == 'username',
            message: t('usernamePlaceholder'),
            trigger: ['blur', 'change'],
        },
        'password': {
            type: 'string',
            required: type.value == 'username',
            message: t('passwordPlaceholder'),
            trigger: ['blur', 'change']
        },
        'mobile': [
            {
                type: 'string',
                required: type.value == 'mobile',
                message: t('mobilePlaceholder'),
                trigger: ['blur', 'change'],
            },
            {
                validator(rule: any, value: any) {
                    if (type.value != 'mobile') return true
                    else return uni.$u.test.mobile(value)
                },
                message: t('mobileError'),
                trigger: ['change', 'blur'],
            }
        ],
        'mobile_code': {
            type: 'string',
            required: type.value == 'mobile',
            message: t('codePlaceholder'),
            trigger: ['blur', 'change']
        }
    }
})

const formRef: any = ref(null)

const handleLogin = () => {
    formRef.value.validate().then(() => {
        if (configStore.login.agreement_show && !isAgree.value) {
            popupRef.value.open();
            // uni.showToast({ title: t('isAgreeTips'), icon: 'none' });
            return false;
        }

        if (loading.value) return
        loading.value = true

        const login = type.value == 'username' ? usernameLogin : mobileLogin
        login(formData).then((res: any) => {

            memberStore.setToken(res.data.token)
            // todo 已注册的会员不受影响
            // if (configStore.login.is_bind_mobile && !res.data.mobile) {
            //     uni.setStorageSync('isBindMobile', true)
            // }
            useLogin().handleLoginBack()
        }).catch(() => {
            loading.value = false
        })
    })
}

const toLink = () => {
    // #ifndef APP-PLUS
    const pages = getCurrentPages(); // 获取页面栈
    if (pages.length > 1) {
        const currentPage = pages[pages.length - 2].route;
        if (currentPage == 'app/pages/auth/index') {
            // 返回上一页
            uni.navigateBack({
                delta: 1 // 默认值是1，表示返回的页面层数
            });
        } else {
            redirect({ url: '/app/pages/auth/index', mode: 'redirectTo' })
        }
    } else {
        redirect({ url: '/app/pages/auth/index', mode: 'redirectTo' })
    }
    // #endif

    // #ifdef APP-PLUS
    useLogin().getAuthCode({
        successCallback: () => {
            if (!getToken()) {
                redirect({ url: '/app/pages/auth/bind', param: { 'register_type': 'wechat' }, mode: 'redirectTo' })
            }
        }
    })
    // #endif
}

const toResetpwd = () =>{
    if(type.value == 'username'){
        redirect({ url: '/app/pages/auth/resetpwd' })
    }
}
</script>
<style lang="scss" scoped>
@import './auth-form.scss';
</style>
