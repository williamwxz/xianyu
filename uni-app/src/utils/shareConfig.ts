import { img, currRoute, currShareRoute } from './common'

export const DEFAULT_SHARE_TITLE = '又便宜好多！快来跟我一起省 🐰'
export const DEFAULT_SHARE_IMAGE_PATH = 'static/baijia_tools/share-cover.jpg'

export function getDefaultShareImage(): string {
    return img(DEFAULT_SHARE_IMAGE_PATH)
}

export function buildDefaultSharePath(customPath?: string): string {
    const mid = uni.getStorageSync('wap_member_id')
    if (customPath) {
        if (mid && !/[?&]mid=/.test(customPath)) {
            return customPath + (customPath.includes('?') ? '&' : '?') + 'mid=' + mid
        }
        return customPath
    }
    const route = currRoute() || 'addon/baijia_tools/pages/home/index'
    const params: Record<string, any> = { ...(currShareRoute().params || {}) }
    if (mid && !params.mid) params.mid = mid
    const qs = Object.keys(params)
        .filter((k) => params[k] !== undefined && params[k] !== '')
        .map((k) => `${k}=${params[k]}`)
        .join('&')
    return '/' + route + (qs ? '?' + qs : '')
}

export function buildShareAppPayload(customPath?: string) {
    return {
        title: DEFAULT_SHARE_TITLE,
        imageUrl: getDefaultShareImage(),
        path: buildDefaultSharePath(customPath)
    }
}

export function buildShareTimelinePayload() {
    const mid = uni.getStorageSync('wap_member_id')
    const params: Record<string, any> = { ...(currShareRoute().params || {}) }
    if (mid && !params.mid) params.mid = mid
    const query = Object.keys(params)
        .filter((k) => params[k] !== undefined && params[k] !== '')
        .map((k) => `${k}=${params[k]}`)
        .join('&')
    return {
        title: DEFAULT_SHARE_TITLE,
        imageUrl: getDefaultShareImage(),
        query
    }
}
