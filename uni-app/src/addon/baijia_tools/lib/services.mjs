import { inferService } from './search-intent.mjs'
// Service entries. `jtk` = key in the server-side 聚推客 mapping (JtkActDict.php);
// such entries open the partner activity directly. Entries without `jtk` and
// without `launch` show the "即将上线" page.
//   launch: { type: 'miniProgram', appId, path } | { type: 'webview', url } | { type: 'page', url }
// `img` = designed icon under static/design/ (惠省团 design, Moonvy).
export const SERVICES = [
  { id: 'bawangcan', jtk: 'bawangcan', name: '霸王餐', slogan: '下单返现 · 吃好不花钱', icon: '餐', color: '#ff5a2c', colorTo: '#ff9a3c', channel: '聚推客 · 美团霸王餐' },
  { id: 'movie', launch: { type: 'page', url: '/addon/baijia_tools/pages/movie/index' }, channel: '自营电影票', name: '电影票', slogan: '热映影片 · 特惠选座', icon: '影', color: '#ff3d6e', colorTo: '#ff7a9c' },
  { id: 'daodian', launch: { type: 'page', url: '/addon/baijia_tools/pages/catalog/index' }, name: '到店团购', slogan: '吃喝玩乐 · 团购1折起', icon: '团', color: '#13b87a', colorTo: '#46d39c', channel: '美团到店' },
  { id: 'distribution', name: '推广中心', slogan: '邀请好友 · 共享收益', icon: '推', color: '#f0a020', colorTo: '#ffc94d', launch: { type: 'page', url: '/addon/baijia_tools/pages/promotion/index' } },
  { id: 'ai', name: 'AI助手', slogan: '问问附近有什么好吃好玩', icon: 'AI', color: '#202120', colorTo: '#4a4c48', channel: 'AI 助手（开发中）' },
  // 餐饮品牌：肯德基、麦当劳、星巴克、奈雪的茶、必胜客走蚂蚁星球原生点餐；其余 5 个暂标注 Coming Soon（不跳外部小程序）
  { id: 'mcdonalds', brand: true, name: '麦当劳', icon: '麦', img: 'grid/mcdonalds.png', color: '#da291c', colorTo: '#ffc72c', channel: '品牌点餐' },
  { id: 'kfc', channel: '品牌点餐', brand: true, img: 'grid/kfc.png', name: '肯德基', icon: 'K', color: '#e4002b', colorTo: '#ff4d6a', tag: '在线点餐' },
  { id: 'pizzahut', channel: '品牌点餐', brand: true, img: 'grid/pizzahut.png', name: '必胜客', icon: '必', color: '#d0021b', colorTo: '#ff5050' },
  { id: 'starbucks', channel: '品牌点餐', brand: true, img: 'grid/starbucks.png', name: '星巴克', icon: '星', color: '#00704a', colorTo: '#2fa173' },
  { id: 'nayuki', channel: '品牌点餐', brand: true, img: 'grid/nayuki.png', name: '奈雪的茶', icon: '奈', color: '#5aa83c', colorTo: '#8bd06b' },
  { id: 'luckin', comingSoon: true, channel: 'Coming Soon', slogan: 'Coming Soon · 敬请期待', brand: true, img: 'grid/luckin.png', name: '瑞幸咖啡', icon: '瑞', color: '#1a3b8f', colorTo: '#4a6fd0' },
  { id: 'cotti', comingSoon: true, channel: 'Coming Soon', slogan: 'Coming Soon · 敬请期待', brand: true, img: 'grid/cotti.png', name: '库迪咖啡', icon: '库', color: '#8a1538', colorTo: '#c0466c' },
  { id: 'heytea', comingSoon: true, channel: 'Coming Soon', slogan: 'Coming Soon · 敬请期待', brand: true, img: 'grid/heytea.png', name: '喜茶', icon: '喜', color: '#333333', colorTo: '#666666' },
  { id: 'burgerking', comingSoon: true, channel: 'Coming Soon', slogan: 'Coming Soon · 敬请期待', brand: true, img: 'grid/burgerking.png', name: '汉堡王', icon: '汉', color: '#d2691e', colorTo: '#f29b4b' },
  { id: 'pagoda', comingSoon: true, channel: 'Coming Soon', slogan: 'Coming Soon · 敬请期待', brand: true, img: 'grid/pagoda.png', name: '百果园', icon: '果', color: '#4caf50', colorTo: '#81d97f' }
]

for (const service of SERVICES.filter(item => item.brand && !item.jtk && !item.comingSoon)) {
  service.launch = { type: 'page', url: '/addon/baijia_tools/pages/dining/index?brand=' + service.id }
}

// 首页 10 宫格仅保留 10 个核心餐饮品牌
export const HOME_GRID = ['mcdonalds', 'kfc', 'starbucks', 'cotti', 'nayuki', 'pizzahut', 'luckin', 'burgerking', 'heytea', 'pagoda']
export const MORE_GRID = []
export const BRANDS = SERVICES.filter((item) => item.brand).map((item) => item.id)

export function getService(id) {
  return SERVICES.find((item) => item.id === id) || null
}

export function isReady(service) {
  const launch = service && service.launch
  if (!launch) return false
  if (launch.type === 'miniProgram') return Boolean(launch.appId)
  if (launch.type === 'webview' || launch.type === 'page') return Boolean(launch.url)
  return false
}

// Turn a server link result ({ weapp, h5 }) into how this client can open it.
export function resolveLink(link, canOpenMiniProgram) {
  if (!link) return null
  if (canOpenMiniProgram && link.weapp && link.weapp.app_id) return { type: 'miniProgram', appId: link.weapp.app_id, path: link.weapp.page_path || '' }
  if (link.h5) return canOpenMiniProgram ? { type: 'copy', url: link.h5 } : { type: 'redirect', url: link.h5 }
  return null
}

// Keep explicit brands ahead of broad categories in conversational searches.
export function productKeyword(query) {
  const text = String(query || '').trim()
  const words = text.replace(/^(?:帮我找找|帮我找|附近有没有|附近的|想点|我想吃|我想喝|我想看|我想买)/, '').trim() || text
  const alias = SERVICES.find(item => item.brand && words.toLowerCase().includes(item.id))
  if (!alias) return words
  const index = words.toLowerCase().indexOf(alias.id)
  return words.slice(0, index) + alias.name + words.slice(index + alias.id.length)
}

export function searchServices(keyword) {
  const words = String(keyword || '').trim().toLowerCase()
  if (!words) return []
  const matches = SERVICES.filter(item => `${item.name}${item.slogan || ''}`.toLowerCase().includes(words) || words.includes(item.name))
  const inferred = getService(inferService(words))
  if (inferred && !matches.includes(inferred)) matches.push(inferred)
  return matches
}

export function servicePageUrl(id) {
  return `/addon/baijia_tools/pages/service/index?id=${encodeURIComponent(id)}`
}
