import { Comment, Fragment, Text, computed, defineComponent, h, reactive, ref, type PropType, type Ref } from 'vue'
import { vi } from 'vitest'

type Row = Record<string, unknown>

export const listRows = ref<Row[]>([])

export const listRoute = ref({ segment: 'ecommerce', page: 'list' })

export function cwaAdminRoute(segment: string, page: string, iri?: string) {
  const name = `_cwa-${segment}-${page}${iri === undefined ? '' : '-iri'}`
  return iri === undefined ? { name } : { name, params: { iri } }
}

const fieldProps = {
  label: { type: String, default: undefined },
  labelHidden: Boolean,
  info: { type: String, default: undefined },
  description: { type: String, default: undefined },
  field: { type: String, default: undefined },
  model: { type: Object, default: undefined },
  modelValue: { type: null as unknown as PropType<unknown>, default: undefined },
  options: { type: Array, default: undefined },
  type: { type: String, default: undefined },
  disabled: Boolean,
  disabledReason: { type: String, default: undefined },
  readonly: Boolean,
  placeholder: { type: String, default: undefined },
  searchPlaceholder: { type: String, default: undefined },
  nullable: Boolean,
  optional: Boolean,
  min: { type: [Number, String], default: undefined },
  max: { type: [Number, String], default: undefined },
  step: { type: Number, default: undefined },
  endpoint: { type: String, default: undefined },
  width: { type: String, default: undefined },
  inputmode: { type: String, default: undefined },
  locale: { type: String, default: undefined },
  prefix: { type: String, default: undefined },
  suffix: { type: String, default: undefined },
  clearable: Boolean,
}

function field(name: string) {
  return defineComponent({
    name,
    props: fieldProps,
    emits: ['update:modelValue'],
    setup(props) {
      return () => h('div', { 'data-field': props.field ?? props.model?.field ?? props.label, 'data-kind': name }, props.label)
    },
  })
}

export const CwaAdminList = defineComponent({
  name: 'CwaAdminList',
  props: {
    title: { type: String, required: true },
    fetchUrl: { type: String, required: true },
    noun: { type: String, required: true },
    createNoun: { type: String, default: undefined },
    columns: { type: Array, required: true },
    defaultOrder: { type: Object, required: true },
    searchLabel: { type: String, required: true },
    choices: { type: Array, default: undefined },
  },
  setup(_props, { slots }) {
    return () => h('div', { 'data-stub': 'list' }, [
      h('div', { 'data-slot': 'filters' }, slots.filters?.()),
      ...listRows.value.map(data => h('div', { 'data-row': data['@id'] }, slots.item?.({ data, rawData: data, link: cwaAdminRoute(listRoute.value.segment, listRoute.value.page, data['@id'] as string) }))),
    ])
  },
})

export const CwaAdminListRow = defineComponent({
  name: 'CwaAdminListRow',
  props: { to: { type: Object, default: undefined }, title: { type: String, default: undefined }, sub: { type: String, default: undefined }, dim: Boolean, actions: Boolean },
  setup(props, { slots }) {
    return () => h('div', { 'data-stub': 'row', 'data-dim': props.dim ? 'true' : undefined }, [h('strong', props.title), h('small', props.sub), slots.phone ? h('div', { 'data-slot': 'phone' }, slots.phone()) : null, slots.default?.()])
  },
})

export const CwaAdminListCell = defineComponent({
  name: 'CwaAdminListCell',
  props: { align: { type: String, default: undefined } },
  setup(_props, { slots }) {
    return () => h('span', { 'data-stub': 'cell' }, slots.default?.())
  },
})

export const CwaUiBadge = defineComponent({
  name: 'CwaUiBadge',
  props: { tone: { type: String, default: 'neutral' }, dot: Boolean },
  setup(props, { slots }) {
    return () => h('span', { 'data-stub': 'badge', 'data-tone': props.tone }, slots.default?.())
  },
})

