/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'

const apiGet = vi.fn()
const apiPost = vi.fn()

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({
    api: {
      get: apiGet,
      post: apiPost
    }
  })
}))

import GoalsWidget from '../GoalsWidget.vue'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('GoalsWidget', () => {
  beforeEach(() => {
    apiGet.mockReset()
    apiPost.mockReset()
  })

  it('adds a goal with timescale and saves to widget settings', async () => {
    apiGet.mockResolvedValue({ data: { 'widget-goals': { goals: [] } } })
    apiPost.mockResolvedValue({ data: { success: true } })

    const wrapper = mount(GoalsWidget, {
      props: {
        widgetData: { goals: [] },
        mode: 'settings'
      }
    })

    await flushPromises()

    const inputs = wrapper.findAll('input')
    await inputs[0].setValue('My Goal')
    await inputs[1].setValue('weekly')
    await wrapper.find('button.primary').trigger('click')
    await flushPromises()

    expect(apiPost).toHaveBeenCalled()
    const [url, payload, config] = apiPost.mock.calls[0]
    expect(url).toBe('/writeWidgetData')
    expect(Array.isArray(payload)).toBe(true)
    expect(payload[0].scale).toBe('weekly')
    expect(config).toEqual({
      params: {
        widget: 'widget-goals',
        path: 'settings.json'
      }
    })
  })

  it('removes a goal from the list', async () => {
    apiPost.mockResolvedValue({ data: { success: true } })

    const wrapper = mount(GoalsWidget, {
      props: {
        widgetData: {
          goals: [{ id: '1', title: 'Remove Me', scale: 'daily', completed: false }]
        },
        mode: 'main'
      }
    })

    await wrapper.find('button.close-btn').trigger('click')
    await flushPromises()

    const [url, payload] = apiPost.mock.calls[0]
    expect(url).toBe('/writeWidgetData')
    expect(payload).toEqual([])
  })
})
