// Runtime GPS -> homepage default city synchronization across all pages.
import request from '@/utils/request'
import cityData from './meituan-cities.json'
import { DEFAULT_CITY_ID, isValidCoords, coordsGridKey, matchCityFromList, shouldApplyGpsCity } from './location.mjs'

const CITY_KEY = 'baijia_meituan_city'
const MANUAL_KEY = 'baijia_city_manual'
const LOC_KEY = 'baijia_last_location'
const SYNCED_KEY = 'baijia_loc_city_synced'
const GRID_CACHE_KEY = 'baijia_loc_city_grid_cache'

const inflight = new Map()

export function getSavedCity() {
  const id = uni.getStorageSync(CITY_KEY) || DEFAULT_CITY_ID
  return cityData.find((c) => c.id === id) || cityData[0]
}

export function markManualCity(cityId) {
  if (!cityId) return
  try {
    uni.setStorageSync(CITY_KEY, cityId)
    uni.setStorageSync(MANUAL_KEY, 1)
  } catch {}
}

export function saveCoords(latitude, longitude) {
  if (!isValidCoords(latitude, longitude)) return false
  try {
    uni.setStorageSync(LOC_KEY, { latitude: Number(latitude), longitude: Number(longitude), ts: Date.now() })
    return true
  } catch {
    return false
  }
}

export function readSavedCoords() {
  try {
    const cached = uni.getStorageSync(LOC_KEY)
    if (cached && isValidCoords(cached.latitude, cached.longitude)) {
      return { latitude: Number(cached.latitude), longitude: Number(cached.longitude), ts: Number(cached.ts) || 0 }
    }
  } catch {}
  return null
}

/**
 * Resolve GPS coordinates to a supported city via backend sys_area lookup and sync
 * `baijia_meituan_city` so the homepage and all city-aware pages immediately reflect
 * the user's real location after location authorization.
 */
export async function syncCityFromCoords(latitude, longitude, { force = false } = {}) {
  if (!isValidCoords(latitude, longitude)) return null
  saveCoords(latitude, longitude)

  const manualPicked = Boolean(uni.getStorageSync(MANUAL_KEY))
  const gpsSynced = Boolean(uni.getStorageSync(SYNCED_KEY))
  if (!shouldApplyGpsCity({ manualPicked, gpsSynced, force })) return null

  const grid = coordsGridKey(latitude, longitude)
  try {
    const cached = uni.getStorageSync(GRID_CACHE_KEY)
    if (cached && cached.grid === grid && cached.city && (Date.now() - Number(cached.ts || 0)) < 6 * 3600 * 1000) {
      const match = matchCityFromList(cityData, cached.city)
      if (match) {
        if (force || !uni.getStorageSync(MANUAL_KEY)) {
          uni.setStorageSync(CITY_KEY, match.id)
          uni.setStorageSync(SYNCED_KEY, 1)
        }
        return match
      }
    }
  } catch {}

  if (inflight.has(grid)) return inflight.get(grid)

  const job = request
    .get('baijia_tools/location/city', { lat: Number(latitude).toFixed(5), lng: Number(longitude).toFixed(5) }, { showErrorMessage: false })
    .then(({ data }) => {
      const match = matchCityFromList(cityData, data?.city)
      if (!match) return null
      try {
        uni.setStorageSync(GRID_CACHE_KEY, { grid, city: match, ts: Date.now() })
        if (force || !uni.getStorageSync(MANUAL_KEY)) {
          uni.setStorageSync(CITY_KEY, match.id)
          uni.setStorageSync(SYNCED_KEY, 1)
        }
      } catch {}
      return match
    })
    .catch(() => null)
    .finally(() => {
      inflight.delete(grid)
    })

  inflight.set(grid, job)
  return job
}

export function isCitySyncedFromGps() {
  try {
    return Boolean(uni.getStorageSync(SYNCED_KEY))
  } catch {
    return false
  }
}
