import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'

test('config store getThemeColor() does not mutate reactive themeColor during render', () => {
  const src = fs.readFileSync(path.resolve('src/stores/config.ts'), 'utf8')
  const start = src.indexOf('getThemeColor()')
  assert.ok(start > -1, 'getThemeColor() exists')
  const body = src.slice(start)
  assert.doesNotMatch(body, /this\.themeColor\s*=/, 'getThemeColor must stay read-only to prevent Vue 3 infinite render loops')
})

test('dining order QR generation passes Uint8Array byte mode without relying on TextEncoder', () => {
  const src = fs.readFileSync(path.resolve('src/addon/baijia_tools/pages/dining/order.vue'), 'utf8')
  assert.match(src, /QRCode\.create\(\[\{\s*data:\s*utf8Bytes\(String\(code\)\),\s*mode:\s*'byte'\s*\}\]/, 'must pass Uint8Array byte segment')
})
