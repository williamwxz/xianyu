import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'
import { isValidCoords, coordsGridKey, matchCityFromList, shouldApplyGpsCity } from '../uni-app/lib/location.mjs'

const cities = JSON.parse(fs.readFileSync(fileURLToPath(new URL('../uni-app/lib/meituan-cities.json', import.meta.url)), 'utf8'))

test('isValidCoords accepts valid China coordinates and rejects zeros/out-of-range', () => {
  assert.equal(isValidCoords(22.5431, 114.0579), true)
  assert.equal(isValidCoords(0, 0), false)
  assert.equal(isValidCoords(95, 114), false)
  assert.equal(isValidCoords(NaN, 114), false)
})

test('coordsGridKey quantizes nearby coordinates into same bucket', () => {
  assert.equal(coordsGridKey(22.5431, 114.0579), coordsGridKey(22.544, 114.058))
})

test('matchCityFromList resolves by id, exact name, or short name without 市', () => {
  const sz = matchCityFromList(cities, { name: '深圳', province: '广东' })
  assert.ok(sz && sz.name === '深圳市')
  const byId = matchCityFromList(cities, { id: sz.id })
  assert.equal(byId?.id, sz.id)
  const sh = matchCityFromList(cities, { city: '上海市' })
  assert.ok(sh && sh.name === '上海市')
  assert.equal(matchCityFromList(cities, { name: '不存在的城市' }), null)
})

test('shouldApplyGpsCity syncs automatically unless user manually pinned a city', () => {
  assert.equal(shouldApplyGpsCity({ manualPicked: false }), true)
  assert.equal(shouldApplyGpsCity({ manualPicked: true }), false)
  assert.equal(shouldApplyGpsCity({ manualPicked: true, force: true }), true)
})

test('home, checkout, order, and mine pages wire dynamic banner, GPS city sync, and savings/growth UI', () => {
  const read = (rel) => fs.readFileSync(fileURLToPath(new URL(rel, import.meta.url)), 'utf8')
  const home = read('../uni-app/pages/home/index.vue')
  assert.ok(home.includes('baijia_tools/home/banners'), 'home must fetch dynamic banners')
  assert.ok(home.includes('hero-swiper'), 'home must render swiper for multi-banner rotation')
  assert.ok(home.includes('weather-sun.png'), 'home must use Moonvy Weather_Icon')
  assert.ok(home.includes('syncCityFromCoords'), 'home must sync city via backend GPS lookup')
  assert.ok(!home.includes('getAddressByLatlng'), 'home must not depend on unconfigured Tianditu getAddressByLatlng')

  for (const cartPath of ['../uni-app/components/dining-cart.vue', '../uni-app/components/kfc-cart.vue']) {
    const src = read(cartPath)
    assert.ok(src.includes('本单已省'), `${cartPath} must show explicit savings row in summary`)
  }

  const order = read('../uni-app/pages/dining/order.vue')
  assert.ok(order.includes('本单已省'), 'dining order page must display order savings')
  assert.ok(order.includes('成长值奖励'), 'dining order page must display growth reward')
  assert.ok(order.includes('member.getMemberInfo()'), 'dining order page must refresh member store when issued')

  const mine = read('../uni-app/pages/mine/index.vue')
  assert.ok(mine.includes('savingsTotal(res.data)'), 'mine carrot ticket must include native dining/movie savings')
})
