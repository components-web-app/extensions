import { $fetch } from 'ofetch'
import type { ApiRequest } from './types'

const RELATIVE_BASE = 'http://relative.invalid'

export class ForeignApiUrlError extends Error {
  constructor(path: string) {
    super(`Refusing to send a request outside the API: ${path}`)
  }
}

export function resolveApiUrl(apiUrl: string, path: string): string {
  const absoluteApi = /^https?:\/\//i.test(apiUrl)
  const api = new URL(apiUrl || '/', absoluteApi ? undefined : RELATIVE_BASE)
  const prefix = api.pathname.replace(/\/+$/, '')
  const origin = absoluteApi ? api.origin : ''

  if (/^[a-z][a-z\d+.-]*:/i.test(path) || path.startsWith('//')) {
    const target = new URL(path, absoluteApi ? api : RELATIVE_BASE)
    if (!absoluteApi || target.origin !== api.origin) {
      throw new ForeignApiUrlError(path)
    }
    return target.href
  }
  if (!path.startsWith('/') || path.startsWith('/\\')) {
    throw new ForeignApiUrlError(path)
  }
  if (prefix && (path === prefix || path.startsWith(`${prefix}/`))) {
    return `${origin}${path}`
  }
  return `${origin}${prefix}${path}`
}

export function apiOrigin(apiUrl: string, pageOrigin: string): string {
  return new URL(apiUrl || '/', pageOrigin).origin
}

export function isApiUrl(apiUrl: string, url: string, pageOrigin: string): boolean {
  try {
    const target = new URL(url)
    return target.protocol === 'https:' && target.origin === apiOrigin(apiUrl, pageOrigin)
  }
  catch {
    return false
  }
}

export function createApiRequest(apiUrl: string): ApiRequest {
  return async <T>(path: string, { method = 'GET', body, headers = {} }: Parameters<ApiRequest>[1] = {}) => {
    const url = resolveApiUrl(apiUrl, path)
    return await $fetch<T>(url, {
      method,
      body,
      credentials: 'include',
      headers: {
        accept: 'application/ld+json',
        ...(body ? { 'content-type': method === 'PATCH' ? 'application/merge-patch+json' : 'application/ld+json' } : {}),
        ...headers,
      },
    })
  }
}
