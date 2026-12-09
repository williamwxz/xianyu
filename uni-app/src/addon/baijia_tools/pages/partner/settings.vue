<template>
  <view class="settings-page">
    <view class="hero">
      <BjNav title="店铺设置" />
      <view class="head-row">
        <image v-if="form.avatar" class="h-avatar" :src="img(form.avatar)" mode="aspectFill" />
        <view v-else class="h-avatar h-empty">{{ (form.shop_name || '店').slice(0, 1) }}</view>
        <view class="h-copy">
          <text class="h-name">{{ form.shop_name || '我的小店' }}</text>
          <text class="h-sub">配置店铺对外展示信息</text>
        </view>
        <view class="go-shop" @click="back">去小店</view>
      </view>
    </view>

    <view class="body">
      <text class="sec-h">基础信息</text>
      <view class="avatar-pick" @click="chooseAvatar">
        <image v-if="form.avatar" class="pick-img" :src="img(form.avatar)" mode="aspectFill" />
        <view v-else class="pick-img pick-empty"><text class="nc-iconfont nc-icon-xiangjiV6xx"></text></view>
        <text class="pick-tip">店铺头像</text>
      </view>

      <view class="row">
        <text class="label">店铺名称</text>
        <input v-model="form.shop_name" class="input" placeholder="请输入店铺名称" />
      </view>
      <view class="row">
        <text class="label">店铺简介</text>
        <input v-model="form.intro" class="input" placeholder="一句话介绍你的小店" />
      </view>
      <view class="row">
        <text class="label">所在地区</text>
        <picker mode="region" @change="onRegion">
          <view class="picker-v">
            <text :class="{ empty: !form.region }">{{ form.region || '请选择地区' }}</text>
            <text class="arrow">›</text>
          </view>
        </picker>
      </view>
      <view class="row">
        <text class="label">详细地址</text>
        <input v-model="form.address" class="input" placeholder="街道、门牌号等" />
      </view>

      <text class="sec-h">联系信息</text>
      <view class="row">
        <text class="label">微信号</text>
        <input v-model="form.wechat" class="input" placeholder="选填，方便顾客联系" />
      </view>
      <view class="row">
        <text class="label">联系电话</text>
        <input v-model="form.phone" class="input" type="number" placeholder="选填" />
      </view>
      <view class="row">
        <text class="label">营业时间</text>
        <input v-model="form.business_hours" class="input" placeholder="例如 09:00-22:00" />
      </view>

      <text class="sec-h">业务按钮 <text class="sec-note">管理店铺首页快捷业务入口</text></text>
      <view class="dashed-btn" @click="go('/addon/baijia_tools/pages/partner/buttons')">
        + 管理业务按钮（已配 {{ buttonCount }} 个）
      </view>
      <text class="hint">ⓘ 支持添加业务快捷入口（如点餐、影票、团购等），顾客点击直接跳转。</text>

      <text class="sec-h">小店商品</text>
      <view class="row" @click="go('/addon/baijia_tools/pages/partner/goods')">
        <text class="label">已选商品</text>
        <view class="picker-v">
          <text>{{ goodsCount }} 件</text>
          <text class="arrow">›</text>
        </view>
      </view>
      <text class="hint">ⓘ 勾选推荐商品后，将展示在你的小店主页。</text>

      <button class="save-btn" :loading="saving" @click="save">保存设置</button>
    </view>

    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import request from '@/utils/request'
import { img } from '@/utils/common'
import { uploadImage } from '@/app/api/system'
import BjNav from '../../components/bj-nav.vue'

const saving = ref(false)
const wxPrivacyPopupRef = ref(null)
const buttonCount = ref(0)
const goodsCount = ref(0)
const form = reactive({
  shop_name: '',
  avatar: '',
  intro: '',
  region: '',
  address: '',
  wechat: '',
  phone: '',
  business_hours: ''
})

const go = (url) => uni.navigateTo({ url })
const back = () => uni.navigateBack()

function onRegion(e) {
  const vals = e.detail?.value || []
  form.region = vals.join(' ')
}

