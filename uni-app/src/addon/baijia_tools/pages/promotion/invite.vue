<template>
  <view class="invite-page">
    <BjNav title="邀请好友" />

    <view class="poster-wrap">
      <view class="poster">
        <image class="poster-bg" :src="posterBgUrl" mode="aspectFill" />
        <view class="poster-overlay">
          <text class="poster-kicker">衣食住行 · 全民分销</text>
          <text class="poster-title">邀请您加入</text>
          <view class="poster-pill">自购省 | 分享赚 | 边省边买</view>

          <view class="qr-card">
            <text class="qr-hint">长按识别二维码</text>
            <text class="qr-sub">立即体验</text>
            <image v-if="qrcode" class="qr-img" :src="qrcode" mode="aspectFit" show-menu-by-longpress />
            <view v-else class="qr-placeholder">{{ qrLoading ? '生成中…' : '的确省' }}</view>
          </view>
        </view>
      </view>
    </view>

    <view class="action-card">
      <text class="ac-title">推广方式</text>
      <text class="ac-sub">选择合适的方式邀请好友加入</text>
      <view class="ac-grid">
        <button class="ac-tile" open-type="share">
          <view class="ac-icon wx">微</view>
          <text class="ac-name">分享给好友</text>
          <text class="ac-desc">直接分享给微信好友</text>
        </button>
        <view class="ac-tile" @click="copyLink">
          <view class="ac-icon link">链</view>
          <text class="ac-name">推广链接</text>
          <text class="ac-desc">复制专属小程序路径</text>
        </view>
      </view>
      <view class="ac-tip"><text class="nc-iconfont nc-icon-liwuV6xx"></text> 推广好友注册并购物后，您将获得相应佣金奖励</view>
    </view>

    <view class="footer">
      <button class="save-btn" :loading="saving" @click="savePoster">↓ 保存邀请海报</button>
    </view>

    <!-- 剪贴板权限未声明（errno 112）时的可长按复制兜底弹窗 -->
    <view v-if="manualCopyText" class="copy-mask" @click="manualCopyText = ''">
      <view class="copy-sheet" @click.stop>
        <text class="copy-title">长按下方推广文案复制</text>
        <text class="copy-hint">小程序隐私指引暂未声明剪切板权限（错误码 112），请长按文字手动复制</text>
        <view class="copy-box">
          <text class="copy-val" user-select selectable>{{ manualCopyText }}</text>
        </view>
        <button class="copy-close-btn" @click="manualCopyText = ''">我知道了</button>
      </view>
    </view>

    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="onPrivacyAgreed" @disagree="pendingAction = null" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import { ref } from 'vue'
import { onShow, onShareAppMessage } from '@dcloudio/uni-app'
import { buildShareAppPayload } from '@/utils/shareConfig'
import {
  clearPrivacyAccepted,
  copyWithPrivacy,
  isPrivacyAcceptedLocally,
  isPrivacyDeniedDetail,
  isPrivacyUndeclaredDetail
} from '@/utils/privacyConsent'
import request from '@/utils/request'
import { img } from '@/utils/common'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import BjNav from '../../components/bj-nav.vue'

const member = useMemberStore()
const posterBgUrl = img('static/baijia_tools/map/street.png')
const qrcode = ref('')
const qrLoading = ref(false)
const saving = ref(false)
const wxPrivacyPopupRef = ref(null)
const pendingAction = ref(null)
const manualCopyText = ref('')

function loadQrcode() {
  if (!member.token || qrLoading.value) return
  qrLoading.value = true
  request.get('baijia_tools/distribution/qrcode', {}, { showErrorMessage: false })
    .then(({ data }) => { qrcode.value = data.qrcode || '' })
    .catch(() => {})
    .finally(() => { qrLoading.value = false })
}

function buildInviteCopyText() {
  const mid = member.info?.member_id || ''
  const path = `/addon/baijia_tools/pages/home/index${mid ? '?mid=' + mid : ''}`
  return `我在用「的确省」领吃喝玩乐大额优惠券，邀请码：${mid || '官方'}，小程序路径：${path}`
}

