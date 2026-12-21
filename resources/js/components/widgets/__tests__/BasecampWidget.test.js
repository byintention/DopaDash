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

import BasecampWidget from '../BasecampWidget.vue'

describe('BasecampWidget', () => {
  it('renders the connect action as a primary button link', () => {
    const wrapper = mount(BasecampWidget, {
      props: {
        widgetData: { connected: false },
        mode: 'main'
      }
    })

    const connect = wrapper.find('.connect-action')
    expect(connect.element.tagName).toBe('A')
    expect(connect.classes()).toContain('primary')
    expect(connect.attributes('role')).toBe('button')
    expect(connect.attributes('href')).toBe('/oauth/basecamp/authorize')
  })

  it('renders account tabs and groups todos under projects', async () => {
    const wrapper = mount(BasecampWidget, {
      props: {
        widgetData: {
          connected: true,
          accounts: [
            {
              id: 1,
              name: 'Account One',
              projects: [
                { id: 10, name: 'Project Alpha', href: 'https://example.com/p/10' }
              ],
              todos: [
                { id: 100, content: 'Task A', project_id: 10, list: 'Todo List' }
              ]
            },
            {
              id: 2,
              name: 'Account Two',
              projects: [
                { id: 20, name: 'Project Beta', href: 'https://example.com/p/20' }
              ],
              todos: [
                { id: 200, content: 'Task B', project_id: 20, list: 'Backlog' }
              ]
            }
          ]
        },
        mode: 'main'
      }
    })

    const tabs = wrapper.findAll('button.account-tab')
    expect(tabs).toHaveLength(2)
    expect(tabs[0].text()).toContain('Account One')
    expect(tabs[1].text()).toContain('Account Two')

    expect(wrapper.text()).toContain('Project Alpha')
    expect(wrapper.text()).toContain('Task A')
    expect(wrapper.text()).toContain('Todo List')
    expect(wrapper.text()).not.toContain('Project Beta')

    await tabs[1].trigger('click')
    expect(wrapper.text()).toContain('Project Beta')
    expect(wrapper.text()).toContain('Task B')
    expect(wrapper.text()).toContain('Backlog')
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
  })
})
