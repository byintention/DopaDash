/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const apiGet = vi.fn()

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({
    api: {
      get: apiGet,
      post: vi.fn()
    }
  })
}))

import HabitsWidget from '../HabitsWidget.vue'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('HabitsWidget', () => {
  it('keeps existing counts when API returns empty', async () => {
    apiGet.mockResolvedValue({ data: [] })

    const wrapper = mount(HabitsWidget, {
      props: {
        widgetData: {
          habits: [{ id: 'h1', name: 'Drink water', target: 1 }],
          counts: { h1: 2 }
        },
        mode: 'main'
      }
    })

    await flushPromises()

    expect(wrapper.text()).toContain('2 / 1 today')
  })
})
