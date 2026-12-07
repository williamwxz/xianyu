const fs = require('fs')
const path = require('path')

function loadEnvFile(filePath) {
    const vars = {}
    if (!fs.existsSync(filePath)) return vars
    for (const raw of fs.readFileSync(filePath, 'utf8').split(/\r?\n/)) {
        const line = raw.trim()
        if (!line || line.startsWith('#')) continue
        const eq = line.indexOf('=')
        if (eq === -1) continue
        const key = line.slice(0, eq).trim()
        let val = line.slice(eq + 1).trim()
        if ((val.startsWith("'") && val.endsWith("'")) || (val.startsWith('"') && val.endsWith('"'))) {
            val = val.slice(1, -1)
        }
        vars[key] = val
    }
    return vars
}

const envDir = path.resolve(__dirname, '..')
const resolved = {
    ...loadEnvFile(path.join(envDir, '.env')),
    ...loadEnvFile(path.join(envDir, '.env.production')),
    ...loadEnvFile(path.join(envDir, '.env.production.local')),
    ...process.env,
}

const baseUrl = String(resolved.VITE_APP_BASE_URL || '').trim()
const imgDomain = String(resolved.VITE_IMG_DOMAIN || '').trim()
const siteId = String(resolved.VITE_SITE_ID || '').trim()

const errors = []
if (!/^https:\/\/.+\/api\/$/.test(baseUrl)) {
    errors.push(`VITE_APP_BASE_URL must match ^https://.+/api/$ (got: ${JSON.stringify(baseUrl)})`)
}
if (!/^https:\/\/.+/.test(imgDomain)) {
    errors.push(`VITE_IMG_DOMAIN must start with https:// (got: ${JSON.stringify(imgDomain)})`)
}
if (!/^\d+$/.test(siteId)) {
    errors.push(`VITE_SITE_ID must be numeric (got: ${JSON.stringify(siteId)})`)
}

if (errors.length) {
    console.error('[check-mp-env] Refusing to build mp-weixin with invalid production env:')
    for (const err of errors) console.error('  -', err)
    process.exit(1)
}

console.log(`[check-mp-env] OK: baseUrl=${baseUrl} imgDomain=${imgDomain} siteId=${siteId}`)
