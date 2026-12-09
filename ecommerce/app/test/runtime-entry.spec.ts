import { describe, expect, it } from 'vitest'
import manifest from '../package.json'

describe('the runtime entry for payment add-ons', () => {
  it('is published as @cwa/nuxt-ecommerce/runtime', () => {
    expect((manifest.exports as Record<string, string>)['./runtime']).toBe('./src/runtime/index.ts')
  })

  it('gives the config, script loading, money and error helpers a payment method component needs', async () => {
    const runtime = await import('../src/runtime/index')

    expect(Object.keys(runtime).sort()).toEqual(['decimalAmount', 'describeError', 'loadScript', 'resetScripts', 'useEcommerceConfig'])
  })
})
