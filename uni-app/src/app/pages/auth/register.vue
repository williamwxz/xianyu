<template>
    <view class="af-page" :style="themeColor()" v-if="type">
        <!-- #ifdef MP-WEIXIN || APP-PLUS -->
        <view :style="{'height':headerHeight}">
            <top-tabbar :data="param" :scrollBool="topTabarObj.getScrollBool()" class="top-header" />
        </view>
        <!-- #endif -->
        <view class="af-body">
            <view class="af-title">{{ type == 'username' ? t('usernameRegister') : t('mobileRegister') }}</view>
            <view class="af-switch" @click="toLink">
                <text>{{ t('haveAccount') }}，</text>
                <text class="af-switch-link">{{ t('toLogin') }}</text>
            </view>
            <u-form labelPosition="left" :model="formData" errorType='toast' :rules="rules" ref="formRef" class="af-form">
                <template v-if="type == 'username'">
                    <view class="af-row">
                        <text class="af-label">账号</text>
                        <u-form-item label="" prop="username" :border-bottom="false">
                            <u-input v-model="formData.username" border="none" maxlength="40"
                                     :placeholder="t('usernamePlaceholder')" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020" placeholderStyle="color:#a0a0a0;font-size:30rpx" />
                        </u-form-item>
                    </view>
                    <view class="af-row">
                        <text class="af-label">密码</text>
                        <u-form-item label="" prop="password" :border-bottom="false">
                            <u-input v-model="formData.password" border="none" :password="isPassword" maxlength="40"
                                     :placeholder="t('passwordPlaceholder')" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020" placeholderStyle="color:#a0a0a0;font-size:30rpx">
                                <template #suffix>
                                    <view @click="changePassword" v-if="formData.password">
                                        <u-icon :name="isPassword?'eye-off':'eye-fill'" color="#b9b9b9" size="20"></u-icon>
                                    </view>
                                </template>
                            </u-input>
                        </u-form-item>
                    </view>
                    <view class="af-row">
                        <text class="af-label">确认密码</text>
                        <u-form-item label="" prop="confirm_password" :border-bottom="false">
                            <u-input v-model="formData.confirm_password" border="none" :password="isConfirmPassword"
                                     maxlength="40" :placeholder="t('confirmPasswordPlaceholder')"
                                     class="!bg-transparent" :disabled="real_name_input" fontSize="30rpx" color="#202020" placeholderStyle="color:#a0a0a0;font-size:30rpx">
                                <template #suffix>
                                    <view @click="changeConfirmPassword" v-if="formData.confirm_password">
                                        <u-icon :name="isConfirmPassword?'eye-off':'eye-fill'" color="#b9b9b9" size="20"></u-icon>
                                    </view>
                                </template>
                            </u-input>
                        </u-form-item>
                    </view>
                </template>
                <template v-if="type == 'mobile' || configStore.login.is_bind_mobile">
                    <view class="af-row">
                        <text class="af-label">手机号</text>
                        <u-form-item label="" prop="mobile" :border-bottom="false">
                            <u-input v-model="formData.mobile" border="none" maxlength="11"
                                     :placeholder="t('mobilePlaceholder')" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020" placeholderStyle="color:#a0a0a0;font-size:30rpx" />
                        </u-form-item>
                    </view>
                    <view class="af-row">
                        <text class="af-label">短信验证码</text>
                        <u-form-item label="" prop="mobile_code" :border-bottom="false">
                            <u-input v-model="formData.mobile_code" border="none" maxlength="4"
                                     :placeholder="t('codePlaceholder')" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020" placeholderStyle="color:#a0a0a0;font-size:30rpx">
                                <template #suffix>
                                    <sms-code v-if="configStore.login.agreement_show" :mobile="formData.mobile" type="login" v-model="formData.mobile_key" :isAgree="isAgree"></sms-code>
                                    <sms-code v-else :mobile="formData.mobile" type="login" v-model="formData.mobile_key"></sms-code>
                                </template>
                            </u-input>
                        </u-form-item>
                    </view>
                </template>
                <template v-if="type == 'username'">
                    <view class="af-row">
                        <text class="af-label">验证码</text>
                        <u-form-item label="" prop="captcha_code" :border-bottom="false">
                            <u-input v-model="formData.captcha_code" border="none"
                                     :placeholder="t('captchaPlaceholder')" class="!bg-transparent"
                                     :disabled="real_name_input" fontSize="30rpx" color="#202020" placeholderStyle="color:#a0a0a0;font-size:30rpx">
                                <template #suffix>
                                    <image :src="captcha.image.value" class="af-captcha" mode="aspectFit" @click="captcha.refresh()" />
                                </template>
                            </u-input>
                        </u-form-item>
                    </view>
                </template>
            </u-form>
            <view class="af-submit-wrap af-submit-wrap--register">
                <button class="af-submit" @click="handleRegister">{{ t('register') }}</button>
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
        <view class="af-footer" v-if="registerType.length > 1">
            <view class="af-footer-title">
                <view class="af-footer-line"></view>
                <text>其他注册方式</text>
                <view class="af-footer-line"></view>
            </view>
            <view class="flex justify-center gap-[40rpx]">
                <view v-if="type == 'mobile' && configStore.login.is_mobile" @click="type = 'username'" class="af-other-icon">
                    <image class="af-lock" src="/static/design/auth/lock.png" mode="aspectFit" />
                </view>
                <view v-if="type == 'username' && configStore.login.is_username" @click="type = 'mobile'" class="af-other-icon">
                    <text class="iconfont iconshouji6Vmm !text-[34rpx] text-[#111]"></text>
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
                    <view class="w-[100%] flex justify-center bg-[#111111] h-[80rpx] leading-[80rpx] text-[#fff] text-[28rpx] font-500 rounded-[40rpx]" @click="dialogConfirm">同意并注册</view>
                    <view class="w-[100%] flex justify-center h-[72rpx] leading-[72rpx] text-[#999] text-[24rpx] font-500" @click="dialogClose">不同意</view>
                </view>
            </view>
        </uni-popup>
    </view>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { usernameRegister, mobileRegister } from '@/app/api/auth'
