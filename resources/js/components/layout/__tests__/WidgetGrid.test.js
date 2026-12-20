/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import WidgetGrid from '../WidgetGrid.vue'

describe('WidgetGrid', () => {
  it('emits drag-start with column and index', async () => {
    const wrapper = mount(WidgetGrid, {
      props: {
        leftWidgets: [{ uid: 'widget-1', type: 'widget-habits', name: 'Habits', data: {} }],
        rightWidgets: [],
        widgetComponents: { 'widget-habits': { template: '<div />' } },
        showSettings: false,
        activeSettingsUid: null,
        refreshKeys: {},
        draggingColumn: '',
        draggingIndex: -1
      }
    })

    const dataTransfer = {
      setData: vi.fn(),
      effectAllowed: ''
    }

    await wrapper.find('.widget-header').trigger('dragstart', { dataTransfer })

    const emitted = wrapper.emitted('drag-start')
    expect(emitted).toBeTruthy()
    expect(emitted[0][0]).toBe('left')
    expect(emitted[0][1]).toBe(0)
  })

  it('renders widget icons when provided', () => {
    const wrapper = mount(WidgetGrid, {
      props: {
        leftWidgets: [{
          uid: 'widget-1',
          type: 'widget-quote',
          name: 'Quote',
          data: { widget_info: { icon: '<svg data-test=\"icon\"></svg>' } }
        }],
        rightWidgets: [],
        widgetComponents: { 'widget-quote': { template: '<div />' } },
        showSettings: false,
        activeSettingsUid: null,
        refreshKeys: {},
        draggingColumn: '',
        draggingIndex: -1
      }
    })

    expect(wrapper.find('[data-test=\"icon\"]').exists()).toBe(true)
  })

  it('emits widget settings toggle from gear button', async () => {
    const wrapper = mount(WidgetGrid, {
      props: {
        leftWidgets: [{
          uid: 'widget-1',
          type: 'widget-quote',
          name: 'Quote',
          data: {}
        }],
        rightWidgets: [],
        widgetComponents: {
          'widget-quote': { props: ['mode'], template: '<div class=\"dummy\">{{ mode }}</div>' }
        },
        showSettings: false,
        activeSettingsUid: null,
        refreshKeys: {},
        draggingColumn: '',
        draggingIndex: -1
      }
    })

    expect(wrapper.find('.dummy').text()).toBe('main')

    await wrapper.find('[data-test=\"settings-btn\"]').trigger('click')
    const emitted = wrapper.emitted('toggle-widget-settings')
    expect(emitted).toBeTruthy()
    expect(emitted[0][0]).toBe('widget-1')

    await wrapper.setProps({ activeSettingsUid: 'widget-1' })
    expect(wrapper.find('.dummy').text()).toBe('settings')
  })

  it('emits refresh event from quote header button', async () => {
    const wrapper = mount(WidgetGrid, {
      props: {
        leftWidgets: [{
          uid: 'widget-1',
          type: 'widget-quote',
          name: 'Quote',
          data: {}
        }],
        rightWidgets: [],
        widgetComponents: { 'widget-quote': { template: '<div />' } },
        showSettings: false,
        activeSettingsUid: null,
        refreshKeys: {},
        draggingColumn: '',
        draggingIndex: -1
      }
    })

    await wrapper.find('[data-test=\"refresh-btn\"]').trigger('click')
    const emitted = wrapper.emitted('refresh-widget')
    expect(emitted).toBeTruthy()
    expect(emitted[0][0]).toBe('widget-1')
  })

  it('emits refresh event from rss header button', async () => {
    const wrapper = mount(WidgetGrid, {
      props: {
        leftWidgets: [{
          uid: 'widget-rss-1',
          type: 'widget-rss',
          name: 'RSS Feeds',
          data: {}
        }],
        rightWidgets: [],
        widgetComponents: { 'widget-rss': { template: '<div />' } },
        showSettings: false,
        activeSettingsUid: null,
        refreshKeys: {},
        draggingColumn: '',
        draggingIndex: -1
      }
    })

    const button = wrapper.find('[data-test=\"refresh-btn\"]')
    expect(button.exists()).toBe(true)
    expect(button.attributes('title')).toBe('Refresh feed')

    await button.trigger('click')
    const emitted = wrapper.emitted('refresh-widget')
    expect(emitted).toBeTruthy()
    expect(emitted[0][0]).toBe('widget-rss-1')
  })
})
