// Pure helpers for GPS-to-city matching and deciding when GPS should update the default homepage city.
export const DEFAULT_CITY_ID = 'WKV2HMXUEK634WP64CUCUQGM64' // 上海市

export function isValidCoords(lat, lng) {
  const a = Number(lat)
  const b = Number(lng)
  return Number.isFinite(a) && Number.isFinite(b) && a >= -90 && a <= 90 && b >= -180 && b <= 180 && (a !== 0 || b !== 0)
}

export function coordsGridKey(lat, lng) {
  return `${Math.round(Number(lat) / 0.02)}_${Math.round(Number(lng) / 0.02)}`
}

export function matchCityFromList(cityList, resolved) {
  if (!resolved || !Array.isArray(cityList) || !cityList.length) return null
  if (resolved.id) {
    const byId = cityList.find((c) => c && String(c.id) === String(resolved.id))
    if (byId) return byId
  }
  const rawName = String(resolved.name || resolved.city || '').trim()
  if (!rawName) return null
  const norm = (s) => String(s || '').trim().replace(/市$/, '')
  const target = norm(rawName)
  const prov = norm(resolved.province || '')
  return (
    cityList.find((c) => c && norm(c.name) === target && (!prov || norm(c.province) === prov)) ||
    cityList.find((c) => c && norm(c.name) === target) ||
    null
  )
}

/**
 * GPS should update the stored city when:
 * - force is true, OR
 * - user has not manually picked a city AND (either no city stored yet, or GPS has never synced before).
 * Once the user manually picks a city via picker, GPS will not silently override their manual choice.
 */
export function shouldApplyGpsCity({ manualPicked, force = false }) {
  if (force) return true
  return !manualPicked
}