function chooseAvatar() {
  uni.chooseImage({
    count: 1,
    success: ({ tempFilePaths }) => {
      if (!tempFilePaths?.[0]) return
      uploadImage({ filePath: tempFilePaths[0], name: 'file' })
        .then((res) => { if (res.data?.url) form.avatar = res.data.url })
        .catch(() => uni.showToast({ title: '头像上传失败', icon: 'none' }))
    }
  })
}

async function save() {
  if (saving.value) return
  if (!form.shop_name.trim()) {
    uni.showToast({ title: '请填写店铺名称', icon: 'none' })
    return
  }
  saving.value = true
  try {
    await request.post('baijia_tools/partner/settings', { ...form })
    uni.showToast({ title: '保存成功', icon: 'success' })
  } finally {
    saving.value = false
  }
}

onShow(() => {
  request.get('baijia_tools/partner/shop', {}, { showErrorMessage: false })
    .then(({ data }) => {
      const s = data.shop
      if (!s) return
      Object.assign(form, {
        shop_name: s.shop_name || '',
        avatar: s.avatar || '',
        intro: s.intro || '',
        region: s.region || '',
        address: s.address || '',
        wechat: s.wechat || '',
        phone: s.phone || '',
        business_hours: s.business_hours || ''
      })
      buttonCount.value = (s.buttons || []).length
      goodsCount.value = (s.goods || []).length
    })
    .catch(() => {})
})
</script>

<style scoped>
.settings-page { min-height: 100vh; background: #fff; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.hero { background: linear-gradient(180deg, #dffb63 0%, #ebfca0 80%, #fff 100%); padding-bottom: 24rpx; }
.head-row { display: flex; align-items: center; padding: 16rpx 32rpx 12rpx; }
.h-avatar { width: 92rpx; height: 92rpx; border-radius: 50%; border: 4rpx solid #fff; flex-shrink: 0; }
.h-empty { background: #202120; color: #d4fa20; font-size: 38rpx; font-weight: 800; line-height: 84rpx; text-align: center; }
.h-copy { flex: 1; padding-left: 20rpx; }
.h-name { display: block; font-size: 32rpx; font-weight: 800; }
.h-sub { display: block; font-size: 22rpx; color: #5b5e58; margin-top: 4rpx; }
.go-shop { padding: 10rpx 28rpx; border-radius: 32rpx; background: #1e1f1e; color: #fff; font-size: 24rpx; font-weight: 600; }

.body { padding: 12rpx 36rpx 0; }
.sec-h { display: block; font-size: 30rpx; font-weight: 800; margin: 36rpx 0 16rpx; }
.sec-note { font-size: 22rpx; font-weight: 400; color: #8a8c88; margin-left: 12rpx; }
.avatar-pick { display: flex; flex-direction: column; align-items: center; padding: 16rpx 0 24rpx; }
.pick-img { width: 120rpx; height: 120rpx; border-radius: 50%; background: #f2f2ee; }
.pick-empty { display: flex; align-items: center; justify-content: center; font-size: 44rpx; }
.pick-tip { font-size: 24rpx; color: #8a8c88; margin-top: 10rpx; }

.row { display: flex; align-items: center; justify-content: space-between; min-height: 98rpx; border-bottom: 1rpx solid #f2f2ee; font-size: 28rpx; }
.label { width: 160rpx; color: #202120; flex-shrink: 0; }
.input { flex: 1; text-align: right; font-size: 28rpx; }
.picker-v { display: flex; align-items: center; gap: 10rpx; font-size: 28rpx; }
.empty { color: #b5b7b2; }
.arrow { color: #b5b7b2; font-size: 32rpx; }

.dashed-btn { border: 2rpx dashed #d4d6d1; border-radius: 20rpx; padding: 26rpx; text-align: center; font-size: 26rpx; color: #5b5e58; }
.hint { display: block; font-size: 22rpx; color: #9a9c97; margin-top: 14rpx; line-height: 1.5; }
.save-btn { margin-top: 48rpx; height: 96rpx; line-height: 96rpx; border-radius: 48rpx; background: #1e1f1e; color: #fff; font-size: 30rpx; font-weight: 700; border: none; }
.save-btn::after { border: none; }
</style>
