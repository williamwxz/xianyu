import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'

test('wx-privacy-popup uses v-show, scrollable full terms, coupled phone open-type, open(), 112 split, idempotent agree, and clears consent on reject', () => {
  const src = fs.readFileSync(path.resolve('src/components/wx-privacy-popup/wx-privacy-popup.vue'), 'utf8')
  assert.match(src, /v-show="showPop"/, 'must keep node mounted via v-show so bindgetphonenumber callback is never lost')
  assert.match(src, /<scroll-view[^>]*scroll-y/, 'must render scrollable privacy policy body')
  assert.match(src, /open-type="getPhoneNumber\|agreePrivacyAuthorization"/, 'must couple phone & privacy open-type')
  assert.match(src, /@agreeprivacyauthorization="handleAgreeForPhone"/)
  assert.match(src, /@getphonenumber="handlePhoneResult"/)
  assert.match(src, /@tap="onAgreeTap"[\s\S]*?@agreeprivacyauthorization="handleAgreeOnly"/, 'generic agree button must support fallback tap when WeChat already considers privacy authorized')
  assert.match(src, /isPrivacyUndeclaredDetail\(detail\)/, 'must handle errno 112 without looping sheet')
  assert.match(src, /defineExpose\(\{[\s\S]*\bopen\b[\s\S]*\bopenForPhone\b/, 'must expose open() and openForPhone()')
  assert.match(src, /const handleDisagree[\s\S]*?clearPrivacyAccepted\(\)/, 'disagree must clear local consent so popup shows again next time')
  assert.doesNotMatch(src, /uni\.showModal/, 'disagree should close cleanly without intrusive extra modal')
})

test('privacyConsent splits errno 112 / not-declared from 104, routes listener by active page, and requires explicit local consent', () => {
  const src = fs.readFileSync(path.resolve('src/utils/privacyConsent.ts'), 'utf8')
  assert.match(src, /export function isPrivacyUndeclaredDetail/)
  assert.match(src, /not\\s\+declared/)
  assert.match(src, /if \(!target\) \{[\s\S]*?resolve\(\{ event: 'disagree' \}\)/, 'must not hang when no popup is mounted on visible page')
  assert.match(src, /export function copyWithPrivacy/)
  assert.match(src, /export function syncWeappPrivacyAfterNativeConsent/)
  assert.match(src, /if \(!isPrivacyAcceptedLocally\(\)\) \{\s*cb\(true\)/)
  const home = fs.readFileSync(path.resolve('src/addon/baijia_tools/pages/home/index.vue'), 'utf8')
  assert.match(home, /syncWeappPrivacyAfterNativeConsent\(privacyNeededBefore\)/)
})

test('sign_in.vue uses Moonvy local assets, per-month bucketed state, error retry, and fixes legacy calendar bugs', () => {
  const src = fs.readFileSync(path.resolve('src/app/pages/member/sign_in.vue'), 'utf8')
  assert.match(src, /\/app\/pages\/member\/static\/signin-hero\.png/)
  assert.match(src, /\/app\/pages\/member\/static\/signin-star\.png/)
  assert.match(src, /signedByMonth/, 'must store signed dates per month to prevent concurrent overwrite race')
  assert.match(src, /monthReqVer/, 'must version per-month requests to drop stale responses')
  assert.match(src, /loadError/, 'must render retry state instead of blank page on config failure')
  assert.match(src, /Array\.isArray\(data\?\.days\)/, 'must read res.data.days array instead of res.data.length')
  assert.match(src, /rawDow === 0 \? 7 : rawDow/, 'must map Sunday 0 -> 7 for Mon..Sun grid')
  assert.doesNotMatch(src, /new Date\(`\$\{/, 'must avoid UTC YYYY-MM-DD Date parsing')
  assert.doesNotMatch(src, /\binset\s*:/, 'must avoid inset shorthand for iOS < 14.5')
  assert.match(src, /buildShareAppPayload\('\/app\/pages\/member\/sign_in'\)/)
})
