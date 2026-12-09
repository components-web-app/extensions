import type { BillingAddress, BillingField } from './types'

export function billingFields(address: Partial<BillingAddress>): ReturnType<typeof emptyBillingAddress> {
  const empty = emptyBillingAddress()
  return Object.fromEntries(Object.keys(empty).map(key => [key, address[key as BillingField] ?? ''])) as ReturnType<typeof emptyBillingAddress>
}

export function billingPayload(address: ReturnType<typeof emptyBillingAddress>): BillingAddress {
  const blank = (value: string) => value.trim() === '' ? null : value.trim()
  return {
    firstName: address.firstName.trim(),
    lastName: address.lastName.trim(),
    address1: address.address1.trim(),
    address2: blank(address.address2),
    city: address.city.trim(),
    postalCode: blank(address.postalCode),
    country: address.country.trim().toUpperCase(),
    state: address.country.trim().toUpperCase() === 'US' ? blank(address.state)?.toUpperCase() ?? null : null,
  }
}

export function addressSummary(address: Partial<BillingAddress>): string {
  return [`${address.firstName ?? ''} ${address.lastName ?? ''}`.trim(), address.address1, address.address2, address.city, address.postalCode, address.state, address.country]
    .filter(part => !!part && `${part}`.trim() !== '')
    .join(', ')
}

export function emptyBillingAddress(country = ''): Required<{ [K in BillingField]: string }> {
  return { firstName: '', lastName: '', address1: '', address2: '', city: '', postalCode: '', country, state: '' }
}

const REQUIRED: [BillingField, string][] = [
  ['firstName', 'Enter your first name.'],
  ['lastName', 'Enter your last name.'],
  ['address1', 'Enter the first line of your address.'],
  ['city', 'Enter your town or city.'],
]

const MAX_LENGTHS: Partial<Record<BillingField, number>> = {
  firstName: 100,
  lastName: 100,
  address1: 100,
  address2: 100,
  city: 80,
  postalCode: 20,
}

const COUNTRIES_WITHOUT_POSTCODES = new Set(['IE'])

function text(value: string | null | undefined): string {
  return (value ?? '').trim()
}

export function validateBillingAddress(address: BillingAddress): Partial<Record<BillingField, string>> {
  const errors: Partial<Record<BillingField, string>> = {}
  const country = text(address.country).toUpperCase()
  for (const [field, message] of REQUIRED) {
    if (!text(address[field])) {
      errors[field] = message
    }
  }
  if (!text(address.postalCode) && !COUNTRIES_WITHOUT_POSTCODES.has(country)) {
    errors.postalCode = 'Enter your postcode.'
  }
  if (!/^[A-Z]{2}$/.test(country)) {
    errors.country = 'Choose your country.'
  }
  if (country === 'US' && !/^[A-Z]{2}$/i.test(text(address.state))) {
    errors.state = 'Choose your state.'
  }
  for (const [field, max] of Object.entries(MAX_LENGTHS) as [BillingField, number][]) {
    if (!errors[field] && text(address[field]).length > max) {
      errors[field] = `Use ${max} characters or fewer.`
    }
  }
  return errors
}

export function normaliseBillingAddress(address: BillingAddress): BillingAddress {
  const country = text(address.country).toUpperCase()
  const normalised: BillingAddress = {
    firstName: text(address.firstName),
    lastName: text(address.lastName),
    address1: text(address.address1),
    city: text(address.city),
    country,
  }
  if (text(address.address2)) {
    normalised.address2 = text(address.address2)
  }
  if (text(address.postalCode)) {
    normalised.postalCode = text(address.postalCode)
  }
  if (country === 'US' && text(address.state)) {
    normalised.state = text(address.state).toUpperCase()
  }
  return normalised
}

const COUNTRY_CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(' ')

export function countryOptions(locale: string): { value: string, label: string }[] {
  let names: Intl.DisplayNames | undefined
  try {
    names = new Intl.DisplayNames([locale], { type: 'region' })
  }
  catch {
    names = undefined
  }
  return COUNTRY_CODES
    .map(code => ({ value: code, label: names?.of(code) ?? code }))
    .sort((a, b) => a.label.localeCompare(b.label, locale))
}

export function countryName(code: string, locale: string): string {
  try {
    return new Intl.DisplayNames([locale], { type: 'region' }).of(code) ?? code
  }
  catch {
    return code
  }
}

export function addressLines(address: Partial<BillingAddress> | null | undefined, locale: string): string[] {
  if (!address) {
    return []
  }
  return [
    [address.firstName, address.lastName].filter(Boolean).join(' '),
    address.address1,
    address.address2,
    [address.city, address.state, address.postalCode].filter(Boolean).join(' '),
    address.country ? countryName(address.country, locale) : null,
  ].filter((part): part is string => Boolean(part))
}

export const US_STATES = 'AL AK AZ AR CA CO CT DE DC FL GA HI ID IL IN IA KS KY LA ME MD MA MI MN MS MO MT NE NV NH NJ NM NY NC ND OH OK OR PA RI SC SD TN TX UT VT VA WA WV WI WY AS GU MP PR VI'.split(' ')
