import test from 'node:test'
import assert from 'node:assert/strict'
import { parseShopEntry, parseInviteMid, enterShop, shopEntry, withShop } from '../uni-app/lib/shop-entry.mjs'

test('shop entry comes from a link or a mini program code scene', () => {
  assert.equal(parseShopEntry({ shop: '12' }), '12')
  assert.equal(parseShopEntry({ scene: encodeURIComponent('shop-7') }), '7')
  assert.equal(parseShopEntry({ scene: encodeURIComponent('mid-3&shop-9') }), '9')
  for (const query of [null, {}, { shop: '0' }, { shop: '-1' }, { shop: '1e3' }, { shop: '1234567890' }, { scene: 'shop-x' }, { mid: '5' }]) {
    assert.equal(parseShopEntry(query), '', JSON.stringify(query))
  }
})

test('the latest shop entry wins and is sent with link conversion', () => {
  assert.deepEqual(withShop({ key: 'a' }), { key: 'a' })
  enterShop({ shop: '4' })
  assert.deepEqual(withShop({ key: 'a' }), { key: 'a', shop: '4' })
  enterShop({ mid: '8' }) // an invite link without a shop keeps the current entry
  assert.equal(shopEntry(), '4')
  enterShop({ scene: encodeURIComponent('shop-6') })
  assert.equal(shopEntry(), '6')
})

test('invite mid comes from query.mid or mini program code scene mid-N', () => {
  assert.equal(parseInviteMid({ mid: '42' }), '42')
  assert.equal(parseInviteMid({ scene: encodeURIComponent('mid-88') }), '88')
  assert.equal(parseInviteMid({ scene: encodeURIComponent('shop-3&mid-99') }), '99')
  for (const query of [null, {}, { mid: '0' }, { mid: '-2' }, { scene: 'shop-7' }, { scene: 'mid-abc' }]) {
    assert.equal(parseInviteMid(query), '', JSON.stringify(query))
  }
})
