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

import SettingsPanel from '../SettingsPanel.vue'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('SettingsPanel', () => {
  beforeEach(() => {
    apiGet.mockReset()
    apiPost.mockReset()
    document.body.style.backgroundImage = ''
    document.body.style.removeProperty('--btn-bg')
    document.body.style.removeProperty('--primary-hover')
    delete document.body.dataset.btnColor
  })

  it('loads settings and applies background and button color', async () => {
    apiGet.mockResolvedValue({
      data: { bgImage: 'https://example.com/bg.jpg', btnColor: '#123456' }
    })

    mount(SettingsPanel, {
      props: {
        serviceWidgets: [],
        dashboardWidgets: []
      }
    })

    await flushPromises()

    expect(apiGet).toHaveBeenCalledWith('/readAppSettings')
    expect(document.body.style.backgroundImage).toContain('bg.jpg')
    expect(document.body.style.getPropertyValue('--btn-bg')).toBe('#123456')
    expect(document.body.dataset.btnColor).toBe('true')
  })

  it('shows the button colour field with UK spelling and the saved colour', async () => {
    apiGet.mockResolvedValue({ data: { bgImage: '', btnColor: '#123456' } })

    const wrapper = mount(SettingsPanel, {
      props: {
        serviceWidgets: [],
        dashboardWidgets: []
      }
    })

    await flushPromises()

    expect(wrapper.text()).toContain('Button colour')
    expect(wrapper.text()).not.toContain('Button color')
    expect(wrapper.find('.settings-actions').text()).toContain('Reset button colour')

    const colorInput = wrapper.find('input[type="color"]')
    expect(colorInput.element.value).toBe('#123456')
    expect(wrapper.find('.color-value').text()).toBe('#123456')
  })

  it('shows the default colour when none is saved and resets to it', async () => {
    apiGet.mockResolvedValue({ data: { bgImage: '', btnColor: '' } })

    const wrapper = mount(SettingsPanel, {
      props: {
        serviceWidgets: [],
        dashboardWidgets: []
      }
    })

    await flushPromises()

    const colorInput = wrapper.find('input[type="color"]')
    expect(colorInput.element.value).toBe('#1095c1')
    expect(wrapper.find('.color-value').text()).toBe('Default')

    await colorInput.setValue('#654321')
    expect(wrapper.find('.color-value').text()).toBe('#654321')

    await wrapper.find('.settings-actions button').trigger('click')
    expect(colorInput.element.value).toBe('#1095c1')
    expect(wrapper.find('.color-value').text()).toBe('Default')
    expect(document.body.style.getPropertyValue('--btn-bg')).toBe('')
  })

  it('saves settings to the API', async () => {
    apiGet.mockResolvedValue({ data: { bgImage: '', btnColor: '' } })
    apiPost.mockResolvedValue({ data: { success: true } })

    const wrapper = mount(SettingsPanel, {
      props: {
        serviceWidgets: [],
        dashboardWidgets: []
      }
    })

    await flushPromises()

    const inputs = wrapper.findAll('input')
    await inputs[0].setValue('https://example.com/bg.jpg')
    await inputs[1].setValue('#654321')

    await wrapper.find('button.primary').trigger('click')
    await flushPromises()

    expect(apiPost).toHaveBeenCalledWith('/writeAppSettings', {
      bgImage: 'https://example.com/bg.jpg',
      btnColor: '#654321'
    })
  })
})
