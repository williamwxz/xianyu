import { defineStore } from 'pinia'
import { getConfig } from '@/app/api/auth'
import { isWeixinBrowser } from "@/utils/common";
import useSystemStore from "@/stores/system";

interface loginConfig {
    is_username: number | boolean,
    is_mobile: number | boolean,
    is_auth_register: number | boolean,
    is_force_access_user_info: number | boolean,
    is_bind_mobile: number | boolean,
    wechat_error: string,
    agreement_show: number | boolean,
    bg_url: string,
    logo: string,
    desc: string
}
interface tabbarConfig {
    backgroundColor: string,
    textColor: string,
    textHoverColor: string,
    list: AnyObject[]
}
interface Config {
    login: loginConfig,
    tabbarList: any,
    tabbar: tabbarConfig | null,
    addon: String,
    themeColor: any
}

export const MOONVY_THEME_OVERRIDES: Record<string, string> = {
    '--primary-color': '#202120',
    '--primary-color-dark': '#141514',
    '--primary-color-disabled': '#c6c8c2',
    '--primary-color-light': '#f3fcd9',
    '--primary-color-light2': '#f9fde9',
    '--primary-help-color2': '#202120',
    '--page-bg-color': '#f7f8f7',
}

export function applyMoonvyTheme(raw: any): Record<string, string> {
    const base = raw && typeof raw === 'object' ? { ...raw } : {}
    return { ...base, ...MOONVY_THEME_OVERRIDES }
}

const useConfigStore = defineStore('config', {
    state: (): Config => {
        return {
            login: {
                is_username: 0,
                is_mobile: 0,
                is_auth_register: 0,
                is_force_access_user_info: 0,
                is_bind_mobile: 0,
                wechat_error: '',
                agreement_show: 0,
                bg_url: '',
                logo: '',
                desc: ''
            },
            tabbarList: {},
            tabbar: null,
            addon: '',
            themeColor: { ...MOONVY_THEME_OVERRIDES }
        }
    },
    actions: {
        async getLoginConfig() {
            let url = '';
            // #ifdef H5
            if (isWeixinBrowser()) {
                const systemStore = useSystemStore()
                url = systemStore.systemInfo.platform == 'ios' ? uni.getStorageSync('initUrl') : location.href
            }
            // #endif
            await getConfig({ url }).then((res: any) => {
                this.login.is_username = res.data.is_username
                this.login.is_mobile = res.data.is_mobile
                this.login.is_auth_register = parseInt(res.data.is_auth_register)
                this.login.is_force_access_user_info = parseInt(res.data.is_force_access_user_info)
                this.login.is_bind_mobile = parseInt(res.data.is_bind_mobile)
                this.login.agreement_show = parseInt(res.data.agreement_show)
                this.login.bg_url = res.data.bg_url // 背景图
                this.login.logo = res.data.logo //logo
                this.login.desc = res.data.desc // 描述
            })
        },
        // 获取主色调（纯读取、禁止在渲染期间修改 reactive 状态，避免 Vue 3 无限重渲染白屏）
        getThemeColor() {
            let raw: any = this.themeColor;
            if (!raw || typeof raw !== 'object') {
                const themeColorStorage = uni.getStorageSync('current_theme_color');
                if (themeColorStorage) {
                    try {
                        raw = JSON.parse(themeColorStorage);
                    } catch {
                        raw = {};
                    }
                }
            }
            const merged = applyMoonvyTheme(raw);
            let style = '';
            for (let k in merged) {
                style += `${ k }:${ merged[k] };`;
            }
            return style;
        }
    }
})

export default useConfigStore
