/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest'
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

import TimeTrackingWidget from '../TimeTrackingWidget.vue'

describe('TimeTrackingWidget', () => {
  beforeEach(() => {
    apiGet.mockReset()
    apiPost.mockReset()
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-01-27T10:00:00Z'))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('writes new entries to today path', async () => {
    apiPost.mockResolvedValue({ data: { success: true } })

    const wrapper = mount(TimeTrackingWidget, {
      props: {
        widgetData: {
          entries: [],
          total_today: 0
        },
        mode: 'main'
      }
    })

    const inputs = wrapper.findAll('input')
    await inputs[0].setValue('Project work')
    await inputs[1].setValue('1.5')
    await wrapper.find('button.primary').trigger('click')
    await vi.runAllTicks()

    const [url, payload, config] = apiPost.mock.calls[0]
    expect(url).toBe('/writeWidgetData')
    expect(Array.isArray(payload)).toBe(true)
    expect(config).toEqual({
      params: {
        widget: 'widget-timetracking',
        path: '2026/01/27/entries.json'
      }
    })

    await wrapper.vm.$nextTick()
    const feedback = wrapper.findAll('small').map((node) => node.text())
    expect(feedback.join(' ')).toContain('Entry saved')
  })

  it('shows a message when session expires', async () => {
    apiPost.mockRejectedValue({ response: { status: 401 } })
    apiGet.mockRejectedValue({ response: { status: 401 } })

    const wrapper = mount(TimeTrackingWidget, {
      props: {
        widgetData: {
          entries: [],
          total_today: 0
        },
        mode: 'main'
      }
    })

    const inputs = wrapper.findAll('input')
    await inputs[0].setValue('Project work')
    await inputs[1].setValue('1')
    await wrapper.find('button.primary').trigger('click')
    await vi.runAllTimersAsync()
    await wrapper.vm.$nextTick()

    expect(wrapper.text()).toContain('Session expired')
  })

  it('removes a time entry from settings list', async () => {
    apiPost.mockResolvedValue({ data: { success: true } })

    const wrapper = mount(TimeTrackingWidget, {
      props: {
        widgetData: {
          entries: [
            {
              id: '1',
              description: 'Test entry',
              durationSeconds: 1800,
              created_at: '2026-01-27T10:00:00Z'
            }
          ],
          total_today: 0.5
        },
        mode: 'settings'
      }
    })

    await wrapper.find('button.close-btn').trigger('click')

    const [url, payload, config] = apiPost.mock.calls[0]
    expect(url).toBe('/writeWidgetData')
    expect(payload).toEqual([])
    expect(config).toEqual({
      params: {
        widget: 'widget-timetracking',
        path: '2026/01/27/entries.json'
      }
    })
  })
})
