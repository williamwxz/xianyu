<template>
  <view class="promo-page">
    <view class="hero">
      <BjNav title="收益明细" />
      <view v-if="!member.token" class="login-box">
        <text class="login-tip">登录后查看你的推广收益与团队数据</text>
        <button class="dark-pill" @click="login">立即登录</button>
      </view>
      <view v-else class="user-row">
        <image class="avatar" :src="userAvatarSrc" mode="aspectFill" @error="userAvatarBroken = true" />
        <view class="user-info">
          <text class="nickname">{{ member.info?.nickname || '的确省用户' }}</text>
          <view class="badges">
            <view class="badge dark">享 {{ rateText }}% 返佣</view>
            <view class="badge light" @click="sheet = 'mentor'">我的导师</view>
            <view v-if="report?.has_shop" class="badge light" @click="go('/addon/baijia_tools/pages/partner/index')">我的小店</view>
          </view>
        </view>
      </view>
    </view>

    <view v-if="member.token" class="body">
      <!-- 我的佣金 -->
      <view class="card">
        <view class="card-head">
          <text class="card-title">我的佣金</text>
          <view class="card-more" @click="go('/app/pages/member/commission')">提现明细 ›</view>
        </view>
        <view class="two-col">
          <view class="col">
            <view class="num-row"><text class="num">{{ report?.total_commission ?? '0.00' }}</text><text class="unit">元</text></view>
            <text class="sub">累计佣金</text>
          </view>
          <view class="col border-l" @click="go('/app/pages/member/commission')">
            <view class="num-row"><text class="num">{{ report?.withdrawable ?? '0.00' }}</text><text class="unit">元</text></view>
            <view class="sub-row"><text class="sub">当前可提现</text><text class="sub-link">去提现 ›</text></view>
          </view>
        </view>
      </view>

      <!-- 我的数据 -->
      <view class="card">
        <view class="card-head">
          <view class="title-with-q" @click="sheet = 'data'">
            <text class="card-title">我的数据</text>
            <text class="q-mark">?</text>
          </view>
          <view class="card-more" @click="go('/addon/baijia_tools/pages/promotion/orders')">结算明细 ›</view>
        </view>
        <view class="four-col">
          <view class="stat" @click="go('/addon/baijia_tools/pages/promotion/team')">
            <text class="stat-n">{{ report?.fans ?? 0 }}</text>
            <text class="stat-l">总粉丝数</text>
          </view>
          <view class="stat">
            <text class="stat-n">{{ report?.paying_fans ?? 0 }}</text>
            <text class="stat-l">下单粉丝数</text>
          </view>
          <view class="stat" @click="go('/addon/baijia_tools/pages/promotion/orders')">
            <text class="stat-n">{{ report?.orders ?? 0 }}</text>
            <text class="stat-l">总订单数</text>
          </view>
          <view class="stat">
            <text class="stat-n">{{ report?.turnover ?? '0' }}</text>
            <text class="stat-l">总订单流水</text>
          </view>
        </view>

        <view class="tool-grid">
          <view class="tool" @click="go('/addon/baijia_tools/pages/promotion/orders')">
            <image class="tool-icon" src="/addon/baijia_tools/static/design/mine/income.png" />
            <text class="tool-name">数据明细</text>
          </view>
          <view class="tool" @click="sheet = 'guide'">
            <image class="tool-icon" src="/addon/baijia_tools/static/design/mine/order-manage.png" />
            <text class="tool-name">推广教程</text>
          </view>
          <view class="tool" @click="go('/addon/baijia_tools/pages/promotion/invite')">
            <image class="tool-icon" src="/addon/baijia_tools/static/design/mine/material.png" />
            <text class="tool-name">推广素材</text>
          </view>
          <view class="tool" @click="go('/addon/baijia_tools/pages/promotion/invite')">
            <image class="tool-icon" src="/addon/baijia_tools/static/design/mine/invite.png" />
            <text class="tool-name">邀好友一起赚</text>
          </view>
          <view class="tool" @click="go('/addon/baijia_tools/pages/promotion/faq')">
            <image class="tool-icon" src="/addon/baijia_tools/static/design/mine/help.png" />
            <text class="tool-name">常见问题</text>
          </view>
          <view class="tool" @click="go('/addon/baijia_tools/pages/promotion/team')">
            <image class="tool-icon" src="/addon/baijia_tools/static/design/mine/fans.png" />
            <text class="tool-name">我的团队</text>
          </view>
        </view>
      </view>

      <!-- 我的资料 -->
      <view class="card">
        <view class="card-head">
          <view class="title-with-q" @click="openProfileSheet">
            <text class="card-title">我的资料</text>
            <text class="q-mark">?</text>
          </view>
          <view class="card-more" @click="openProfileSheet">去修改 ›</view>
        </view>
        <view class="two-col left-align">
          <view class="col">
            <text class="sub">微信号</text>
            <text class="info-v">{{ report?.profile?.wechat_no || '未绑定' }}</text>
          </view>
          <view class="col border-l">
            <text class="sub">生日</text>
            <text class="info-v">{{ report?.profile?.birthday || '未填写' }}</text>
          </view>
        </view>
      </view>

      <!-- 推广规则 banner -->
      <view class="rule-banner" @click="sheet = 'rules'">
        <view class="rule-copy">
          <text class="rule-brand">的确省代理</text>
          <text class="rule-sub">推广规则及行为规范</text>
          <view class="rule-btn">规范指南 ›</view>
        </view>
        <text class="nc-iconfont nc-icon-dingdanliebiao rule-deco"></text>
      </view>

      <button class="cta-btn" @click="go('/addon/baijia_tools/pages/promotion/invite')">生成专属推广</button>
    </view>

    <!-- 5 个底部弹窗 -->
    <view v-if="sheet" class="mask" @click="sheet = ''">
      <view class="sheet" @click.stop>
        <view class="sheet-head">
          <text class="sheet-title">{{ SHEET_TITLES[sheet] }}</text>
          <text class="sheet-close" @click="sheet = ''">×</text>
        </view>

        <!-- 推广规则及行为规范 -->
        <view v-if="sheet === 'rules'" class="sheet-body">
          <view class="qa">
            <text class="q">问：佣金什么时候到账？</text>
            <text class="a">答：下级订单完成后进入待结算，上游结算完成后可在「我的佣金」中提现。</text>
          </view>
          <view class="qa">
            <text class="q">问：如何查看下级？</text>
            <text class="a">答：点击「我的团队」或「数据明细」可查看团队成员和分销订单。</text>
          </view>
          <view class="qa">
            <text class="q">问：返佣比例如何计算？</text>
            <text class="a">答：好友订单结算后，你得平台佣金的 5%；好友再邀请的人下单，你另得 1%。</text>
          </view>
        </view>

        <!-- 我的导师 -->
        <view v-else-if="sheet === 'mentor'" class="sheet-body">
          <text class="sheet-desc">推广中遇到任何问题，您可以联系导师</text>
          <view v-if="report?.mentor" class="mentor-card">
            <image class="m-avatar" :src="mentorAvatarSrc" mode="aspectFill" @error="mentorAvatarBroken = true" />
            <view class="m-info">
              <text class="m-name">{{ report.mentor.nickname }}</text>
              <text class="m-tag">导师</text>
            </view>
          </view>
          <view v-else class="mentor-card">
            <image class="m-avatar" :src="DEFAULT_AVATAR" mode="aspectFill" />
            <view class="m-info">
              <text class="m-name">平台官方导师</text>
              <text class="m-tag">官方</text>
            </view>
          </view>
          <view class="mentor-wx" @click="copyMentorWx">
            <view class="wx-left">
              <text class="wx-title">导师微信号</text>
              <text class="wx-val">{{ report?.mentor?.wechat_no || '导师暂未填写微信号' }}</text>
            </view>
            <text v-if="report?.mentor?.wechat_no" class="wx-copy">复制</text>
          </view>
          <text class="sheet-foot-note">ⓘ 可先联系平台客服获取导师联系方式</text>
        </view>

        <!-- 我的资料 -->
        <view v-else-if="sheet === 'profile'" class="sheet-body">
          <text class="sheet-desc">完善资料，方便导师与您联系</text>
          <view class="field-row">
            <text class="field-l">微信号</text>
            <input v-model="profileForm.wechat_no" class="field-in" placeholder="请输入您的微信号" />
          </view>
          <view class="field-row">
            <text class="field-l">生日</text>
            <picker mode="date" :value="profileForm.birthday || '1995-01-01'" @change="e => profileForm.birthday = e.detail.value">
              <text class="field-val" :class="{ empty: !profileForm.birthday }">{{ profileForm.birthday || '请选择生日' }} ›</text>
            </picker>
          </view>
          <text class="sheet-foot-note">ⓘ 微信号将展示给您的下级，方便添加联系；生日仅用于关怀提醒。</text>
          <button class="cta-btn sheet-btn" :loading="savingProfile" @click="saveProfile">资料保存</button>
        </view>

        <!-- 推广教程 -->
        <view v-else-if="sheet === 'guide'" class="sheet-body">
          <view class="qa">
            <text class="q">1. 生成专属推广</text>
            <text class="a">点击底部「生成专属推广」，保存海报或复制专属邀请链接分享。</text>
          </view>
          <view class="qa">
            <text class="q">2. 邀请好友注册</text>
            <text class="a">好友通过您的链接注册并下单后，佣金会自动进入待结算，结算后即可提现。</text>
          </view>
        </view>

        <!-- 数据说明 -->
        <view v-else-if="sheet === 'data'" class="sheet-body">
          <view class="qa">
            <text class="q">总粉丝数</text>
            <text class="a">通过您邀请注册的一级用户总数。</text>
          </view>
          <view class="qa">
            <text class="q">下单粉丝数</text>
            <text class="a">下级用户中产生过有效订单的人数。</text>
          </view>
          <view class="qa">
            <text class="q">总订单数</text>
            <text class="a">下级用户产生的有效订单总数。</text>
          </view>
          <view class="qa">
            <text class="q">总订单流水</text>
            <text class="a">下级有效订单的实付金额合计。</text>
          </view>
        </view>
      </view>
    </view>

    <!-- #ifdef MP-WEIXIN -->
    <wx-privacy-popup ref="wxPrivacyPopupRef" @agree="onPrivacyAgreed" @disagree="pendingCopyWx = false" />
    <!-- #endif -->
  </view>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { onShow, onShareAppMessage } from '@dcloudio/uni-app'
