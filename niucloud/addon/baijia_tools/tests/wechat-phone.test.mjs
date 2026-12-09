import test from 'node:test'
import assert from 'node:assert/strict'
import { explainPhoneError } from '../uni-app/lib/wechat-phone.mjs'

test('triggers privacy popup on errno 104 and privacy errMsg', () => {
  let opened = 0
  let openedPhone = 0
  const popupRef = { value: { proactive: () => { opened++ } } }
  const phonePopupRef = { value: { openForPhone: () => { openedPhone++ }, proactive: () => { opened++ } } }
  assert.match(explainPhoneError({ errno: 104, errMsg: 'getPhoneNumber:fail privacy' }, popupRef), /请先同意隐私/)
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail privacy permission is not authorized' }, phonePopupRef), /请先同意隐私/)
  assert.equal(opened, 1)
  assert.equal(openedPhone, 1)
})

test('does NOT reopen privacy popup on errno 112 (undeclared scope in MP admin)', () => {
  let openedPhone = 0
  const phonePopupRef = { value: { openForPhone: () => { openedPhone++ } } }
  const msgNoManual = explainPhoneError({ errno: 112, errMsg: 'getPhoneNumber:fail privacy' }, phonePopupRef, false)
  const msgManual = explainPhoneError({ errno: 112 }, phonePopupRef, true)
  assert.equal(openedPhone, 0, 'errno 112 must not loop opening privacy popup')
  assert.match(msgNoManual, /112/)
  assert.match(msgNoManual, /手机号/)
  assert.doesNotMatch(msgNoManual, /手动输入/)
  assert.match(msgManual, /112/)
  assert.match(msgManual, /手动输入/)
})

test('reports clear feedback for cancel, quota, permission, and missing code', () => {
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail user deny' }, null, false), /已取消获取手机号/)
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail user deny' }, null, true), /手动输入/)
  assert.match(explainPhoneError({ errno: 1400001 }, null, true), /额度不足/)
  assert.match(explainPhoneError({ errno: 102, errMsg: 'getPhoneNumber:fail no permission' }, null, false), /权限/)
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail backend err' }, null, false), /backend err/)
  assert.equal(explainPhoneError({ errMsg: 'getPhoneNumber:ok', code: 'abc123' }), '')
})
