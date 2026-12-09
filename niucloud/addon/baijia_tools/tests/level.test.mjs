import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { levelProgress, levelPerks, RABBIT_TIERS, rabbitTierIndex, milkTeaCups } from '../uni-app/lib/level.mjs'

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
  assert.equal(p.percent, Math.round((10 / 500 / 3) * 100))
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
  assert.equal(q.percent, Math.round((1 / 3) * 100))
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
