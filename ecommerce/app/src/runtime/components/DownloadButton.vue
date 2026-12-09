<template>
  <span class="ecommerce-download inline-flex flex-col gap-1">
    <button
      type="button"
      data-action="download"
      :class="buttonClass"
      :disabled="busy"
      :aria-busy="busy ? 'true' : undefined"
      :aria-label="`${label}: ${download.title} (${download.format})`"
      @click="start"
    >
      <slot :busy="busy">
        {{ busy ? 'Preparing…' : label }}
      </slot>
    </button>
    <span
      v-if="problem"
      role="alert"
      class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ problem }}
    </span>
  </span>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { navigateTo } from '#imports'
import { createAccountApi } from '../account/api'
import type { DownloadResource } from '../account/types'
import { createApiRequest, isApiUrl } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { describeError, errorStatus } from '../utils/errors'

const props = withDefaults(defineProps<{
  download: DownloadResource
  label?: string
  buttonClass?: string
}>(), {
  label: 'Download',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-3 py-1 text-sm disabled:opacity-50',
})

const DOWNLOAD_FAILED = 'This download could not be started. Please try again.'
const DOWNLOAD_ACCESS = '/errors/download-access'

const config = useEcommerceConfig()
const account = createAccountApi(createApiRequest(config.apiUrl))
const busy = ref(false)
const problem = ref<string | null>(null)

function refusal(thrown: unknown): string {
  const data = (thrown as { data?: { type?: unknown, detail?: unknown } } | null)?.data
  const detail = data?.detail
  return errorStatus(thrown) === 403 && data?.type === DOWNLOAD_ACCESS && typeof detail === 'string' && detail.trim() ? detail.trim() : describeError(thrown, DOWNLOAD_FAILED)
}

async function start() {
  if (busy.value) {
    return
  }
  busy.value = true
  problem.value = null
  try {
    const link = await account.downloadLink(props.download['@id'])
    if (!isApiUrl(config.apiUrl, link.url, window.location.origin)) {
      problem.value = DOWNLOAD_FAILED
      return
    }
    await navigateTo(link.url, { external: true })
  }
  catch (thrown) {
    problem.value = refusal(thrown)
  }
  finally {
    busy.value = false
  }
}
</script>
