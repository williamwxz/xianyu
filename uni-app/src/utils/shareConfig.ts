import { img, currRoute, currShareRoute } from './common'
import { resolveCurrentMemberId } from './referralSync'
import { applyShareMidToPath, applyShareMidToQuery } from '@/addon/baijia_tools/lib/referral.mjs'

export const DEFAULT_SHARE_TITLE = '又便宜好多！快来跟我一起省 🐰'
export const DEFAULT_SHARE_IMAGE_PATH = 'static/baijia_tools/share-cover.jpg'

export function getDefaultShareImage(): string {
    return img(DEFAULT_SHARE_IMAGE_PATH)
}

export function buildDefaultSharePath(customPath?: string): string {
    const mid = resolveCurrentMemberId()
    if (customPath) {
        return applyShareMidToPath(customPath, mid)
    }
    const route = currRoute() || 'addon/baijia_tools/pages/home/index'
    const params: Record<string, any> = { ...(currShareRoute().params || {}) }
    const rawQs = Object.keys(params)
        .filter((k) => params[k] !== undefined && params[k] !== '')
        .map((k) => `${k}=${params[k]}`)
        .join('&')
    return applyShareMidToPath('/' + route + (rawQs ? '?' + rawQs : ''), mid)
}

export function buildShareAppPayload(customPath?: string) {
    return {
        title: DEFAULT_SHARE_TITLE,
        imageUrl: getDefaultShareImage(),
        path: buildDefaultSharePath(customPath)
    }
}

export function buildShareTimelinePayload() {
    const mid = resolveCurrentMemberId()
    const params: Record<string, any> = { ...(currShareRoute().params || {}) }
    const rawQs = Object.keys(params)
        .filter((k) => params[k] !== undefined && params[k] !== '')
        .map((k) => `${k}=${params[k]}`)
        .join('&')
    return {
        title: DEFAULT_SHARE_TITLE,
        imageUrl: getDefaultShareImage(),
        query: applyShareMidToQuery(rawQs, mid)
    }
}
