<template>
    <view :style="themeColor()" class="ag-page">
        <view v-if="agreement && agreement.content" class="ag-article">
            <view v-if="agreement.title" class="ag-title">{{ agreement.title }}</view>
            <u-parse :content="articleHtml" :tagStyle="tagStyle"></u-parse>
        </view>
        <view v-else-if="!loading" class="min-h-[100vh] bg-[var(--page-bg-color)] overflow-hidden">
            <view class="empty-page">
                <image class="img" :src="img('static/resource/images/empty.png')" model="aspectFit" />
                <view class="desc">暂无协议</view>
            </view>
        </view>
    </view>
</template>
<script lang="ts" setup>
import { ref, computed } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { getAgreementInfo } from '@/app/api/system'
import { img, goback } from '@/utils/common'

const agreement: any = ref(null)
const loading = ref(true)

// Moonvy 协议页排版（750 设计稿，1px = 1rpx）：正文 32rpx / 54rpx，章节标题 32rpx 加粗
const paragraph = 'font-size:32rpx;line-height:54rpx;color:#111111;margin:0 0 28rpx;word-break:break-all;'
const heading = 'display:block;font-size:32rpx;line-height:50rpx;font-weight:600;color:#171717;margin:54rpx 0 24rpx;'
const tagStyle = {
    p: paragraph,
    div: 'font-size:32rpx;line-height:54rpx;color:#111111;',
    li: 'font-size:32rpx;line-height:54rpx;color:#111111;margin-bottom:16rpx;',
    h1: heading,
    h2: heading,
    h3: heading,
    h4: heading,
    strong: 'font-weight:600;color:#171717;',
    b: 'font-weight:600;color:#171717;',
    img: 'vertical-align: top;'
}

const escapeHtml = (str: string) => str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')

// 后台富文本直接渲染；若是纯文本（无 HTML 标签），按空行/换行切段，“一、二、…”开头的行渲染为章节标题
const articleHtml = computed(() => {
    const content = agreement.value?.content || ''
    if (/<[a-z][\s\S]*>/i.test(content)) return content
    return content.split(/\r?\n/).map((line: string) => line.trim()).filter((line: string) => line).map((line: string) => {
        return /^[一二三四五六七八九十]+、/.test(line) ? `<h3>${ escapeHtml(line) }</h3>` : `<p>${ escapeHtml(line) }</p>`
    }).join('')
})

onLoad((option: any) => {
    // #ifndef H5
    uni.setNavigationBarColor({ frontColor: '#000000', backgroundColor: '#ffffff' })
    // #endif
    if (option.key) {
        getAgreementInfo(option.key).then((res: any) => {
            agreement.value = res.data
            loading.value = false
            uni.setNavigationBarTitle({
                title: res.data.agreement_key_name
            })
        }).catch(() => {
            loading.value = false
        })
    } else {
        let parameter = {
            url: '/app/pages/index/index',
            title: '协议类型不存在',
            mode: 'reLaunch'
        };
        goback(parameter)
    }
})
</script>

<style lang="scss" scoped>
.ag-page {
    min-height: 100vh;
    background-color: #ffffff;
}

.ag-article {
    padding: 46rpx 42rpx calc(60rpx + constant(safe-area-inset-bottom));
    padding: 46rpx 42rpx calc(60rpx + env(safe-area-inset-bottom));
}

.ag-title {
    margin-bottom: 34rpx;
    font-size: 37rpx;
    font-weight: 600;
    line-height: 60rpx;
    color: #191919;
}
</style>
