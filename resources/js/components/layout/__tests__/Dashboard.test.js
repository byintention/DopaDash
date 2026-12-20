/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'

const loadAppSettings = vi.fn().mockResolvedValue()
const loadWidgets = vi.fn().mockResolvedValue()

vi.mock('@/composables/useAppSettings', () => ({
  useAppSettings: () => ({
    loadAppSettings
  })
}))

vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    user: { value: { username: 'admin' } },
    logout: vi.fn()
  })
}))

vi.mock('@/composables/useTheme', () => ({
  useTheme: () => ({
    isDark: { value: false },
    toggleTheme: vi.fn()
  })
}))

vi.mock('@/composables/useWidgets', () => ({
  useWidgets: () => ({
    serviceWidgets: ref([]),
    dashboardWidgets: ref([]),
    widgetsLoaded: ref(true),
    leftWidgets: ref([]),
    rightWidgets: ref([]),
    loadWidgets,
    removeWidget: vi.fn(),
    addWidget: vi.fn(),
    removeWidgetsByType: vi.fn(),
    saveDashboard: vi.fn()
  })
}))

import Dashboard from '../Dashboard.vue'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('Dashboard', () => {
  it('loads app settings on mount', async () => {
    mount(Dashboard, {
      global: {
        stubs: {
          SettingsPanel: true,
          WidgetGrid: true
        }
      }
    })

    await flushPromises()

    expect(loadAppSettings).toHaveBeenCalled()
    expect(loadWidgets).toHaveBeenCalled()
  })
})
