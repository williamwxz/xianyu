// Category icon mapping, price formatting & dining spec localization shared by dining-cart and kfc-cart.
const ICONS = [
  '/addon/baijia_tools/static/design/dining/cat-burger.png',
  '/addon/baijia_tools/static/design/dining/cat-fries.png',
  '/addon/baijia_tools/static/design/dining/cat-combo.png',
  '/addon/baijia_tools/static/design/dining/cat-set.png',
  '/addon/baijia_tools/static/design/dining/cat-duo.png',
]

export function categoryIcon(name, index = 0) {
  const s = String(name || '')
  if (/汉堡|主食|披萨|比萨|卷|鸡肉|牛/.test(s)) return ICONS[0]
  if (/热卖|人气|小食|薯|翅|炸|甜品|点心|爆款|秒杀/.test(s)) return ICONS[1]
  if (/饮|咖|茶|奶|拿铁|美式|果|组合|单人/.test(s)) return ICONS[2]
  if (/套餐|三件|四件|全家|桶|超值|欢享|精选/.test(s)) return ICONS[3]
  if (/双|两|成双|2人|二人|买一/.test(s)) return ICONS[4]
  return ICONS[Math.abs(Number(index) || 0) % ICONS.length]
}

export function formatYuan(fen) {
  return (Math.max(0, Number(fen) || 0) / 100).toFixed(2)
}

export function formatOrigYuan(fen) {
  const n = Math.max(0, Number(fen) || 0) / 100
  return Number.isInteger(n) ? String(n) : n.toFixed(2)
}

// Pre-compiled iOS < 16.4 safe phrase regexes (NO lookbehind).
const DINING_PHRASE_RULES = [
  ['extra large', '超大杯'],
  ['extra shot', '加浓缩'],
  ['blonde espresso', '金烘浓缩'],
  ['light ice', '少冰'],
  ['extra ice', '多冰'],
  ['less ice', '少冰'],
  ['normal ice', '正常冰'],
  ['no ice', '去冰'],
  ['less sweet', '少甜'],
  ['extra sweet', '多甜'],
  ['no sweet', '不加糖'],
  ['no sugar', '不加糖'],
  ['zero sugar', '无糖'],
  ['less sugar', '少糖'],
  ['half sugar', '半糖'],
  ['normal sugar', '标准糖'],
  ['full sugar', '全糖'],
  ['half decaf', '半低因'],
  ['oat milk', '燕麦奶'],
  ['soy milk', '豆奶'],
  ['skim milk', '脱脂奶'],
  ['low fat', '低脂奶'],
  ['whole milk', '全脂奶'],
  ['almond milk', '巴旦木奶'],
  ['coconut milk', '厚椰乳'],
  ['room temp', '常温'],
  ['normal temp', '常温'],
  ['ice cream', '冰淇淋'],
  ['whipped cream', '稀奶油'],
  ['no whip', '去奶油'],
  ['cold foam', '冰奶沫'],
  ['hot only', '仅热饮'],
  ['cold only', '仅冰饮'],
].map(([en, zh]) => ({
  re: new RegExp(`(^|[^A-Za-z])${en.replace(/\s+/g, '[\\s_-]+')}(?![A-Za-z])`, 'gi'),
  zh,
}))

const STANDALONE_SIZE_MAP = {
  s: '小杯',
  m: '中杯',
  l: '大杯',
  xl: '超大杯',
}

