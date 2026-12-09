import { createError, defineEventHandler, setResponseHeader, useRuntimeConfig } from '#imports'

export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig()
  const apiUrl = (config.cwa?.apiUrl || config.public.cwa?.apiUrl || config.public.cwa?.apiUrlBrowser || '').replace(/\/$/, '')
  try {
    const body = await $fetch<string>(`${apiUrl}/_ecommerce/apple-pay/domain-association`, { responseType: 'text' })
    setResponseHeader(event, 'content-type', 'text/plain; charset=utf-8')
    return body
  }
  catch (error) {
    const statusCode = (error as { statusCode?: number }).statusCode === 404 ? 404 : 502
    throw createError({ statusCode })
  }
})