import useMemberStore from '@/stores/member'
import useConfigStore from '@/stores/config'
import { useLogin } from '@/hooks/useLogin'
import { useCaptcha } from '@/hooks/useCaptcha'
import { t } from '@/locale'
import { redirect, getToken, pxToRpx } from '@/utils/common'
import { onLoad } from '@dcloudio/uni-app';
import { topTabar } from '@/utils/topTabbar'
import useSystemStore from "@/stores/system";

const systemStore = useSystemStore()
/********* 自定义头部 - start ***********/
const topTabarObj = topTabar()
let param = topTabarObj.setTopTabbarParam({ title: '', topStatusBar: { bgColor: '#fff', textColor: '#333' } })
/********* 自定义头部 - end ***********/
const headerHeight = computed(() => {
    return Object.keys(systemStore.menuButtonInfo).length ? pxToRpx(Number(systemStore.menuButtonInfo.height)) + pxToRpx(systemStore.menuButtonInfo.top) + pxToRpx(8) + 'rpx' : 'auto'
})
const formData = reactive({
    username: '',
    password: '',
    confirm_password: '',
    mobile: '',
    mobile_code: '',
    mobile_key: '',
    captcha_key: '',
    captcha_code: ''
})
const popupRef = ref()
const dialogClose = () => {
    popupRef.value.close();
}
const dialogConfirm = () => {
    isAgree.value = true
    popupRef.value.close();
    handleRegister()
}
const real_name_input = ref(true);
onMounted(() => {
    // 防止浏览器自动填充
    setTimeout(() => {
        real_name_input.value = false;
    }, 800)
});
const isPassword = ref(true)
const isConfirmPassword = ref(true)
const changePassword = () => {
    isPassword.value = !isPassword.value
}

const changeConfirmPassword = () => {
    isConfirmPassword.value = !isConfirmPassword.value
}

const memberStore = useMemberStore()
const configStore = useConfigStore()
const loginType = ref('')

