<template>
  <CwaUiDialog
    v-if="localResourceData || isLoading || loadFailed"
    placement="right"
    :title="title"
    :tabs="tabs"
    :loading="isLoading"
    :load-failed="loadFailed"
    noun="order"
    @close="$emit('close')"
    @retry="loadResource()"
  >
    <template #details>
      <CwaUiFormSection title="Order">
        <CwaUiDetailList :items="summary" />
      </CwaUiFormSection>
      <CwaUiFormSection
        v-if="offlinePayment"
        title="Payment"
        :description="`Waiting for ${offlineAmount}${offlinePayment.label ? ` by ${offlinePayment.label}` : ''}. Mark the order paid once the money has arrived.`"
      >
        <div>
          <CwaUiButton
            label="Mark paid"
            :loading="actionRunning"
            @click="markPaid"
          />
        </div>
      </CwaUiFormSection>
      <CwaUiFormSection title="Lines">
        <CwaUiDataTable
          align-top
          label="Order lines"
          :columns="lineColumns"
          :rows="lines"
        />
      </CwaUiFormSection>
      <CwaUiFormSection title="Totals">
        <CwaUiDetailList :items="totals" />
      </CwaUiFormSection>
      <CwaUiFormSection title="Billing address">
        <CwaUiDetailList :items="address" />
      </CwaUiFormSection>
      <CwaUiFormSection
        v-if="order?.notes"
        title="Notes"
      >
        <p class="cwa:m-0 cwa:whitespace-pre-line cwa:text-control cwa:text-fg-secondary">
          {{ order.notes }}
        </p>
      </CwaUiFormSection>
      <CwaUiFormSection
        v-if="paid"
        title="Actions"
      >
        <div class="cwa:flex cwa:flex-wrap cwa:gap-2">
          <CwaUiButton
            label="Resend confirmation email"
            :loading="actionRunning"
            @click="resendConfirmation"
          />
          <CwaUiButton
            label="Regrant downloads"
            :loading="actionRunning"
            @click="regrantDownloads"
          />
        </div>
      </CwaUiFormSection>
      <CwaUiFormSection
        v-if="refunds.length"
        title="Refunds"
      >
        <CwaUiDataTable
          align-top
          label="Refunds"
          :columns="refundColumns"
          :rows="refunds"
        >
          <template #note="{ row }">
            <p
              v-if="row.recordedOnly"
              class="cwa:m-0"
            >
              {{ row.recordedBy ? `Recorded only, by ${row.recordedBy}` : 'Recorded only' }}
            </p>
            <p
              v-if="row.note"
              class="cwa:m-0"
            >
              Private note: {{ row.note }}
            </p>
          </template>
        </CwaUiDataTable>
      </CwaUiFormSection>
      <OrderRefund
        v-if="paid && order"
        :order-lines="refundableLines"
        :refunded-total="order.refundedTotal ?? 0"
        :postage="order.postage ?? 0"
        :refunded-postage="order.refundedPostage ?? 0"
        :currency="order.currency ?? 'GBP'"
        :locale="locale"
        :running="actionRunning"
        :record-only="order.refundableThroughProvider === false"
        :processor="paymentProcessor"
        :provider-problem="providerProblem"
        @refund="refund"
      />
    </template>
    <template #payments>
      <CwaUiFormSection>
        <CwaUiDataTable
          align-top
          label="Payments"
          :columns="paymentColumns"
          :rows="payments"
          empty="No payments"
        >
          <template #note="{ row }">
            <template v-if="row.message">
              Gateway message: {{ row.message }}
            </template>
          </template>
        </CwaUiDataTable>
      </CwaUiFormSection>
    </template>
    <template #downloads>
      <CwaUiFormSection>
        <CwaUiAlert
          v-if="downloadsFailed"
          tone="danger"
          title="The downloads couldn't be loaded."
        >
          <template #actions>
            <CwaUiButton
              label="Retry"
              @click="loadDownloads"
            />
          </template>
        </CwaUiAlert>
        <CwaUiDataTable
          align-top
          v-else
          label="Downloads"
          :columns="downloadColumns"
          :rows="downloads"
          empty="No downloads"
        />
      </CwaUiFormSection>
    </template>
    <template #info>
      <CwaUiFormSection>
        <CwaAdminResourceId :iri="order?.['@id']" />
      </CwaUiFormSection>
    </template>
  </CwaUiDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useCwa, useCwaAdminItem } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import type { BillingAddress } from '../checkout/types'
