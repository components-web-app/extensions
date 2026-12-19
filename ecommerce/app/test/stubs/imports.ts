import { computed, reactive, ref, watch, type Ref } from 'vue'
import { vi } from 'vitest'
import { resetAdmin } from './cwa-admin'

export { useCwaPeriods } from '#cwa/composables/cwa-periods'
export { cwaAdminRoute, useCwaAdminItem, useCwaConfirm } from './cwa-admin'

const states = new Map<string, Ref<unknown>>()
let nuxtApp: object = {}

export const runtimeConfig = {
  public: {
    ecommerce: {
      locale: 'en-GB',
      currency: 'GBP',
      apiUrl: 'https://shop.test/_api',
      basketPath: '/basket',
      checkoutPath: '/checkout',
      accountPath: '/account',
      registerForm: '',
      vatLabel: '',
    },
  } as Record<string, unknown>,
}

export function useState<T>(key: string, init: () => T): Ref<T> {
  if (!states.has(key)) {
    states.set(key, ref(init()))
  }
  return states.get(key) as Ref<T>
}

export function useNuxtApp() {
  return nuxtApp
}

export function useRuntimeConfig() {
  return runtimeConfig
}

export function useHead(_input: unknown) {}

interface StubNuxtApp {
  hook: (name: string, handler: () => void) => void
  runWithContext: <T>(fn: () => T) => T
}

export function defineNuxtPlugin(plugin: { name?: string, setup: (nuxtApp: StubNuxtApp) => void }) {
  return plugin
}

export const navigateTo = vi.fn()

export const route = reactive<{ name?: string, params: Record<string, string>, query: Record<string, string | string[]>, fullPath: string }>({ params: {}, query: {}, fullPath: '/' })

export function useRoute() {
  return route
}

export const router = {
  replace: vi.fn(async ({ query }: { query?: Record<string, string | string[]> }) => {
    route.query = Object.fromEntries(Object.entries(query ?? {}).filter(([, value]) => value !== undefined)) as Record<string, string | string[]>
  }),
  push: vi.fn(async () => undefined),
}

export function useRouter() {
  return router
}

export function useCwaQueryBoundModel(queryParam: string, ops?: { defaultValue?: unknown }) {
  const model = ref<unknown>(route.query[queryParam] ?? ops?.defaultValue)
  watch(() => route.query[queryParam], (value) => {
    model.value = value ?? ops?.defaultValue
  })
  watch(model, (value) => {
    const { [queryParam]: _previous, ...rest } = route.query
    const empty = value === undefined || value === null || value === '' || (Array.isArray(value) && !value.length)
    router.replace({ query: empty ? rest : { ...rest, [queryParam]: value as string | string[] } })
  })
  return { model }
}

export class FakeFetchError extends Error {
  constructor(public status: number, public request = '/_api/login') {
    super(`HTTP ${status}`)
  }
}

export interface StubResource {
  data?: Record<string, unknown>
}

function createCwa() {
  const stored = reactive(new Map<string, StubResource>())
  const user = ref<{ emailAddress: string, username: string, roles: string[], [key: string]: unknown } | undefined>()
  const status = ref(0)
  return {
    user,
    auth: {
      get user() {
        return user.value
      },
      signedIn: computed(() => status.value === 2),
      status: computed(() => status.value),
      signIn: vi.fn(async (credentials: { username: string, password: string }) => {
        user.value = { emailAddress: credentials.username, username: credentials.username, roles: ['ROLE_USER'] }
        status.value = 2
        return user.value
      }),
      signOut: vi.fn(async () => {
        user.value = undefined
        status.value = 0
      }),
      resendVerifyEmail: vi.fn(async (_username: string): Promise<unknown> => ({})),
      refreshUser: vi.fn(async () => user.value),
      init: vi.fn(async () => undefined),
    },
    resources: {
      getResource: (iri: string) => computed(() => stored.get(iri)),
    },
    resourcesManager: {
      errors: [] as { event?: { endpoint: string }, statusCode?: number, detail: string, timestamp: number }[],
    },
    fetch: vi.fn((_request: { path: string, noQuery?: boolean }) => ({ response: Promise.resolve({ _data: {} as unknown }) })),
    cwaFetch: { fetch: vi.fn(async (_path: string, _options?: Record<string, unknown>): Promise<unknown> => '') },
    fetchResource: vi.fn(async ({ path }: { path: string }): Promise<StubResource | undefined> => stored.get(path)),
    store(iri: string, data: Record<string, unknown>) {
      stored.set(iri, { data })
    },
    signInAs(email: string, roles: string[] = ['ROLE_USER'], extra: Record<string, unknown> = {}) {
      user.value = { emailAddress: email, username: email, roles, ...extra }
      status.value = 2
    },
    loadSession() {
      status.value = 1
    },
    signOutNow() {
      user.value = undefined
      status.value = 0
    },
  }
}

export let cwa = createCwa()

export function useCwa() {
  return cwa
}

export const cwaConfigs: unknown[] = []

export function defineCwaConfig(config: unknown) {
  cwaConfigs.push(config)
}

export function useCwaComponent(props: { iri: string }) {
  const $cwa = cwa
  return { $cwa, resource: $cwa.resources.getResource(props.iri), exposeMeta: {} }
}

export function resetNuxt() {
  states.clear()
  nuxtApp = {}
  cwa = createCwa()
  navigateTo.mockReset()
  route.name = undefined
  route.params = {}
  route.query = {}
  route.fullPath = '/'
  cwaConfigs.length = 0
  router.replace.mockClear()
  router.push.mockClear()
  resetAdmin()
  localStorage.clear()
}
