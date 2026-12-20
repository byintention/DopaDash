/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi, beforeEach } from 'vitest'

vi.mock('vue', async (importOriginal) => ({
  ...(await importOriginal()),
  onMounted: vi.fn()
}))

import { useTheme } from '../useTheme'

describe('useTheme', () => {
  beforeEach(() => {
    localStorage.clear()
    document.documentElement.removeAttribute('data-theme')
  })

  it('defaults to dark when no theme is saved', () => {
    const { isDark, initTheme } = useTheme()
    initTheme()

    expect(isDark.value).toBe(true)
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
  })

  it('uses a saved light theme over the default', () => {
    localStorage.setItem('theme', 'light')
    const { isDark, initTheme } = useTheme()
    initTheme()

    expect(isDark.value).toBe(false)
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
  })

  it('uses a saved dark theme', () => {
    localStorage.setItem('theme', 'dark')
    const { isDark, initTheme } = useTheme()
    initTheme()

    expect(isDark.value).toBe(true)
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
  })

  it('toggles between themes and persists the choice', () => {
    const { isDark, initTheme, toggleTheme } = useTheme()
    initTheme()

    toggleTheme()
    expect(isDark.value).toBe(false)
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    expect(localStorage.getItem('theme')).toBe('light')

    toggleTheme()
    expect(isDark.value).toBe(true)
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
    expect(localStorage.getItem('theme')).toBe('dark')
  })
})
