<template>
  <div class="ecommerce-checkout grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">
    <div class="flex flex-col gap-6">
      <p
        v-if="resumeError"
        role="alert"
      >
        {{ resumeError }}
      </p>
      <p
        v-else-if="ready && !basket.lines.value.length && !order"
        role="status"
      >
        Your basket is empty. <NuxtLink
          :to="shopPath"
          :class="linkClass"
        >Continue shopping</NuxtLink>
      </p>
      <template v-else>
        <section
          data-section="identity"
          :aria-labelledby="headingId('identity')"
          :class="sectionClass"
        >
          <h2
            :id="headingId('identity')"
            :class="headingClass"
          >
            1. You
          </h2>
          <EcommerceCheckoutIdentity :forgot-password-path="forgotPasswordPath" />
        </section>

        <section
          data-section="billing"
          :aria-labelledby="headingId('billing')"
          :class="sectionClass"
        >
          <h2
            :id="headingId('billing')"
            :class="headingClass"
          >
            2. Billing details
          </h2>
          <template v-if="signedIn">
            <template v-if="order">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <address class="not-italic">
                  <template
                    v-for="part of addressLines"
                    :key="part"
                  >
                    {{ part }}<br>
                  </template>
                </address>
                <button
                  v-if="!resumed"
                  type="button"
                  :class="linkClass"
                  :disabled="paying"
                  @click="editBilling"
                >
                  Change
                </button>
              </div>
              <EcommerceOrderNotes
                v-if="order.notes"
                :notes="order.notes"
                :label="notesLabel"
                heading-tag="h3"
                heading-class="mt-3 font-bold"
              />
            </template>
            <template v-else>
              <p
                v-if="basketChanged"
                role="status"
                class="mb-3"
              >
                Your basket has changed, so check your details and continue to payment again.
              </p>
              <EcommerceCheckoutBilling
                ref="billingForm"
                v-model="billing"
                :errors="billingErrors"
                :saved-addresses="savedAddresses"
                :disabled="placing"
                @submit="continueToPayment"
              >
                <div class="ecommerce-checkout__notes mb-3 flex flex-col gap-1">
                  <label :for="headingId('notes')">
                    {{ notesLabel }}<span class="text-sm opacity-75"> (optional)</span>
                  </label>
                  <textarea
                    :id="headingId('notes')"
                    ref="notesField"
                    v-model="notes"
                    name="notes"
                    rows="3"
                    :maxlength="NOTES_MAX_LENGTH"
                    :class="notesClass"
                    :disabled="placing"
                    :aria-invalid="notesError ? 'true' : undefined"
                    :aria-describedby="notesError ? headingId('notes-error') : undefined"
                  />
                  <p
                    v-if="notesError"
                    :id="headingId('notes-error')"
                    class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
                  >
                    {{ notesError }}
                  </p>
                </div>
                <EcommerceNotice
                  v-if="placeError"
                  tone="error"
                  class="mb-4 font-bold"
                >
                  {{ placeError }}
                </EcommerceNotice>
                <button
                  type="submit"
                  :class="buttonClass"
                  :disabled="placing || !basket.lines.value.length"
                  :aria-busy="placing"
                >
                  {{ placing ? 'Please wait…' : 'Continue to payment' }}
                </button>
              </EcommerceCheckoutBilling>
            </template>
          </template>
        </section>

        <section
          data-section="pay"
          :aria-labelledby="headingId('pay')"
          :class="sectionClass"
        >
          <h2
            :id="headingId('pay')"
            :class="headingClass"
          >
            3. Pay
          </h2>
          <template v-if="signedIn && order">
            <slot
              name="payment-assurance"
              :processor="config.paymentProcessor"
              :gateway="config.paymentGateway"
              :card-brands="config.cardBrands"
            >
              <EcommercePaymentAssurance :link-class="linkClass" />
            </slot>
            <p
              v-if="methodsStatus === 'loading'"
              role="status"
              class="text-sm"
            >
              Loading the ways to pay…
            </p>
            <p
              v-else-if="methodsStatus === 'failed'"
              role="alert"
              class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
            >
              {{ METHODS_FAILED }}
              <button
                type="button"
                :class="linkClass"
                @click="loadMethods"
              >
                Try again
              </button>
            </p>
            <p
              v-else-if="methodsStatus === 'ready' && !usable.length"
              role="alert"
              class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
            >
              {{ NO_METHODS }}
            </p>
            <template v-if="active">
              <EcommercePaymentMethodPicker
                v-model="methodCode"
                :methods="usable.map(({ method }) => method)"
                :disabled="paying"
                :legend="methodsLegend"
              />
              <component
                :is="active.entry.component"
                v-if="active.entry.payButton"
                :key="active.method.code"
                ref="methodComponent"
                v-bind="methodProps"
              />
            </template>
            <div
              v-if="order.termsAcceptanceRequired"
              class="ecommerce-checkout__terms mt-3 flex items-start gap-2"
            >
              <input
                :id="headingId('terms')"
                v-model="termsAccepted"
                type="checkbox"
                name="termsAccepted"
                class="mt-1"
                :disabled="paying"
                :aria-invalid="missingAgreement === 'terms' ? 'true' : undefined"
                :aria-describedby="missingAgreement === 'terms' ? headingId('pay-error') : undefined"
              >
              <label
                :for="headingId('terms')"
                class="text-sm"
              >{{ termsLabel }} <a
                :href="termsPath"
                target="_blank"
                rel="noopener"
                :class="linkClass"
              >{{ termsLinkLabel }}<span :style="visuallyHidden"> (opens in a new tab)</span></a></label>
            </div>
            <div
              v-if="order.immediateAccessConsentRequired"
              class="ecommerce-checkout__consent mt-3 flex items-start gap-2"
            >
              <input
                :id="headingId('consent')"
                v-model="immediateAccessConsent"
                type="checkbox"
                name="immediateAccessConsent"
                class="mt-1"
                :disabled="paying"
                :aria-invalid="missingAgreement === 'consent' ? 'true' : undefined"
                :aria-describedby="missingAgreement === 'consent' ? headingId('pay-error') : undefined"
              >
              <label
                :for="headingId('consent')"
                class="text-sm"
              >{{ immediateAccessConsentLabel }}</label>
            </div>
            <EcommerceNotice
              v-if="payError"
              :id="headingId('pay-error')"
              :tone="UNSETTLED.includes(payError) ? 'warning' : 'error'"
              class="my-4 font-bold"
            >
              {{ payError }}
            </EcommerceNotice>
            <button
              v-if="active?.entry.payButton"
              type="button"
              data-action="pay"
              :class="[buttonClass, 'mt-3']"
              :disabled="paying"
              :aria-busy="paying"
              @click="pay"
            >
              {{ paying ? 'Processing your payment…' : payLabel }}
            </button>
            <div
              v-else-if="active"
              class="ecommerce-checkout__wallet mt-3"
            >
              <component
                :is="active.entry.component"
                :key="active.method.code"
                ref="methodComponent"
                v-bind="methodProps"
              />
            </div>
          </template>
        </section>
      </template>
    </div>

    <aside
      :aria-labelledby="headingId('summary')"
      class="ecommerce-checkout__summary flex flex-col gap-4 self-start rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] p-4"
    >
      <h2
        :id="headingId('summary')"
        :class="headingClass"
      >
        Your order
      </h2>
      <EcommerceOrderSummary
        v-if="resumed && order"
        :order="order"
      />
      <template v-else>
        <EcommerceBasketLines readonly />
        <EcommerceCouponField v-if="basket.lines.value.length" />
        <EcommerceBasketSummary v-if="basket.lines.value.length" />
      </template>
    </aside>

    <EcommerceThreeDsChallenge
      v-if="challenge"
      :url="challenge.url"
      :fields="challenge.fields"
      :payment-id="challenge.paymentId"
      :origin="messageOrigin"
      teleport
      @complete="challengeFinished"
      @cancel="challengeFinished"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue'
