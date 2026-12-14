<template>
  <CwaUiFormSection
    title="Refund"
    :description="recordOnly
      ? `Choose the ${choices}, and lower an amount to record only part of it. This payment can't be refunded from here, so refund it at the payment provider and record it here.`
      : `Choose the ${choices}, and lower an amount to refund only part of it. The money goes back through the payment's gateway.`"
  >
    <div
      v-for="line of lines"
      :key="line.position"
      class="cwa:flex cwa:flex-col cwa:gap-2"
      :data-refund-line="line.position"
    >
      <CwaUiToggle
        :model-value="line.chosen"
        :label="line.label"
        @update:model-value="choose(line.position, !!$event)"
      />
      <CwaUiInput
        v-if="line.chosen"
        :model-value="amounts[line.position]"
        :label="`Amount to refund, up to ${price(line.left)}`"
        :prefix="sign"
        inputmode="decimal"
        autocomplete="off"
        @update:model-value="setAmount(line.position, $event ?? '')"
      />
    </div>
    <div
      v-if="postageLeft > 0"
      class="cwa:flex cwa:flex-col cwa:gap-2"
      data-refund-postage
    >
      <CwaUiToggle
        :model-value="postageChosen"
        :label="postageLabel"
        @update:model-value="choosePostage(!!$event)"
      />
      <CwaUiInput
        v-if="postageChosen"
        :model-value="postageAmount"
        :label="`Postage to refund, up to ${price(postageLeft)}`"
        :prefix="sign"
        inputmode="decimal"
        autocomplete="off"
        @update:model-value="postageAmount = $event ?? ''"
      />
    </div>
    <template v-if="anything">
      <CwaUiInput
        v-model="reason"
        label="Reason"
        :info="recordOnly || providerProblem ? 'The customer sees this on their email and refund receipt. A refund recorded on the website only needs one.' : 'The customer sees this on their email and refund receipt.'"
        placeholder="Goodwill gesture"
        autocomplete="off"
      />
      <CwaUiTextarea
        v-model="note"
        label="Private note"
        info="Only admins see this."
      />
      <CwaUiToggle
        v-if="chosen.length"
        :model-value="removeDownloads"
        label="Remove downloads"
        info="The chosen products can no longer be downloaded."
        @update:model-value="removeChoice = !!$event"
      />
      <CwaUiAlert
        v-if="problem"
        tone="danger"
        :title="problem"
        data-refund-problem
      />
      <CwaUiAlert
        v-if="recordOnly"
        tone="warning"
        :title="recordOnlyWarning"
        data-refund-record-only
      />
      <CwaUiAlert
        v-else-if="providerProblem"
        tone="danger"
        :title="providerProblem"
        data-refund-provider-failed
      >
        {{ recordOnlyWarning }}
        <template #actions>
          <CwaUiButton
            label="Record it on the website only"
            tone="danger"
            :loading="running"
            :disabled="running || !!problem || !reasonGiven"
            @click="submit(true)"
          />
        </template>
      </CwaUiAlert>
    </template>
    <div>
      <CwaUiButton
        :label="buttonLabel"
        tone="danger"
        :loading="running"
        :disabled="running || !anything || !!problem || (recordOnly && !reasonGiven)"
        @click="submit(recordOnly)"
      />
    </div>
  </CwaUiFormSection>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { formatMoney } from '../utils/money'
import { currencySymbol } from './format'
import { formatMinorUnits, minorUnitDigits, parseMinorUnits } from './models'

export interface RefundableLine {
  position: number
  title: string
  format: string
  total: number
  refundedAmount: number
}

export interface RefundRequest {
  lines: { position: number, amount: number }[]
  reason: string | null
  note: string | null
  removeDownloads: boolean
  refundedTotal: number
  postage?: number
  recordOnly?: true
}

const props = defineProps<{
  orderLines: RefundableLine[]
  refundedTotal: number
  postage?: number
  refundedPostage?: number
  currency: string
  locale: string
  running: boolean
  recordOnly?: boolean
  processor?: string
  providerProblem?: string | null
}>()

const emit = defineEmits<{ refund: [request: RefundRequest, total: string] }>()