function copyLink(allowRetry = true) {
  copyWithPrivacy(buildInviteCopyText(), {
    successMsg: '推广链接已复制',
    popupRef: wxPrivacyPopupRef,
    allowRetry,
    onNeedPrivacy: () => { pendingAction.value = 'copy' },
    onUndeclared: (txt) => { manualCopyText.value = txt }
  })
}

function savePoster(allowRetry = true) {
  if (!qrcode.value) {
    uni.showToast({ title: '请先等待二维码生成', icon: 'none' })
    return
  }
  // #ifdef MP-WEIXIN
  if (allowRetry && !isPrivacyAcceptedLocally() && wxPrivacyPopupRef.value?.open) {
    pendingAction.value = 'save'
    wxPrivacyPopupRef.value.open()
    return
  }
  const saveFileToAlbum = (filePath) => {
    uni.saveImageToPhotosAlbum({
      filePath,
      success: () => uni.showToast({ title: '已保存到相册', icon: 'success' }),
      fail: (err) => {
        if (isPrivacyUndeclaredDetail(err)) {
          uni.showToast({ title: '请长按上方二维码保存（错误码 112）', icon: 'none', duration: 2800 })
          return
        }
        if (isPrivacyDeniedDetail(err)) {
          clearPrivacyAccepted()
          if (allowRetry && wxPrivacyPopupRef.value?.open) {
            pendingAction.value = 'save'
            wxPrivacyPopupRef.value.open()
            return
          }
          uni.showToast({ title: '请先同意隐私保护指引后再保存', icon: 'none' })
          return
        }
        const msg = String(err?.errMsg || '')
        if (/auth\s+deny|auth\s+denied|authorize/i.test(msg)) {
          uni.showModal({
            title: '需要相册权限',
            content: '开启相册写入权限后即可直接保存邀请二维码，您也可以直接长按上方二维码保存。',
            confirmText: '去开启',
            cancelText: '知道了',
            success: ({ confirm }) => {
              if (confirm) uni.openSetting({})
            }
          })
          return
        }
        uni.showToast({ title: '请长按二维码保存', icon: 'none' })
      },
      complete: () => { saving.value = false }
    })
  }
  saving.value = true
  const raw = String(qrcode.value || '')
  if (/^https?:\/\//i.test(raw)) {
    uni.downloadFile({
      url: raw,
      success: (res) => {
        if (res.statusCode === 200 && res.tempFilePath) saveFileToAlbum(res.tempFilePath)
        else {
          saving.value = false
          uni.showToast({ title: '请长按二维码保存', icon: 'none' })
        }
      },
      fail: () => {
        saving.value = false
        uni.showToast({ title: '请长按二维码保存', icon: 'none' })
      }
    })
  } else {
    const base64 = raw.replace(/^data:image\/\w+;base64,/, '')
    const filePath = `${wx.env.USER_DATA_PATH}/baijia_invite_qr.png`
    wx.getFileSystemManager().writeFile({
      filePath,
      data: base64,
      encoding: 'base64',
      success: () => saveFileToAlbum(filePath),
      fail: () => {
        saving.value = false
        uni.showToast({ title: '请长按二维码保存', icon: 'none' })
      }
    })
  }
  // #endif
  // #ifndef MP-WEIXIN
  uni.showToast({ title: '请长按二维码图片保存', icon: 'none' })
  // #endif
}

function onPrivacyAgreed() {
  const act = pendingAction.value
  pendingAction.value = null
  if (act === 'copy') copyLink(false)
  else if (act === 'save') savePoster(false)
}

onShow(() => {
  if (!member.token) {
    useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/promotion/invite' })
    return
  }
  member.getMemberInfo()
  loadQrcode()
})

onShareAppMessage(() => buildShareAppPayload('/addon/baijia_tools/pages/home/index' + (member.info?.member_id ? '?mid=' + member.info.member_id : '')))
</script>

