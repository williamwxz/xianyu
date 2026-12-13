import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'
import { extractInviteMid, normalizeMemberId, applyShareMidToPath, applyShareMidToQuery } from '../../../../uni-app/src/utils/referral.mjs'

test('normalizeMemberId accepts positive member IDs and rejects invalid inputs', () => {
  assert.equal(normalizeMemberId(2), '2')
  assert.equal(normalizeMemberId(' 123 '), '123')
  assert.equal(normalizeMemberId('0'), '')
  assert.equal(normalizeMemberId('-5'), '')
  assert.equal(normalizeMemberId('abc'), '')
  assert.equal(normalizeMemberId(null), '')
})

test('extractInviteMid parses query mid, pid, and WeChat QR scene formats', () => {
  assert.equal(extractInviteMid('2'), '2')
  assert.equal(extractInviteMid(15), '15')
  assert.equal(extractInviteMid({ mid: '7' }), '7')
  assert.equal(extractInviteMid({ pid: '8' }), '8')
  assert.equal(extractInviteMid({ scene: 'mid-2' }), '2')
  assert.equal(extractInviteMid({ scene: 'shop-5&mid-42' }), '42')
  assert.equal(extractInviteMid({ scene: encodeURIComponent('mid-99') }), '99')
  assert.equal(extractInviteMid({ scene: encodeURIComponent('mid=77&shop=3') }), '77')
  assert.equal(extractInviteMid({ query: { scene: 'pid-19' } }), '19')
  assert.equal(extractInviteMid({ scene: 'shop-5' }), '')
  assert.equal(extractInviteMid({ mid: '0' }), '')
})

test('applyShareMidToPath overwrites upstream mid and strips stale scene/pid', () => {
  assert.equal(
    applyShareMidToPath('/addon/baijia_tools/pages/home/index', '7'),
    '/addon/baijia_tools/pages/home/index?mid=7'
  )
  // Chain share: B (7) opened A's (2) link -> sharing forwards B's mid=7, not A's mid=2.
  assert.equal(
    applyShareMidToPath('/addon/baijia_tools/pages/home/index?mid=2&shop=5&scene=mid-2&pid=2', '7'),
    '/addon/baijia_tools/pages/home/index?mid=7&shop=5'
  )
  assert.equal(
    applyShareMidToPath('/addon/baijia_tools/pages/dining/brand?brand=kfc&scene=mid-2', '12'),
    '/addon/baijia_tools/pages/dining/brand?brand=kfc&mid=12'
  )
  // When sharer is not logged in, preserve existing mid while still stripping scene.
  assert.equal(
    applyShareMidToPath('/addon/baijia_tools/pages/home/index?mid=2&scene=mid-2', ''),
    '/addon/baijia_tools/pages/home/index?mid=2'
  )
})

test('applyShareMidToQuery overwrites upstream mid and strips scene/pid', () => {
  assert.equal(applyShareMidToQuery('mid=2&brand=kfc&scene=mid-2', '9'), 'mid=9&brand=kfc')
  assert.equal(applyShareMidToQuery('', '9'), 'mid=9')
})

test('app launch, interceptor, member store, and share config wire referral sync end-to-end', () => {
  const read = (rel) => fs.readFileSync(fileURLToPath(new URL(rel, import.meta.url)), 'utf8')
  const appVue = read('../../../../uni-app/src/App.vue')
  assert.ok(appVue.includes('launchInterceptor(data)'), 'App.vue must pass launch data into launchInterceptor')
  assert.ok(appVue.includes('syncPendingReferrer()'), 'App.vue onShow must sync pending referrer for already-logged-in users')

  const interceptor = read('../../../../uni-app/src/utils/interceptor.ts')
  assert.ok(interceptor.includes('saveInviteReferrer(launchOptions?.query || launchOptions)'), 'launchInterceptor must save mid/scene before auto-login')
  assert.ok(interceptor.includes('saveInviteReferrer(route.query)'), 'redirectInterceptor must capture mid/scene on any page')

  const memberStore = read('../../../../uni-app/src/stores/member.ts')
  assert.ok(memberStore.includes('syncPendingReferrer()'), 'member store must bind pending pid after getMemberInfo if pid === 0')

  const shareConfig = read('../../../../uni-app/src/utils/shareConfig.ts')
  assert.ok(shareConfig.includes('applyShareMidToPath'), 'shareConfig must enforce current sharer mid on share paths')
  assert.ok(shareConfig.includes('resolveCurrentMemberId'), 'shareConfig must resolve mid from store and storage')
})
