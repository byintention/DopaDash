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

import IcalWidget from '../IcalWidget.vue'

describe('IcalWidget', () => {
  beforeEach(() => {
    api.get.mockReset()
    api.post.mockReset()
  })

  it('renders all-day events first in a table', () => {
    const wrapper = mount(IcalWidget, {
      props: {
        widgetData: {
          events: [
            {
              summary: 'Morning Meeting',
              dtstart: '2026-01-27T09:00:00Z',
              allDay: false
            },
            {
              summary: 'All Day Event',
              dtstart: '20260127',
              allDay: true
            }
          ]
        },
        mode: 'main'
      }
    })

    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0].text()).toContain('All day')
    expect(rows[0].text()).toContain('All Day Event')
    expect(rows[0].find('mark').exists()).toBe(true)
    expect(rows[1].text()).toContain('Morning Meeting')
    expect(rows[1].findAll('td')).toHaveLength(2)
    expect(rows[1].find('mark').exists()).toBe(true)
  })

  it('adds a feed and shows it in the configured list', async () => {
    api.post.mockResolvedValue({ data: { success: true } })
    api.get.mockResolvedValue({
      data: {
        'widget-ical': {
          feeds: [{ url: 'https://ticktick.com/pub/calendar/feeds/ulb0gtm2qtd2/basic.ics' }],
          events: []
        }
      }
    })

    const wrapper = mount(IcalWidget, {
      props: {
        widgetData: { feeds: [], events: [] },
        mode: 'settings'
      }
    })

    await wrapper.find('input[type="url"]').setValue('https://ticktick.com/pub/calendar/feeds/ulb0gtm2qtd2/basic.ics')
    await wrapper.find('button.primary').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith(
      '/writeWidgetData',
      { feeds: [{ url: 'https://ticktick.com/pub/calendar/feeds/ulb0gtm2qtd2/basic.ics' }] },
      { params: { widget: 'widget-ical', path: 'settings.json' } }
    )
    expect(api.get).toHaveBeenCalledWith('/services/widgets/ical')
    expect(wrapper.emitted('update-data')).toBeTruthy()
  })
})
