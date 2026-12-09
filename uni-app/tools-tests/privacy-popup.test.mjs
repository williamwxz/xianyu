import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'

test('wx-privacy-popup uses v-show, scrollable full terms, coupled phone open-type, and clears consent on reject', () => {
  const src = fs.readFileSync(path.resolve('src/components/wx-privacy-popup/wx-privacy-popup.vue'), 'utf8')
  assert.match(src, /v-show="showPop"/, 'must keep node mounted via v-show so bindgetphonenumber callback is never lost')
  assert.match(src, /<scroll-view[^>]*scroll-y/, 'must render scrollable privacy policy body')
  assert.match(src, /open-type="getPhoneNumber\|agreePrivacyAuthorization"/, 'must couple phone & privacy open-type')
  assert.match(src, /@agreeprivacyauthorization="handleAgreeForPhone"/)
  assert.match(src, /@getphonenumber="handlePhoneResult"/)
  assert.match(src, /const handleDisagree[\s\S]*?clearPrivacyAccepted\(\)/, 'disagree must clear local consent so popup shows again next time')
  assert.doesNotMatch(src, /uni\.showModal/, 'disagree should close cleanly without intrusive extra modal')
})
