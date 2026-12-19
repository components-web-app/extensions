import { computed, ref, watch } from 'vue'
import { useCwa } from '#imports'

export function useProductTitle(iri: () => string | undefined) {
  const $cwa = useCwa()
  const loading = ref(false)
  const product = computed(() => {
    const path = iri()
    return path ? $cwa.resources.getResource(path).value?.data as { title?: string } | undefined : undefined
  })

  watch(iri, async (path) => {
    if (!path || product.value) {
      loading.value = false
      return
    }
    loading.value = true
    await $cwa.fetchResource({ path }).catch(() => undefined)
    if (path === iri()) {
      loading.value = false
    }
  }, { immediate: true })

  return computed(() => loading.value ? 'Loading…' : product.value?.title || '—')
}