export const CwaUiDialog = defineComponent({
  name: 'CwaUiDialog',
  props: {
    title: { type: String, required: true },
    tabs: { type: Array as PropType<{ key: string, label: string }[]>, default: undefined },
    form: { type: Object, default: undefined },
    loading: Boolean,
    loadFailed: Boolean,
    noun: { type: String, default: undefined },
    createNoun: { type: String, default: undefined },
    placement: { type: String, default: undefined },
  },
  emits: ['close', 'save', 'retry'],
  setup(props, { slots, emit }) {
    return () => h('div', { 'data-stub': 'dialog' }, [
      h('h2', props.title),
      h('button', { 'data-dialog-save': '', 'onClick': () => emit('save') }, 'Save'),
      ...(props.tabs ?? [{ key: 'default', label: '' }]).map(tab => h('section', { 'data-tab': tab.key }, slots[tab.key]?.())),
    ])
  },
})

export const CwaUiFormSection = defineComponent({
  name: 'CwaUiFormSection',
  props: { title: { type: String, default: undefined }, description: { type: String, default: undefined }, columns: { type: Number, default: undefined }, colSpan: { type: Number, default: undefined } },
  setup(props, { slots, attrs }) {
    return () => h('section', { 'data-section': props.title ?? '', ...attrs }, [props.title ? h('h3', props.title) : null, props.description ? h('p', props.description) : null, slots.action?.(), slots.default?.()])
  },
})

export const CwaUiDetailList = defineComponent({
  name: 'CwaUiDetailList',
  props: { items: { type: Array as PropType<{ label: string, value?: string | number | null }[]>, required: true } },
  setup(props) {
    return () => h('dl', { 'data-stub': 'details' }, props.items.flatMap(item => [h('dt', item.label), h('dd', item.value === undefined || item.value === null || item.value === '' ? '—' : String(item.value))]))
  },
})

function countItems(nodes: unknown): number {
  return (Array.isArray(nodes) ? nodes : []).reduce((count: number, node) => {
    if (!node || typeof node !== 'object') return count
    const vnode = node as { type?: unknown, children?: unknown }
    if (vnode.type === Comment) return count
    if (vnode.type === Text && !String(vnode.children ?? '').trim()) return count
    if (vnode.type === Fragment) return count + countItems(vnode.children)
    return count + 1
  }, 0)
}

function hasContent(nodes: unknown[] | undefined): nodes is unknown[] {
  return countItems(nodes) > 0
}

export const CwaUiDataTable = defineComponent({
  name: 'CwaUiDataTable',
  props: {
    label: { type: String, required: true },
    columns: { type: Array as PropType<{ key: string, label: string, align?: 'end', nowrap?: boolean }[]>, required: true },
    rows: { type: Array as PropType<Row[]>, required: true },
    empty: { type: String, default: 'None' },
    summary: { type: Array as PropType<Row[]>, default: () => [] },
  },
  setup(props, { slots }) {
    return () => h('table', { 'data-table': props.label }, [
      h('thead', h('tr', props.columns.map(column => h('th', { 'data-nowrap': column.nowrap ? '' : undefined }, column.label)))),
      h('tbody', props.rows.length
        ? props.rows.flatMap((row) => {
            const note = slots.note?.({ row })
            return [
              h('tr', { 'data-row': '' }, props.columns.map(column => h('td', { 'data-column': column.key, 'data-nowrap': column.nowrap ? '' : undefined }, slots.cell ? slots.cell({ row, column, value: row[column.key] }) : String(row[column.key] ?? '—')))),
              ...hasContent(note) ? [h('tr', { 'data-note': '' }, h('td', { colspan: props.columns.length }, note))] : [],
            ]
          })
        : [h('tr', h('td', props.empty))]),
      props.summary.length ? h('tfoot', props.summary.map(row => h('tr', props.columns.map(column => h('td', slots.cell ? slots.cell({ row, column, value: row[column.key] }) : String(row[column.key] ?? '—')))))) : null,
    ])
  },
})

