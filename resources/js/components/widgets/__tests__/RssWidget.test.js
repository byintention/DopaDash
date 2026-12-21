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

import RssWidget from '../RssWidget.vue'

const flushPromises = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('RssWidget', () => {
  beforeEach(() => {
    apiGet.mockReset()
    apiPost.mockReset()
  })

  it('refreshes feed when refreshKey changes', async () => {
    apiGet.mockResolvedValue({
      data: {
        'widget-rss': {
          feeds: ['https://example.com/feed.xml'],
          limit: 10,
          items: [{ title: 'Fresh item', link: 'https://example.com/1', pubDate: '1 hour ago' }]
        }
      }
    })

    const wrapper = mount(RssWidget, {
      props: {
        widgetData: {
          feeds: ['https://example.com/feed.xml'],
          limit: 10,
          items: [{ title: 'Stale item', link: 'https://example.com/0', pubDate: '1 day ago' }]
        },
        mode: 'main',
        refreshKey: 0
      }
    })

    apiGet.mockClear()
    await wrapper.setProps({ refreshKey: 1 })
    await flushPromises()

    expect(apiGet).toHaveBeenCalledWith('/services/widgets/rss', {
      params: { refresh: 'true' }
    })
    const emitted = wrapper.emitted('update-data')
    expect(emitted).toBeTruthy()
    expect(emitted[0][0].items[0].title).toBe('Fresh item')
  })

  it('shows a coloured source badge instead of the full URL', () => {
    apiGet.mockResolvedValue({
      data: {
        'widget-rss': { feeds: [], limit: 10, items: [] }
      }
    })

    const itemLink = 'https://www.bbc.co.uk/news/articles/abc123'
    const wrapper = mount(RssWidget, {
      props: {
        widgetData: {
          feeds: ['https://feeds.bbci.co.uk/news/rss.xml'],
          limit: 10,
          items: [
            {
              title: 'A story',
              link: itemLink,
              description: 'Excerpt',
              pubDate: '1 hour ago'
            }
          ]
        },
        mode: 'main',
        refreshKey: 0
      }
    })

    const badge = wrapper.find('.feed-source')
    expect(badge.exists()).toBe(true)
    expect(badge.element.tagName).toBe('MARK')
    expect(badge.text()).toBe('bbc.co.uk')
    expect(wrapper.find('.feed-source-link').attributes('href')).toBe(itemLink)
    expect(badge.classes().some(c => /^feed-source-\d+$/.test(c))).toBe(true)
    expect(wrapper.text()).not.toContain(itemLink)
  })

  it('renders the same colour class for the same source and handles invalid links', () => {
    apiGet.mockResolvedValue({
      data: {
        'widget-rss': { feeds: [], limit: 10, items: [] }
      }
    })

    const wrapper = mount(RssWidget, {
      props: {
        widgetData: {
          feeds: [],
          limit: 10,
          items: [
            { title: 'One', link: 'https://example.com/a', pubDate: '1 hour ago' },
            { title: 'Two', link: 'https://www.example.com/b', pubDate: '2 hours ago' },
            { title: 'Broken', link: 'not-a-url', pubDate: '3 hours ago' }
          ]
        },
        mode: 'main',
        refreshKey: 0
      }
    })

    const badges = wrapper.findAll('.feed-source')
    expect(badges).toHaveLength(3)
    expect(badges.every(badge => badge.element.tagName === 'MARK')).toBe(true)
    expect(badges[0].text()).toBe('example.com')
    expect(badges[1].text()).toBe('example.com')
    expect(badges[0].classes()).toEqual(badges[1].classes())
    expect(badges[2].text()).toBe('Unknown source')
    expect(badges[2].classes().some(c => /^feed-source-\d+$/.test(c))).toBe(true)
  })
})
