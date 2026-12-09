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
