import test from 'node:test'
import assert from 'node:assert/strict'
import { DEFAULT_AVATAR, uploadLocalImage } from '../uni-app/lib/avatar.mjs'

test('DEFAULT_AVATAR points to the Moonvy bunny headshot asset', () => {
  assert.equal(DEFAULT_AVATAR, '/addon/baijia_tools/static/design/mine/default-avatar.png')
})

test('uploadLocalImage prefers base64 upload over request domain when filesystem read succeeds', async () => {
  let multipartCalled = false
  let receivedContent = ''
  const url = await uploadLocalImage('http://tmp/avatar.jpg', {
    readFile: ({ filePath, encoding, success }) => {
      assert.equal(filePath, 'http://tmp/avatar.jpg')
      assert.equal(encoding, 'base64')
      success({ data: 'BASE64_IMAGE_PAYLOAD' })
    },
    fetchBase64Image: async ({ content }) => {
      receivedContent = content
      return { code: 1, data: { url: 'upload/base/image/100000/202612/14/test.jpg' } }
    },
    uploadImage: async () => {
      multipartCalled = true
      return { code: 1, data: { url: 'upload/file/image/fallback.jpg' } }
    }
  })
  assert.equal(receivedContent, 'BASE64_IMAGE_PAYLOAD')
  assert.equal(multipartCalled, false)
  assert.equal(url, 'upload/base/image/100000/202612/14/test.jpg')
})

test('uploadLocalImage falls back to multipart uploadImage when filesystem read is unavailable', async () => {
  const url = await uploadLocalImage('blob:http://localhost/avatar', {
    fetchBase64Image: async () => {
      throw new Error('should not be called')
    },
    uploadImage: async ({ filePath, name }) => {
      assert.equal(filePath, 'blob:http://localhost/avatar')
      assert.equal(name, 'file')
      return { code: 1, data: { url: 'upload/file/image/100000/fallback.png' } }
    }
  })
  assert.equal(url, 'upload/file/image/100000/fallback.png')
})

test('uploadLocalImage falls back to uploadImage if base64 upload fails, and rejects if both fail', async () => {
  await assert.rejects(
    uploadLocalImage('http://tmp/avatar.jpg', {
      readFile: ({ success }) => success({ data: 'AAA' }),
      fetchBase64Image: async () => { throw { msg: '图片格式不支持' } },
      uploadImage: async () => { throw { errMsg: 'uploadFile:fail url not in domain list' } }
    }),
    (err) => err && err.msg === '图片格式不支持'
  )
})
