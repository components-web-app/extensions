import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import ThreeDsChallenge from '../src/runtime/components/ThreeDsChallenge.vue'

const props = { url: 'https://acs.bank.test/challenge', fields: { creq: 'creq-value', threeDSSessionData: 'p1' }, paymentId: 'p1', origin: 'https://shop.test' }

function message(data: unknown, origin: string) {
  window.dispatchEvent(new MessageEvent('message', { data, origin }))
}

describe('ThreeDsChallenge', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('posts every field the gateway gave to the card issuer inside its frame', () => {
    const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)

    const wrapper = mount(ThreeDsChallenge, { props, attachTo: document.body })

    const form = wrapper.get('form')
    const frame = wrapper.get('iframe')
    expect(form.attributes('action')).toBe('https://acs.bank.test/challenge')
    expect(form.attributes('method')).toBe('post')
    expect(form.attributes('target')).toBe(frame.attributes('name'))
    expect(Object.fromEntries(form.findAll('input').map(input => [input.attributes('name'), (input.element as HTMLInputElement).value]))).toEqual({ creq: 'creq-value', threeDSSessionData: 'p1' })
    expect(submit).toHaveBeenCalledOnce()
    expect(wrapper.get('[role="dialog"]').attributes('aria-modal')).toBe('true')
    wrapper.unmount()
  })

  it('reports the result posted from the API for this payment', () => {
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const wrapper = mount(ThreeDsChallenge, { props, attachTo: document.body })

    message({ paymentId: 'p1', status: 'succeeded' }, 'https://shop.test')

    expect(wrapper.emitted('complete')).toEqual([['succeeded']])
    wrapper.unmount()
  })

  it('ignores messages from other origins and for other payments', () => {
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const wrapper = mount(ThreeDsChallenge, { props, attachTo: document.body })

    message({ paymentId: 'p1', status: 'succeeded' }, 'https://evil.test')
    message({ paymentId: 'p2', status: 'succeeded' }, 'https://shop.test')
    message('p1 succeeded', 'https://shop.test')

    expect(wrapper.emitted('complete')).toBeUndefined()
    wrapper.unmount()
  })

  it.each(['http://acs.bank.test/challenge', 'javascript:alert(1)', '/relative', 'not a url'])('refuses to post the challenge to %s', (url) => {
    const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)

    const wrapper = mount(ThreeDsChallenge, { props: { ...props, url }, attachTo: document.body })

    expect(submit).not.toHaveBeenCalled()
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.find('iframe').exists()).toBe(false)
    expect(wrapper.get('[role="alert"]').text()).toBe('Your bank’s check could not be opened. Close this and check your orders before trying again.')
    wrapper.unmount()
  })

  it('stops listening once closed', () => {
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const wrapper = mount(ThreeDsChallenge, { props, attachTo: document.body })

    wrapper.unmount()
    message({ paymentId: 'p1', status: 'succeeded' }, 'https://shop.test')

    expect(wrapper.emitted('complete')).toBeUndefined()
  })
})
