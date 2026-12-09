import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import CouponField from '../src/runtime/components/CouponField.vue'
import { useBasket } from '../src/runtime/composables/useBasket'
import { resetNuxt } from './stubs/imports'
import { api, basket, basketIri, current, global, httpError, line, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

describe('CouponField', () => {
  beforeEach(() => resetNuxt())

  it('applies a code and shows the discount it gives', async () => {
    const calls = routeApi({
      [current]: () => basket([line]),
      [`POST ${api}${basketIri}/coupon`]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
    })
    await useBasket().load()
    const wrapper = mount(CouponField, { global })

    await wrapper.get('input').setValue('spring')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls.find(call => call.key === `POST ${api}${basketIri}/coupon`)?.options.body).toEqual({ code: 'spring' })
    expect(wrapper.get('[role="status"]').text()).toBe('SPRING applied: −£3.00')
    expect(wrapper.find('input').exists()).toBe(false)
  })

  it('takes the site\'s placeholder and label class, keeping the field labelled', async () => {
    routeApi({ [current]: () => basket([line]) })
    await useBasket().load()
    const wrapper = mount(CouponField, { props: { label: 'Voucher code', placeholder: 'Voucher code…', labelClass: 'sr-only' }, global })

    const input = wrapper.get('input')
    expect(input.attributes('placeholder')).toBe('Voucher code…')
    expect(input.element.closest('label')?.textContent?.trim()).toBe('Voucher code')
    expect(wrapper.get('.ecommerce-coupon-field__label').classes()).toContain('sr-only')
  })

  it('shows why a code was refused', async () => {
    routeApi({
      [current]: () => basket([line]),
      [`POST ${api}${basketIri}/coupon`]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'code', message: 'This code has expired.' }] })
      },
    })
    await useBasket().load()
    const wrapper = mount(CouponField, { global })

    await wrapper.get('input').setValue('OLD')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('This code has expired.')
    expect(wrapper.get('input').attributes('aria-invalid')).toBe('true')
    expect(wrapper.get('input').attributes('aria-describedby')).toBe(wrapper.get('[role="alert"]').attributes('id'))
  })

  it('does not send an empty code', async () => {
    const calls = routeApi({ [current]: () => basket([line]) })
    await useBasket().load()
    const wrapper = mount(CouponField, { global })

    await wrapper.get('input').setValue('   ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls.map(call => call.key)).toEqual([current])
  })

  it('removes the code', async () => {
    const calls = routeApi({
      [current]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
      [`DELETE ${api}${basketIri}/coupon`]: () => undefined,
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })
    await useBasket().load()
    const wrapper = mount(CouponField, { global })

    await wrapper.get('button[aria-label="Remove the code SPRING"]').trigger('click')
    await flushPromises()

    expect(calls.map(call => call.key)).toContain(`DELETE ${api}${basketIri}/coupon`)
    expect(wrapper.find('input').exists()).toBe(true)
  })

  it('shows why a code on the basket no longer applies', async () => {
    routeApi({ [current]: () => basket([line], { couponCode: 'BIG', couponProblem: 'Spend at least £20.00 to use this code.' }) })
    await useBasket().load()

    const wrapper = mount(CouponField, { global })

    expect(wrapper.get('[role="status"]').text()).toBe('BIG: Spend at least £20.00 to use this code.')
  })
})
