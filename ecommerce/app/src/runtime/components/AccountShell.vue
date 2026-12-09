<template>
  <div class="ecommerce-account">
    <slot
      name="breadcrumb"
      :crumbs="trail"
    >
      <component
        :is="components.breadcrumb"
        v-if="components.breadcrumb"
        :crumbs="trail"
      />
      <nav
        v-else
        aria-label="Breadcrumb"
        class="ecommerce-account__breadcrumb mb-4"
      >
        <ol class="flex flex-wrap gap-x-2 text-sm">
          <li
            v-for="(crumb, index) of trail"
            :key="index"
            :aria-current="index === trail.length - 1 ? 'page' : undefined"
            :class="index ? 'before:pr-2 before:content-[\'/\'] before:opacity-60' : undefined"
          >
            <NuxtLink
              v-if="crumb.to"
              :to="crumb.to"
              class="text-[var(--ecommerce-link,inherit)] hover:text-[var(--ecommerce-link-hover,inherit)]"
            >
              {{ crumb.label }}
            </NuxtLink>
            <template v-else>
              {{ crumb.label }}
            </template>
          </li>
        </ol>
      </nav>
    </slot>
    <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
      <nav
        :aria-label="menuLabel"
        class="ecommerce-account__menu w-full shrink-0 border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] bg-[var(--ecommerce-card,#fff)] p-1 lg:w-[var(--ecommerce-account-menu-width,280px)]"
      >
        <ul class="flex flex-col">
          <li
            v-for="entry of menu"
            :key="entry.section"
          >
            <NuxtLink
              :to="entry.path"
              :aria-current="entry.section === activeSection ? 'page' : undefined"
              :class="[
                'ecommerce-account__menu-link flex items-center gap-2 px-4 py-2 text-[var(--ecommerce-menu-link,inherit)] hover:bg-[var(--ecommerce-menu-hover,rgb(0_0_0/0.05))] hover:text-[var(--ecommerce-menu-on-hover,inherit)] focus-visible:bg-[var(--ecommerce-menu-hover,rgb(0_0_0/0.05))] focus-visible:text-[var(--ecommerce-menu-on-hover,inherit)]',
                entry.section === activeSection ? 'ecommerce-account__menu-link--active font-bold text-[var(--ecommerce-menu-active,inherit)]' : undefined,
              ]"
            >
              <slot
                name="menu-icon"
                :section="entry.section"
                :active="entry.section === activeSection"
              >
                <component
                  :is="components['menu-icon']"
                  v-if="components['menu-icon']"
                  :section="entry.section"
                  :active="entry.section === activeSection"
                />
              </slot>
              {{ entry.label }}
            </NuxtLink>
          </li>
        </ul>
      </nav>
      <div class="ecommerce-account__content min-w-0 grow">
        <div class="ecommerce-account__header flex flex-wrap items-start justify-between gap-4">
          <slot
            name="heading"
            :title="heading.title"
            :subtitle="heading.subtitle"
            :page="page"
          >
            <component
              :is="components.heading"
              v-if="components.heading"
              :title="heading.title"
              :subtitle="heading.subtitle"
              :page="page"
            />
            <h1
              v-else
              class="ecommerce-account__title ecommerce-page__heading text-2xl font-bold text-[var(--ecommerce-heading,inherit)]"
            >
              {{ heading.title }}
              <span
                v-if="heading.subtitle"
                class="ecommerce-account__subtitle mt-1 block text-sm font-normal text-[var(--ecommerce-subheading,inherit)]"
              >{{ heading.subtitle }}</span>
            </h1>
          </slot>
          <slot name="actions" />
        </div>
        <hr class="mb-4 mt-2 border-[var(--ecommerce-divider,rgb(0_0_0/0.1))]">
        <slot />
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, type Component } from 'vue'
import pageSlots from '#ecommerce-slots'
import type { AccountPage, AccountSection } from '../account/sections'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

export interface AccountCrumb {
  label: string
  to?: string
}

const props = withDefaults(defineProps<{
  page: AccountPage
  crumbs?: AccountCrumb[]
  title?: string
  subtitle?: string
  menuLabel?: string
  components?: Record<string, Component | undefined>
}>(), {
  crumbs: () => [],
  title: undefined,
  subtitle: undefined,
  menuLabel: 'Your account',
  components: () => pageSlots.account ?? {},
})

defineSlots<{
  'default'?: () => unknown
  'actions'?: () => unknown
  'breadcrumb'?: (props: { crumbs: AccountCrumb[] }) => unknown
  'heading'?: (props: { title: string, subtitle?: string, page: AccountPage }) => unknown
  'menu-icon'?: (props: { section: AccountSection, active: boolean }) => unknown
}>()

const PARENT_SECTIONS: Partial<Record<AccountPage, AccountSection>> = { order: 'orders', receipt: 'orders' }

const config = useEcommerceConfig()
const menu = computed(() => config.accountMenu)
const activeSection = computed<AccountSection | undefined>(() => PARENT_SECTIONS[props.page] ?? (props.page as AccountSection))

const heading = computed(() => {
  const configured = config.accountHeadings[props.page] ?? {}
  return { title: props.title ?? configured.title ?? '', subtitle: props.subtitle ?? configured.subtitle }
})

const trail = computed<AccountCrumb[]>(() => {
  const home = { label: config.accountHomeLabel, to: '/' }
  const section = menu.value.find(entry => entry.section === activeSection.value)
  const onDashboard = activeSection.value === 'dashboard' && !props.crumbs.length
  const items: AccountCrumb[] = [home, { label: config.accountHeadings.dashboard?.title || 'My account', to: onDashboard ? undefined : config.accountPath }]
  if (section && section.section !== 'dashboard') {
    items.push({ label: section.label, to: props.crumbs.length ? section.path : undefined })
  }
  return [...items, ...props.crumbs]
})
</script>
