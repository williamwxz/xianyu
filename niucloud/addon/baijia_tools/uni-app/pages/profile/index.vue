<template>
  <view class="profile-page">
    <view class="avatar-wrap">
      <button class="avatar-btn" open-type="chooseAvatar" @chooseavatar="onChooseAvatar">
        <image class="avatar" :src="avatarSrc" mode="aspectFill" @error="avatarBroken = true" />
        <view class="cam-badge"><text class="nc-iconfont nc-icon-bianjiV6xx"></text></view>
      </button>
    </view>

    <view class="form">
      <view class="row">
        <text class="label">昵称</text>
        <input v-model="form.nickname" class="input" type="nickname" placeholder="请输入昵称" />
      </view>
      <view class="row">
        <text class="label">性别</text>
        <view class="radios">
          <view class="radio" @click="form.sex = 1">
            <view class="dot" :class="{ on: form.sex === 1 }" />
            <text>男</text>
          </view>
          <view class="radio" @click="form.sex = 2">
            <view class="dot" :class="{ on: form.sex === 2 }" />
            <text>女</text>
          </view>
        </view>
      </view>
      <view class="row">
        <text class="label">手机号</text>
        <text v-if="form.mobile" class="val">{{ form.mobile }}</text>
        <button v-else-if="privacyReady" class="mobile-btn" open-type="getPhoneNumber" @getphonenumber="onGetPhone">获取手机号</button>
        <button v-else class="mobile-btn" @click="openPhonePrivacy">获取手机号</button>
      </view>
      <view class="row">
        <text class="label">生日</text>
        <picker mode="date" :value="form.birthday || '1995-01-01'" @change="e => form.birthday = e.detail.value">
          <view class="picker-val">
            <text :class="{ placeholder: !form.birthday }">{{ form.birthday || '请选择你的生日' }}</text>
            <text class="arrow">›</text>
          </view>
        </picker>
      </view>
      <view class="row">
        <text class="label">邮箱</text>
        <input v-model="form.email" class="input" placeholder="请输入邮箱" />
      </view>
      <view class="row">
        <text class="label">职业</text>
        <picker :range="JOBS" @change="e => form.occupation = JOBS[e.detail.value]">
          <view class="picker-val">
            <text :class="{ placeholder: !form.occupation }">{{ form.occupation || '请选择职业' }}</text>
            <text class="arrow">›</text>
          </view>
        </picker>
      </view>
      <view class="row">
        <text class="label">爱好</text>
        <input v-model="form.hobby" class="input" placeholder="请输入特长优点" />
      </view>
    </view>

    <view class="footer">
      <button class="save-btn" :class="{ ready: dirty }" :loading="saving" @click="save">保存</button>
    </view>
    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="privacyReady = true" @disagree="privacyReady = false" @phone="onGetPhone" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import { DEFAULT_AVATAR, uploadLocalImage } from '../../lib/avatar.mjs'
import { computed, reactive, ref, watch } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import { img } from '@/utils/common'
import { fetchBase64Image, uploadImage } from '@/app/api/system'
import { bindMobile } from '@/app/api/member'
import { explainPhoneError } from '../../lib/wechat-phone.mjs'
import { checkNeedPrivacyPrompt, clearPrivacyAccepted, isPrivacyDeniedDetail } from '@/utils/privacyConsent'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'

const JOBS = ['上班族', '自由职业', '学生', '宝妈', '个体商户', '企业管理', '其他']
const avatarBroken = ref(false)
const memberStore = useMemberStore()
const saving = ref(false)
const uploading = ref(false)
const dirty = ref(false)
const loaded = ref(false)
const form = reactive({
  nickname: '',
  headimg: '',
  sex: 0,
  mobile: '',
  birthday: '',
  email: '',
  occupation: '',
  hobby: ''
})

watch(() => form.headimg, () => { avatarBroken.value = false })
const avatarSrc = computed(() => (!avatarBroken.value && form.headimg) ? img(form.headimg) : DEFAULT_AVATAR)
watch(form, () => { if (loaded.value) dirty.value = true }, { deep: true })

onShow(() => {
  checkNeedPrivacyPrompt((need) => { privacyReady.value = !need })
  if (!memberStore.token) {
    useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/profile/index' })
    return
  }
  // Returning from chooseAvatar/album triggers onShow again; never overwrite unsaved edits or an in-flight upload.
  if (uploading.value || dirty.value) return
  loaded.value = false
  request.get('baijia_tools/profile', {}, { showErrorMessage: false })
    .then(({ data }) => {
      if (uploading.value || dirty.value) return
      Object.assign(form, {
        nickname: data.nickname || '',
        headimg: data.headimg || '',
        sex: Number(data.sex ?? 0),
        mobile: data.mobile || '',
        birthday: data.birthday || '',
        email: data.email || '',
        occupation: data.occupation || '',
        hobby: data.hobby || ''
      })
      dirty.value = false
      setTimeout(() => { loaded.value = true }, 0)
    })
    .catch(() => { loaded.value = true })
})

