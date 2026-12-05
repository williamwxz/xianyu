<template>
  <view class="setting-page">
    <view class="list">
      <view class="row" @click="need('/addon/baijia_tools/pages/profile/index')">
        <text class="label">个人资料</text>
        <text class="arrow">›</text>
      </view>
      <view class="row" @click="toggleLang">
        <text class="label">切换语言</text>
        <view class="right">
          <text class="val">{{ langLabel }}</text>
          <text class="arrow">›</text>
        </view>
      </view>
      <view class="row">
        <text class="label">版本号</text>
        <text class="val">{{ version }}</text>
      </view>
      <view class="row" @click="go('/app/pages/auth/agreement?key=service')">
        <text class="label">用户协议</text>
        <text class="arrow">›</text>
      </view>
      <view class="row" @click="go('/app/pages/auth/agreement?key=privacy')">
        <text class="label">隐私协议</text>
        <text class="arrow">›</text>
      </view>
    </view>

    <view class="footer">
      <button v-if="memberStore.token" class="logout-btn" @click="logout">退出登录</button>
      <button v-else class="logout-btn" @click="login">立即登录</button>
    </view>
  </view>
</template>

<script setup>
import { computed, ref } from 'vue'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import { language } from '@/locale'

const memberStore = useMemberStore()
const sys = uni.getSystemInfoSync()
const version = ref(sys.appVersion || '1.0.0')
const currentLocale = ref(uni.getLocale() || 'zh-Hans')
const langLabel = computed(() => (currentLocale.value === 'en' ? 'English' : '简体中文'))

const go = (url) => uni.navigateTo({ url })
const login = () => useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/setting/index' })
const need = (url) => (memberStore.token ? go(url) : login())

function toggleLang() {
  uni.showActionSheet({
    itemList: ['简体中文', 'English'],
    success: ({ tapIndex }) => {
      const next = tapIndex === 1 ? 'en' : 'zh-Hans'
      currentLocale.value = next
      language.loadAllLocaleMessages('app', next)
    }
  })
}

function logout() {
  uni.showModal({
    title: '退出登录',
    content: '确定要退出当前账号吗？',
    success: ({ confirm }) => {
      if (confirm) memberStore.logout(true)
    }
  })
}
</script>

<style scoped>
.setting-page { min-height: 100vh; background: #fff; color: #202120; display: flex; flex-direction: column; justify-content: space-between; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); box-sizing: border-box; }
.list { padding: 16rpx 36rpx; }
.row { display: flex; align-items: center; justify-content: space-between; padding: 34rpx 0; border-bottom: 1rpx solid #f2f2ee; font-size: 30rpx; }
.label { color: #202120; font-weight: 500; }
.right { display: flex; align-items: center; gap: 12rpx; }
.val { color: #9a9c97; font-size: 28rpx; }
.arrow { color: #b8bab5; font-size: 36rpx; line-height: 1; }
.footer { padding: 32rpx 36rpx 0; }
.logout-btn { height: 96rpx; line-height: 96rpx; border-radius: 48rpx; background: #1e1f1e; color: #fff; font-size: 30rpx; font-weight: 600; border: none; }
.logout-btn::after { border: none; }
</style>
