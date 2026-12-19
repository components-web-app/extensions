<template>
  <span class="cwa:block cwa:truncate">{{ title }}</span>
</template>

<script setup lang="ts">
import { useProductTitle } from './product-title'

const props = defineProps<{
  iri: string
}>()

const title = useProductTitle(() => props.iri)
</script>
