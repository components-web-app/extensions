import type { Component } from 'vue'
import type { BrowserData, OrderResource, PaymentMethodResource, PaymentOutcome } from '../checkout/types'

export interface PaymentMethodContext {
  order: OrderResource
}

export interface PaymentMethodEntry {
  component: Component
  available?: (method: PaymentMethodResource, context: PaymentMethodContext) => boolean | Promise<boolean>
  payButton?: boolean
  payLabel?: string
}

export type PaymentMethodRegistry = Record<string, PaymentMethodEntry>

export interface UsableMethod {
  method: PaymentMethodResource
  entry: PaymentMethodEntry
}

export interface PaymentAgreementsState {
  termsRequired: boolean
  termsAccepted: boolean
  immediateAccessConsentRequired: boolean
  immediateAccessConsent: boolean
  ready: boolean
}

export interface SubmitOptions {
  browser?: BrowserData | null
}

export interface PaymentMethodProps {
  order: OrderResource
  method: PaymentMethodResource
  prepare: (extra?: Record<string, unknown>) => Promise<Record<string, unknown>>
  submit: (payload: Record<string, unknown>) => Promise<PaymentOutcome | null>
  requireAgreements: () => boolean
  settle: () => Promise<void>
  agreements: PaymentAgreementsState
  busy: boolean
  buttonClass?: string
}

export interface PayButtonMethod {
  payload: () => Promise<Record<string, unknown>>
  reset?: () => Promise<void> | void
}

export const AVAILABILITY_TIMEOUT_MS = 5000

export function entryFor(registry: PaymentMethodRegistry, method: PaymentMethodResource): PaymentMethodEntry | undefined {
  return registry[`${method.gatewayFactory}:${method.kind}`] ?? registry[method.kind]
}

async function isAvailable(entry: PaymentMethodEntry, method: PaymentMethodResource, context: PaymentMethodContext, timeoutMs: number): Promise<boolean> {
  if (!entry.available) {
    return true
  }
  let timer: ReturnType<typeof setTimeout> | undefined
  const timeout = new Promise<boolean>((resolve) => {
    timer = setTimeout(() => resolve(false), timeoutMs)
  })
  try {
    return await Promise.race([Promise.resolve().then(() => entry.available!(method, context)), timeout]) === true
  }
  catch {
    return false
  }
  finally {
    clearTimeout(timer)
  }
}

export async function usableMethods(methods: PaymentMethodResource[], registry: PaymentMethodRegistry, context: PaymentMethodContext, timeoutMs = AVAILABILITY_TIMEOUT_MS): Promise<UsableMethod[]> {
  const candidates = methods.flatMap((method) => {
    const entry = entryFor(registry, method)
    return entry ? [{ method, entry }] : []
  })
  const available = await Promise.all(candidates.map(({ method, entry }) => isAvailable(entry, method, context, timeoutMs)))
  return candidates.filter((_, index) => available[index])
}
