import { getAgreementInfo } from '@/app/api/system'

export const PRIVACY_ACCEPTED_KEY = 'baijia_privacy_accepted_v1'

export const DEFAULT_PRIVACY_TITLE = '的确省隐私保护指引'

export const FALLBACK_PRIVACY_HTML = [
  '<h3>的确省隐私保护指引</h3>',
  '<p>「的确省」高度重视您的个人信息与隐私保护。本指引旨在向您说明我们在您使用本小程序服务过程中如何收集、使用、存储和保护您的个人信息，以及您享有的相关权利。</p>',
  '<h4>一、我们收集的信息及使用目的</h4>',
  '<p>1. <strong>账号信息</strong>：当您使用微信一键登录时，我们会获取您的微信唯一标识（OpenID），用于创建和识别您的会员账号、保存积分、订单及返利记录。您可在「个人资料」中自愿选择头像与昵称。</p>',
  '<p>2. <strong>手机号码</strong>：仅在您主动点击授权「使用微信手机号」或手动填写时收集，用于餐饮到店自取通知、电影票取票凭证发送、账号安全绑定及售后服务联系。</p>',
  '<p>3. <strong>地理位置信息</strong>：仅在您明确同意授权定位时获取，用于自动定位您所在的城市并为您推荐周边可点餐门店、附近影院及本地团购。您可随时在微信设置中关闭位置授权，或手动切换城市。</p>',
  '<p>4. <strong>订单与交易信息</strong>：在您使用在线点餐、电影选座、优惠领券、积分签到及佣金提现功能时，我们会记录必要的订单号、门店信息、金额及履约状态，用于完成支付、出餐/出票、退款及返利结算。</p>',
  '<h4>二、信息的共享与保护</h4>',
  '<p>1. 我们不会向任何无关第三方出售、出租或披露您的个人信息。</p>',
  '<p>2. 为完成您发起的交易，我们仅会在必要范围内向微信支付及对应餐饮/影票履约服务商传输完成订单所需的最小必要信息（如取餐手机号、所选门店及餐品信息）。</p>',
  '<p>3. 我们采取加密传输（HTTPS）、访问控制及数据最小化等安全措施保护您的信息安全。</p>',
  '<h4>三、您的权利</h4>',
  '<p>1. 您可随时在「我的 → 设置 / 个人资料」中查看、修改个人资料或退出登录。</p>',
  '<p>2. 您可在微信客户端「设置 → 隐私」或小程序右上角「设置」中随时管理或撤回地理位置、手机号等授权。</p>',
  '<p>3. 如您需咨询隐私问题、更正信息或申请注销账号，请通过小程序内「在线客服」联系我们，我们将在核验身份后及时为您处理。</p>',
  '<h4>四、未成年人保护与指引更新</h4>',
  '<p>如您为未成年人，请在监护人陪同与同意下使用本小程序。本指引发生重大更新时，我们将在小程序内向您提示。</p>',
].join('\n')

export function stylePrivacyHtml(raw: string): string {
  const html = (raw || '').trim() || FALLBACK_PRIVACY_HTML
  return html
    .replace(/<h3(\s[^>]*)?>/gi, '<h3 style="font-size:15px;font-weight:700;color:#202120;margin:0 0 8px 0;line-height:1.45;">')
    .replace(/<h4(\s[^>]*)?>/gi, '<h4 style="font-size:13.5px;font-weight:700;color:#202120;margin:12px 0 6px 0;line-height:1.45;">')
    .replace(/<p(\s[^>]*)?>/gi, '<p style="font-size:12.5px;color:#4a4d46;margin:0 0 7px 0;line-height:1.7;">')
    .replace(/<strong(\s[^>]*)?>/gi, '<strong style="color:#202120;font-weight:600;">')
}

export function isPrivacyAcceptedLocally(): boolean {
  try {
    return uni.getStorageSync(PRIVACY_ACCEPTED_KEY) === '1'
  } catch {
    return false
  }
}

export function markPrivacyAccepted(): void {
  try {
    uni.setStorageSync(PRIVACY_ACCEPTED_KEY, '1')
  } catch {}
}

export function clearPrivacyAccepted(): void {
  try {
    uni.removeStorageSync(PRIVACY_ACCEPTED_KEY)
  } catch {}
}

export const PRIVACY_UNDECLARED_PHONE_MSG =
  '小程序后台隐私指引尚未声明「手机号」权限（错误码 112），请在公众平台补充后生效'

export function isPrivacyUndeclaredDetail(detail: any): boolean {
  if (detail?.errno === 112) return true
  const errMsg = String(detail?.errMsg || '')
  return /not\s+declared/i.test(errMsg)
}