import { buildShareAppPayload } from '@/utils/shareConfig'
import { copyWithPrivacy } from '@/utils/privacyConsent'
import request from '@/utils/request'
import { img } from '@/utils/common'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
import BjNav from '../../components/bj-nav.vue'

const SHEET_TITLES = {
  rules: '推广规则及行为规范',
  mentor: '我的导师',
  profile: '我的资料',
  guide: '推广教程',
  data: '数据说明'
}

const DEFAULT_AVATAR = '/addon/baijia_tools/static/design/rabbits/lv1.png'
const member = useMemberStore()
const report = ref(null)
const userAvatarBroken = ref(false)
const mentorAvatarBroken = ref(false)
watch(() => member.info?.headimg, () => { userAvatarBroken.value = false })
watch(() => report.value?.mentor?.headimg, () => { mentorAvatarBroken.value = false })
const userAvatarSrc = computed(() => (!userAvatarBroken.value && member.info?.headimg) ? img(member.info.headimg) : DEFAULT_AVATAR)
const mentorAvatarSrc = computed(() => (!mentorAvatarBroken.value && report.value?.mentor?.headimg) ? img(report.value.mentor.headimg) : DEFAULT_AVATAR)
const sheet = ref('')
const savingProfile = ref(false)
const wxPrivacyPopupRef = ref(null)
const pendingCopyWx = ref(false)
const profileForm = reactive({ wechat_no: '', birthday: '' })