const digits = computed(() => minorUnitDigits(props.currency, props.locale))
const sign = computed(() => currencySymbol(props.currency, props.locale))
const amounts = reactive<Record<number, string | undefined>>({})
const reason = ref('')
const note = ref('')
const removeChoice = ref<boolean | null>(null)
const postageAmount = ref<string | undefined>(undefined)

const price = (minor: number) => formatMoney(minor, props.currency, props.locale)

const lines = computed(() => props.orderLines
  .map(line => ({ ...line, left: line.total - line.refundedAmount }))
  .filter(line => line.left > 0)
  .map(line => ({
    ...line,
    label: `${line.title} (${line.format}), ${line.refundedAmount ? `${price(line.left)} left of ${price(line.total)}` : price(line.total)}`,
    chosen: amounts[line.position] !== undefined,
    amount: parseMinorUnits(amounts[line.position] ?? '', digits.value, null),
  })))
const chosen = computed(() => lines.value.filter(line => line.chosen))
const postageLeft = computed(() => (props.postage ?? 0) - (props.refundedPostage ?? 0))
const postageLabel = computed(() => `Postage, ${props.refundedPostage ? `${price(postageLeft.value)} left of ${price(props.postage ?? 0)}` : price(postageLeft.value)}`)
const postageChosen = computed(() => postageAmount.value !== undefined)
const postage = computed(() => postageChosen.value ? parseMinorUnits(postageAmount.value ?? '', digits.value, null) : 0)
const postageInvalid = computed(() => postageChosen.value && (!Number.isInteger(postage.value) || postage.value! < 1 || postage.value! > postageLeft.value))
const choices = computed(() => postageLeft.value > 0 ? 'products or postage' : 'products')
const anything = computed(() => chosen.value.length > 0 || postageChosen.value)
const invalid = computed(() => chosen.value.find(line => !Number.isInteger(line.amount) || line.amount! < 1 || line.amount! > line.left))
const problem = computed(() => {
  if (invalid.value) {
    return `Enter an amount up to ${price(invalid.value.left)} for ${invalid.value.title}.`
  }
  return postageInvalid.value ? `Enter an amount up to ${price(postageLeft.value)} for postage.` : null
})
const total = computed(() => problem.value ? null : chosen.value.reduce((sum, line) => sum + line.amount!, postage.value ?? 0))
const reasonGiven = computed(() => reason.value.trim() !== '')
const recordOnlyWarning = computed(() => `This records the refund on the website only. Refund the money yourself in ${props.processor || 'your payment provider'}.`)
const buttonLabel = computed(() => {
  const amount = total.value === null || !anything.value ? null : price(total.value)
  if (props.recordOnly) {
    return amount ? `Record refund of ${amount}` : 'Record refund'
  }
  return amount ? `Refund ${amount}` : 'Refund'
})
const removeDownloads = computed(() => removeChoice.value ?? (chosen.value.length > 0 && chosen.value.every(line => line.amount === line.left)))

function choose(position: number, value: boolean) {
  const line = lines.value.find(candidate => candidate.position === position)
  amounts[position] = value && line ? formatMinorUnits(line.left, digits.value) : undefined
}

function choosePostage(value: boolean) {
  postageAmount.value = value ? formatMinorUnits(postageLeft.value, digits.value) : undefined
}

function setAmount(position: number, value: string) {
  amounts[position] = value
}

watch(() => props.refundedTotal, () => {
  for (const line of props.orderLines) {
    amounts[line.position] = undefined
  }
  postageAmount.value = undefined
  reason.value = ''
  note.value = ''
  removeChoice.value = null
})

function submit(recordOnly: boolean) {
  if (total.value === null || !anything.value || (recordOnly && !reasonGiven.value)) {
    return
  }
  emit('refund', {
    lines: chosen.value.map(line => ({ position: line.position, amount: line.amount! })),
    ...(postageChosen.value ? { postage: postage.value! } : {}),
    reason: reason.value.trim() || null,
    note: note.value.trim() || null,
    removeDownloads: removeDownloads.value,
    refundedTotal: props.refundedTotal,
    ...(recordOnly ? { recordOnly: true as const } : {}),
  }, price(total.value))
}
</script>
