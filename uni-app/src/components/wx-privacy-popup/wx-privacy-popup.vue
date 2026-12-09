<template>
    <view v-show="showPop" class="privacy-overlay" :class="{ 'is-hidden': !showPop }">
        <view class="privacy-backdrop" @tap="handleDisagree" @touchmove.stop.prevent></view>
        <view class="privacy-sheet" @tap.stop>
            <view class="privacy-handle" @touchmove.stop.prevent></view>
            <view class="privacy-head" @touchmove.stop.prevent>
                <view class="privacy-title">{{ policyTitle }}</view>
                <view class="privacy-sub">
                    {{ phoneMode ? '绑定手机号前请阅读以下隐私条款，点击底部「接受」后即可一键授权微信手机号；如拒绝，下次绑定将继续提示。' : '感谢您使用「的确省」，请阅读以下隐私条款，点击底部「接受」后继续使用相关功能。' }}
                </view>
            </view>

            <scroll-view scroll-y enhanced :bounces="false" class="privacy-scroll">
                <view class="privacy-content">
                    <rich-text :nodes="policyHtml"></rich-text>
                    <view class="privacy-official-row" @tap="openPrivacyContract">
                        <text class="privacy-link">查看微信官方{{ privacyContractName }} ›</text>
                    </view>
                </view>
            </scroll-view>

            <view class="privacy-footer" @touchmove.stop.prevent>
                <button class="privacy-button-btn bg-disagree" @tap="handleDisagree">拒绝</button>
                <button
                    v-if="phoneMode && canCouple"
                    id="agree-btn"
                    class="privacy-button-btn bg-agree"
                    open-type="getPhoneNumber|agreePrivacyAuthorization"
                    @agreeprivacyauthorization="handleAgreeForPhone"
                    @getphonenumber="handlePhoneResult"
                >接受</button>
                <button
                    v-else-if="phoneMode"
                    id="agree-btn"
                    class="privacy-button-btn bg-agree"
                    open-type="getPhoneNumber"
                    @getphonenumber="handlePhoneResult"
                >接受</button>
                <button
                    v-else
                    id="agree-btn"
                    class="privacy-button-btn bg-agree"
                    open-type="agreePrivacyAuthorization"
                    @tap="onAgreeTap"
                    @agreeprivacyauthorization="handleAgreeOnly"
                >接受</button>
            </view>
        </view>
    </view>
</template>

<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import {
    DEFAULT_PRIVACY_TITLE,
    FALLBACK_PRIVACY_HTML,
    clearPrivacyAccepted,
    fetchPrivacyPolicy,
    isPrivacyDeniedDetail,
    isPrivacyUndeclaredDetail,
    markPrivacyAccepted,
    registerPrivacyHandler,
    resolvePendingPrivacy,
    stylePrivacyHtml,
    supportsCoupledPhonePrivacy,
    unregisterPrivacyHandler,
} from '@/utils/privacyConsent'

const showPop = ref(false)
const phoneMode = ref(false)
const canCouple = ref(supportsCoupledPhonePrivacy())
const privacyContractName = ref('《用户隐私保护指引》')
const policyTitle = ref(DEFAULT_PRIVACY_TITLE)
const policyHtml = ref(stylePrivacyHtml(FALLBACK_PRIVACY_HTML))

const emits = defineEmits(['agree', 'disagree', 'phone'])
let agreeFallbackTimer: ReturnType<typeof setTimeout> | null = null

const clearAgreeFallbackTimer = () => {
    if (agreeFallbackTimer) {
        clearTimeout(agreeFallbackTimer)
        agreeFallbackTimer = null
    }
}

const ensurePolicyLoaded = () => {
    fetchPrivacyPolicy().then((res) => {
        policyTitle.value = res.title
        policyHtml.value = res.html
    })
}

const onNeedAuth = () => {
    ensurePolicyLoaded()
    showPop.value = true
}

const syncContractName = () => {
    try {
        if (typeof wx !== 'undefined' && typeof wx.getPrivacySetting === 'function') {
            wx.getPrivacySetting({
                success(res: any) {
                    if (res?.privacyContractName) {
                        privacyContractName.value = res.privacyContractName
                    }
                },
            })
        }
    } catch {}
}

onMounted(() => {
    syncContractName()
    registerPrivacyHandler(onNeedAuth)
})

onShow(() => {
    registerPrivacyHandler(onNeedAuth)
})

onUnmounted(() => {
    clearAgreeFallbackTimer()
    unregisterPrivacyHandler(onNeedAuth)
})

const openPrivacyContract = () => {
    try {
        if (typeof wx !== 'undefined' && typeof wx.openPrivacyContract === 'function') {
            wx.openPrivacyContract({ fail() {} })
        }
    } catch {}
}

// 拒绝或点击遮罩关闭：不写入同意状态，下次继续弹出
const handleDisagree = () => {
    clearAgreeFallbackTimer()
    resolvePendingPrivacy('disagree')
    clearPrivacyAccepted()
    showPop.value = false
    phoneMode.value = false
    emits('disagree')
}

// 通用模式点击「接受」：优先等待微信原生 agreeprivacyauthorization；若微信侧已处于授权态不再触发回调，150ms 后兜底提交
const onAgreeTap = () => {
    if (!showPop.value || agreeFallbackTimer) return
    agreeFallbackTimer = setTimeout(() => {
        agreeFallbackTimer = null
        handleAgreeOnly()
    }, 150)
}