import { cardDescription } from '../utils/order'
import { displayState, fullName, money, orderStateLabel, shortDate, words } from './format'
import OrderRefund from './order-refund.vue'
import type { RefundRequest } from './order-refund.vue'

interface AdminOrderLine {
  sku: string
  title: string
  format: string
  unitPrice: number
  quantity: number
  discount: number
  total: number
  position?: number
  refundedAmount?: number
}

interface AdminRefund {
  number: number
  amount: number
  postage?: number
  reason?: string | null
  note?: string | null
  refundedAt: string
  recordedOnly?: boolean
  recordedBy?: string | null
  lines: { title: string, format: string, amount: number }[]
}

interface AdminPayment {
  gateway?: string
  kind?: string
  label?: string | null
  method?: string
  status?: string
  amount?: number
  currency?: string
  transactionId?: string | null
  gatewayMessage?: string | null
  cardType?: string | null
  lastFourDigits?: string | null
  requestedAt?: string
}

interface AdminOrder {
  '@id'?: string
  'number'?: string
  'state'?: string
  'email'?: string | null
  'currency'?: string
  'subtotal'?: number
  'discount'?: number
  'postage'?: number
  'total'?: number
  'couponCode'?: string | null
  'billingAddress'?: Partial<BillingAddress>
  'notes'?: string | null
  'lines'?: AdminOrderLine[]
  'payments'?: AdminPayment[]
  'refunds'?: AdminRefund[]
  'refundedTotal'?: number
  'refundedPostage'?: number
  'refundableThroughProvider'?: boolean
  'createdAt'?: string
  'paidAt'?: string | null
  'cancelledAt'?: string | null
  'refundedAt'?: string | null
}

interface AdminDownload {
  title: string
  format: string
  sku: string
  grantedAt: string
  downloadCount: number
  lastDownloadedAt?: string | null
  revokedAt?: string | null
}

const emit = defineEmits<{ close: [], reload: [] }>()

const $cwa = useCwa()
const { locale, paymentProcessor } = useEcommerceConfig()

const { localResourceData, isLoading, loadFailed, loadResource, runAction, actionRunning } = useCwaAdminItem({
  createEndpoint: '/orders',
  emit,
  resourceType: 'Order',
  defaultResource: () => ({}),
})

const order = computed(() => localResourceData.value as AdminOrder | undefined)
const paid = computed(() => order.value?.state === 'paid')
const title = computed(() => order.value?.number ? `Order ${order.value.number}` : 'Order')
const amount = (minor: unknown) => money(minor, order.value?.currency, locale)
const date = (value: unknown) => shortDate(value, locale)

const tabs = [
  { key: 'details', label: 'Details' },
  { key: 'payments', label: 'Payments' },
  { key: 'downloads', label: 'Downloads' },
  { key: 'info', label: 'Info' },
]

const summary = computed(() => [
  { label: 'State', value: order.value?.state ? orderStateLabel(displayState(order.value)) : undefined },
  { label: 'Email', value: order.value?.email },
  { label: 'Placed', value: date(order.value?.createdAt) },
  { label: 'Paid', value: date(order.value?.paidAt) },
  ...(order.value?.cancelledAt ? [{ label: 'Cancelled', value: date(order.value.cancelledAt) }] : []),
  ...(order.value?.refundedAt ? [{ label: 'Refunded', value: date(order.value.refundedAt) }] : []),
  { label: 'Coupon', value: order.value?.couponCode },
])

