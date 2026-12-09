// Unified WeChat getPhoneNumber event validation & error feedback.
export function explainPhoneError(detail, privacyPopupRef = null, allowManual = false) {
  const errno = detail?.errno
  const errMsg = String(detail?.errMsg || '')
  if (errno === 112) {
    return allowManual
      ? '小程序后台隐私指引尚未声明「手机号」权限（错误码 112），请在公众平台补充后生效，可先手动输入'
      : '小程序后台隐私指引尚未声明「手机号」权限（错误码 112），请在公众平台补充后生效'
  }
  if (errno === 104 || errMsg.includes('privacy')) {
    if (privacyPopupRef?.value?.openForPhone) {
      privacyPopupRef.value.openForPhone()
    } else if (privacyPopupRef?.value?.proactive) {
      privacyPopupRef.value.proactive()
    }
    return '请先同意隐私保护指引后再获取手机号'
  }
  if (errMsg.includes('user deny') || errMsg.includes('cancel')) {
    return allowManual ? '已取消，您也可以手动输入手机号' : '已取消获取手机号'
  }
  if (errno === 1400001 || errMsg.includes('quota')) {
    return allowManual ? '微信获取手机号额度不足，请手动输入' : '微信获取手机号额度不足，请联系客服'
  }
  if (errMsg.includes('no permission') || errno === 102) {
    return allowManual ? '当前小程序暂无获取手机号权限，请手动输入' : '当前小程序暂未开通微信手机号权限'
  }
  if (!detail?.code) {
    const suffix = errMsg && !errMsg.includes('ok') ? `（${errMsg.replace('getPhoneNumber:fail ', '')}）` : ''
    return (allowManual ? '未能获取微信手机号，请手动输入' : '未能获取微信手机号，请重试') + suffix
  }
  return ''
}