onLoad(async(option: any) => {
    await configStore.getLoginConfig()
    if (!getToken() && !configStore.login.is_username && !configStore.login.is_mobile && !configStore.login.is_bind_mobile) {
        uni.showToast({ title: '商家未开启普通账号注册', icon: 'none' })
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

    uni.getStorageSync('pid') && (Object.assign(formData, { pid: uni.getStorageSync('pid') }))

    if (configStore.login.is_username) {
        type.value = 'username'
    } else if ((configStore.login.is_mobile || configStore.login.is_bind_mobile)) {
        type.value = 'mobile'
    }
    loginType.value = option.type
})

const captcha = useCaptcha(formData)
captcha.refresh()

const loading = ref(false)

const type = ref('')
const agreeChange = () => {
    isAgree.value = !isAgree.value
}
const registerType = computed(() => {
    const value = []
    configStore.login.is_username && (value.push({ type: 'username', title: t('usernameRegister') }))
    configStore.login.is_mobile && !configStore.login.is_bind_mobile && (value.push({
        type: 'mobile',
        title: t('mobileRegister')
    }))
    return value
})

const rules = computed(() => {
    return {
        'username': [
            {
                type: 'string',
                required: type.value == 'username',
                message: t('usernamePlaceholder'),
                trigger: ['blur', 'change'],
            },
            {
                validator(rule: any, value: any) {
                    return !uni.$u.test.number(value)
                },
                message: t('usernameTips'),
                trigger: ['change', 'blur'],
            }
        ],
        'password': {
            type: 'string',
            required: type.value == 'username',
            message: t('passwordPlaceholder'),
            trigger: ['blur', 'change']
        },
        'confirm_password': [
            {
                type: 'string',
                required: type.value == 'username',
                message: t('confirmPasswordPlaceholder'),
                trigger: ['blur', 'change']
            },
            {
                validator(rule: any, value: any) {
                    return value == formData.password
                },
                message: t('confirmPasswordError'),
                trigger: ['change', 'blur'],
            }
        ],
        'mobile': [
            {
                type: 'string',
                required: type.value == 'mobile' || configStore.login.is_bind_mobile,
                message: t('mobilePlaceholder'),
                trigger: ['blur', 'change'],
            },
            {
                validator(rule: any, value: any) {
                    if (type.value != 'mobile' && !configStore.login.is_bind_mobile) return true
                    else return uni.$u.test.mobile(value)
                },
                message: t('mobileError'),
                trigger: ['change', 'blur'],
            }
        ],
        'mobile_code': {
            type: 'string',
            required: type.value == 'mobile' || configStore.login.is_bind_mobile,
            message: t('codePlaceholder'),
            trigger: ['blur', 'change']
        },
        'captcha_code': {
            type: 'string',
            required: type.value == 'username',
            message: t('captchaPlaceholder'),
            trigger: ['blur', 'change'],
        }
    }
})

const isAgree = ref(false)

const formRef: any = ref(null)

const handleRegister = () => {
    formRef.value.validate().then(() => {
        if (configStore.login.agreement_show && !isAgree.value) {
            popupRef.value.open();
            return false;
        }
        if (loading.value) return
        loading.value = true

        const register = type.value == 'username' ? usernameRegister : mobileRegister

        register(formData).then((res: any) => {
            memberStore.setToken(res.data.token)
            useLogin().handleLoginBack()
        }).catch(() => {
            loading.value = false
            captcha.refresh()
        })
    })
}
const toLink = () => {
    const pages = getCurrentPages(); // 获取页面栈
    if (pages.length > 1) {
        const currentPage = pages[pages.length - 2].route;
        if (currentPage == 'app/pages/auth/login') {
            // 返回上一页
            uni.navigateBack({
                delta: 1 // 默认值是1，表示返回的页面层数
            });
        } else {
            redirect({ url: '/app/pages/auth/login', mode: 'redirectTo' })
        }
    } else {
        redirect({ url: '/app/pages/auth/login', mode: 'redirectTo' })
    }

}
</script>

<style lang="scss" scoped>
@import './auth-form.scss';

.af-submit-wrap--register {
    margin-top: 92rpx;
}
</style>