import { navigateTo, useCwa } from '#imports'
import { createAccountApi } from '../account/api'
import type { CustomerAddressResource } from '../account/types'
import { apiOrigin, createApiRequest } from '../basket/api'
import { browserData, createCheckoutApi, isHttpsUrl, orderIdOf } from '../checkout/api'
import { addressLines as formatAddress, billingFields, emptyBillingAddress, validateBillingAddress } from '../checkout/billing'
import type { BillingField, OrderResource, PaymentMethodResource, PaymentOutcome } from '../checkout/types'
import type { CardBrand } from '../payment/card-brands'
import { paymentMethodRegistry } from '../payment/builtins'
import { usableMethods, type PayButtonMethod, type PaymentAgreementsState, type PaymentMethodProps, type UsableMethod } from '../payment/registry'
import { useBasket } from '../composables/useBasket'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { formatMoney } from '../utils/money'
import { describeError, errorStatus, violationsByField } from '../utils/errors'
import { visuallyHidden } from '../utils/visually-hidden'
import EcommerceBasketLines from './BasketLines.vue'
import EcommerceBasketSummary from './BasketSummary.vue'
import EcommerceCheckoutBilling from './CheckoutBilling.vue'
import EcommerceCheckoutIdentity from './CheckoutIdentity.vue'
import EcommerceCouponField from './CouponField.vue'
import EcommerceOrderNotes from './OrderNotes.vue'
import EcommerceOrderSummary from './OrderSummary.vue'
import EcommerceNotice from './Notice.vue'
import EcommercePaymentAssurance from './PaymentAssurance.vue'
import EcommercePaymentMethodPicker from './PaymentMethodPicker.vue'
import EcommerceThreeDsChallenge from './ThreeDsChallenge.vue'

