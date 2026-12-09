import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import DownloadButton from '../src/runtime/components/DownloadButton.vue'
import { navigateTo, resetNuxt } from './stubs/imports'
import { api, deferred, global, httpError, routeApi } from './support'
import { download } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const linkFor = (id: string) => `POST ${api}/_api/downloads/${id}/link`
const signedUrl = 'https://shop.test/_api/downloads/d1/file?_expires=1&_signature=abc'

describe('DownloadButton', () => {
  beforeEach(() => resetNuxt())

  it('says what it downloads, with the site\'s label', async () => {
    const wrapper = mount(DownloadButton, { props: { download: download('d1'), label: 'Download file' }, global })

    expect(wrapper.get('button').text()).toBe('Download file')
    expect(wrapper.get('button').attributes('aria-label')).toBe('Download file: The Beekeeping Handbook (PDF)')
  })

  it('asks for a signed link and goes to it', async () => {
    const link = deferred<unknown>()
    const calls = routeApi({
      [linkFor('d1')]: () => link.promise,
    })
    const wrapper = mount(DownloadButton, { props: { download: download('d1') }, global })

    await wrapper.get('button[data-action="download"]').trigger('click')
    expect(wrapper.get('button[data-action="download"]').attributes('aria-busy')).toBe('true')
    await wrapper.get('button[data-action="download"]').trigger('click')
    link.resolve({ url: signedUrl, expiresAt: '2026-11-24T01:00:00+00:00' })
    await flushPromises()

    expect(calls.filter(call => call.key === linkFor('d1'))).toHaveLength(1)
    expect(calls.find(call => call.key === linkFor('d1'))?.options.body).toEqual({})
    expect(navigateTo).toHaveBeenCalledWith(signedUrl, { external: true })
    expect(wrapper.get('button[data-action="download"]').attributes('disabled')).toBeUndefined()
  })

  it('never follows a link away from the API', async () => {
    routeApi({
      [linkFor('d1')]: () => ({ url: 'https://elsewhere.test/file', expiresAt: '2026-11-24T01:00:00+00:00' }),
    })
    const wrapper = mount(DownloadButton, { props: { download: download('d1') }, global })

    await wrapper.get('button[data-action="download"]').trigger('click')
    await flushPromises()

    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.get('[role="alert"]').text()).toBe('This download could not be started. Please try again.')
  })

  it('shows the reason for a download-access refusal, and only a generic message otherwise', async () => {
    routeApi({
      [linkFor('d1')]: [() => {
        throw httpError(403, { type: '/errors/download-access', detail: 'Please verify your email address to download this file.' })
      }, () => {
        throw httpError(403, { detail: 'Access Denied.' })
      }, () => {
        throw httpError(403, { type: '/errors/403', detail: 'Access Denied.' })
      }, () => {
        throw httpError(500, { type: '/errors/download-access', detail: 'flysystem: unable to read' })
      }, () => {
        throw httpError(404, { detail: 'Not Found' })
      }],
    })
    const wrapper = mount(DownloadButton, { props: { download: download('d1') }, global })

    await wrapper.get('button[data-action="download"]').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('Please verify your email address to download this file.')

    for (let attempt = 0; attempt < 4; attempt++) {
      await wrapper.get('button[data-action="download"]').trigger('click')
      await flushPromises()
      expect(wrapper.get('[role="alert"]').text()).toBe('This download could not be started. Please try again.')
    }
  })
})
