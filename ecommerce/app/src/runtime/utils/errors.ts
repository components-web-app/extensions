export interface Violation {
  propertyPath?: string
  message?: string
}

export function errorStatus(error: unknown): number | undefined {
  const candidate = error as { status?: number, statusCode?: number, response?: { status?: number } } | null
  return candidate?.status ?? candidate?.statusCode ?? candidate?.response?.status
}

export function violationsOf(error: unknown): Violation[] {
  const status = errorStatus(error)
  if (status === undefined || status < 400 || status >= 500) {
    return []
  }
  const violations = (error as { data?: { violations?: unknown } } | null)?.data?.violations
  return Array.isArray(violations)
    ? violations.filter((violation): violation is Violation => typeof violation?.message === 'string' && violation.message !== '')
    : []
}

export function describeError(error: unknown, fallback: string): string {
  const messages = [...new Set(violationsOf(error).map(violation => violation.message as string))]
  return messages.length ? messages.join(' ') : fallback
}

export function violationsByField(error: unknown, prefix = ''): Record<string, string> {
  const fields: Record<string, string> = {}
  for (const violation of violationsOf(error)) {
    const path = violation.propertyPath ?? ''
    if (prefix && !path.startsWith(prefix)) {
      continue
    }
    const field = path.slice(prefix.length)
    fields[field] = fields[field] ? `${fields[field]} ${violation.message}` : violation.message as string
  }
  return fields
}

export class DescribedError extends Error {
  constructor(message: string, cause: unknown) {
    super(message, { cause })
  }
}

export function formViewErrors(view: unknown): string[] {
  const node = view as { vars?: { errors?: unknown[] }, children?: unknown[] } | null
  if (!node || typeof node !== 'object') {
    return []
  }
  const own = (node.vars?.errors ?? []).filter((error): error is string => typeof error === 'string')
  return [...own, ...(node.children ?? []).flatMap(formViewErrors)]
}

export function describeFormError(error: unknown, fallback: string): string {
  const status = errorStatus(error)
  const messages = status && status >= 400 && status < 500
    ? [...new Set(formViewErrors((error as { data?: { formView?: unknown } } | null)?.data?.formView))]
    : []
  return messages.length ? messages.join(' ') : fallback
}
