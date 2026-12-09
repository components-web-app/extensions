export type AccountSection = 'dashboard' | 'profile' | 'password' | 'addresses' | 'orders'

export type AccountPage = AccountSection | 'order' | 'receipt'

export interface AccountMenuOption {
  section: AccountSection
  label?: string
  enabled?: boolean
}

export interface AccountMenuEntry {
  section: AccountSection
  label: string
  path: string
}

export interface AccountHeading {
  title?: string
  subtitle?: string
}

export type AccountHeadings = Partial<Record<AccountPage, AccountHeading>>

export const ACCOUNT_SECTION_PATHS: Record<AccountSection, string> = {
  dashboard: '',
  profile: '/profile',
  password: '/password',
  addresses: '/addresses',
  orders: '/orders',
}

export const DEFAULT_ACCOUNT_MENU: AccountMenuOption[] = [
  { section: 'dashboard', label: 'Dashboard' },
  { section: 'profile', label: 'Personal information' },
  { section: 'password', label: 'Change password' },
  { section: 'addresses', label: 'Address book' },
  { section: 'orders', label: 'Order history' },
]

export const ALWAYS_AVAILABLE_SECTIONS: AccountSection[] = ['dashboard', 'profile', 'addresses', 'orders']

export const DEFAULT_ACCOUNT_HEADINGS: Record<AccountPage, AccountHeading> = {
  dashboard: { title: 'My account' },
  profile: { title: 'Your profile' },
  password: { title: 'Change password' },
  addresses: { title: 'Address book' },
  orders: { title: 'Order history' },
  order: { title: 'Order' },
  receipt: { title: 'Receipt' },
}

const DEFAULT_LABELS = Object.fromEntries(DEFAULT_ACCOUNT_MENU.map(entry => [entry.section, entry.label])) as Record<AccountSection, string>

export function isAccountSection(value: unknown): value is AccountSection {
  return typeof value === 'string' && value in ACCOUNT_SECTION_PATHS
}

export function accountMenu(accountPath: string, options: AccountMenuOption[] = DEFAULT_ACCOUNT_MENU, available: AccountSection[] = ALWAYS_AVAILABLE_SECTIONS): AccountMenuEntry[] {
  const seen = new Set<AccountSection>()
  return options
    .filter(option => isAccountSection(option.section) && option.enabled !== false && available.includes(option.section))
    .filter(option => !seen.has(option.section) && !!seen.add(option.section))
    .map(option => ({
      section: option.section,
      label: option.label || DEFAULT_LABELS[option.section],
      path: `${accountPath}${ACCOUNT_SECTION_PATHS[option.section]}`,
    }))
}

export function disabledSections(options: AccountMenuOption[] = DEFAULT_ACCOUNT_MENU): Set<AccountSection> {
  return new Set(options.filter(option => option.enabled === false).map(option => option.section))
}

export function accountHeadings(headings: AccountHeadings = {}): Record<AccountPage, AccountHeading> {
  return Object.fromEntries(Object.entries(DEFAULT_ACCOUNT_HEADINGS).map(([page, heading]) => [page, { ...heading, ...headings[page as AccountPage] }])) as Record<AccountPage, AccountHeading>
}