// 通用模式确认同意（幂等）
const handleAgreeOnly = () => {
    clearAgreeFallbackTimer()
    if (!showPop.value) return
    resolvePendingPrivacy('agree', 'agree-btn')
    markPrivacyAccepted()
    showPop.value = false
    phoneMode.value = false
    emits('agree')
}

// 绑定手机耦合模式：先触发隐私同意（保持节点挂载直到 getphonenumber 回调完成）
const handleAgreeForPhone = () => {
    resolvePendingPrivacy('agree', 'agree-btn')
    markPrivacyAccepted()
    emits('agree')
}

// 绑定手机模式：接收微信原生 getPhoneNumber 结果
const handlePhoneResult = (e: any) => {
    const detail = e?.detail || {}
    if (isPrivacyUndeclaredDetail(detail)) {
        showPop.value = false
        phoneMode.value = false
        emits('phone', e)
        return
    }
    if (isPrivacyDeniedDetail(detail)) {
        clearPrivacyAccepted()
        emits('disagree')
        uni.showToast({ title: '请先点击「接受」隐私条款', icon: 'none' })
        return
    }
    markPrivacyAccepted()
    showPop.value = false
    phoneMode.value = false
    emits('agree')
    emits('phone', e)
}

// 直接弹出完整隐私条款（通用模式：用于复制链接、保存图片等隐私 API）
const open = () => {
    phoneMode.value = false
    ensurePolicyLoaded()
    showPop.value = true
}

// 直接弹出完整隐私条款，并在底部提供「拒绝 / 接受（直接拉起微信手机号）」
const openForPhone = () => {
    phoneMode.value = true
    ensurePolicyLoaded()
    showPop.value = true
}

const close = () => {
    clearAgreeFallbackTimer()
    showPop.value = false
    phoneMode.value = false
}

// 兼容原有调用：主动检查微信侧是否待同意隐私协议
const proactive = () => {
    try {
        if (typeof wx !== 'undefined' && typeof wx.getPrivacySetting === 'function') {
            wx.getPrivacySetting({
                success: (res: any) => {
                    if (res?.needAuthorization) {
                        phoneMode.value = false
                        ensurePolicyLoaded()
                        showPop.value = true
                    } else {
                        emits('agree')
                    }
                },
            })
            return
        }
    } catch {}
    emits('agree')
}

defineExpose({
    open,
    proactive,
    openForPhone,
    close,
})
</script>

<style lang="scss" scoped>
.privacy-overlay {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 10080;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
}

.privacy-overlay.is-hidden {
    display: none;
}

.privacy-backdrop {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    background: rgba(0, 0, 0, 0.5);
}

.privacy-sheet {
    position: relative;
    z-index: 1;
    width: 100%;
    max-height: 82vh;
    background: #ffffff;
    border-radius: 36rpx 36rpx 0 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-sizing: border-box;
    box-shadow: 0 -8rpx 32rpx rgba(0, 0, 0, 0.12);
}

.privacy-handle {
    width: 72rpx;
    height: 8rpx;
    border-radius: 999rpx;
    background: #e1e3dc;
    margin: 18rpx auto 6rpx;
    flex-shrink: 0;
}

.privacy-head {
    padding: 16rpx 36rpx 18rpx;
    border-bottom: 1rpx solid #f1f2ee;
    flex-shrink: 0;
}

.privacy-title {
    font-size: 34rpx;
    font-weight: 800;
    color: #202120;
    line-height: 1.35;
}

.privacy-sub {
    margin-top: 8rpx;
    font-size: 23rpx;
    color: #7c8077;
    line-height: 1.5;
}

.privacy-scroll {
    height: 52vh;
    max-height: 54vh;
    width: 100%;
    box-sizing: border-box;
    background: #fafbf8;
}

.privacy-content {
    padding: 24rpx 36rpx 28rpx;
    box-sizing: border-box;
}

.privacy-official-row {
    margin-top: 20rpx;
    padding-top: 16rpx;
    border-top: 1rpx dashed #e1e4d9;
}

.privacy-link {
    font-size: 24rpx;
    color: #51691f;
    text-decoration: underline;
    font-weight: 600;
}

.privacy-footer {
    display: flex;
    align-items: center;
    gap: 22rpx;
    padding: 22rpx 36rpx calc(26rpx + constant(safe-area-inset-bottom));
    padding: 22rpx 36rpx calc(26rpx + env(safe-area-inset-bottom));
    background: #ffffff;
    border-top: 1rpx solid #f1f2ee;
    flex-shrink: 0;
}

.privacy-button-btn {
    flex: 1;
    height: 86rpx;
    line-height: 86rpx;
    text-align: center;
    border-radius: 999rpx;
    font-size: 28rpx;
    font-weight: 700;
    border: none;
    margin: 0;
    padding: 0;
}

.privacy-button-btn::after {
    border: none;
}

.bg-disagree {
    flex: 0.85;
    color: #5b5e58;
    background: #f2f3ef;
}

.bg-agree {
    flex: 1.35;
    background: #202120;
    color: #eafb9d;
}
</style>
