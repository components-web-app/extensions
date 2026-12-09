const KIND_LABELS: Record<string, string> = {
  card: 'Card',
  paypal: 'PayPal',
  apple_pay: 'Apple Pay',
  google_pay: 'Google Pay',
  offline: 'Offline',
}

export function kindLabel(kind: string | null | undefined): string {
  return kind ? (KIND_LABELS[kind] ?? kind) : '—'
}
