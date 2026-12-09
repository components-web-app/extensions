import { describe, expect, it } from 'vitest'
import manifest from '../package.json'

describe('the runtime entry for payment add-ons', () => {
  it('is published as @cwa/nuxt-ecommerce/runtime, built', () => {
    expect(manifest.exports['./runtime']).toEqual({ types: './dist/runtime/index.d.ts', import: './dist/runtime/index.js' })
  })

  it('gives the config, script loading, money and error helpers a payment method component needs', async () => {
    const runtime = await import('../src/runtime/index')

    expect(Object.keys(runtime).sort()).toEqual(['decimalAmount', 'describeError', 'loadScript', 'resetScripts', 'useEcommerceConfig'])
  })
})