export const CwaUiItemList = defineComponent({
  name: 'CwaUiItemList',
  props: {
    items: { type: Array as PropType<{ key: string, title: string, sub?: string, end?: string, badge?: string, dim?: boolean }[]>, default: undefined },
    label: { type: String, required: true },
    empty: { type: String, default: 'None' },
    failed: { type: String, default: undefined },
  },
  emits: ['open', 'retry'],
  setup(props, { emit, slots }) {
    return () => h('div', { 'data-item-list': props.label }, [
      props.failed ? h('div', { 'data-stub': 'alert', 'data-tone': 'danger' }, [h('strong', props.failed), h('button', { type: 'button', onClick: () => emit('retry') }, 'Retry')]) : null,
      props.items?.length
        ? h('ul', props.items.map(item => h('li', { 'data-item': item.key, 'data-dim': item.dim ? '' : undefined }, [
            h('button', { 'type': 'button', 'data-open': '', 'onClick': () => emit('open', item.key) }, item.title),
            item.sub ? h('span', { 'data-sub': '' }, item.sub) : null,
            item.end ? h('span', { 'data-end': '' }, item.end) : null,
            item.badge ? h('span', { 'data-badge': '' }, item.badge) : null,
            slots.action?.({ item }),
          ])))
        : props.items ? h('p', { 'data-empty': '' }, props.empty) : props.failed ? null : h('p', { 'data-loading': '' }),
    ])
  },
})

export const CwaUiButton = defineComponent({
  name: 'CwaUiButton',
  props: { label: { type: String, default: undefined }, tone: { type: String, default: undefined }, variant: { type: String, default: undefined }, loading: Boolean, disabled: Boolean, disabledReason: { type: String, default: undefined } },
  emits: ['click'],
  setup(props, { emit }) {
    return () => h('button', { type: 'button', disabled: props.disabled || undefined, onClick: () => emit('click') }, props.label)
  },
})

export const CwaUiAlert = defineComponent({
  name: 'CwaUiAlert',
  props: { tone: { type: String, default: undefined }, title: { type: String, default: undefined } },
  setup(props, { slots }) {
    return () => h('div', { 'data-stub': 'alert', 'data-tone': props.tone }, [h('strong', props.title), slots.default?.(), slots.actions?.()])
  },
})

export const CwaAdminResourceId = defineComponent({
  name: 'CwaAdminResourceId',
  props: { iri: { type: String, default: undefined } },
  setup(props) {
    return () => h('code', { 'data-stub': 'resource-id' }, props.iri)
  },
})

export const CwaUiDescriptorFields = defineComponent({
  name: 'CwaUiDescriptorFields',
  props: { fields: { type: Array as PropType<{ name: string, label: string, type: string, secret?: boolean }[]>, required: true }, path: { type: String, default: undefined }, disabled: Boolean },
  setup(props) {
    return () => h('div', { 'data-stub': 'descriptor-fields' }, props.fields.map(descriptor => h('div', { 'data-field': props.path ? `${props.path}.${descriptor.name}` : descriptor.name, 'data-kind': descriptor.secret ? 'secret' : descriptor.type }, descriptor.label)))
  },
})

export const CwaUiStat = defineComponent({
  name: 'CwaUiStat',
  props: { label: { type: String, required: true }, value: { type: String, required: true }, change: { type: Object as PropType<{ text: string, direction: string, tone: string }>, default: undefined }, caption: { type: String, default: undefined }, loading: Boolean },
  setup(props, { slots }) {
    return () => h('div', { 'data-tile': props.label, 'data-loading': props.loading ? '' : undefined }, [props.value, slots.trend?.()])
  },
})

export const CwaUiSectionGrid = defineComponent({
  name: 'CwaUiSectionGrid',
  props: { columns: { type: Number, default: undefined } },
  setup(_props, { slots }) {
    return () => h('div', { 'data-stub': 'section-grid' }, slots.default?.())
  },
})

