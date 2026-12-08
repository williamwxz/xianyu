import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync, existsSync } from 'node:fs'
import { productKeyword, SERVICES, HOME_GRID, MORE_GRID, BRANDS, getService, isReady, resolveLink, searchServices, servicePageUrl } from '../uni-app/lib/services.mjs'

test('service ids are unique and grids only reference known services', () => {
  const ids = SERVICES.map((item) => item.id)
  assert.equal(new Set(ids).size, ids.length)
  for (const id of [...HOME_GRID, ...MORE_GRID, ...BRANDS]) assert.ok(getService(id), id)
  assert.equal(BRANDS.length, 10)
  assert.equal(HOME_GRID.length, 10)
  assert.equal(MORE_GRID.length, 0)
})
test('every jtk key used by the app exists in the server-side mapping', () => {
  const dict = readFileSync(new URL('../app/dict/JtkActDict.php', import.meta.url), 'utf8')
  for (const item of SERVICES.filter((s) => s.jtk)) assert.ok(dict.includes(`'${item.jtk}' =>`), item.jtk)
})
test('static launch config is validated', () => {
  assert.equal(isReady({ launch: { type: 'miniProgram', appId: 'wx123' } }), true)
  assert.equal(isReady({ launch: { type: 'webview', url: '' } }), false)
  assert.equal(isReady({ launch: { type: 'unknown', url: 'x' } }), false)
  assert.equal(isReady(null), false)
})
test('link results prefer the mini program, then h5', () => {
  const both = { weapp: { app_id: 'wxabc', page_path: '/p?a=1' }, h5: 'https://s.example/x' }
  assert.deepEqual(resolveLink(both, true), { type: 'miniProgram', appId: 'wxabc', path: '/p?a=1' })
  assert.deepEqual(resolveLink(both, false), { type: 'redirect', url: 'https://s.example/x' })
  assert.deepEqual(resolveLink({ weapp: null, h5: 'https://s.example/y' }, true), { type: 'copy', url: 'https://s.example/y' })
  assert.equal(resolveLink({ weapp: null, h5: '' }, true), null)
  assert.equal(resolveLink(null, true), null)
})
test('search matches names and slogans, ignores blank input', () => {
  assert.deepEqual(searchServices('电影').map((item) => item.id), ['movie'])
  assert.ok(searchServices('团购').some((item) => item.id === 'daodian'))
  assert.deepEqual(searchServices('   '), [])
  assert.equal(getService('nope'), null)
})
test('service page url is encoded and every new page is registered', () => {
  assert.equal(servicePageUrl('a b'), '/addon/baijia_tools/pages/service/index?id=a%20b')
  const pages = readFileSync(new URL('../package/uni-app-pages.php', import.meta.url), 'utf8')
  for (const page of ['home', 'map', 'mine', 'service', 'orders', 'catalog', 'promotion']) assert.ok(pages.includes(`pages/${page}/index`), page)
})
test('designed icons referenced by services exist', () => {
  for (const item of SERVICES.filter((s) => s.img)) assert.ok(existsSync(new URL(`../uni-app/static/design/${item.img}`, import.meta.url)), item.img)
  for (const id of HOME_GRID) assert.ok(getService(id).img, id)
})

test('brand pickup and movie entries stay inside the app', () => {
  for (const id of ['kfc', 'mcdonalds', 'starbucks', 'nayuki', 'pizzahut']) {
    assert.ok(!getService(id).jtk, id)
    assert.deepEqual(getService(id).launch, { type: 'page', url: '/addon/baijia_tools/pages/dining/brand?brand=' + id })
  }
  for (const id of ['luckin', 'cotti', 'heytea', 'burgerking', 'pagoda']) {
    assert.ok(!getService(id).jtk, id)
    assert.deepEqual(getService(id).launch, { type: 'page', url: '/addon/baijia_tools/pages/dining/brand?brand=' + id })
    assert.equal(getService(id).comingSoon, true, id)
  }
  assert.ok(!getService('movie').jtk)
  const pages = readFileSync(new URL('../package/uni-app-pages.php', import.meta.url), 'utf8')
  for (const page of ['brand', 'index', 'menu']) assert.ok(pages.includes('pages/dining/' + page))
})
test('conversational search extracts a product or brand', () => {
  assert.equal(productKeyword('附近有没有火锅'), '火锅')
  assert.equal(productKeyword('想点KFC'), '肯德基')
  assert.equal(productKeyword('附近的'), '附近的')
  assert.equal(productKeyword('星巴克拿铁'), '星巴克拿铁')
  assert.equal(productKeyword('想点KFC蛋挞'), '肯德基蛋挞')
  assert.equal(productKeyword('芝士蛋糕'), '芝士蛋糕')
})

test('natural-language searches retain explicit brands and match local intents', () => {
  assert.ok(searchServices('周末想去电影院看大片').some(item => item.id === 'movie'))
  assert.ok(searchServices('肯德基早餐蛋挞').some(item => item.id === 'kfc'))
  assert.deepEqual(searchServices('无关字符xyz'), [])
})

import { dailyCopy } from '../uni-app/lib/daily-copy.mjs'
test('home guide rotates across China midnight with two emergency alternatives', () => {
  const start = Date.parse('2026-11-27T15:59:59Z')
  assert.notEqual(dailyCopy(start), dailyCopy(start + 1000))
  const days = Array.from({ length: 7 }, (_, i) => start + i * 86400000)
  assert.equal(new Set(days.map(day => dailyCopy(day))).size, 7)
  assert.equal(new Set(days.map(day => dailyCopy(day, []))).size, 2)
  // Weekdays (Mon-Fri Beijing time) must never show weekend copy
  for (const iso of ['2026-12-07T02:00:00Z', '2026-12-08T02:00:00Z', '2026-12-09T02:00:00Z', '2026-12-10T02:00:00Z', '2026-12-11T02:00:00Z']) {
    assert.ok(!dailyCopy(Date.parse(iso)).includes('周末'), `weekday ${iso} should not say 周末`)
  }
  assert.ok(dailyCopy(Date.parse('2026-12-12T02:00:00Z')).includes('周末'))
  assert.ok(dailyCopy(Date.parse('2026-12-13T02:00:00Z')).includes('周末'))
})