const lineColumns = [
  { key: 'item', label: 'Item' },
  { key: 'sku', label: 'SKU', nowrap: true },
  { key: 'price', label: 'Price', align: 'end' as const, nowrap: true },
  { key: 'quantity', label: 'Qty', align: 'end' as const, nowrap: true },
  { key: 'discount', label: 'Discount', align: 'end' as const, nowrap: true },
  { key: 'total', label: 'Total', align: 'end' as const, nowrap: true },
]

const lines = computed(() => (order.value?.lines ?? []).map(line => ({
  item: `${line.title} (${line.format})`,
  sku: line.sku,
  price: amount(line.unitPrice),
  quantity: line.quantity,
  discount: line.discount ? amount(line.discount) : undefined,
  total: amount(line.total),
})))

const totals = computed(() => [
  { label: 'Subtotal', value: amount(order.value?.subtotal) },
  { label: 'Discount', value: amount(order.value?.discount) },
  ...(order.value?.postage ? [{ label: 'Postage', value: amount(order.value.postage) }] : []),
  { label: 'Total', value: amount(order.value?.total) },
  ...(order.value?.refundedTotal ? [{ label: 'Refunded', value: amount(order.value.refundedTotal) }] : []),
])

const address = computed(() => {
  const billing = order.value?.billingAddress
  return [
    { label: 'Name', value: fullName(billing) },
    { label: 'Address', value: [billing?.address1, billing?.address2].filter(Boolean).join(', ') },
    { label: 'Town or city', value: billing?.city },
    { label: 'County or state', value: billing?.state },
    { label: 'Postcode', value: billing?.postalCode },
    { label: 'Country', value: billing?.country },
  ]
})

const offlinePayment = computed(() => order.value?.state === 'awaiting_payment'
  ? order.value.payments?.find(payment => payment.kind === 'offline' && payment.status === 'pending')
  : undefined)
const offlineAmount = computed(() => money(offlinePayment.value?.amount, offlinePayment.value?.currency ?? order.value?.currency, locale))

const paymentColumns = [
  { key: 'date', label: 'Date', nowrap: true },
  { key: 'gateway', label: 'Gateway' },
  { key: 'method', label: 'Method' },
  { key: 'status', label: 'Status', nowrap: true },
  { key: 'amount', label: 'Amount', align: 'end' as const, nowrap: true },
  { key: 'reference', label: 'Reference', nowrap: true },
]

const payments = computed(() => (order.value?.payments ?? []).map((payment) => {
  const card = cardDescription(payment)
  return {
    date: date(payment.requestedAt),
    gateway: payment.gateway,
    method: [words(payment.method), card ? `(${card})` : undefined].filter(Boolean).join(' '),
    status: words(payment.status),
    amount: money(payment.amount, payment.currency ?? order.value?.currency, locale),
    reference: payment.transactionId,
    message: payment.gatewayMessage,
  }
}))

const downloadColumns = [
  { key: 'item', label: 'Item' },
  { key: 'sku', label: 'SKU', nowrap: true },
  { key: 'granted', label: 'Granted', nowrap: true },
  { key: 'count', label: 'Downloads', align: 'end' as const, nowrap: true },
  { key: 'last', label: 'Last downloaded', nowrap: true },
  { key: 'revoked', label: 'Revoked', nowrap: true },
]

const downloadRows = ref<AdminDownload[]>([])
const downloadsFailed = ref(false)

const downloads = computed(() => downloadRows.value.map(download => ({
  item: `${download.title} (${download.format})`,
  sku: download.sku,
  granted: date(download.grantedAt),
  count: download.downloadCount,
  last: date(download.lastDownloadedAt),
  revoked: date(download.revokedAt),
})))

async function loadDownloads() {
  const iri = order.value?.['@id']
  if (!iri) {
    return
  }
  try {
    const { response } = $cwa.fetch({ path: `${iri}/downloads`, noQuery: true })
    const { _data: data } = await response
    downloadRows.value = (data as { member?: AdminDownload[] } | undefined)?.member ?? []
    downloadsFailed.value = false
  }
  catch {
    downloadsFailed.value = true
  }
}

watch(() => order.value?.['@id'], loadDownloads, { immediate: true })

