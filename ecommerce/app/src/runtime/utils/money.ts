const formats = new Map<string, Intl.NumberFormat>()

function numberFormat(currency: string, locale: string): Intl.NumberFormat {
  const key = `${locale}|${currency}`
  let format = formats.get(key)
  if (!format) {
    format = new Intl.NumberFormat(locale, { style: 'currency', currency })
    formats.set(key, format)
  }
  return format
}

function majorUnits(format: Intl.NumberFormat, minorUnits: number): number {
  return minorUnits / 10 ** (format.resolvedOptions().maximumFractionDigits ?? 2)
}

export function formatMoney(minorUnits: number, currency: string, locale: string): string {
  const format = numberFormat(currency, locale)
  return format.format(majorUnits(format, minorUnits))
}

export function formatMoneyToParts(minorUnits: number, currency: string, locale: string): Intl.NumberFormatPart[] {
  const format = numberFormat(currency, locale)
  return format.formatToParts(majorUnits(format, minorUnits))
}

export function decimalAmount(minorUnits: number, currency: string): string {
  const digits = numberFormat(currency, 'en').resolvedOptions().maximumFractionDigits ?? 2
  return (minorUnits / 10 ** digits).toFixed(digits)
}