async function onChooseAvatar(e) {
  const filePath = e.detail?.avatarUrl
  if (!filePath || uploading.value) return
  uploading.value = true
  uni.showLoading({ title: '上传中' })
  try {
    const url = await uploadLocalImage(filePath, { fetchBase64Image, uploadImage })
    form.headimg = url
    dirty.value = true
    uni.showToast({ title: '头像已更新，请点保存', icon: 'none' })
  } catch (err) {
    const msg = (err && typeof err.msg === 'string' && err.msg) ? err.msg : '头像上传失败'
    uni.showToast({ title: msg, icon: 'none' })
  } finally {
    uploading.value = false
    uni.hideLoading()
  }
}

const wxPrivacyPopupRef = ref(null)
const privacyReady = ref(false)

function openPhonePrivacy() {
  wxPrivacyPopupRef.value?.openForPhone?.()
}

async function onGetPhone(e) {
  if (isPrivacyDeniedDetail(e?.detail)) {
    clearPrivacyAccepted()
    privacyReady.value = false
    openPhonePrivacy()
    return
  }
  const err = explainPhoneError(e.detail, wxPrivacyPopupRef, false)
  if (err) {
    uni.showToast({ title: err, icon: 'none' })
    return
  }
  uni.showLoading({ title: '绑定中' })
  try {
    const res = await bindMobile({ mobile_code: e.detail.code })
    await memberStore.getMemberInfo()
    form.mobile = res?.data?.mobile || memberStore.info?.mobile || ''
    uni.showToast({ title: '绑定成功', icon: 'success' })
  } catch (ex) {
    if (ex?.msg) uni.showToast({ title: ex.msg, icon: 'none' })
  } finally {
    uni.hideLoading()
  }
}

async function save() {
  if (saving.value) return
  saving.value = true
  try {
    await request.post('baijia_tools/profile', {
      nickname: form.nickname,
      headimg: form.headimg,
      sex: form.sex,
      birthday: form.birthday,
      email: form.email,
      occupation: form.occupation,
      hobby: form.hobby
    })
    memberStore.getMemberInfo()
    dirty.value = false
    uni.showToast({ title: '已保存', icon: 'success' })
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.profile-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); box-sizing: border-box; }
.avatar-wrap { display: flex; justify-content: center; padding: 40rpx 0 28rpx; }
.avatar-btn { position: relative; width: 140rpx; height: 140rpx; padding: 0; background: transparent; border: none; overflow: visible; }
.avatar-btn::after { border: none; }
.avatar { width: 140rpx; height: 140rpx; border-radius: 50%; background: #f6f7f2; }
.cam-badge { position: absolute; right: 0; bottom: 0; width: 42rpx; height: 42rpx; border-radius: 50%; background: #202120; color: #fff; font-size: 22rpx; display: flex; align-items: center; justify-content: center; border: 4rpx solid #fff; }
.form { padding: 0 36rpx; }
.row { display: flex; align-items: center; justify-content: space-between; min-height: 104rpx; border-bottom: 1rpx solid #f2f2ee; font-size: 28rpx; }
.label { color: #202120; font-weight: 500; flex-shrink: 0; width: 160rpx; }
.input { flex: 1; text-align: right; font-size: 28rpx; color: #202120; }
.val { color: #202120; font-size: 28rpx; }
.radios { display: flex; gap: 48rpx; }
.radio { display: flex; align-items: center; gap: 12rpx; }
.dot { width: 32rpx; height: 32rpx; border-radius: 50%; border: 3rpx solid #d4d6d1; box-sizing: border-box; }
.dot.on { border: 10rpx solid #202120; }
.mobile-btn { margin: 0; height: 60rpx; line-height: 60rpx; padding: 0 28rpx; border-radius: 30rpx; background: #1e1f1e; color: #fff; font-size: 24rpx; border: none; }
.mobile-btn::after { border: none; }
.picker-val { display: flex; align-items: center; gap: 10rpx; font-size: 28rpx; }
.placeholder { color: #b5b7b2; }
.arrow { color: #b5b7b2; font-size: 32rpx; }
.footer { padding: 48rpx 36rpx 0; }
.save-btn { height: 96rpx; line-height: 96rpx; border-radius: 48rpx; background: #dedfd9; color: #fff; font-size: 30rpx; font-weight: 600; border: none; }
.save-btn.ready { background: #1e1f1e; color: #fff; }
.save-btn::after { border: none; }
</style>
