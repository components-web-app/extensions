import { computed, defineComponent, h, reactive, ref, type PropType, type Ref } from 'vue'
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
    orderOptions: { type: Array, required: true },
    searchLabel: { type: String, required: true },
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
    return () => h('div', { 'data-stub': 'row', 'data-dim': props.dim ? 'true' : undefined }, [h('strong', props.title), h('small', props.sub), slots.default?.()])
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
  props: { title: { type: String, default: undefined }, description: { type: String, default: undefined }, columns: { type: Number, default: undefined } },
  setup(props, { slots, attrs }) {
    return () => h('section', { 'data-section': props.title ?? '', ...attrs }, [props.title ? h('h3', props.title) : null, props.description ? h('p', props.description) : null, slots.default?.()])
  },
})

export const CwaUiDetailList = defineComponent({
  name: 'CwaUiDetailList',
  props: { items: { type: Array as PropType<{ label: string, value?: string | number | null }[]>, required: true } },
  setup(props) {
    return () => h('dl', { 'data-stub': 'details' }, props.items.flatMap(item => [h('dt', item.label), h('dd', item.value === undefined || item.value === null || item.value === '' ? '—' : String(item.value))]))
  },
})

export const CwaUiDataTable = defineComponent({
  name: 'CwaUiDataTable',
  props: {
    label: { type: String, required: true },
    columns: { type: Array as PropType<{ key: string, label: string }[]>, required: true },
    rows: { type: Array as PropType<Row[]>, required: true },
    empty: { type: String, default: 'None' },
  },
  setup(props, { slots }) {
    return () => h('table', { 'data-table': props.label }, [
      h('thead', h('tr', props.columns.map(column => h('th', column.label)))),
      h('tbody', props.rows.length
        ? props.rows.map(row => h('tr', props.columns.map(column => h('td', slots.cell ? slots.cell({ row, column, value: row[column.key] }) : String(row[column.key] ?? '—')))))
        : [h('tr', h('td', props.empty))]),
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

export const adminStubs = {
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
