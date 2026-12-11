import { reactive } from 'vue'

/**
 * uni.showLoading is the native toast and cannot show an image, so it is replaced with the
 * 小兔 overlay rendered by layouts/default.vue (every page, including subpackages, uses that layout).
 * Callers keep using uni.showLoading / uni.hideLoading unchanged.
 */
export const rabbitLoadingState = reactive({ visible: false, title: '' })

let installed = false
export function installRabbitLoading() {
    if (installed) return
    installed = true
    const done = (opts: any) => {
        opts?.success?.({ errMsg: 'ok' })
        opts?.complete?.({ errMsg: 'ok' })
    }
    // uni.showLoading has no stacking: one hideLoading closes it, matching native behaviour.
    ;(uni as any).showLoading = (opts: any = {}) => {
        rabbitLoadingState.title = opts?.title || ''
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