const rateText = computed(() => ((Number(report.value?.promotion_rate ?? 0.05)) * 100).toFixed(2))
const go = (url) => uni.navigateTo({ url })
const login = () => useLogin().setLoginBack({ url: '/addon/baijia_tools/pages/promotion/index' })

function openProfileSheet() {
  profileForm.wechat_no = report.value?.profile?.wechat_no || ''
  profileForm.birthday = report.value?.profile?.birthday || ''
  sheet.value = 'profile'
}

function copyMentorWx(allowRetry = true) {
  const wx = report.value?.mentor?.wechat_no
  if (!wx) return
  copyWithPrivacy(wx, {
    successMsg: '微信号已复制',
    popupRef: wxPrivacyPopupRef,
    allowRetry,
    onNeedPrivacy: () => { pendingCopyWx.value = true }
  })
}

function onPrivacyAgreed() {
  if (!pendingCopyWx.value) return
  pendingCopyWx.value = false
  copyMentorWx(false)
}

async function saveProfile() {
  if (savingProfile.value) return
  savingProfile.value = true
  try {
    const { data } = await request.post('baijia_tools/profile', {
      wechat_no: profileForm.wechat_no,
      birthday: profileForm.birthday
    })
    if (report.value) {
      report.value.profile = { wechat_no: data.wechat_no, birthday: data.birthday }
    }
    sheet.value = ''
    uni.showToast({ title: '已保存', icon: 'success' })
  } finally {
    savingProfile.value = false
  }
}

