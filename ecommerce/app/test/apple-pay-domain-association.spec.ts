import { beforeEach, describe, expect, it, vi } from 'vitest'

const fetchApi = vi.fn()
const runtimeConfig = { cwa: { apiUrl: 'http://php.internal/_api' }, public: { cwa: { apiUrl: '', apiUrlBrowser: 'https://shop.test/_api' } } }

vi.stubGlobal('defineEventHandler', (handler: unknown) => handler)
vi.stubGlobal('useRuntimeConfig', () => runtimeConfig)
vi.stubGlobal('$fetch', fetchApi)
vi.stubGlobal('setResponseHeader', (event: { headers: Record<string, string> }, name: string, value: string) => {
  event.headers[name] = value
})
vi.stubGlobal('createError', (input: { statusCode: number }) => Object.assign(new Error('error'), input))

type Handler = (event: { headers: Record<string, string> }) => Promise<string>

async function handler(): Promise<Handler> {
  return (await import('../src/runtime/server/apple-pay-domain-association')).default as unknown as Handler
}

describe('Apple Pay domain association', () => {
  beforeEach(() => {
    fetchApi.mockReset()
  })

  it('serves the file from the API as plain text', async () => {
    fetchApi.mockResolvedValue('7B227073704964223A2246')
    const event = { headers: {} as Record<string, string> }

    const body = await (await handler())(event)

    expect(fetchApi).toHaveBeenCalledWith('http://php.internal/_api/_ecommerce/apple-pay/domain-association', { responseType: 'text' })
    expect(body).toBe('7B227073704964223A2246')
    expect(event.headers['content-type']).toBe('text/plain; charset=utf-8')
  })

  it('answers 404 when the shop has no Apple Pay method', async () => {
    fetchApi.mockRejectedValue(Object.assign(new Error('Not Found'), { statusCode: 404 }))

    await expect((await handler())({ headers: {} })).rejects.toMatchObject({ statusCode: 404 })
  })
})
