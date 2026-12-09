import { computed, ref, type WritableComputedRef } from 'vue'

interface BoundField {
  model: WritableComputedRef<unknown>
}

export function minorUnitDigits(currency: string, locale: string): number {
  return new Intl.NumberFormat(locale, { style: 'currency', currency }).resolvedOptions().maximumFractionDigits ?? 2
}

export function parseMinorUnits(text: string, digits: number, blank: number | null): number | null {
  const trimmed = text.trim()
  if (!trimmed) {
    return blank
  }
  const match = new RegExp(`^(\\d+)(?:\\.(\\d{0,${digits}}))?$`).exec(trimmed)
  if (!match) {
    return Number.NaN
  }
  return Number(match[1]) * 10 ** digits + Number((match[2] ?? '').padEnd(digits, '0') || 0)
}

export function formatMinorUnits(value: unknown, digits: number): string {
  return typeof value === 'number' && Number.isFinite(value) ? (value / 10 ** digits).toFixed(digits) : ''
}

export function parseWholeNumber(text: string, blank: number | null): number | null {
  const trimmed = text.trim()
  if (!trimmed) {
    return blank
  }
  return /^\d+$/.test(trimmed) ? Number(trimmed) : Number.NaN
}

export function formatWholeNumber(value: unknown): string {
  return typeof value === 'number' && Number.isFinite(value) ? String(value) : ''
}

export function textModel<M extends object>(base: M, parse: (text: string) => unknown, format: (value: unknown) => string): M {
  const source = (base as unknown as BoundField).model
  const typed = ref<string>()
  return {
    ...base,
    model: computed({
      get: () => typed.value !== undefined && Object.is(parse(typed.value), source.value) ? typed.value : format(source.value),
      set: (text: string | null | undefined) => {
        typed.value = text ?? ''
        source.value = parse(typed.value)
      },
    }),
  }
}

export function isUnreadable(value: unknown): boolean {
  return typeof value === 'number' && Number.isNaN(value)
}
