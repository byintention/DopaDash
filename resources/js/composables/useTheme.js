import { ref, onMounted } from 'vue'

/**
 * Theme management composable
 * Handles dark/light theme switching
 */
export function useTheme() {
  const isDark = ref(false)

  /**
   * Toggle between dark and light theme
   */
  const toggleTheme = () => {
    isDark.value = !isDark.value
    const theme = isDark.value ? 'dark' : 'light'
    document.documentElement.setAttribute('data-theme', theme)
    localStorage.setItem('theme', theme)
  }

  /**
   * Initialize theme from localStorage, defaulting to dark
   */
  const initTheme = () => {
    const savedTheme = localStorage.getItem('theme') || 'dark'
    isDark.value = savedTheme === 'dark'
    document.documentElement.setAttribute('data-theme', savedTheme)
  }

  onMounted(() => {
    initTheme()
  })

  return {
    isDark,
    toggleTheme,
    initTheme
  }
}
