import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import PaymentAssurance from '../src/runtime/components/PaymentAssurance.vue'
import { resetNuxt, runtimeConfig } from './stubs/imports'
import { global } from './support'
import { CARD_MARKS } from '../src/runtime/payment/card-brands'

const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>

function cardMarks(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('[data-card-brand]').map(mark => [mark.attributes('data-card-brand'), mark.attributes('role'), mark.attributes('aria-label')])
}

describe('PaymentAssurance', () => {
  beforeEach(() => resetNuxt())
  afterEach(() => {
    delete ecommerce.paymentProcessor
    delete ecommerce.paymentGateway
    delete ecommerce.cardBrands
    delete ecommerce.paymentInfoPath
    delete ecommerce.paymentInfoLabel
  })

  it('says the payment is secure, who processes it and which cards are accepted', () => {
    ecommerce.paymentProcessor = 'Example Payments'
    const wrapper = mount(PaymentAssurance, { global })

    expect(wrapper.get('.ecommerce-payment-assurance__heading').text()).toBe('Secure payment')
    expect(wrapper.get('.ecommerce-payment-assurance__lock').attributes('aria-hidden')).toBe('true')
    expect(wrapper.get('.ecommerce-payment-assurance__processor').text()).toBe('Payments are processed by Example Payments.')
    expect(wrapper.get('.ecommerce-payment-assurance__cards').attributes('aria-label')).toBe('Cards accepted')
    expect(cardMarks(wrapper)).toEqual([
      ['visa', 'img', 'Visa'],
      ['mastercard', 'img', 'Mastercard'],
    ])
    expect(wrapper.findAll('[data-card-brand] svg').every(svg => svg.attributes('aria-hidden') === 'true')).toBe(true)
  })

  it('reassures the customer about their card details and 3-D Secure', () => {
    ecommerce.paymentGateway = 'Example'
    const wrapper = mount(PaymentAssurance, { global })

    expect(wrapper.findAll('.ecommerce-payment-assurance__note').map(note => note.text())).toEqual([
      'Your card details go straight to Example\'s secure form. We never see or store your full card number.',
      'Your bank may ask you to confirm the payment (3-D Secure).',
    ])
  })

  it('takes the processor and the accepted cards from the module options', () => {
    ecommerce.paymentProcessor = 'Acme Payments'
    ecommerce.paymentGateway = 'Acme'
    ecommerce.cardBrands = ['visa', 'mastercard', 'maestro', 'amex', 'unknown']

    const wrapper = mount(PaymentAssurance, { global })

    expect(wrapper.get('.ecommerce-payment-assurance__processor').text()).toBe('Payments are processed by Acme Payments.')
    expect(wrapper.text()).toContain('Your card details go straight to Acme\'s secure form.')
    expect(cardMarks(wrapper).map(([brand, , label]) => [brand, label])).toEqual([
      ['visa', 'Visa'],
      ['mastercard', 'Mastercard'],
      ['maestro', 'Maestro'],
      ['amex', 'American Express'],
    ])
  })

  it('leaves out who processes the payment and whose form takes the card when the site names nobody', () => {
    ecommerce.paymentProcessor = ''
    ecommerce.paymentGateway = ''

    const wrapper = mount(PaymentAssurance, { global })

    expect(wrapper.find('.ecommerce-payment-assurance__processor').exists()).toBe(false)
    expect(wrapper.findAll('.ecommerce-payment-assurance__note').map(note => note.text())).toEqual([
      'Your bank may ask you to confirm the payment (3-D Secure).',
    ])
  })

  it('lets props override the module options', () => {
    ecommerce.cardBrands = ['visa', 'mastercard', 'amex']

    const wrapper = mount(PaymentAssurance, { global, props: { processor: 'Example Bank', gateway: 'Example Pay', cardBrands: ['mastercard'] } })

    expect(wrapper.get('.ecommerce-payment-assurance__processor').text()).toBe('Payments are processed by Example Bank.')
    expect(wrapper.text()).toContain('Your card details go straight to Example Pay\'s secure form.')
    expect(cardMarks(wrapper).map(([brand]) => brand)).toEqual(['mastercard'])
  })

  it('draws every card mark from SVG path data', () => {
    for (const mark of Object.values(CARD_MARKS)) {
      expect(mark.paths.length).toBeGreaterThan(0)
      for (const path of mark.paths) {
        expect(path.d).toMatch(/^M[\d.\s-]/)
      }
    }
  })

  it('hides the card marks when no brand is listed', () => {
    const wrapper = mount(PaymentAssurance, { global, props: { cardBrands: [] } })

    expect(wrapper.find('.ecommerce-payment-assurance__cards').exists()).toBe(false)
  })

  it('links to the site\'s payments page only when one is given', () => {
    expect(mount(PaymentAssurance, { global }).find('.ecommerce-payment-assurance__link').exists()).toBe(false)

    ecommerce.paymentInfoPath = '/privacy'
    const fromOptions = mount(PaymentAssurance, { global })
    expect(fromOptions.get('a.ecommerce-payment-assurance__link').attributes('href')).toBe('/privacy')
    expect(fromOptions.get('a.ecommerce-payment-assurance__link').text()).toBe('How we handle your payment')

    const fromProps = mount(PaymentAssurance, { global, props: { infoPath: '/payments', infoLabel: 'About payments' } })
    expect(fromProps.get('a.ecommerce-payment-assurance__link').attributes('href')).toBe('/payments')
    expect(fromProps.get('a.ecommerce-payment-assurance__link').text()).toBe('About payments')
  })

  it('takes the site\'s own link through the info slot', () => {
    const wrapper = mount(PaymentAssurance, { global, slots: { info: '<a class="site-info" href="/terms">Terms</a>' } })

    expect(wrapper.get('.ecommerce-payment-assurance__info .site-info').text()).toBe('Terms')
  })
})
