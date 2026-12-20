/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({
    api: {
      get: vi.fn(),
      post: vi.fn()
    }
  })
}))

import IcalWidget from '../IcalWidget.vue'

describe('IcalWidget', () => {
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
})
