/**
 * @vitest-environment jsdom
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const api = {
  get: vi.fn(),
  post: vi.fn()
}

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({ api })
}))

import WordPressCveWidget from '../WordPressCveWidget.vue'

const makeExposure = (overrides = {}) => ({
  slug: 'example-plugin',
  uuid: 'uuid-1',
  title: 'Example Plugin - SQL Injection',
  score: 9.8,
  severity: 'Critical',
  cve: 'CVE-2026-1000',
  date: '2026-12-01',
  fix: 'update to 2.0.0 or newer',
  hits: [
    { site_id: '1', name: 'Alpha', url: 'https://alpha.test', version: '1.0.0', active: true },
    { site_id: '2', name: 'Beta', url: 'https://beta.test', version: '1.0.0', active: false }
  ],
  ...overrides
})

const makeWidgetData = (overrides = {}) => ({
  configured: true,
  generated_at: '2026-12-21T07:00:00Z',
  inventory_fetched_at: '2026-12-21T07:00:00Z',
  settings: { threshold: 8, include_inactive: true },
  exposures: [makeExposure()],
  summary: {
    pairs: 1,
    critical: 1,
    exposed_sites: 2,
    total_sites: 5,
    plugin_installs: 20
  },
  warnings: [],
  last_error: null,
  widget_info: { name: 'WordPress CVE' },
  ...overrides
})

describe('WordPressCveWidget', () => {
  beforeEach(() => {
    api.get.mockReset()
    api.post.mockReset()
  })

  it('renders the exposure summary and vulnerability details', () => {
    const wrapper = mount(WordPressCveWidget, {
      props: {
        widgetData: makeWidgetData(),
        mode: 'main'
      }
    })

    expect(wrapper.find('.wp-cve-summary-text').text()).toContain('1 open at CVSS >= 8.0 (1 critical)')
    const badge = wrapper.find('.wp-cve-badge')
    expect(badge.element.tagName).toBe('MARK')
    expect(badge.text()).toContain('9.8 Critical')
    expect(wrapper.text()).toContain('example-plugin')
    expect(wrapper.text()).toContain('Example Plugin - SQL Injection')
    expect(wrapper.text()).toContain('CVE-2026-1000')
    expect(wrapper.text()).toContain('update to 2.0.0 or newer')
    expect(wrapper.findAll('.wp-cve-hits li')).toHaveLength(2)
    expect(wrapper.text()).toContain('inactive')
  })

  it('collapses long affected-site lists until expanded', async () => {
    const hits = Array.from({ length: 10 }, (_, index) => ({
      site_id: String(index),
      name: `Site ${index}`,
      url: `https://site-${index}.test`,
      version: '1.0.0',
      active: true
    }))
    const wrapper = mount(WordPressCveWidget, {
      props: {
        widgetData: makeWidgetData({ exposures: [makeExposure({ hits })] }),
        mode: 'main'
      }
    })

    expect(wrapper.findAll('.wp-cve-hits li')).toHaveLength(8)
    expect(wrapper.find('.wp-cve-more').text()).toContain('Show 2 more sites')

    await wrapper.find('.wp-cve-more').trigger('click')
    expect(wrapper.findAll('.wp-cve-hits li')).toHaveLength(10)
  })

  it('renders a clean all-clear summary and warnings', () => {
    const wrapper = mount(WordPressCveWidget, {
      props: {
        widgetData: makeWidgetData({
          exposures: [],
          summary: { pairs: 0, critical: 0, exposed_sites: 0, total_sites: 5, plugin_installs: 20 },
          warnings: ['1 site unreadable.', '2 plugin lookups failed.']
        }),
        mode: 'main'
      }
    })

    expect(wrapper.find('.wp-cve-summary').classes()).toContain('all-clear')
    expect(wrapper.find('.wp-cve-summary-text').text()).toContain('No CVSS >= 8.0 exposure across 5 sites')
    expect(wrapper.findAll('.wp-cve-warnings li')).toHaveLength(2)
  })

  it('shows setup guidance when MainWP is not configured', () => {
    const wrapper = mount(WordPressCveWidget, {
      props: {
        widgetData: makeWidgetData({ configured: false, generated_at: null, exposures: [], summary: null }),
        mode: 'main'
      }
    })

    expect(wrapper.text()).toContain('MainWP is not configured')
    expect(wrapper.text()).toContain('MAINWP_URL')
  })

  it('saves threshold and inactive settings then reloads the report', async () => {
    api.post.mockResolvedValue({ data: { success: true } })
    api.get.mockResolvedValue({
      data: {
        'widget-wordpresscve': makeWidgetData({
          settings: { threshold: 9.5, include_inactive: false }
        })
      }
    })

    const wrapper = mount(WordPressCveWidget, {
      props: {
        widgetData: makeWidgetData(),
        mode: 'settings'
      }
    })

    await wrapper.find('#wp-cve-threshold').setValue('9.5')
    await wrapper.find('#wp-cve-inactive').setValue(false)
    await wrapper.find('button.primary').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith(
      '/writeWidgetData',
      { threshold: 9.5, include_inactive: false },
      { params: { widget: 'widget-wordpresscve', path: 'settings.json' } }
    )
    expect(api.get).toHaveBeenCalledWith('/services/widgets/wordpresscve')
    expect(wrapper.emitted('update-data')).toBeTruthy()
  })
})
