import test from 'node:test'
import assert from 'node:assert/strict'
import { explainPhoneError } from '../uni-app/lib/wechat-phone.mjs'

test('triggers privacy popup on errno 104 / 112 and privacy errMsg', () => {
  let opened = 0
  let openedPhone = 0
  const popupRef = { value: { proactive: () => { opened++ } } }
  const phonePopupRef = { value: { openForPhone: () => { openedPhone++ }, proactive: () => { opened++ } } }
  assert.match(explainPhoneError({ errno: 104, errMsg: 'getPhoneNumber:fail privacy' }, popupRef), /隐私/)
  assert.match(explainPhoneError({ errno: 112 }, phonePopupRef), /隐私/)
  assert.equal(opened, 1)
  assert.equal(openedPhone, 1)
})

test('reports clear feedback for cancel, quota, permission, and missing code', () => {
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail user deny' }, null, false), /已取消获取手机号/)
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail user deny' }, null, true), /手动输入/)
  assert.match(explainPhoneError({ errno: 1400001 }, null, true), /额度不足/)
  assert.match(explainPhoneError({ errno: 102, errMsg: 'getPhoneNumber:fail no permission' }, null, false), /权限/)
  assert.match(explainPhoneError({ errMsg: 'getPhoneNumber:fail backend err' }, null, false), /backend err/)
  assert.equal(explainPhoneError({ errMsg: 'getPhoneNumber:ok', code: 'abc123' }), '')
})
