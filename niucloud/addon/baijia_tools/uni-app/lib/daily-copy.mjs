// Consumption-scene daily copy for the Home header.
const lines = [
  '早八来杯瑞幸/星巴克，下单先省一笔',
  '午饭吃点好的，肯德基到店自取免排队',
  '下午茶点杯奈雪/喜茶，顺手领大额券',
  '晚饭聚餐先囤美团到店券，吃好不花冤枉钱',
  '周末看场特惠大片，选座立省电影票',
  '汉堡披萨想换口味？必胜客/汉堡王先看价',
  '饭后水果带点回家，百果园/霸王餐天天省'
]
const backups = ['吃喝玩乐先领券，天天都能省一笔', '咖啡餐点影票一站省，打开就能用']
export function dailyCopy(timestamp = Date.now(), options = lines) {
  const day = Math.floor((timestamp + 8 * 3600 * 1000) / 86400000)
  const pool = options.length >= 4 ? options : backups
  return pool[(day % pool.length + pool.length) % pool.length]
}