onShow(() => {
  if (!member.token) {
    report.value = null
    return
  }
  member.getMemberInfo()
  request.get('baijia_tools/distribution/summary', {}, { showErrorMessage: false })
    .then(({ data }) => { report.value = data })
    .catch(() => {})
})

onShareAppMessage(() => buildShareAppPayload('/addon/baijia_tools/pages/home/index' + (member.info?.member_id ? '?mid=' + member.info.member_id : '')))
</script>

<style scoped>
.promo-page { min-height: 100vh; background: #f8f9f5; color: #202120; padding-bottom: calc(48rpx + env(safe-area-inset-bottom)); }
.hero { background: linear-gradient(180deg, #dffb63 0%, #ebfca0 75%, #f8f9f5 100%); padding-bottom: 36rpx; }
.login-box { padding: 48rpx 36rpx; text-align: center; }
.login-tip { display: block; font-size: 28rpx; color: #5b5e58; margin-bottom: 28rpx; }
.dark-pill { display: inline-block; padding: 0 56rpx; height: 84rpx; line-height: 84rpx; border-radius: 42rpx; background: #1e1f1e; color: #d4fa20; font-size: 28rpx; font-weight: 700; border: none; }
.user-row { display: flex; align-items: center; padding: 24rpx 32rpx 12rpx; }
.avatar { width: 108rpx; height: 108rpx; border-radius: 50%; border: 4rpx solid #fff; flex-shrink: 0; background: #fff; }
.user-info { flex: 1; min-width: 0; padding-left: 22rpx; }
.nickname { display: block; font-size: 34rpx; font-weight: 800; }
.badges { display: flex; flex-wrap: wrap; gap: 12rpx; margin-top: 12rpx; }
.badge { padding: 6rpx 18rpx; border-radius: 24rpx; font-size: 22rpx; font-weight: 600; }
.badge.dark { background: #202120; color: #fff; }
.badge.light { background: rgba(255, 255, 255, 0.85); color: #202120; }

.body { padding: 0 28rpx; }
.card { background: #fff; border-radius: 28rpx; padding: 28rpx; margin-bottom: 24rpx; }
.card-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24rpx; }
.card-title { font-size: 30rpx; font-weight: 800; }
.title-with-q { display: flex; align-items: center; gap: 10rpx; }
.q-mark { width: 32rpx; height: 32rpx; border-radius: 50%; border: 2rpx solid #c5c7c2; color: #8a8c88; font-size: 20rpx; text-align: center; line-height: 28rpx; }
.card-more { font-size: 24rpx; color: #8a8c88; }

.two-col { display: flex; }
.two-col .col { flex: 1; text-align: center; }
.two-col.left-align .col { text-align: left; }
.two-col .border-l { border-left: 1rpx solid #f1f0eb; padding-left: 24rpx; }
.num-row { display: flex; align-items: baseline; justify-content: center; gap: 4rpx; }
.num { font-size: 44rpx; font-weight: 800; }
.unit { font-size: 24rpx; color: #202120; }
.sub { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 8rpx; }
.sub-row { display: flex; align-items: center; justify-content: center; gap: 12rpx; margin-top: 8rpx; }
.sub-row .sub { margin-top: 0; }
.sub-link { font-size: 22rpx; color: #202120; font-weight: 600; }
.info-v { display: block; font-size: 28rpx; font-weight: 600; margin-top: 8rpx; }

.four-col { display: flex; padding-bottom: 28rpx; border-bottom: 1rpx solid #f1f0eb; }
.stat { flex: 1; text-align: center; }
.stat-n { display: block; font-size: 34rpx; font-weight: 800; }
.stat-l { display: block; font-size: 22rpx; color: #8a8c88; margin-top: 6rpx; }

.tool-grid { display: flex; flex-wrap: wrap; padding-top: 24rpx; }
.tool { width: 25%; display: flex; flex-direction: column; align-items: center; padding: 14rpx 0; }
.tool-icon { width: 46rpx; height: 46rpx; }
.tool-name { font-size: 22rpx; color: #202120; margin-top: 10rpx; }

.rule-banner { display: flex; align-items: center; justify-content: space-between; padding: 28rpx 32rpx; border-radius: 28rpx; background: linear-gradient(135deg, #dffb63 0%, #f1fdaa 100%); margin-bottom: 28rpx; }
.rule-brand { display: block; font-size: 32rpx; font-weight: 800; }
.rule-sub { display: block; font-size: 24rpx; color: #454a34; margin-top: 6rpx; }
.rule-btn { display: inline-block; margin-top: 18rpx; padding: 8rpx 26rpx; border-radius: 28rpx; background: #202120; color: #fff; font-size: 22rpx; font-weight: 600; }
.rule-deco { font-size: 72rpx; }

.cta-btn { height: 96rpx; line-height: 96rpx; border-radius: 48rpx; background: #1e1f1e; color: #fff; font-size: 30rpx; font-weight: 700; border: none; }
.cta-btn::after { border: none; }

.mask { position: fixed; top: 0; right: 0; bottom: 0; left: 0; background: rgba(0, 0, 0, 0.45); z-index: 99; display: flex; align-items: flex-end; }
.sheet { width: 100%; background: #fff; border-radius: 36rpx 36rpx 0 0; padding: 32rpx 36rpx calc(44rpx + env(safe-area-inset-bottom)); box-sizing: border-box; max-height: 75vh; overflow-y: auto; }
.sheet-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24rpx; }
.sheet-title { font-size: 32rpx; font-weight: 800; }
.sheet-close { font-size: 48rpx; color: #8a8c88; line-height: 1; padding: 0 8rpx; }
.sheet-desc { display: block; font-size: 24rpx; color: #8a8c88; margin-bottom: 24rpx; text-align: center; }
.qa { padding: 18rpx 0; border-bottom: 1rpx solid #f3f3ef; }
.qa:last-child { border-bottom: none; }
.q { display: block; font-size: 28rpx; font-weight: 700; margin-bottom: 8rpx; }
.a { display: block; font-size: 24rpx; color: #6e706b; line-height: 1.6; }

.mentor-card { display: flex; align-items: center; padding: 24rpx; border-radius: 20rpx; background: #f6fce0; margin-bottom: 20rpx; }
.m-avatar { width: 88rpx; height: 88rpx; border-radius: 50%; flex-shrink: 0; background: #fff; }
.m-info { padding-left: 20rpx; }
.m-name { display: block; font-size: 30rpx; font-weight: 800; }
.m-tag { display: inline-block; margin-top: 8rpx; padding: 4rpx 16rpx; border-radius: 8rpx; background: #202120; color: #fff; font-size: 20rpx; }
.mentor-wx { display: flex; align-items: center; justify-content: space-between; padding: 24rpx; border-radius: 20rpx; background: #f7f8f5; margin-bottom: 20rpx; }
.wx-title { display: block; font-size: 28rpx; font-weight: 700; }
.wx-val { display: block; font-size: 24rpx; color: #8a8c88; margin-top: 4rpx; }
.wx-copy { padding: 8rpx 24rpx; border-radius: 24rpx; background: #202120; color: #d4fa20; font-size: 24rpx; }
.sheet-foot-note { display: block; font-size: 22rpx; color: #9a9c97; margin-top: 16rpx; line-height: 1.5; }

.field-row { display: flex; align-items: center; justify-content: space-between; padding: 28rpx 0; border-bottom: 1rpx solid #f2f2ee; font-size: 28rpx; }
.field-l { width: 140rpx; font-weight: 600; }
.field-in { flex: 1; text-align: right; font-size: 28rpx; }
.field-val { font-size: 28rpx; }
.field-val.empty { color: #b4b6b1; }
.sheet-btn { margin-top: 32rpx; }
</style>
