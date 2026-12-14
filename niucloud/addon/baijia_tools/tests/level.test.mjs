import test from 'node:test'
import { DEFAULT_AVATAR } from '../uni-app/lib/avatar.mjs'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { levelProgress, levelPerks, RABBIT_TIERS, rabbitTierIndex, milkTeaCups, savingsTotal } from '../uni-app/lib/level.mjs'

const levels = [
  { level_id: 2, level_name: '铜牌', growth: 500 },
  { level_id: 1, level_name: '普通会员', growth: 0 },
  { level_id: 3, level_name: '银牌', growth: 2000 },
  { level_id: 4, level_name: '金牌', growth: 5000 }
]

test('progress sits between the current and next level', () => {
  const p = levelProgress(levels, 10)
  assert.deepEqual(p.nodes.map((n) => n.name), ['普通会员', '铜牌', '银牌', '金牌'])
  assert.equal(p.nodes[0].current, true)
  assert.deepEqual(p.next, { name: '铜牌', gap: 490 })
  assert.equal(p.percent, 2 / 3)
})
test('exact threshold reaches the level; top level is 100%', () => {
  assert.equal(levelProgress(levels, 500).nodes[1].current, true)
  const top = levelProgress(levels, 9999)
  assert.equal(top.percent, 100)
  assert.equal(top.next, null)
})
test('empty or bad input', () => {
  assert.equal(levelProgress([], 10), null)
  assert.equal(levelProgress(null, 10), null)
  assert.equal(levelProgress(levels, 'x').growth, 0)
  assert.equal(levelProgress([{ level_id: 1, level_name: 'A', growth: 0 }], 5).percent, 100)
})
test('assigned level wins; unreached first tier and equal thresholds', () => {
  const tiers = [{ level_id: 1, level_name: 'A', growth: 100 }, { level_id: 2, level_name: 'B', growth: 200 }]
  const p = levelProgress(tiers, 0)
  assert.equal(p.percent, 0)
  assert.equal(p.nodes.some((n) => n.current), false)
  assert.deepEqual(p.next, { name: 'A', gap: 100 })
  const same = [{ level_id: 1, level_name: 'A', growth: 0 }, { level_id: 2, level_name: 'B', growth: 0 }]
  assert.equal(levelProgress(same, 0, 1).nodes[0].current, true)
  assert.equal(levelProgress(same, 0, '2').nodes[1].current, true)
  // assigned below what growth would imply: fill never goes negative or past the next tier
  const q = levelProgress(levels, 3000, 1)
  assert.equal(q.nodes[0].current, true)
  assert.equal(q.percent, 100 / 3)
  assert.deepEqual(q.next, { name: '铜牌', gap: 0 })
})
test('niucloud filler perks are dropped', () => {
  const lvl = { level_benefits: { discount: { content: { title: '9折' } }, benefits_one: { content: { title: '专属客服' } }, benefits_four: { content: { title: '经验累计' } } } }
  assert.deepEqual(levelPerks(lvl), [{ title: '9折', icon: '' }])
})
test('perks come from configured benefits only', () => {
  const lvl = { level_benefits: { discount: { content: { title: '单单多返1元', icon: 'a.png' } }, empty: { content: null }, x: {} } }
  assert.deepEqual(levelPerks(lvl), [{ title: '单单多返1元', icon: 'a.png' }])
  assert.deepEqual(levelPerks(null), [])
})
test('rabbit tiers and milk-tea savings conversion', () => {
  assert.equal(RABBIT_TIERS.length, 5)
  assert.equal(rabbitTierIndex(0), 0)
  assert.equal(rabbitTierIndex(500), 1)
  assert.equal(rabbitTierIndex(1500), 2)
  assert.equal(rabbitTierIndex(5000), 3)
  assert.equal(rabbitTierIndex(20000), 4)
  assert.equal(milkTeaCups(0), 0)
  assert.equal(milkTeaCups(5), 1)
  assert.equal(milkTeaCups(386.5), 23)
  const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../uni-app')
  for (const tier of RABBIT_TIERS) {
    const rel = tier.img.replace(/^\/addon\/baijia_tools\//, '')
    assert.equal(fs.existsSync(path.join(root, rel)), true, `missing ${rel}`)
  }
  assert.equal(fs.existsSync(path.join(root, 'static/design/mine/carrot.png')), true)
  assert.equal(fs.existsSync(path.join(root, 'static/design/mine/milktea.png')), true)
})
test('levelProgress normalizes Lv/LV/VIP English prefixes to Chinese', () => {
  const mixed = [
    { level_id: 1, level_name: 'Lv.1 干饭萌新', growth: 0 },
    { level_id: 2, level_name: 'LV-2 薅毛学徒', growth: 500 },
    { level_id: 3, level_name: 'VIP3 省钱达人', growth: 1500 },
    { level_id: 4, level_name: 'VIP会员', growth: 3000 },
    { level_id: 5, level_name: 'VIP 尊享会员', growth: 5000 }
  ]
  const p = levelProgress(mixed, 100)
  assert.deepEqual(p.nodes.map((n) => n.name), ['1级 干饭萌新', '2级 薅毛学徒', '3级 省钱达人', '会员', '会员 尊享会员'])
  assert.equal(p.next.name, '2级 薅毛学徒')
})

test('Mine fill starts at the first dot and interpolates each growth interval', () => {
  const tiers = RABBIT_TIERS.slice(0, 4).map(t => ({ level_id: t.id, level_name: t.title, growth: t.minGrowth }))
  for (const [growth, segments] of [[0, 0], [43, 0.086], [250, 0.5], [500, 1], [1000, 1.5], [1500, 2], [3250, 2.5], [5000, 3], [9999, 3]]) {
    const p = levelProgress(tiers, growth)
    assert.deepEqual(p.nodes.map(n => n.left), [0, 100 / 3, 200 / 3, 100])
    assert.ok(Math.abs(p.percent - segments * 100 / 3) < 1e-10)
  }
  assert.equal(levelProgress(tiers, 43, 1).next.gap, 457)
})

test('Mine, Profile, Promotion and Team share the Moonvy headshot and resolve member images', () => {
  assert.equal(DEFAULT_AVATAR, '/addon/baijia_tools/static/design/mine/default-avatar.png')
  assert.ok(fs.existsSync(new URL('../uni-app/static/design/mine/default-avatar.png', import.meta.url)))
  for (const page of ['mine/index', 'profile/index', 'promotion/index', 'promotion/team']) {
    const src = fs.readFileSync(new URL(`../uni-app/pages/${page}.vue`, import.meta.url), 'utf8')
    assert.match(src, /import \{[^}]*\bDEFAULT_AVATAR\b[^}]*\} from '..\/..\/lib\/avatar.mjs'/)
    assert.match(src, /img\([^)]+\.headimg\) : DEFAULT_AVATAR/)
  }
})

test('ticket uses yuan totals, preserving real zeros and distinguishing missing data', () => {
  assert.equal(savingsTotal({ total_saved: '6.43', native_saved: 4.66 }), 6.43)
  assert.equal(savingsTotal({ credited: '1.25', pending: '0.52', native_saved: '4.66' }).toFixed(2), '6.43')
  assert.equal(savingsTotal({ total_saved: 0 }), 0)
  assert.equal(savingsTotal({ total_saved: 0, unpriced_order_count: 1 }), null)
  assert.equal(savingsTotal({ total_saved: 12, unpriced_order_count: 1 }), 12)
  assert.equal(savingsTotal({}), null)
  assert.equal(savingsTotal(null), null)
  assert.equal(milkTeaCups(savingsTotal({ total_saved: '33.00' })), 2)
})