async function markPaid() {
  const iri = order.value?.['@id']
  if (iri && await runAction({
    endpoint: `${iri}/mark-paid`,
    confirm: {
      title: `Mark order ${order.value?.number} as paid?`,
      lines: [
        { text: `Only do this once ${offlineAmount.value} has arrived.` },
        { text: 'The customer is emailed their confirmation and given any downloads.' },
        { text: 'This can\'t be undone.' },
      ],
      keep: 'Not yet',
      go: 'Mark paid',
      tone: 'accent',
    },
    success: 'Order marked as paid',
  })) {
    await loadDownloads()
  }
}

function resendConfirmation() {
  const iri = order.value?.['@id']
  return iri && runAction({ endpoint: `${iri}/confirmation-email`, success: 'Confirmation email sent' })
}

async function regrantDownloads() {
  const iri = order.value?.['@id']
  if (iri && await runAction({ endpoint: `${iri}/downloads/regrant`, success: 'Missing downloads granted' })) {
    await loadDownloads()
  }
}

const refundColumns = [
  { key: 'receipt', label: 'Receipt', nowrap: true },
  { key: 'date', label: 'Date', nowrap: true },
  { key: 'items', label: 'Products' },
  { key: 'amount', label: 'Amount', align: 'end' as const, nowrap: true },
  { key: 'reason', label: 'Reason' },
]

const refunds = computed(() => (order.value?.refunds ?? []).map(item => ({
  receipt: `${order.value?.number}-R${item.number}`,
  date: date(item.refundedAt),
  items: [
    ...item.lines.map(line => `${line.title} (${line.format}) ${amount(line.amount)}`),
    ...(item.postage ? [`Postage ${amount(item.postage)}`] : []),
  ].join(', '),
  amount: amount(item.amount),
  reason: item.reason,
  note: item.note,
  recordedOnly: item.recordedOnly,
  recordedBy: item.recordedBy,
})))

const refundableLines = computed(() => (order.value?.lines ?? []).map((line, index) => ({
  position: line.position ?? index,
  title: line.title,
  format: line.format,
  total: line.total,
  refundedAmount: line.refundedAmount ?? 0,
})))

const PROVIDER_FAILED = 424
const providerProblem = ref<string | null>(null)

watch(() => order.value?.refundedTotal, () => {
  providerProblem.value = null
})

function providerFailure(endpoint: string) {
  const failed = $cwa.resourcesManager.errors
    .filter(error => error.event?.endpoint === endpoint)
    .sort((a, b) => b.timestamp - a.timestamp)[0]
  return failed?.statusCode === PROVIDER_FAILED ? failed.detail : null
}

async function refund(request: RefundRequest, total: string) {
  const iri = order.value?.['@id']
  if (!iri) {
    return
  }
  const endpoint = `${iri}/refund`
  const recordOnly = !!request.recordOnly
  const downloads = request.removeDownloads ? 'The chosen products can no longer be downloaded.' : 'They keep their downloads.'
  const done = await runAction({
    endpoint,
    body: request,
    confirm: recordOnly
      ? {
          title: `Record a refund of ${total} for order ${order.value?.number}?`,
          lines: [
            { text: `This records the refund on the website only. Refund the money yourself in ${paymentProcessor || 'your payment provider'}.` },
            { text: `The customer is emailed that ${total} was refunded.` },
            { text: downloads },
            { text: 'This can\'t be undone.' },
          ],
          keep: 'Don\'t record it',
          go: `Record refund of ${total}`,
          tone: 'danger',
        }
      : {
          title: `Refund ${total} of order ${order.value?.number}?`,
          lines: [
            { text: `${total} goes back to the customer through the payment's gateway.` },
            { text: downloads },
            { text: 'This can\'t be undone.' },
          ],
          keep: 'Don\'t refund',
          go: `Refund ${total}`,
          tone: 'danger',
        },
    success: recordOnly ? `${total} refund recorded` : `${total} refunded`,
  })
  if (done) {
    providerProblem.value = null
    await loadDownloads()
    return
  }
  if (!recordOnly) {
    providerProblem.value = providerFailure(endpoint)
  }
}
</script>
