import { useRuntimeConfig } from '#imports'

export const OPAYO_SCRIPT_URLS = {
  sandbox: 'https://sandbox.opayo.eu.elavon.com/api/v1/js/sagepay.js',
  live: 'https://live.opayo.eu.elavon.com/api/v1/js/sagepay.js',
} as const

export type OpayoEnvironment = keyof typeof OPAYO_SCRIPT_URLS

export interface OpayoPublicConfig {
  environment: OpayoEnvironment
  scriptUrl: string
}

export interface OpayoConfig {
  scriptUrl: string
  scriptOverride: string
}

export interface OpayoCardToken {
  merchantSessionKey: string
  cardIdentifier: string
}

export function useOpayoConfig(): OpayoConfig {
  const opayo = (useRuntimeConfig().public as unknown as { ecommerceOpayo?: Partial<OpayoPublicConfig> }).ecommerceOpayo ?? {}
  const environment: OpayoEnvironment = opayo.environment === 'live' ? 'live' : 'sandbox'
  return {
    scriptUrl: opayo.scriptUrl || OPAYO_SCRIPT_URLS[environment],
    scriptOverride: opayo.scriptUrl || '',
  }
}
