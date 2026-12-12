import { language } from '@/locale'
import { checkNeedLogin } from '@/utils/auth'
import { redirect, getToken, getSiteId,currRoute, setThemeColor } from '@/utils/common'
import { memberLog } from '@/app/api/auth'
import { useShare } from '@/hooks/useShare'
import { saveInviteReferrer, syncPendingReferrer } from '@/utils/referralSync'

export { saveInviteReferrer, syncPendingReferrer }


/**
 * 页面跳转拦截器
 */
export const redirectInterceptor = (route: { path: string, query: object }) => {
    route.path = `/${ route.path }`

    // 检测当前访问的是系统（app）还是插件
    setThemeColor(route.path)

    // 开发模式下，如果未配置站点ID，则跳转到开发环境配置页面
    // #ifndef MP
    if (process.env.NODE_ENV == 'development') {
        if ((getSiteId(import.meta.env.VITE_SITE_ID || uni.getStorageSync('wap_site_id')) === '') && route.path != '/app/pages/index/develop') {
            redirect({ url: '/app/pages/index/develop', mode: 'reLaunch' })
        }
    }

    // #endif

    // #ifdef MP
    try {
        language.loadAllLocaleMessages('addon', uni.getLocale())
    } catch (e) {
    }
    // #endif

    // 捕获任意页面跳转携带的分享/扫码推荐人（?mid= 或 ?scene=mid-X）
    saveInviteReferrer(route.query)

    // 校验是否需要登录
    checkNeedLogin(route)

    loadShare()

    // 添加会员访问日志
    if (getToken()) memberLog({
        route: route.path,
        params: JSON.stringify(route.query),
        pre_route: getCurrentPages()[0]?.route
    })

}

/**
 * 应用初始化拦截器
 */
export const launchInterceptor = (launchOptions?: any) => {
    const launch = uni.getLaunchOptionsSync()
    // 最先保存分享/扫码推荐人（支持 ?mid=、?pid=、?scene=mid-X），保证早于静默自动注册
    saveInviteReferrer(launchOptions?.query || launchOptions)
    saveInviteReferrer(launch?.query)
    if (typeof uni.getEnterOptionsSync === 'function') {
        try {
            saveInviteReferrer(uni.getEnterOptionsSync()?.query)
        } catch {}
    }

    launch.path = `/${ launch.path }`

    // 开发模式下，如果未配置站点ID，则跳转到开发环境配置页面
    // #ifdef H5
    if (process.env.NODE_ENV == 'development') {
        // 后台DIY装修页面时，获取站点ID

        if (location.search.indexOf('site_id=') != -1) {
            let site_id = location.search.substr(location.search.indexOf('site_id=') + 8);
            uni.setStorageSync('wap_site_id', site_id);
        }
        if (getSiteId(import.meta.env.VITE_SITE_ID || uni.getStorageSync('wap_site_id')) === '') {
            launch.path = '/app/pages/index/develop';
            uni.setStorageSync('develop_before_path', launch.path);
            redirect({ url: '/app/pages/index/develop', mode: 'reLaunch' })
        }
    }

    // #endif

    // 检测当前访问的是系统（app）还是插件
    setThemeColor(launch.path);

    // 加载语言包
    language.loadAllLocaleMessages('app', uni.getLocale())

    // #ifndef MP
    language.loadAllLocaleMessages('addon', uni.getLocale())
    // #endif

    // 校验是否需要登录
    checkNeedLogin(launch)

    loadShare()

    // 添加会员访问日志
    if (getToken()) memberLog({ route: launch.path, params: JSON.stringify(launch.query || {}), pre_route: '' })
}


// 加载分享
const loadShare = () => {
    const { setShare } = useShare()
    // 分享其它页面时，需要设置当前页面为白名单
    const shareWhiteList = [
        'addon/cms/pages/detail',
        'addon/seckill/pages/goods/detail',
        'addon/shop/pages/goods/detail',
        'addon/shop/pages/point/detail',
        'addon/shop_fenxiao/pages/promote_code',
        'addon/shop_fenxiao/pages/goods',
        'addon/shop_fenxiao/pages/zone',
        'addon/shop_giftcard/pages/detail',
        'addon/shop_giftcard/pages/give',
        'app/pages/index/diy',
        'app/pages/index/diy_form',
        'app/pages/friendspay/share',
        'app/pages/friendspay/money'
    ]
    if (currRoute()) {
        if (!shareWhiteList.includes(currRoute() || '')) setShare()
    }
}