<style scoped>
.invite-page { min-height: 100vh; background: linear-gradient(180deg, #dffb63 0%, #ebfca0 55%, #f8f9f5 100%); color: #202120; padding-bottom: calc(44rpx + env(safe-area-inset-bottom)); }
.poster-wrap { padding: 16rpx 80rpx 28rpx; }
.poster { position: relative; height: 740rpx; border-radius: 32rpx; overflow: hidden; box-shadow: 0 16rpx 40rpx rgba(0, 0, 0, 0.12); background: #f8f4e6; }
.poster-bg { position: absolute; top: 0; right: 0; bottom: 0; left: 0; width: 100%; height: 100%; }
.poster-overlay { position: relative; z-index: 2; height: 100%; padding: 44rpx 32rpx 36rpx; box-sizing: border-box; background: linear-gradient(180deg, rgba(255, 253, 245, 0.92) 0%, rgba(255, 253, 245, 0.45) 45%, rgba(255, 253, 245, 0.18) 100%); display: flex; flex-direction: column; align-items: center; }
.poster-kicker { font-size: 28rpx; font-weight: 800; color: #202120; }
.poster-title { font-size: 48rpx; font-weight: 900; color: #202120; margin-top: 6rpx; }
.poster-pill { margin-top: 16rpx; padding: 8rpx 28rpx; border-radius: 28rpx; background: #202120; color: #eafb9d; font-size: 22rpx; font-weight: 700; }

.qr-card { margin-top: auto; width: 280rpx; background: rgba(255, 255, 255, 0.96); border-radius: 24rpx; padding: 24rpx; text-align: center; box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.08); }
.qr-hint { display: block; font-size: 20rpx; color: #6e706b; }
.qr-sub { display: block; font-size: 24rpx; font-weight: 800; color: #51691f; margin: 4rpx 0 14rpx; }
.qr-img { width: 220rpx; height: 220rpx; display: block; margin: 0 auto; }
.qr-placeholder { width: 220rpx; height: 220rpx; margin: 0 auto; border-radius: 16rpx; background: #f3f5ed; color: #8a8c88; display: flex; align-items: center; justify-content: center; font-size: 26rpx; }

.action-card { margin: 0 28rpx; background: #fff; border-radius: 28rpx; padding: 32rpx 28rpx; text-align: center; }
.ac-title { display: block; font-size: 30rpx; font-weight: 800; }
.ac-sub { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 6rpx; }
.ac-grid { display: flex; gap: 20rpx; margin-top: 24rpx; }
.ac-tile { flex: 1; background: #f8f9f5; border-radius: 20rpx; padding: 24rpx 16rpx; display: flex; flex-direction: column; align-items: center; line-height: 1.4; border: none; }
.ac-tile::after { border: none; }
.ac-icon { width: 64rpx; height: 64rpx; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 28rpx; font-weight: 800; margin-bottom: 12rpx; }
.ac-icon.wx { background: #e8f8ea; color: #07c160; }
.ac-icon.link { background: #eefad2; color: #4d7c0f; }
.ac-name { font-size: 26rpx; font-weight: 700; color: #202120; }
.ac-desc { font-size: 20rpx; color: #8a8c88; margin-top: 4rpx; }
.ac-tip { margin-top: 20rpx; padding: 14rpx 20rpx; border-radius: 14rpx; background: #fafaf6; font-size: 22rpx; color: #6e706b; }

.footer { padding: 28rpx 28rpx 0; }
.save-btn { height: 96rpx; line-height: 96rpx; border-radius: 48rpx; background: #1e1f1e; color: #fff; font-size: 30rpx; font-weight: 700; border: none; }
.save-btn::after { border: none; }

.copy-mask { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 10040; background: rgba(0, 0, 0, 0.5); display: flex; align-items: flex-end; }
.copy-sheet { width: 100%; background: #fff; border-radius: 36rpx 36rpx 0 0; padding: 36rpx 36rpx calc(36rpx + env(safe-area-inset-bottom)); box-sizing: border-box; }
.copy-title { display: block; font-size: 32rpx; font-weight: 800; color: #202120; }
.copy-hint { display: block; margin-top: 8rpx; font-size: 23rpx; color: #7c8077; line-height: 1.5; }
.copy-box { margin: 24rpx 0 28rpx; padding: 24rpx; border-radius: 20rpx; background: #f8f9f5; border: 1rpx solid #e7eadf; }
.copy-val { font-size: 25rpx; color: #202120; line-height: 1.6; word-break: break-all; }
.copy-close-btn { width: 100%; height: 84rpx; line-height: 84rpx; border-radius: 999rpx; background: #202120; color: #eafb9d; font-size: 28rpx; font-weight: 700; border: none; }
.copy-close-btn::after { border: none; }
</style>
