// Pure helpers for extracting invitee referrer IDs (from query params or WeChat scene)
// and ensuring shared Mini Program paths always carry the current sharer's own mid.

const VALID_ID = /^[1-9]\d{0,8}$/

export function normalizeMemberId(val) {
  if (val === null || val === undefined) return ''
  const s = String(val).trim()
  return VALID_ID.test(s) ? s : ''
}

function safeDecode(raw) {
  let s = String(raw || '')
  for (let i = 0; i < 2; i++) {
    try {
      const dec = decodeURIComponent(s)
      if (dec === s) break
      s = dec
    } catch {
      break
    }
  }
  return s
}

/**
 * Extract a positive numeric inviter member_id from:
 * - a raw number/string ("2", 2)
 * - a query object ({ mid: "2" }, { pid: "2" }, { scene: "mid-2" }, { scene: "shop-5&mid-2" })
 * - a scene string ("mid-2", "mid=2", "mid%3D2", "pid-2")
 */
export function extractInviteMid(input) {
  if (input === null || input === undefined) return ''
  if (typeof input === 'number') return normalizeMemberId(input)
  if (typeof input === 'string') {
    const direct = normalizeMemberId(input)
    if (direct) return direct
    const decoded = safeDecode(input)
    for (const part of decoded.split('&')) {
      const m = part.trim().match(/^(?:mid|pid)[-:=]([1-9]\d{0,8})$/i)
      if (m) return m[1]
    }
    return ''
  }
  if (typeof input === 'object') {
    const fromMid = normalizeMemberId(input.mid)
    if (fromMid) return fromMid
    const fromPid = normalizeMemberId(input.pid)
    if (fromPid) return fromPid
    if (input.scene !== undefined && input.scene !== null && input.scene !== '') {
      return extractInviteMid(String(input.scene))
    }
    if (input.query && typeof input.query === 'object') {
      return extractInviteMid(input.query)
    }
  }
  return ''
}

/**
 * Ensure a Mini Program share path carries the current sharer's own mid (overwriting any
 * upstream sharer's mid) and removes stale scene/pid parameters that could leak another referrer.
 */
export function applyShareMidToPath(path, mid) {
  const cleanMid = normalizeMemberId(mid)
  const raw = String(path || '/addon/baijia_tools/pages/home/index')
  const qIdx = raw.indexOf('?')
  const base = qIdx >= 0 ? raw.slice(0, qIdx) : raw
  const query = qIdx >= 0 ? raw.slice(qIdx + 1) : ''
  const nextQuery = applyShareMidToQuery(query, cleanMid)
  return nextQuery ? `${base}?${nextQuery}` : base
}

/**
 * Ensure a Mini Program timeline query string carries the current sharer's own mid
 * and removes stale scene/pid parameters.
 */
export function applyShareMidToQuery(queryStr, mid) {
  const cleanMid = normalizeMemberId(mid)
  const pairs = []
  let hasMid = false
  for (const part of String(queryStr || '').split('&')) {
    if (!part) continue
    const eq = part.indexOf('=')
    const key = (eq >= 0 ? part.slice(0, eq) : part).trim()
    const val = eq >= 0 ? part.slice(eq + 1) : ''
    if (!key) continue
    if (key === 'scene' || key === 'pid') continue
    if (key === 'mid') {
      if (cleanMid) {
        if (!hasMid) {
          pairs.push(`mid=${cleanMid}`)
          hasMid = true
        }
      } else if (val) {
        pairs.push(`mid=${val}`)
        hasMid = true
      }
      continue
    }
    if (val !== '') pairs.push(`${key}=${val}`)
  }
  if (cleanMid && !hasMid) {
    pairs.push(`mid=${cleanMid}`)
  }
  return pairs.join('&')
}