export const adminStubs = {
  CwaUiStat,
  CwaUiSectionGrid,
  CwaUiPeriodPicker: field('CwaUiPeriodPicker'),
  CwaUiDescriptorFields,
  CwaUiSecretInput: field('CwaUiSecretInput'),
  CwaAdminList,
  CwaAdminListRow,
  CwaAdminListCell,
  CwaAdminResourceId,
  CwaUiBadge,
  CwaUiDialog,
  CwaUiFormSection,
  CwaUiDetailList,
  CwaUiDataTable,
  CwaUiItemList,
  CwaUiButton,
  CwaUiAlert,
  CwaUiInput: field('CwaUiInput'),
  CwaUiNumber: field('CwaUiNumber'),
  CwaUiTextarea: field('CwaUiTextarea'),
  CwaUiSelect: field('CwaUiSelect'),
  CwaUiSegmented: field('CwaUiSegmented'),
  CwaUiToggle: field('CwaUiToggle'),
  CwaUiMultiSelect: field('CwaUiMultiSelect'),
  CwaUiDayRangePicker: field('CwaUiDayRangePicker'),
  CwaUiDatePicker: field('CwaUiDatePicker'),
}

export interface FakeAdminItem {
  ops?: { createEndpoint: string, resourceType?: string, defaultResource: unknown, validate?: (data: Record<string, unknown>) => unknown, endpoint?: Ref<string | undefined>, openCreated?: boolean, emit: (event: 'close' | 'reload') => void }
  localResourceData: Ref<Row | undefined>
  resource: Ref<Row | undefined>
  isAdding: Ref<boolean>
  isLoading: Ref<boolean>
  loadFailed: Ref<boolean>
  isUpdating: Ref<boolean>
  actionRunning: Ref<boolean>
  loadResource: ReturnType<typeof vi.fn>
  runAction: ReturnType<typeof vi.fn>
  saveResource: ReturnType<typeof vi.fn>
  deleteResource: ReturnType<typeof vi.fn>
  form: { model: (field: string) => unknown, unsavedFields: string[], fieldErrors: Record<string, string> }
}

function createAdminItem(): FakeAdminItem {
  const localResourceData = ref<Row | undefined>()
  const models = new Map<string, unknown>()
  return {
    localResourceData,
    resource: ref<Row | undefined>(),
    isAdding: ref(false),
    isLoading: ref(false),
    loadFailed: ref(false),
    isUpdating: ref(false),
    actionRunning: ref(false),
    loadResource: vi.fn(async () => localResourceData.value),
    runAction: vi.fn(async () => true),
    saveResource: vi.fn(async () => localResourceData.value),
    deleteResource: vi.fn(async () => true),
    form: reactive({
      unsavedFields: [] as string[],
      fieldErrors: {} as Record<string, string>,
      model(name: string) {
        if (!models.has(name)) {
          models.set(name, {
            field: name,
            model: computed({
              get: () => localResourceData.value?.[name],
              set: (value) => {
                if (localResourceData.value) {
                  localResourceData.value[name] = value
                }
              },
            }),
            state: computed(() => ({ status: 'idle', waiting: false, slow: false })),
          })
        }
        return models.get(name)
      },
    }),
  }
}

export let adminItem = createAdminItem()

export const nestedItems: FakeAdminItem[] = []

export function useCwaAdminItem(ops: NonNullable<FakeAdminItem['ops']>) {
  if (!adminItem.ops) {
    adminItem.ops = ops
    return adminItem
  }
  const nested = createAdminItem()
  nested.ops = ops
  nested.isAdding.value = ops.endpoint?.value === 'add'
  nestedItems.push(nested)
  return nested
}

export function showNested(item: FakeAdminItem, data: Row) {
  item.localResourceData.value = { ...data }
  item.resource.value = { ...data }
}

export function showItem(data: Row | undefined, adding = false) {
  adminItem.localResourceData.value = data ? { ...data } : undefined
  adminItem.resource.value = data ? { ...data } : undefined
  adminItem.isAdding.value = adding
}

export const confirm = vi.fn(async (_options: unknown) => true)

export function useCwaConfirm() {
  return confirm
}

export function resetAdmin() {
  adminItem = createAdminItem()
  nestedItems.length = 0
  listRows.value = []
  listRoute.value = { segment: 'ecommerce', page: 'list' }
  confirm.mockReset()
  confirm.mockResolvedValue(true)
}
