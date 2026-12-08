// Short consumption-scene daily copy paired with Home weather (`小雪 ｜ 冷到想涮锅`).
// Indexed by Beijing (UTC+8) day-of-week: 0 = Sun, 1 = Mon, ..., 6 = Sat.
// Weekend-specific copy only appears on Saturday and Sunday.
const lines = [
  '周末去探店', // Sun
  '早八喝杯咖', // Mon
  '冷到想涮锅', // Tue
  '下午茶续命', // Wed
  '午饭吃点好', // Thu
  '晚饭先囤券', // Fri
  '周末看大片'  // Sat
]
const backups = ['天天都能省', '先领券再买']

export function dailyCopy(timestamp = Date.now(), options) {
  const bj = new Date(timestamp + 8 * 3600 * 1000)
  const day = Math.floor((timestamp + 8 * 3600 * 1000) / 86400000)
  if (options === undefined) {
    return lines[bj.getUTCDay()]
  }
  const pool = options.length >= 4 ? options : backups
  return pool[(day % pool.length + pool.length) % pool.length]
}
