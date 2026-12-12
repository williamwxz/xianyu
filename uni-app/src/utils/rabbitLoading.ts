import { reactive } from 'vue'

/**
 * uni.showLoading is the native toast and cannot show an image, so it is replaced with the
 * 小兔 overlay rendered by layouts/default.vue (every page, including subpackages, uses that layout).
 * Callers keep using uni.showLoading / uni.hideLoading unchanged.
 */
// Served from the API server (niucloud/public/static/baijia_tools) to keep the 236KB GIF out of the main package.
const IMG_DOMAIN = String(import.meta.env.VITE_IMG_DOMAIN || '').replace(/\/$/, '')
export const RABBIT_GIF = `${IMG_DOMAIN}/static/baijia_tools/loading-rabbit.gif`

export const rabbitLoadingState = reactive({ visible: false, title: '', mask: false })

let installed = false
export function installRabbitLoading() {
    if (installed) return
    installed = true
    // Warm the image cache at launch so the first loading state doesn't show an empty card.
    uni.getImageInfo({ src: RABBIT_GIF, fail: () => {} })
    const done = (opts: any) => {
        opts?.success?.({ errMsg: 'ok' })
        opts?.complete?.({ errMsg: 'ok' })
    }
    // uni.showLoading has no stacking: one hideLoading closes it, matching native behaviour.
    ;(uni as any).showLoading = (opts: any = {}) => {
        rabbitLoadingState.title = opts?.title || ''
        // Like the native toast, only mask: true blocks touches on the page underneath.
        rabbitLoadingState.mask = !!opts?.mask
        rabbitLoadingState.visible = true
        done(opts)
        return Promise.resolve({ errMsg: 'showLoading:ok' })
    }
    ;(uni as any).hideLoading = (opts: any = {}) => {
        rabbitLoadingState.visible = false
        done(opts)
        return Promise.resolve({ errMsg: 'hideLoading:ok' })
    }
}
