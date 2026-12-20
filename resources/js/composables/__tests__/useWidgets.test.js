/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi, beforeEach } from 'vitest'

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

import { useWidgets } from '../useWidgets'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('useWidgets position memory', () => {
  beforeEach(() => {
    apiGet.mockReset()
    apiPost.mockReset()
  })

  it('reuses last column and index when toggling widget back on', async () => {
    apiGet.mockImplementation((url) => {
      if (url === '/services/widgets') {
        return Promise.resolve({ data: { widgets: ['habits'] } })
      }
      if (url === '/readWidgetConfigs') {
        return Promise.resolve({ data: [] })
      }
      if (url === '/readAppSettings') {
        return Promise.resolve({ data: { widgetPositions: '' } })
      }
      return Promise.resolve({ data: {} })
    })

    const { loadWidgets, addWidget, removeWidgetsByType, dashboardWidgets } = useWidgets()

    await loadWidgets()
    await flushPromises()

    await addWidget('widget-habits')
    dashboardWidgets.value[0].position = { column: 'right', index: 1 }

    await removeWidgetsByType('widget-habits')
    await addWidget('widget-habits')

    expect(dashboardWidgets.value[0].position.column).toBe('right')
    expect(dashboardWidgets.value[0].position.index).toBe(0)
  })

  it('stores habits counts in widget settings when saving dashboard', async () => {
    apiGet.mockImplementation((url) => {
      if (url === '/services/widgets') {
        return Promise.resolve({ data: { widgets: ['habits'] } })
      }
      if (url === '/readWidgetConfigs') {
        return Promise.resolve({ data: [] })
      }
      if (url === '/readAppSettings') {
        return Promise.resolve({ data: { widgetPositions: '' } })
      }
      return Promise.resolve({ data: {} })
    })
    apiPost.mockResolvedValue({ data: { success: true } })

    const { loadWidgets, addWidget, dashboardWidgets, saveDashboardNow } = useWidgets()

    await loadWidgets()
    await flushPromises()

    await addWidget('widget-habits')
    dashboardWidgets.value[0].data = { counts: { habit1: 3 } }

    await saveDashboardNow()

    const writeConfigsCalls = apiPost.mock.calls.filter(call => call[0] === '/writeWidgetConfigs')
    const writeConfigsCall = writeConfigsCalls[writeConfigsCalls.length - 1]
    expect(writeConfigsCall).toBeTruthy()
    const configs = writeConfigsCall[1]
    expect(configs[0].settings.counts).toEqual({ habit1: 3 })
  })
})