const DINING_TOKEN_MAP = {
  short: '小杯',
  tall: '中杯',
  grande: '大杯',
  venti: '超大杯',
  trenta: '特大杯',
  small: '小份',
  medium: '中份',
  large: '大份',
  regular: '常规',
  standard: '标准',
  default: '默认',
  single: '单份',
  double: '双份',
  half: '半份',
  cold: '冰',
  iced: '冰',
  ice: '冰',
  hot: '热',
  warm: '温',
  normal: '正常',
  light: '少',
  less: '少',
  extra: '多',
  no: '无',
  zero: '零',
  sweet: '甜',
  shot: '浓缩',
  blonde: '金烘',
  noice: '去冰',
  lessice: '少冰',
  extraice: '多冰',
  nosugar: '不加糖',
  zerosugar: '无糖',
  unsweetened: '不加糖',
  lesssugar: '少糖',
  halfsugar: '半糖',
  fullsugar: '全糖',
  normalsugar: '标准糖',
  decaf: '低因',
  oat: '燕麦奶',
  oatmilk: '燕麦奶',
  soy: '豆奶',
  soymilk: '豆奶',
  skim: '脱脂奶',
  nonfat: '脱脂奶',
  whole: '全脂奶',
  almond: '巴旦木奶',
  coconut: '厚椰乳',
  espresso: '浓缩',
  vanilla: '香草',
  caramel: '焦糖',
  hazelnut: '榛果',
  mocha: '摩卡',
  matcha: '抹茶',
  latte: '拿铁',
  americano: '美式',
  cappuccino: '卡布奇诺',
  original: '原味',
  classic: '经典',
  hotonly: '仅热饮',
  coldonly: '仅冰饮',
  coldfoam: '冰奶沫',
  nowhip: '去奶油',
}

function dedupeAdjacentWords(text) {
  const tokens = text.split(/\s+/).filter(Boolean)
  const out = []
  for (const t of tokens) {
    if (out[out.length - 1] !== t) out.push(t)
  }
  return out.join(' ')
}

function localizeSegment(seg) {
  const trimmed = seg.trim()
  if (!trimmed) return ''
  const exactSize = STANDALONE_SIZE_MAP[trimmed.toLowerCase()]
  if (exactSize) return exactSize
  return dedupeAdjacentWords(trimmed.replace(/[A-Za-z]+/g, word => DINING_TOKEN_MAP[word.toLowerCase()] || word))
}

/**
 * Translate upstream English dining spec/SKU keys (e.g. Grande_Cold -> 大杯 · 冰)
 * into natural Chinese. Compatible with iOS < 16.4 (no regex lookbehind).
 */
export function localizeDiningText(raw) {
  let s = String(raw ?? '').trim()
  if (!s || !/[A-Za-z]/.test(s)) return s

  // Split camelCase tokens like NoIce / HotOnly before phrase & token replacement
  s = s.replace(/([a-z])([A-Z])/g, '$1 $2')

  for (const { re, zh } of DINING_PHRASE_RULES) {
    re.lastIndex = 0
    s = s.replace(re, (_, pre) => pre + zh)
  }

  if (/[_|/]/.test(s)) {
    const parts = s
      .split(/\s*[_|/]+\s*/)
      .map(localizeSegment)
      .filter(Boolean)
    const deduped = []
    for (const p of parts) {
      if (deduped[deduped.length - 1] !== p) deduped.push(p)
    }
    return deduped.join(' · ')
  }

  return localizeSegment(s)
}

// In-memory one-shot signal for menu -> brand "change store" return (never persists across restarts).
let pendingReopenBrand = ''
export function markReopenStoreSheet(brand) {
  pendingReopenBrand = String(brand || '')
}
export function consumeReopenStoreSheet(brand) {
  if (!pendingReopenBrand || pendingReopenBrand !== String(brand || '')) return false
  pendingReopenBrand = ''
  return true
}

const CUP_ORDER = ['小杯', '中杯', '大杯', '超大杯', '特大杯']
const TEMP_ORDER = ['冰', '少冰', '去冰', '常温', '温', '温热', '热']
function rankLabel(label, order) {
  const idx = order.indexOf(label)
  return idx >= 0 ? idx : order.length + 1
}

/**
 * Group Starbucks 2D SKU keys (e.g. Grande_Cold / Tall_Hot / Venti_Hot)
 * into separate 杯型 and 温度 spec groups. Attaches `specMap` to each SKU.
 */
