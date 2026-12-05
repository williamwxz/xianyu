// Partner shop entry for the current app visit. Set when the customer opens a shop's link
// (?shop=ID) or mini program code (scene shop-ID); a later entry from another shop replaces it,
// and a cold start clears it. Link conversion sends it so each order records its own shop.
let current = ''

function parseSceneParam(query, paramName) {
  if (!query) return ''
  let val = query[paramName]
  if (val === undefined && query.scene) {
    for (const part of decodeURIComponent(String(query.scene)).split('&')) {
      const [key, value] = part.split('-')
      if (key === paramName) val = value
    }
  }
  return /^[1-9]\d{0,8}$/.test(String(val ?? '')) ? String(val) : ''
}

export function parseShopEntry(query) {
  return parseSceneParam(query, 'shop')
}

export function parseInviteMid(query) {
  return parseSceneParam(query, 'mid')
}

export function enterShop(query) {
  const shop = parseShopEntry(query)
  if (shop) current = shop
  return current
}

export function shopEntry() {
  return current
}

export function withShop(params) {
  return current ? { ...params, shop: current } : params
}
