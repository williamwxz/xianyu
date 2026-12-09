import { watch } from 'vue'
import { currRoute } from './common'
import { redirectInterceptor } from './interceptor'
import useConfigStore from "@/stores/config";
import useSystemStore from '@/stores/system'
import { buildShareAppPayload, buildShareTimelinePayload } from '@/utils/shareConfig'

export default {
    install(vue) {
        vue.mixin({
            data() {
                return {
                    query: {},
                    hasRedirected: false,
                    lastPath: '',
                    lastQuery: ''
                }
            },
            onLoad: (data: object) => {
                const route = currRoute() || ''

                this.query = data

                useSystemStore().$patch((state) => {
                    state.currRoute = route
                })
            },
            onShow: () => {
                const route = currRoute() || ''

                useSystemStore().$patch((state) => {
                    state.currRoute = route
                })

                let loginBack = uni.getStorageSync('loginBack');
                if (loginBack && loginBack.url == '/' + route) {
                    this.query = loginBack.param
                }

                if (!this.hasRedirected || this.lastPath !== route || JSON.stringify(this.lastQuery) !== JSON.stringify(this.query)) {
                    redirectInterceptor({
                        path: route,
                        query: this.query
                    })
                    // 更新状态，表示已经调用过
                    this.hasRedirected = true;
                    this.lastPath = route;
                    this.lastQuery = { ...this.query };
                }
                
            },
            onShareAppMessage() {
                // #ifdef MP
                const sys = useSystemStore()
                if (sys.shareCallback) sys.shareCallback()
                return buildShareAppPayload()
                // #endif
            },
            onShareTimeline() {
                // #ifdef MP
                const sys = useSystemStore()
                if (sys.shareCallback) sys.shareCallback()
                return buildShareTimelinePayload()
                // #endif
            },
            methods: {
                themeColor() {
                    const configStore = useConfigStore()
                    return configStore.getThemeColor();
                }
            },
            onReady(){
                const systemStore = useSystemStore()
                // #ifdef APP-PLUS
                watch(() => systemStore.versionInfo, () => {
                    const newVersion = useSystemStore().versionInfo
                    if (newVersion) {
                        const lock = uni.getStorageSync('update_version_close_lock') || {}
                        if (!lock[ newVersion.version_code ] || newVersion.is_forced_upgrade) useSystemStore().showUpdateVersion()
                    }
                }, { immediate: true })
                // #endif
            }
        });
    },
};
