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

import ServerStatusWidget from '../ServerStatusWidget.vue'

describe('ServerStatusWidget', () => {
  it('renders sites in a table with ping times', () => {
    const wrapper = mount(ServerStatusWidget, {
      props: {
        widgetData: {
          sites: [
            { id: '1', name: 'Example', url: 'https://example.com', status: 'Up', responseTime: 123 }
          ]
        },
        mode: 'main'
      }
    })

    expect(wrapper.findAll('table tbody tr')).toHaveLength(1)
    expect(wrapper.text()).toContain('Example')
    expect(wrapper.text()).toContain('123ms')
    expect(wrapper.find('.response-time').text()).toBe('123ms')
  })
})
