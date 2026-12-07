// Short consumption-scene daily copy paired with Home weather (`小雪 ｜ 冷到想涮锅`).
const lines = [
  '冷到想涮锅',
  '早八喝杯咖',
  '午饭吃点好',
  '下午茶续命',
  '晚饭先囤券',
  '周末看大片',
  '饭后买水果'
]
const backups = ['天天都能省', '先领券再买']
export function dailyCopy(timestamp = Date.now(), options = lines) {
  const day = Math.floor((timestamp + 8 * 3600 * 1000) / 86400000)
  const pool = options.length >= 4 ? options : backups
  return pool[(day % pool.length + pool.length) % pool.length]
}