const props = withDefaults(defineProps<{
  orderId?: string
  shopPath?: string
  forgotPasswordPath?: string
  sectionClass?: string
  headingClass?: string
  buttonClass?: string
  linkClass?: string
  immediateAccessConsentLabel?: string
  termsLabel?: string
  termsLinkLabel?: string
  termsPath?: string
  notesLabel?: string
  notesClass?: string
  methodsLegend?: string
}>(), {
  orderId: undefined,
  methodsLegend: 'How would you like to pay?',
  notesLabel: 'Extra notes',
  notesClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5 disabled:opacity-60',
  termsLabel: 'I agree to the',
  termsLinkLabel: 'Terms and Conditions',
  termsPath: '/terms',
  immediateAccessConsentLabel: 'I want my downloads straight away, and I understand that I lose my right to cancel once they are available in my account.',
  shopPath: '/',
  forgotPasswordPath: '/forgot-password',
  sectionClass: 'border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] pb-6',
  headingClass: 'mb-3 text-xl font-bold',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2 disabled:opacity-50',
  linkClass: 'text-[var(--ecommerce-link,inherit)] underline underline-offset-2',
})

defineSlots<{
  'payment-assurance'?: (props: { processor: string, gateway: string, cardBrands: CardBrand[] }) => unknown
}>()

const NOTES_MAX_LENGTH = 2000
const PLACE_FAILED = 'Your order could not be placed. Please try again.'
const CONSENT_NEEDED = 'Tick the box to agree to getting your downloads straight away before you pay.'
const DECLINED = 'Your payment was declined. Check your card details and that the billing address is the one your card is registered to, or use another card.'
const PAY_FAILED = 'Your payment could not be taken. Please try again.'
const IN_PROGRESS = 'A payment for this order is already being processed. Wait a few minutes and check your orders before trying again.'
const UNCONFIRMED = 'We could not confirm your payment with the card issuer. Check your orders before trying again.'
const STILL_WAITING = 'Your bank has not confirmed the payment yet. Wait a few minutes and check your orders before trying again.'
const SIGNED_OUT = 'You have been signed out. Sign in again to continue.'
const NOT_PAYABLE = 'This order can no longer be paid. Place a new order from your basket.'
const NOT_COMPLETED = 'Your payment was not completed. Please try again or choose another way to pay.'
const UNSETTLED = [IN_PROGRESS, UNCONFIRMED, STILL_WAITING]
const METHODS_FAILED = 'The ways to pay could not be loaded.'
const NO_METHODS = 'No way to pay is available right now. Please try again later.'

const $cwa = useCwa()
const basket = useBasket()
const config = useEcommerceConfig()
const { locale } = config
const request = createApiRequest(config.apiUrl)
const checkout = createCheckoutApi(request)
const signedIn = $cwa.auth.signedIn

