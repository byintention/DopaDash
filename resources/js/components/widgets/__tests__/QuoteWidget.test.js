/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'

const apiGet = vi.fn()

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({
    api: {
      get: apiGet
    }
  })
}))

import QuoteWidget from '../QuoteWidget.vue'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('QuoteWidget', () => {
  beforeEach(() => {
    apiGet.mockReset()
  })

  it('refreshes quote from settings panel', async () => {
    apiGet.mockResolvedValue({
      data: {
        'widget-quote': {
          quote: 'Test quote',
          author: 'Tester'
        }
      }
    })

    const wrapper = mount(QuoteWidget, {
      props: {
        widgetData: {},
        mode: 'settings'
      }
    })

    await wrapper.find('button').trigger('click')
    await flushPromises()

    expect(apiGet).toHaveBeenCalledWith('/services/widgets/quote')
    const emitted = wrapper.emitted('update-data')
    expect(emitted).toBeTruthy()
    expect(emitted[0][0].quote).toBe('Test quote')
  })

  it('refreshes quote when refreshKey changes', async () => {
    apiGet.mockResolvedValue({
      data: {
        'widget-quote': {
          quote: 'Another quote',
          author: 'Tester'
        }
      }
    })

    const wrapper = mount(QuoteWidget, {
      props: {
        widgetData: { quote: 'Existing quote' },
        mode: 'main',
        refreshKey: 0
      }
    })

    apiGet.mockClear()
    await wrapper.setProps({ refreshKey: 1 })
    await flushPromises()

    expect(apiGet).toHaveBeenCalledWith('/services/widgets/quote')
  })
})
