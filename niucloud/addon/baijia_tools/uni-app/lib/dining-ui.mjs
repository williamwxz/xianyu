// Category icon mapping & price formatting helpers shared by dining-cart and kfc-cart.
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
