// Growth bar for the 我的 page, from niucloud's member/level list
// (each level: { level_id, level_name, growth, level_benefits }).

// currentId = member.member_level (the level niucloud actually assigned).
const formatLevelName = (name) =>
  String(name || '')
    .replace(/^(?:lv|vip)[.\s_-]*(\d+)\s*/i, '$1级 ')
    .replace(/\bvip\s*会员/gi, '会员')
    .replace(/\bvip\b/gi, '会员')
    .trim()

export function levelProgress(levels, growth, currentId) {
  const list = (levels || []).filter((l) => l && l.level_name).slice().sort((a, b) => Number(a.growth || 0) - Number(b.growth || 0))
  const g = Math.max(0, Number(growth) || 0)
  if (!list.length) return null
  let i = list.findIndex((l) => currentId !== undefined && currentId !== null && String(l.level_id) === String(currentId))
  if (i < 0) {
    // No assigned level: highest threshold reached, or -1 if not even the first.
    i = -1
    for (let k = 0; k < list.length; k++) if (g >= Number(list[k].growth || 0)) i = k
  }
  const next = list[i + 1] || null
  let percent = 100
  if (i < 0) percent = 0
  else if (list.length > 1 && next) {
    const from = Number(list[i].growth || 0)
    const span = Number(next.growth) - from
    const part = span > 0 ? Math.min(1, Math.max(0, (g - from) / span)) : 0
    percent = (i + part) * 100 / (list.length - 1)
  }
  return {
    nodes: list.map((l, k) => ({ id: l.level_id, name: formatLevelName(l.level_name), reached: k <= i, current: k === i, left: list.length > 1 ? k * 100 / (list.length - 1) : 0 })),
    percent,
    growth: g,
    next: next ? { name: formatLevelName(next.level_name), gap: Math.max(0, Number(next.growth) - g) } : null
  }
}

// niucloud's MemberLevelService pads every level up to 4 perks with these
// placeholder keys (专属客服 / 专属徽章 / ...); only show what the admin configured.
const FILLER_KEYS = ['benefits_one', 'benefits_two', 'benefits_three', 'benefits_four']

// Admin-configured perks of a level: [{ title, icon }].
export function levelPerks(level) {
  if (!level || !level.level_benefits) return []
  return Object.entries(level.level_benefits)
    .filter(([key]) => !FILLER_KEYS.includes(key))
    .map(([, b]) => b && b.content)
    .filter((c) => c && c.title)
    .map((c) => ({ title: c.title, icon: c.icon || '' }))
}

export const RABBIT_TIERS = [
  { id: 1, title: '1级 干饭萌新', minGrowth: 0, img: '/addon/baijia_tools/static/design/rabbits/lv1.png' },
  { id: 2, title: '2级 薅毛学徒', minGrowth: 500, img: '/addon/baijia_tools/static/design/rabbits/lv2.png' },
  { id: 3, title: '3级 折扣猎人', minGrowth: 1500, img: '/addon/baijia_tools/static/design/rabbits/lv3.png' },
  { id: 4, title: '4级 省钱卷王', minGrowth: 5000, img: '/addon/baijia_tools/static/design/rabbits/lv4.png' },
  { id: 5, title: '隐藏 钱包守护神', minGrowth: 15000, img: '/addon/baijia_tools/static/design/rabbits/lv5.png' }
]

export function rabbitTierIndex(growth) {
  const g = Math.max(0, Number(growth) || 0)
  let idx = 0
  for (let i = 0; i < RABBIT_TIERS.length; i++) {
    if (g >= RABBIT_TIERS[i].minGrowth) idx = i
  }
  return idx
}

export function milkTeaCups(savedAmount, unitPrice = 16.5) {
  const n = Math.max(0, Number(savedAmount) || 0)
  if (n <= 0 || unitPrice <= 0) return 0
  return Math.max(1, Math.round(n / unitPrice))
}

// Older summary responses may only contain the individual yuan amounts.
export function savingsTotal(data) {
  if (!data || [data.total_saved, data.credited, data.pending, data.native_saved].every(v => v == null)) return null
  const total = Number(data.total_saved ?? (Number(data.credited ?? 0) + Number(data.pending ?? 0) + Number(data.native_saved ?? 0)))
  if (!Number.isFinite(total) || (total === 0 && Number(data.unpriced_order_count) > 0)) return null
  return total
}