export function buildStarbucksSpecGroups(skus, defaultIdx = 0) {
  if (!Array.isArray(skus) || skus.length < 2) return { specGroups: [], defaultSpecs: {} }
  const parsed = skus.map(s => {
    const raw = String(s.rawKey || '').trim()
    const parts = raw.split(/\s*[_|/]+\s*/).filter(Boolean)
    if (parts.length !== 2) return null
    return { cup: localizeDiningText(parts[0]), temp: localizeDiningText(parts[1]) }
  })
  if (parsed.some(p => !p || !p.cup || !p.temp)) return { specGroups: [], defaultSpecs: {} }
  const cupSet = new Set()
  const tempSet = new Set()
  skus.forEach((s, i) => {
    const { cup, temp } = parsed[i]
    s.specMap = { cup, temp }
    cupSet.add(cup)
    tempSet.add(temp)
  })
  const cups = Array.from(cupSet).sort((a, b) => rankLabel(a, CUP_ORDER) - rankLabel(b, CUP_ORDER))
  const temps = Array.from(tempSet).sort((a, b) => rankLabel(a, TEMP_ORDER) - rankLabel(b, TEMP_ORDER))
  const specGroups = [
    { key: 'cup', name: '杯型', options: cups.map(c => ({ code: c, label: c })) },
    { key: 'temp', name: '温度', options: temps.map(t => ({ code: t, label: t })) },
  ]
  const defSku = skus[defaultIdx] || skus[0]
  return { specGroups, defaultSpecs: { ...(defSku?.specMap || {}) } }
}

/**
 * Group Nayuki cartesian SKU specs (杯型 / 甜度 / 温度) into separate spec groups
 * following spuAttrs (type=1) canonical order. Attaches `specMap` to each SKU.
 */
export function buildNayukiSpecGroups(skus, spuAttrs = []) {
  if (!Array.isArray(skus) || !skus.length) return { specGroups: [], defaultSpecs: {}, defaultSkuIdx: 0 }
  const availByKey = new Map()
  const fallbackNames = new Map()
  for (const s of skus) {
    const map = {}
    for (const sp of s.specs || []) {
      const k = String(sp.attrCode || sp.attrName || '').trim()
      const code = String(sp.code || sp.value || '').trim()
      if (!k || !code) continue
      map[k] = code
      if (!availByKey.has(k)) availByKey.set(k, new Map())
      const label = localizeDiningText(sp.value || code)
      if (!availByKey.get(k).has(code)) availByKey.get(k).set(code, label)
      if (!fallbackNames.has(k) && sp.attrName) fallbackNames.set(k, localizeDiningText(sp.attrName))
    }
    s.specMap = map
  }

  const specGroups = []
  const usedKeys = new Set()
  const type1Attrs = (spuAttrs || []).filter(a => Number(a?.type) === 1 && Array.isArray(a.values) && a.values.length)
  for (const a of type1Attrs) {
    const k = String(a.attrCode || a.attrName || '').trim()
    const avail = availByKey.get(k)
    if (!k || !avail || !avail.size) continue
    usedKeys.add(k)
    const options = []
    const seen = new Set()
    for (const v of a.values) {
      const code = String(v?.code || v?.value || '').trim()
      if (!code || !avail.has(code) || seen.has(code)) continue
      seen.add(code)
      options.push({ code, label: localizeDiningText(v.value || avail.get(code)), checked: !!Number(v.checked) })
    }
    for (const [code, label] of avail.entries()) {
      if (!seen.has(code)) options.push({ code, label, checked: false })
    }
    if (options.length) {
      specGroups.push({ key: k, name: localizeDiningText(a.attrName || fallbackNames.get(k) || '规格'), options })
    }
  }
  for (const [k, avail] of availByKey.entries()) {
    if (usedKeys.has(k) || !avail.size) continue
    specGroups.push({
      key: k,
      name: fallbackNames.get(k) || '规格',
      options: Array.from(avail.entries()).map(([code, label]) => ({ code, label, checked: false })),
    })
  }
  if (!specGroups.length) return { specGroups: [], defaultSpecs: {}, defaultSkuIdx: 0 }

  const wanted = {}
  for (const g of specGroups) {
    const def = g.options.find(o => o.checked) || g.options[0]
    if (def) wanted[g.key] = def.code
  }
  const { skuIdx, syncedSpecs } = resolveSkuBySpecs(skus, wanted)
  return { specGroups, defaultSpecs: syncedSpecs, defaultSkuIdx: skuIdx }
}

