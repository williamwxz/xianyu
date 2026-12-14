import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'
import { categoryIcon, formatYuan, formatOrigYuan, localizeDiningText, markReopenStoreSheet, consumeReopenStoreSheet, buildStarbucksSpecGroups, buildNayukiSpecGroups, resolveSkuBySpecs, distanceMeters, formatDistance, sortStoresByDistance } from '../uni-app/lib/dining-ui.mjs'

test('dining-ui.mjs uses no regex lookbehind (iOS < 16.4 compatibility)', () => {
  const src = fs.readFileSync(fileURLToPath(new URL('../uni-app/lib/dining-ui.mjs', import.meta.url)), 'utf8')
  assert.doesNotMatch(src, /\(\?<[=!]/, 'must not contain regex lookbehind assertions')
})

test('categoryIcon maps dining categories to transparent Moonvy icons', () => {
  assert.match(categoryIcon('热门汉堡', 0), /cat-burger\.png$/)
  assert.match(categoryIcon('人气热卖', 1), /cat-fries\.png$/)
  assert.match(categoryIcon('咖啡饮品', 2), /cat-combo\.png$/)
  assert.match(categoryIcon('超值三件套', 3), /cat-set\.png$/)
  assert.match(categoryIcon('好运成双', 4), /cat-duo\.png$/)
  assert.match(categoryIcon('其他分类', 7), /cat-combo\.png$/)
})

test('price formatters format cents cleanly', () => {
  assert.equal(formatYuan(3335), '33.35')
  assert.equal(formatYuan(0), '0.00')
  assert.equal(formatOrigYuan(4800), '48')
  assert.equal(formatOrigYuan(4850), '48.50')
})

test('localizeDiningText translates English coffee/dining specs cleanly without duplicates', () => {
  assert.equal(localizeDiningText('Grande_Cold'), '大杯 · 冰')
  assert.equal(localizeDiningText('Grande_Hot'), '大杯 · 热')
  assert.equal(localizeDiningText('Tall_Cold'), '中杯 · 冰')
  assert.equal(localizeDiningText('Tall_Hot'), '中杯 · 热')
  assert.equal(localizeDiningText('Venti_Cold'), '超大杯 · 冰')
  assert.equal(localizeDiningText('Venti_Hot'), '超大杯 · 热')
  assert.equal(localizeDiningText('NoIce_HalfSugar_OatMilk'), '去冰 · 半糖 · 燕麦奶')
  assert.equal(localizeDiningText('Light Ice'), '少冰')
  assert.equal(localizeDiningText('Extra Shot'), '加浓缩')
  assert.equal(localizeDiningText('Less Sweet'), '少甜')
  assert.equal(localizeDiningText('Blonde Espresso'), '金烘浓缩')
  assert.equal(localizeDiningText('M'), '中杯')
  assert.equal(localizeDiningText('L'), '大杯')
  assert.equal(localizeDiningText('L_Cold'), '大杯 · 冰')
  assert.equal(localizeDiningText('1L'), '1L')
  assert.equal(localizeDiningText('可乐M杯'), '可乐M杯')
  assert.equal(localizeDiningText('大杯 Grande'), '大杯')
  assert.equal(localizeDiningText('Standard'), '标准')
  assert.equal(localizeDiningText('中杯 · 热'), '中杯 · 热')
})

test('store sheet reopen signal is one-shot and brand-scoped in memory', () => {
  markReopenStoreSheet('starbucks')
  assert.equal(consumeReopenStoreSheet('mcdonalds'), false)
  assert.equal(consumeReopenStoreSheet('starbucks'), true)
  assert.equal(consumeReopenStoreSheet('starbucks'), false)
})

test('kfc-cart auto-fills required combo defaults, scales fixed items by qty, and dining carts use uniform chip widths', () => {
  const kfc = fs.readFileSync(fileURLToPath(new URL('../uni-app/components/kfc-cart.vue', import.meta.url)), 'utf8')
  const dining = fs.readFileSync(fileURLToPath(new URL('../uni-app/components/dining-cart.vue', import.meta.url)), 'utf8')
  const promo = fs.readFileSync(fileURLToPath(new URL('../uni-app/pages/promotion/index.vue', import.meta.url)), 'utf8')
  assert.match(kfc, /function tagRounds/, 'kfc must assign unique _key per round so multiple empty condimentLinkId rounds do not collide')
  assert.match(kfc, /draft\.value\.choices\[g\._key\]/, 'kfc choices must be keyed by unique g._key instead of condimentLinkId')
  assert.match(kfc, /if \(cid\) goods\.condimentItems\.push/, 'kfc must omit empty condimentLinkId display-only rounds from condimentItems payload')
  assert.match(kfc, /if \(cid && \(total < Number/, 'kfc must not block cart on display-only empty condimentLinkId rounds')
  assert.match(kfc, /function selectCat\(cat\) \{\s*vibrate\(\)/, 'kfc category tab switch must vibrate')
  assert.match(kfc, /const detailCache = new Map\(\)/, 'kfc must cache item details for instant reopen')
  assert.match(dining, /function selectCat\(cat\) \{\s*vibrate\(\)/, 'dining category tab switch must vibrate')
  assert.match(dining, /const detailCache = new Map\(\)/, 'dining must cache item details for instant reopen')
  assert.match(dining, /if \(!r\.fixed && \(total < r\.min/, 'dining fixed 已包含 rounds must never block cart')
  assert.match(kfc, /if \(total < min && enabled\.length\)/, 'kfc defaults must auto-fill minItemCount when defaultSelected is omitted')
  assert.match(kfc, /isFixedGroup/, 'kfc must collapse single-option fixed rounds as 已包含')
  assert.match(kfc, /\* draft\.qty/, 'kfc fixed spec quantities must scale with draft.qty')
  assert.match(kfc, /childrenWide/, 'kfc spec chips must use uniform width per group')
  assert.match(dining, /function isWideChipGroup/, 'dining spec chips must use uniform width per group')
  assert.match(dining, /\* draft\.qty/, 'dining fixed spec quantities must scale with draft.qty')
  assert.match(promo, /DEFAULT_AVATAR/, 'promotion page must use the shared default avatar')
  assert.doesNotMatch(promo, /avatar-empty/, 'promotion page must not fall back to text 省 avatar')
})

test('Starbucks and Nayuki SKU matrices group cleanly by dimension and resolve exact SKUs', () => {
  const sbux = [
    { skuId: '1', rawKey: 'Grande_Cold' },
    { skuId: '2', rawKey: 'Grande_Hot' },
    { skuId: '3', rawKey: 'Tall_Cold' },
    { skuId: '4', rawKey: 'Tall_Hot' },
    { skuId: '5', rawKey: 'Venti_Hot' },
  ]
  const sg = buildStarbucksSpecGroups(sbux, 2)
  assert.deepEqual(sg.specGroups.map(g => g.name), ['杯型', '温度'])
  assert.deepEqual(sg.specGroups[0].options.map(o => o.label), ['中杯', '大杯', '超大杯'])
  assert.deepEqual(sg.specGroups[1].options.map(o => o.label), ['冰', '热'])
  assert.deepEqual(sg.defaultSpecs, { cup: '中杯', temp: '冰' })
  // Picking 超大杯 while temp=冰 snaps cleanly to Venti_Hot (sparse matrix)
  const snapped = resolveSkuBySpecs(sbux, sg.defaultSpecs, 'cup', '超大杯')
  assert.equal(snapped.skuIdx, 4)
  assert.deepEqual(snapped.syncedSpecs, { cup: '超大杯', temp: '热' })

  const nayukiSkus = [
    { skuCode: 'S1', specs: [{ attrCode: 'a1', attrName: '杯型', code: 'c1', value: '中杯500ml' }, { attrCode: 'a2', attrName: '甜度', code: 's1', value: '少甜' }, { attrCode: 'a3', attrName: '温度', code: 't1', value: '冰' }] },
    { skuCode: 'S2', specs: [{ attrCode: 'a1', attrName: '杯型', code: 'c1', value: '中杯500ml' }, { attrCode: 'a2', attrName: '甜度', code: 's2', value: '微甜' }, { attrCode: 'a3', attrName: '温度', code: 't2', value: '热' }] },
  ]
  const spuAttrs = [
    { type: 1, attrCode: 'a1', attrName: '杯型', values: [{ code: 'c1', value: '中杯500ml', checked: 1 }] },
    { type: 1, attrCode: 'a2', attrName: '甜度', values: [{ code: 's1', value: '少甜', checked: 1 }, { code: 's2', value: '微甜', checked: 0 }] },
    { type: 1, attrCode: 'a3', attrName: '温度', values: [{ code: 't1', value: '冰', checked: 1 }, { code: 't2', value: '热', checked: 0 }] },
  ]
  const ng = buildNayukiSpecGroups(nayukiSkus, spuAttrs)
  assert.deepEqual(ng.specGroups.map(g => g.name), ['杯型', '甜度', '温度'])
  assert.equal(ng.defaultSkuIdx, 0)
  const picked = resolveSkuBySpecs(nayukiSkus, ng.defaultSpecs, 'a2', 's2')
  assert.equal(picked.skuIdx, 1)
  assert.equal(nayukiSkus[picked.skuIdx].skuCode, 'S2')
})

test('sortStoresByDistance puts open stores closest-first, formats m/km, and keeps closed/missing coords after', () => {
  const user = { latitude: 22.5431, longitude: 114.0579 }
  const dmNear = distanceMeters(user.latitude, user.longitude, 22.545623, 114.059449)
  assert.ok(dmNear > 200 && dmNear < 400)
  assert.equal(formatDistance(322), '322m')
  assert.equal(formatDistance(4030), '4.03km')
  assert.equal(formatDistance(123456), '123.5km')
  const sorted = sortStoresByDistance([
    { id: 'far', open: true, lat: 22.762594, lng: 114.405885 },
    { id: 'closed-near', open: false, lat: 22.5432, lng: 114.0580 },
    { id: 'no-coord', open: true, lat: null, lng: null },
    { id: 'near', open: true, lat: 22.545623, lng: 114.059449 },
    { id: 'mid', open: true, lat: 22.53454, lng: 114.057176 },
  ], user)
  assert.deepEqual(sorted.map(s => s.id), ['near', 'mid', 'far', 'no-coord', 'closed-near'])
  assert.match(sorted[0].distance, /^\d+m$/)
  assert.match(sorted[2].distance, /^\d+\.\d+km$/)
  assert.equal(sorted[3].distance, '')
})
