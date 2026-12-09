import test from 'node:test'
import assert from 'node:assert/strict'
import { categoryIcon, formatYuan, formatOrigYuan, localizeDiningText } from '../uni-app/lib/dining-ui.mjs'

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

test('localizeDiningText translates English coffee/dining specs to Chinese', () => {
  assert.equal(localizeDiningText('Grande_Cold'), '大杯 · 冰')
  assert.equal(localizeDiningText('Grande_Hot'), '大杯 · 热')
  assert.equal(localizeDiningText('Tall_Cold'), '中杯 · 冰')
  assert.equal(localizeDiningText('Tall_Hot'), '中杯 · 热')
  assert.equal(localizeDiningText('Venti_Cold'), '超大杯 · 冰')
  assert.equal(localizeDiningText('Venti_Hot'), '超大杯 · 热')
  assert.equal(localizeDiningText('NoIce_HalfSugar_OatMilk'), '去冰 · 半糖 · 燕麦奶')
  assert.equal(localizeDiningText('Standard'), '标准')
  assert.equal(localizeDiningText('中杯 · 热'), '中杯 · 热')
})