export function isPrivacyDeniedDetail(detail: any): boolean {
  if (isPrivacyUndeclaredDetail(detail)) return false
  const errno = detail?.errno
  const errMsg = String(detail?.errMsg || '')
  return errno === 104 || errMsg.includes('privacy')
}

export interface CopyWithPrivacyOptions {
  successMsg?: string
  popupRef?: any
  onNeedPrivacy?: () => void
  onUndeclared?: (text: string) => void
  allowRetry?: boolean
}

/**
 * Copy text to clipboard while handling WeChat __usePrivacyCheck__ errors:
 * - errno 104: clears stale consent, records pending retry callback, opens privacy sheet
 * - errno 112: notifies undeclared clipboard scope (with selectable fallback)
 * - any other failure: surfaces visible toast instead of silent no-op
 */
export function copyWithPrivacy(text: string, options: CopyWithPrivacyOptions = {}): void {
  const value = String(text || '')
  if (!value) return
  const {
    successMsg = '已复制',
    popupRef = null,
    onNeedPrivacy,
    onUndeclared,
    allowRetry = true,
  } = options

  const performCopy = () => {
    uni.setClipboardData({
      data: value,
      success: () => {
        if (successMsg) {
          uni.showToast({ title: successMsg, icon: 'success' })
        }
      },
      fail: (err: any) => {
        if (isPrivacyUndeclaredDetail(err)) {
          if (onUndeclared) {
            onUndeclared(value)
          } else {
            uni.showModal({
              title: '请手动复制',
              content: `${value}\n\n（错误码 112：请在微信公众平台隐私保护指引中补充剪切板权限）`,
              showCancel: false,
              confirmText: '知道了',
            })
          }
          return
        }
        if (isPrivacyDeniedDetail(err)) {
          clearPrivacyAccepted()
          if (allowRetry && popupRef?.value?.open) {
            onNeedPrivacy?.()
            popupRef.value.open()
            return
          }
          uni.showToast({ title: '请先同意隐私保护指引后再复制', icon: 'none' })
          return
        }
        uni.showToast({ title: '复制失败，请重试', icon: 'none' })
      },
    })
  }

  // #ifdef MP-WEIXIN
  if (allowRetry && !isPrivacyAcceptedLocally() && popupRef?.value?.open) {
    onNeedPrivacy?.()
    popupRef.value.open()
    return
  }
  // #endif

  performCopy()
}

export function compareWeappVersion(v1: string, v2: string): number {
  const a = String(v1 || '0').split('.').map(n => parseInt(n, 10) || 0)
  const b = String(v2 || '0').split('.').map(n => parseInt(n, 10) || 0)
  const len = Math.max(a.length, b.length)
  for (let i = 0; i < len; i++) {
    const x = a[i] || 0
    const y = b[i] || 0
    if (x > y) return 1
    if (x < y) return -1
  }
  return 0
}

export function supportsCoupledPhonePrivacy(): boolean {
  // #ifdef MP-WEIXIN
  try {
    const info = typeof wx !== 'undefined' && wx.getAppBaseInfo ? wx.getAppBaseInfo() : uni.getSystemInfoSync()
    if (!info?.SDKVersion) return true
    return compareWeappVersion(info.SDKVersion, '2.32.3') >= 0
  } catch {
    return true
  }
  // #endif
  // #ifndef MP-WEIXIN
  return false
  // #endif
}

/**
 * Query WeChat's wx.getPrivacySetting without clobbering local consent when WeChat
 * already reports needAuthorization: false (e.g., cached client or prior version).
 */
export function queryWeappNeedAuthorization(cb: (need: boolean) => void): void {
  // #ifdef MP-WEIXIN
  try {
    if (typeof wx !== 'undefined' && typeof wx.getPrivacySetting === 'function') {
      wx.getPrivacySetting({
        success(res: any) {
          cb(Boolean(res?.needAuthorization))
        },
        fail() {
          cb(false)
        },
      })
      return
    }
  } catch {}
  // #endif
  cb(false)
}

/**
 * Called after a native WeChat privacy-coupled prompt (such as getLocation) succeeds.
 * Only marks local consent accepted if WeChat's needAuthorization actually transitioned
 * from true -> false during that prompt (meaning the user explicitly checked the native
 * "已阅读并接受小程序隐私保护指引" checkbox).
 */
export function syncWeappPrivacyAfterNativeConsent(wasNeededBefore: boolean): void {
  if (!wasNeededBefore) return
  queryWeappNeedAuthorization((needNow) => {
    if (!needNow) {
      markPrivacyAccepted()
    }
  })
}

