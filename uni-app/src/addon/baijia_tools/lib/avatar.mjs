export const DEFAULT_AVATAR = '/addon/baijia_tools/static/design/mine/default-avatar.png'

function readFileAsBase64(filePath, readFile) {
  return new Promise((resolve, reject) => {
    const reader = typeof readFile === 'function'
      ? readFile
      : (typeof uni !== 'undefined' && typeof uni.getFileSystemManager === 'function'
        ? (opts) => uni.getFileSystemManager().readFile(opts)
        : null)
    if (!reader) {
      reject(new Error('no_fs'))
      return
    }
    reader({
      filePath,
      encoding: 'base64',
      success: (res) => (res && res.data ? resolve(String(res.data)) : reject(new Error('empty_base64'))),
      fail: (err) => reject(err || new Error('read_failed'))
    })
  })
}

/**
 * Upload a local temp image file.
 * Uses WeChat's official base64-over-request path (`file/image/base64`) first so
 * Mini Program avatar uploads work over `request` legal domains without depending
 * on a separate `uploadFile` domain entry, falling back to multipart `uploadImage`
 * on H5 or when filesystem read is unavailable.
 */
export async function uploadLocalImage(filePath, { fetchBase64Image, uploadImage, readFile } = {}) {
  if (!filePath) throw new Error('empty_file_path')
  let base64Err = null
  if (typeof fetchBase64Image === 'function') {
    try {
      const content = await readFileAsBase64(filePath, readFile)
      const res = await fetchBase64Image({ content })
      if (res && res.data && res.data.url) return String(res.data.url)
      base64Err = new Error((res && res.msg) || 'missing_url')
    } catch (err) {
      base64Err = err
    }
  }
  if (typeof uploadImage === 'function') {
    try {
      const res = await uploadImage({ filePath, name: 'file' })
      if (res && res.data && res.data.url) return String(res.data.url)
      throw new Error((res && res.msg) || 'missing_url')
    } catch (uploadErr) {
      if (base64Err && base64Err.message !== 'no_fs' && base64Err.msg) throw base64Err
      throw uploadErr
    }
  }
  throw base64Err || new Error('upload_unavailable')
}