const ready = ref(false)
const billing = ref(emptyBillingAddress(config.commonCountries[0]))
const savedAddresses = ref<CustomerAddressResource[]>([])
const billingErrors = ref<Partial<Record<BillingField, string>>>({})
const notes = ref('')
const notesError = ref<string | null>(null)
const order = ref<OrderResource | null>(null)
const orderRevision = ref(0)
const basketChanged = ref(false)
const placing = ref(false)
const placeError = ref<string | null>(null)
const paying = ref(false)
const immediateAccessConsent = ref(false)
const termsAccepted = ref(false)
const missingAgreement = ref<'terms' | 'consent' | null>(null)
const payError = ref<string | null>(null)
const challenge = ref<{ url: string, fields: Record<string, string>, paymentId: string } | null>(null)
const messageOrigin = ref('')
const billingForm = useTemplateRef<{ focusFirstError: () => Promise<void> }>('billingForm')
const notesField = useTemplateRef<HTMLTextAreaElement>('notesField')
const resumed = ref(false)
const resumeError = ref<string | null>(null)
const methodComponent = useTemplateRef<Partial<PayButtonMethod>>('methodComponent')
const registry = paymentMethodRegistry()
const methods = ref<PaymentMethodResource[] | null>(null)
const usable = ref<UsableMethod[]>([])
const methodsStatus = ref<'idle' | 'loading' | 'ready' | 'failed'>('idle')
const methodCode = ref<string | null>(null)
let completed = false
let methodsLoad = 0

const active = computed(() => usable.value.find(({ method }) => method.code === methodCode.value) ?? null)
const payLabel = computed(() => {
  const amount = order.value ? formatMoney(order.value.total, order.value.currency, locale) : ''
  return (active.value?.entry.payLabel ?? 'Pay {amount}').replace('{amount}', amount)
})
const agreements = computed<PaymentAgreementsState>(() => {
  const termsRequired = !!order.value?.termsAcceptanceRequired
  const consentRequired = !!order.value?.immediateAccessConsentRequired
  return {
    termsRequired,
    termsAccepted: termsAccepted.value,
    immediateAccessConsentRequired: consentRequired,
    immediateAccessConsent: immediateAccessConsent.value,
    ready: (!termsRequired || termsAccepted.value) && (!consentRequired || immediateAccessConsent.value),
  }
})
const methodProps = computed<Partial<PaymentMethodProps>>(() => {
  const current = order.value
  const method = active.value?.method
  if (!current || !method) {
    return {}
  }
  return {
    order: current,
    method,
    prepare: (extra?: Record<string, unknown>) => checkout.preparePayment(current['@id'], method.code, extra),
    submit: (payload: Record<string, unknown>) => submit(payload),
    requireAgreements,
    settle: () => settle(current),
    agreements: agreements.value,
    busy: paying.value,
    buttonClass: props.buttonClass,
  }
})

const addressLines = computed(() => formatAddress(order.value?.billingAddress, locale))

function headingId(section: string) {
  return `ecommerce-checkout-${section}`
}

function billingIsEmpty() {
  return Object.entries(billing.value).every(([field, value]) => field === 'country' || !value)
}

async function prefillBilling() {
  if (!signedIn.value || !billingIsEmpty()) {
    return
  }
  try {
    savedAddresses.value = (await createAccountApi(request).addresses()).member ?? []
  }
  catch {
    savedAddresses.value = []
  }
  const preferred = savedAddresses.value.find(saved => saved.default) ?? savedAddresses.value[0]
  if (preferred) {
    if (billingIsEmpty()) {
      billing.value = billingFields(preferred)
    }
    return
  }
  try {
    const last = await checkout.lastBillingAddress()
    if (last && billingIsEmpty()) {
      billing.value = { ...emptyBillingAddress(), ...Object.fromEntries(Object.entries(last).map(([key, value]) => [key, value ?? ''])) }
    }
  }
  catch {
    return
  }
}

async function loadMethods() {
  const current = order.value
  if (!current) {
    return
  }
  const load = ++methodsLoad
  methodsStatus.value = 'loading'
  try {
    methods.value ??= await checkout.paymentMethods()
    const found = await usableMethods(methods.value, registry, { order: current })
    if (load !== methodsLoad) {
      return
    }
    usable.value = found
    if (!found.some(({ method }) => method.code === methodCode.value)) {
      methodCode.value = found[0]?.method.code ?? null
    }
    methodsStatus.value = 'ready'
  }
  catch {
    if (load === methodsLoad) {
      methodsStatus.value = 'failed'
    }
  }
}