/**
 * Returns true if the user must review and accept the privacy sheet before binding phone.
 * Always requires explicit acceptance (either via our privacy sheet or via a verified
 * native location+privacy transition) so wx.getPrivacySetting's cached false never skips
 * the terms sheet. Declining never sets local storage, so the sheet re-prompts next time.
 */
export function checkNeedPrivacyPrompt(cb: (need: boolean) => void): void {
  if (!isPrivacyAcceptedLocally()) {
    cb(true)
    return
  }
  queryWeappNeedAuthorization((need) => {
    if (need) {
      clearPrivacyAccepted()
      cb(true)
    } else {
      cb(false)
    }
  })
}

// Route-aware singleton routing for wx.onNeedPrivacyAuthorization across pages.
type PrivacyHandler = () => void
interface RegisteredPrivacyHandler {
  route: string
  handler: PrivacyHandler
}
interface PendingPrivacyResolve {
  route: string
  resolve: (payload: any) => void
}

const pendingResolves = new Set<PendingPrivacyResolve>()
const handlerStack: RegisteredPrivacyHandler[] = []
let listenerRegistered = false

export function getCurrentPageRoute(): string {
  try {
    const pages = typeof getCurrentPages === 'function' ? getCurrentPages() : []
    const top: any = pages[pages.length - 1]
    return String(top?.route || top?.$page?.fullPath || '').replace(/^\//, '').split('?')[0]
  } catch {
    return ''
  }
}

export function registerPrivacyHandler(handler: PrivacyHandler, route?: string): void {
  const resolvedRoute = route || getCurrentPageRoute()
  const idx = handlerStack.findIndex((item) => item.handler === handler)
  if (idx !== -1) handlerStack.splice(idx, 1)
  handlerStack.push({ route: resolvedRoute, handler })
  // #ifdef MP-WEIXIN
  if (!listenerRegistered && typeof wx !== 'undefined' && typeof wx.onNeedPrivacyAuthorization === 'function') {
    listenerRegistered = true
    try {
      wx.onNeedPrivacyAuthorization((resolve: any) => {
        const topRoute = getCurrentPageRoute()
        let target: RegisteredPrivacyHandler | undefined
        if (topRoute) {
          for (let i = handlerStack.length - 1; i >= 0; i--) {
            if (handlerStack[i].route === topRoute) {
              target = handlerStack[i]
              break
            }
          }
        } else {
          target = handlerStack[handlerStack.length - 1]
        }
        // Never leave WeChat's privacy API hanging when no popup is mounted on the active page.
        if (!target) {
          try {
            resolve({ event: 'disagree' })
          } catch {}
          return
        }
        pendingResolves.add({ route: topRoute, resolve })
        target.handler()
      })
    } catch {
      listenerRegistered = false
    }
  }
  // #endif
}

export function unregisterPrivacyHandler(handler: PrivacyHandler): void {
  const idx = handlerStack.findIndex((item) => item.handler === handler)
  let removedRoute = ''
  if (idx !== -1) {
    removedRoute = handlerStack[idx].route
    handlerStack.splice(idx, 1)
  }
  // Reject any pending resolvers belonging to the unmounted page if no other handler owns it.
  if (removedRoute && !handlerStack.some((item) => item.route === removedRoute)) {
    pendingResolves.forEach((entry) => {
      if (entry.route === removedRoute) {
        try {
          entry.resolve({ event: 'disagree' })
        } catch {}
        pendingResolves.delete(entry)
      }
    })
  }
}

export function resolvePendingPrivacy(event: 'agree' | 'disagree', buttonId = 'agree-btn', route?: string): void {
  const activeRoute = route || getCurrentPageRoute()
  pendingResolves.forEach((entry) => {
    if (!activeRoute || !entry.route || entry.route === activeRoute) {
      try {
        entry.resolve(event === 'agree' ? { event: 'agree', buttonId } : { event: 'disagree' })
      } catch {}
      pendingResolves.delete(entry)
    }
  })
}

let cachedAgreement: { title: string; html: string } | null = null
let inflight: Promise<{ title: string; html: string }> | null = null

export function fetchPrivacyPolicy(): Promise<{ title: string; html: string }> {
  if (cachedAgreement) return Promise.resolve(cachedAgreement)
  if (inflight) return inflight
  inflight = getAgreementInfo('privacy')
    .then((res: any) => {
      const data = res?.data || {}
      const title = String(data.title || '').trim() || DEFAULT_PRIVACY_TITLE
      const html = stylePrivacyHtml(String(data.content || ''))
      cachedAgreement = { title, html }
      return cachedAgreement
    })
    .catch(() => ({
      title: DEFAULT_PRIVACY_TITLE,
      html: stylePrivacyHtml(FALLBACK_PRIVACY_HTML),
    }))
    .finally(() => {
      inflight = null
    })
  return inflight
}
