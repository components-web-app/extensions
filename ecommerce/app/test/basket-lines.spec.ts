import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import BasketLines from '../src/runtime/components/BasketLines.vue'
import BasketSummary from '../src/runtime/components/BasketSummary.vue'
import { useBasket } from '../src/runtime/composables/useBasket'
import { resetNuxt, runtimeConfig } from './stubs/imports'
import { api, basket, basketIri, current, global, line, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

async function loadBasket(handlers: Parameters<typeof routeApi>[0]) {
  const calls = routeApi(handlers)
  await useBasket().load()
  return calls
}

describe('BasketLines', () => {
  beforeEach(() => resetNuxt())

  it('lists each line with its title, format, a labelled quantity and total', async () => {
    await loadBasket({ [current]: () => basket([{ ...line, quantity: 2, total: 2598 }]) })

    const wrapper = mount(BasketLines, { global, attachTo: document.body })

    const item = wrapper.get('li')
    expect(item.text()).toContain('The Beekeeping Handbook')
    expect(item.text()).toContain('PDF')
    expect(item.text()).toContain('£25.98')
    const input = item.get<HTMLInputElement>('input[type="number"]')
    expect([input.element.value, input.attributes('min'), input.attributes('max'), input.attributes('inputmode')]).toEqual(['2', '1', '99', 'numeric'])
    expect(item.get(`label[for="${input.attributes('id')}"]`).text()).toBe('Quantity')
    expect(input.attributes('aria-describedby')).toBeDefined()
    expect(document.getElementById(input.attributes('aria-describedby')!)?.textContent).toContain('The Beekeeping Handbook')
    expect(item.get('button').attributes('aria-label')).toBe('Remove The Beekeeping Handbook, PDF')
    wrapper.unmount()
  })

  it('changes a line\'s quantity', async () => {
    const thrice = { ...line, quantity: 3, total: 3897 }
    const calls = await loadBasket({
      [current]: () => basket([line]),
      [`PATCH ${api}${line['@id']}`]: () => thrice,
      [`GET ${api}${basketIri}`]: () => basket([thrice]),
    })
    const wrapper = mount(BasketLines, { global })

    await wrapper.get('input[type="number"]').setValue('3')
    await flushPromises()

    expect(calls.find(call => call.key === `PATCH ${api}${line['@id']}`)?.options.body).toEqual({ quantity: 3 })
    expect(wrapper.get('li').text()).toContain('£38.97')
    expect(wrapper.get<HTMLInputElement>('input[type="number"]').element.value).toBe('3')
  })

  it('puts back a quantity outside one to ninety-nine without sending it', async () => {
    const calls = await loadBasket({ [current]: () => basket([line]) })
    const wrapper = mount(BasketLines, { global })

    for (const value of ['0', '100', '', '1.5']) {
      await wrapper.get('input[type="number"]').setValue(value)
      await flushPromises()
      expect(wrapper.get<HTMLInputElement>('input[type="number"]').element.value).toBe('1')
    }

    expect(calls.map(call => call.key)).toEqual([current])
  })

  it('asks before removing a line, and removes it only once confirmed', async () => {
    const calls = await loadBasket({
      [current]: () => basket([line]),
      [`DELETE ${api}${line['@id']}`]: () => undefined,
      [`GET ${api}${basketIri}`]: () => basket(),
    })
    const wrapper = mount(BasketLines, { global, attachTo: document.body })

    await wrapper.get('li button').trigger('click')
    const dialog = wrapper.get<HTMLDialogElement>('dialog')
    expect(dialog.element.open).toBe(true)
    expect(document.getElementById(dialog.attributes('aria-labelledby')!)?.textContent?.trim()).toBe('Are you sure?')
    expect(document.getElementById(dialog.attributes('aria-describedby')!)?.textContent?.trim()).toBe('Remove The Beekeeping Handbook, PDF from your basket?')
    expect(dialog.findAll('button').map(button => button.text())).toEqual(['Cancel', 'Remove'])

    await dialog.get('button').trigger('click')
    expect(wrapper.find('dialog').exists()).toBe(false)
    await flushPromises()
    expect(calls.map(call => call.key)).not.toContain(`DELETE ${api}${line['@id']}`)

    await wrapper.get('li button').trigger('click')
    wrapper.get('dialog').element.dispatchEvent(new Event('cancel', { cancelable: true }))
    await flushPromises()
    expect(wrapper.find('dialog').exists()).toBe(false)

    await wrapper.get('li button').trigger('click')
    await wrapper.get('dialog').findAll('button')[1]!.trigger('click')
    await flushPromises()

    expect(calls.map(call => call.key)).toContain(`DELETE ${api}${line['@id']}`)
    expect(wrapper.find('li').exists()).toBe(false)
    expect(wrapper.find('dialog').exists()).toBe(false)
    expect(wrapper.text()).toBe('Your basket is empty.')
    wrapper.unmount()
  })

  it('takes the site\'s wording for the question', async () => {
    await loadBasket({ [current]: () => basket([line]) })
    const wrapper = mount(BasketLines, {
      global,
      attachTo: document.body,
      props: { removeTitle: 'Sure?', removeMessage: 'Take {item} out?', removeConfirmLabel: 'Ok', removeCancelLabel: 'Keep it' },
    })

    await wrapper.get('li button').trigger('click')

    expect(wrapper.get('dialog').text()).toContain('Take The Beekeeping Handbook, PDF out?')
    expect(wrapper.get('dialog h2').text()).toBe('Sure?')
    expect(wrapper.get('dialog').findAll('button').map(button => button.text())).toEqual(['Keep it', 'Ok'])
    wrapper.unmount()
  })

  it('takes the site\'s confirmation through a slot', async () => {
    const calls = await loadBasket({
      [current]: () => basket([line]),
      [`DELETE ${api}${line['@id']}`]: () => undefined,
      [`GET ${api}${basketIri}`]: () => basket(),
    })
    const wrapper = mount(BasketLines, {
      global,
      slots: { 'confirm-remove': '<template #confirm-remove="{ line, confirm, cancel }"><div class="site-confirm"><span>{{ line.format }}</span><button class="site-cancel" @click="cancel">No</button><button class="site-ok" @click="confirm">Yes</button></div></template>' },
    })

    await wrapper.get('li button').trigger('click')
    expect(wrapper.find('dialog').exists()).toBe(false)
    expect(wrapper.get('.site-confirm span').text()).toBe('PDF')
    await wrapper.get('.site-cancel').trigger('click')
    expect(wrapper.find('.site-confirm').exists()).toBe(false)

    await wrapper.get('li button').trigger('click')
    await wrapper.get('.site-ok').trigger('click')
    await flushPromises()

    expect(calls.map(call => call.key)).toContain(`DELETE ${api}${line['@id']}`)
    expect(wrapper.find('.site-confirm').exists()).toBe(false)
  })

  it('shows the line\'s image and links its title to its page when the basket has them', async () => {
    await loadBasket({ [current]: () => basket([{ ...line, imageUrl: 'https://cdn.test/bee.webp', pageUrl: '/books/bee' }, { ...line, '@id': '/_api/basket_lines/l2', title: 'ABC', imageUrl: null, pageUrl: null }]) })

    const wrapper = mount(BasketLines, { global, props: { imageClass: 'site-thumb' } })

    const [linked, plain] = wrapper.findAll('li')
    const image = linked!.get('img')
    expect([image.attributes('src'), image.attributes('alt'), image.classes()]).toEqual(['https://cdn.test/bee.webp', '', ['site-thumb']])
    expect(linked!.get('a').attributes('href')).toBe('/books/bee')
    expect(linked!.get('a').text()).toBe('The Beekeeping Handbook')
    expect(plain!.find('img').exists()).toBe(false)
    expect(plain!.find('a').exists()).toBe(false)
    expect(plain!.get('.ecommerce-basket-lines__title').text()).toBe('ABC')
  })

  it('takes the site\'s remove button content and quantity label class, keeping the button\'s name', async () => {
    await loadBasket({ [current]: () => basket([line]) })

    const wrapper = mount(BasketLines, {
      props: { quantityLabelClass: 'sr-only' },
      slots: { remove: '<template #remove="{ line }"><svg aria-hidden="true" /><span class="site-remove">{{ line.format }}</span></template>' },
      global,
    })

    const button = wrapper.get('button')
    expect(button.get('.site-remove').text()).toBe('PDF')
    expect(button.find('svg').exists()).toBe(true)
    expect(button.attributes('aria-label')).toBe('Remove The Beekeeping Handbook, PDF')
    expect(wrapper.get('label').classes()).toEqual(['sr-only'])
  })

  it('can be read only, showing the quantity', async () => {
    await loadBasket({ [current]: () => basket([{ ...line, quantity: 2, total: 2598 }]) })

    const wrapper = mount(BasketLines, { props: { readonly: true }, global })

    expect(wrapper.find('button').exists()).toBe(false)
    expect(wrapper.find('input').exists()).toBe(false)
    expect(wrapper.get('li').text()).toContain('× 2')
  })
})

describe('BasketSummary', () => {
  beforeEach(() => resetNuxt())

  it('shows the subtotal and total', async () => {
    await loadBasket({ [current]: () => basket([line]) })

    const wrapper = mount(BasketSummary, { global })

    expect(wrapper.findAll('dt').map(term => term.text())).toEqual(['Subtotal', 'Total'])
    expect(wrapper.findAll('dd').map(value => value.text())).toEqual(['£12.99', '£12.99'])
  })

  it('shows the discount and the coupon it came from', async () => {
    await loadBasket({ [current]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }) })

    const wrapper = mount(BasketSummary, { global })

    expect(wrapper.findAll('dt').map(term => term.text())).toEqual(['Subtotal', 'Discount (SPRING)', 'Total'])
    expect(wrapper.findAll('dd').map(value => value.text())).toEqual(['£12.99', '−£3.00', '£9.99'])
  })

  it('shows the site\'s VAT wording', async () => {
    const ecommerce = runtimeConfig.public.ecommerce as Record<string, string>
    ecommerce.vatLabel = 'VAT: zero-rated'
    try {
      await loadBasket({ [current]: () => basket([line]) })

      const wrapper = mount(BasketSummary, { global })

      expect(wrapper.text()).toContain('VAT: zero-rated')
    }
    finally {
      ecommerce.vatLabel = ''
    }
  })
})