function dropOrder() {
  resumed.value = false
  order.value = null
  challenge.value = null
  paying.value = false
  payError.value = null
}

function editBilling() {
  dropOrder()
  basketChanged.value = false
}

function recheckBasket() {
  if (!completed && !resumed.value && order.value && basket.revision.value !== orderRevision.value) {
    dropOrder()
    basketChanged.value = true
  }
}

function forgetBilling() {
  billing.value = emptyBillingAddress(config.commonCountries[0])
  savedAddresses.value = []
  billingErrors.value = {}
  notes.value = ''
  notesError.value = null
  placeError.value = null
  basketChanged.value = false
}

function complete(paid: OrderResource) {
  completed = true
  return navigateTo(`${config.checkoutPath}/complete/${orderIdOf(paid['@id'])}`)
}

async function continueToPayment() {
  if (placing.value) {
    return
  }
  placeError.value = null
  notesError.value = null
  billingErrors.value = validateBillingAddress(billing.value)
  if (Object.keys(billingErrors.value).length) {
    await billingForm.value?.focusFirstError()
    return
  }
  placing.value = true
  const revision = basket.revision.value
  try {
    const placed = await checkout.placeOrder(billing.value, notes.value)
    if (revision !== basket.revision.value) {
      basketChanged.value = true
      return
    }
    basketChanged.value = false
    if (placed.state === 'paid') {
      await complete(placed)
      return
    }
    orderRevision.value = revision
    order.value = placed
  }
  catch (thrown) {
    billingErrors.value = violationsByField(thrown, 'billingAddress.')
    const others = violationsByField(thrown)
    notesError.value = others.notes ?? null
    const unrelated = Object.entries(others).filter(([path]) => !path.startsWith('billingAddress.') && path !== 'notes').map(([, message]) => message)
    if (Object.keys(billingErrors.value).length) {
      await billingForm.value?.focusFirstError()
    }
    else if (notesError.value) {
      placing.value = false
      await nextTick()
      notesField.value?.focus()
    }
    if (unrelated.length) {
      placeError.value = unrelated.join(' ')
    }
    else if (!Object.keys(billingErrors.value).length && !notesError.value) {
      placeError.value = errorStatus(thrown) === 401
        ? SIGNED_OUT
        : errorStatus(thrown) === 409 ? IN_PROGRESS : describeError(thrown, PLACE_FAILED)
    }
  }
  finally {
    placing.value = false
  }
}

function declinedMessage() {
  return active.value?.method.kind === 'card' ? DECLINED : NOT_COMPLETED
}

async function declined(message = declinedMessage()) {
  payError.value = message
  await methodComponent.value?.reset?.()
}

async function settle(current: OrderResource) {
  try {
    const latest = await checkout.order(current['@id'])
    if (latest.state === 'paid') {
      await complete(latest)
      return
    }
    const payment = latest.payments[latest.payments.length - 1]
    if (payment && ['challenge', 'pending', 'new'].includes(payment.status)) {
      payError.value = STILL_WAITING
    }
    else {
      await declined(payment ? declinedMessage() : PAY_FAILED)
    }
  }
  catch {
    payError.value = UNCONFIRMED
  }
}

async function refused(current: OrderResource, thrown: unknown) {
  const status = errorStatus(thrown)
  if (status === 409) {
    await settle(current)
    if (payError.value === STILL_WAITING) {
      payError.value = IN_PROGRESS
    }
  }
  else if (status === 502) {
    payError.value = UNCONFIRMED
  }
  else if (status === 401) {
    payError.value = SIGNED_OUT
  }
  else {
    await declined(describeError(thrown, PAY_FAILED))
  }
}