/**
 * Resolve the matching SKU index for a grouped spec selection, auto-snapping
 * secondary dimensions if a sparse combination does not exist.
 */
export function resolveSkuBySpecs(skus, selectedSpecs, changedKey = null, changedCode = null) {
  const next = { ...(selectedSpecs || {}) }
  if (changedKey != null) next[changedKey] = changedCode
  const keys = Object.keys(next)
  const exact = skus.findIndex(s => s.specMap && keys.every(k => s.specMap[k] === next[k]))
  if (exact >= 0) return { skuIdx: exact, syncedSpecs: { ...skus[exact].specMap } }

  let bestIdx = 0
  let bestScore = -1
  skus.forEach((s, idx) => {
    if (!s.specMap) return
    if (changedKey != null && s.specMap[changedKey] !== changedCode) return
    let score = 0
    for (const k of keys) if (s.specMap[k] === next[k]) score += 1
    if (score > bestScore) {
      bestScore = score
      bestIdx = idx
    }
  })
  return { skuIdx: bestIdx, syncedSpecs: { ...(skus[bestIdx]?.specMap || next) } }
}

function validCoord(val, min, max) {
  const n = Number(val)
  if (!Number.isFinite(n) || n === 0 || n < min || n > max) return null
  return n
}

export function distanceMeters(lat1, lng1, lat2, lng2) {
  const aLat = validCoord(lat1, -90, 90)
  const aLng = validCoord(lng1, -180, 180)
  const bLat = validCoord(lat2, -90, 90)
  const bLng = validCoord(lng2, -180, 180)
  if (aLat === null || aLng === null || bLat === null || bLng === null) return null
  const rad = Math.PI / 180
  const dLat = (bLat - aLat) * rad
  const dLng = (bLng - aLng) * rad
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(aLat * rad) * Math.cos(bLat * rad) * Math.sin(dLng / 2) ** 2
  return Math.round(2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(h))))
}

export function formatDistance(meters) {
  const m = Number(meters)
  if (!Number.isFinite(m) || m < 0) return ''
  if (m < 1000) return `${Math.max(1, Math.round(m))}m`
  const km = m / 1000
  return km >= 100 ? `${km.toFixed(1)}km` : `${km.toFixed(2)}km`
}

/**
 * Default restaurant sorting: open stores closest-first, followed by closed
 * stores closest-first; stores missing coordinates fall to the end of their group.
 */
export function sortStoresByDistance(stores, userLoc) {
  if (!Array.isArray(stores) || !stores.length) return []
  const uLat = validCoord(userLoc?.latitude ?? userLoc?.lat, -90, 90)
  const uLng = validCoord(userLoc?.longitude ?? userLoc?.lng, -180, 180)
  const enriched = stores.map((s, idx) => {
    let dm = null
    if (uLat !== null && uLng !== null) {
      dm = distanceMeters(uLat, uLng, s?.lat, s?.lng)
    }
    if (dm === null && Number.isFinite(Number(s?.distance_m)) && s?.distance_m !== null && s?.distance_m !== '') {
      dm = Math.max(0, Math.round(Number(s.distance_m)))
    }
    const distance = dm !== null ? formatDistance(dm) : (s?.distance || '')
    return { idx, store: { ...s, distance_m: dm, distance } }
  })
  enriched.sort((a, b) => {
    const openDiff = (b.store.open ? 1 : 0) - (a.store.open ? 1 : 0)
    if (openDiff !== 0) return openDiff
    const da = a.store.distance_m !== null ? a.store.distance_m : Number.POSITIVE_INFINITY
    const db = b.store.distance_m !== null ? b.store.distance_m : Number.POSITIVE_INFINITY
    if (da !== db) return da - db
    return a.idx - b.idx
  })
  return enriched.map(e => e.store)
}
