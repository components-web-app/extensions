<template>
  <CwaUiFormSection
    title="Refund"
    description="Choose the products, and lower an amount to refund only part of it. The money goes back through the payment's gateway."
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
    <template v-if="chosen.length">
      <CwaUiInput
        v-model="reason"
        label="Reason"
        info="The customer sees this on their email and refund receipt."
        placeholder="Goodwill gesture"
        autocomplete="off"
      />
      <CwaUiTextarea
        v-model="note"
        label="Private note"
        info="Only admins see this."
      />
      <CwaUiToggle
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
    </template>
    <div>
      <CwaUiButton
        :label="total === null || !chosen.length ? 'Refund' : `Refund ${price(total)}`"
        tone="danger"
        :loading="running"
        :disabled="running || !chosen.length || !!problem"
        @click="submit"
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
}

const props = defineProps<{
  orderLines: RefundableLine[]
  refundedTotal: number
  currency: string
  locale: string
  running: boolean
}>()

const emit = defineEmits<{ refund: [request: RefundRequest, total: string] }>()

const digits = computed(() => minorUnitDigits(props.currency, props.locale))
const sign = computed(() => currencySymbol(props.currency, props.locale))
const amounts = reactive<Record<number, string | undefined>>({})
const reason = ref('')
const note = ref('')
const removeChoice = ref<boolean | null>(null)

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
const invalid = computed(() => chosen.value.find(line => !Number.isInteger(line.amount) || line.amount! < 1 || line.amount! > line.left))
const problem = computed(() => invalid.value ? `Enter an amount up to ${price(invalid.value.left)} for ${invalid.value.title}.` : null)
const total = computed(() => invalid.value ? null : chosen.value.reduce((sum, line) => sum + line.amount!, 0))
const removeDownloads = computed(() => removeChoice.value ?? (chosen.value.length > 0 && chosen.value.every(line => line.amount === line.left)))

function choose(position: number, value: boolean) {
  const line = lines.value.find(candidate => candidate.position === position)
  amounts[position] = value && line ? formatMinorUnits(line.left, digits.value) : undefined
}

function setAmount(position: number, value: string) {
  amounts[position] = value
}

watch(() => props.refundedTotal, () => {
  for (const line of props.orderLines) {
    amounts[line.position] = undefined
  }
  reason.value = ''
  note.value = ''
  removeChoice.value = null
})

function submit() {
  if (total.value === null || !chosen.value.length) {
    return
  }
  emit('refund', {
    lines: chosen.value.map(line => ({ position: line.position, amount: line.amount! })),
    reason: reason.value.trim() || null,
    note: note.value.trim() || null,
    removeDownloads: removeDownloads.value,
    refundedTotal: props.refundedTotal,
  }, price(total.value))
}
</script>