async function outcome(current: OrderResource, result: PaymentOutcome): Promise<'challenge' | 'redirect' | 'done'> {
  const action = result.action
  if (result.status === 'succeeded') {
    await complete(current)
  }
  else if (result.status === 'challenge' && action?.type === 'challenge' && action.url) {
    if (!isHttpsUrl(action.url)) {
      payError.value = UNCONFIRMED
      return 'done'
    }
    challenge.value = { url: action.url, fields: action.fields ?? {}, paymentId: result.paymentId }
    return 'challenge'
  }
  else if (result.status === 'failed') {
    await declined()
  }
  else if (result.status === 'pending' && action?.type === 'redirect') {
    if (!action.url || !isHttpsUrl(action.url)) {
      payError.value = UNCONFIRMED
      return 'done'
    }
    completed = true
    window.location.assign(action.url)
    return 'redirect'
  }
  else if (result.status === 'pending' && action?.type === 'client') {
    return 'done'
  }
  else if (result.status === 'pending' && !action) {
    await complete(current)
  }
  else {
    await settle(current)
  }
  return 'done'
}

function requireAgreements(): boolean {
  const current = order.value
  if (!current) {
    return false
  }
  missingAgreement.value = current.termsAcceptanceRequired && !termsAccepted.value
    ? 'terms'
    : current.immediateAccessConsentRequired && !immediateAccessConsent.value ? 'consent' : null
  if (missingAgreement.value) {
    payError.value = missingAgreement.value === 'terms' ? `Tick the box to agree to the ${props.termsLinkLabel} before you pay.` : CONSENT_NEEDED
    return false
  }
  return true
}

async function take(current: OrderResource, method: PaymentMethodResource, payload: () => Promise<Record<string, unknown>>): Promise<PaymentOutcome | null> {
  paying.value = true
  payError.value = null
  let waiting: 'challenge' | 'redirect' | 'done' = 'done'
  try {
    let body: Record<string, unknown>
    try {
      body = await payload()
    }
    catch (thrown) {
      payError.value = thrown instanceof Error ? thrown.message : PAY_FAILED
      return null
    }
    try {
      const result = await checkout.startPayment(current['@id'], {
        method: method.code,
        payload: body,
        browser: browserData(),
        immediateAccessConsent: !!current.immediateAccessConsentRequired && immediateAccessConsent.value,
        termsAccepted: !!current.termsAcceptanceRequired && termsAccepted.value,
      })
      waiting = await outcome(current, result)
      return result
    }
    catch (thrown) {
      await refused(current, thrown)
      return null
    }
  }
  finally {
    if (waiting === 'done') {
      paying.value = false
      recheckBasket()
    }
  }
}

async function submit(payload: Record<string, unknown>): Promise<PaymentOutcome | null> {
  const current = order.value
  const method = active.value?.method
  if (paying.value || !current || !method || !requireAgreements()) {
    return null
  }
  return await take(current, method, async () => payload)
}

async function pay() {
  const current = order.value
  const method = active.value?.method
  const component = methodComponent.value
  if (paying.value || !current || !method || !component?.payload || !requireAgreements()) {
    return
  }
  await take(current, method, () => component.payload!())
}

async function challengeFinished() {
  const current = order.value
  challenge.value = null
  if (current) {
    await settle(current)
  }
  paying.value = false
  recheckBasket()
}

watch(basket.revision, (revision) => {
  if (order.value && !resumed.value && revision !== orderRevision.value && !paying.value) {
    dropOrder()
    basketChanged.value = true
  }
})

watch(() => order.value?.['@id'], (iri) => {
  if (iri) {
    loadMethods()
  }
})

watch(signedIn, (now) => {
  if (now) {
    prefillBilling()
  }
  else {
    dropOrder()
    forgetBilling()
  }
})

async function resume(id: string) {
  try {
    const unpaid = await createAccountApi(request).order(id)
    if (unpaid.state === 'paid') {
      await complete(unpaid)
      return
    }
    if (unpaid.state !== 'awaiting_payment') {
      resumeError.value = NOT_PAYABLE
      return
    }
    orderRevision.value = basket.revision.value
    order.value = unpaid
    resumed.value = true
  }
  catch {
    resumeError.value = NOT_PAYABLE
  }
}

onMounted(async () => {
  messageOrigin.value = apiOrigin(config.apiUrl, window.location.origin)
  const basketLoaded = basket.load().catch(() => undefined)
  if (!signedIn.value) {
    await $cwa.auth.init().catch(() => undefined)
  }
  await Promise.all([basketLoaded, props.orderId && signedIn.value ? resume(props.orderId) : prefillBilling()])
  ready.value = true
})
</script>
