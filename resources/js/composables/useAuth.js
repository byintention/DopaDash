import { ref, computed } from 'vue'
import { useApi } from './useApi'

/**
 * Authentication composable
 * Handles login, logout, and authentication state
 */
const user = ref(null)
const isAuthenticated = ref(false)
const loading = ref(false)
const error = ref('')
const sessionExpiresAt = ref(null)
let logoutTimer = null

export function useAuth() {
  const { api } = useApi()

  /**
   * Check if user is authenticated
   */
  const checkAuth = async () => {
    try {
      loading.value = true
      const { data } = await api.get('/currentUser')
      if (data.user) {
        user.value = {
          ...data.user,
          must_change_password: Boolean(data.user.must_change_password)
        }
        isAuthenticated.value = true
        if (data.session_expires_at) {
          sessionExpiresAt.value = data.session_expires_at
          scheduleLogout(data.session_expires_at)
        }
        return true
      }
      return false
    } catch (err) {
      // 401 is expected when not authenticated
      if (err.response?.status === 401) {
        isAuthenticated.value = false
        user.value = null
        sessionExpiresAt.value = null
        clearLogoutTimer()
        return false
      }
      console.error('Failed to check auth status:', err)
      isAuthenticated.value = false
      return false
    } finally {
      loading.value = false
    }
  }

  /**
   * Login with username and password
   */
  const login = async (username, password) => {
    loading.value = true
    error.value = ''
    
    try {
      const { data } = await api.post('/login', {
        username,
        password
      })
      
      if (data.success) {
        user.value = {
          ...data.user,
          must_change_password: Boolean(data.user?.must_change_password)
        }
        isAuthenticated.value = true
        if (data.session_expires_at) {
          sessionExpiresAt.value = data.session_expires_at
          scheduleLogout(data.session_expires_at)
        }
        return { success: true, user: user.value }
      } else {
        error.value = data.error || 'Login failed'
        return { success: false, error: error.value }
      }
    } catch (err) {
      if (err.response?.data?.error) {
        error.value = err.response.data.error
      } else {
        error.value = 'Network error - please try again'
      }
      return { success: false, error: error.value }
    } finally {
      loading.value = false
    }
  }

  /**
   * Logout
   */
  const logout = async () => {
    try {
      await api.post('/logout')
    } catch (err) {
      console.error('Logout error:', err)
    } finally {
      // Clear state regardless of API call success
      user.value = null
      isAuthenticated.value = false
      sessionExpiresAt.value = null
      clearLogoutTimer()
      
      // Clear background image styling
      document.body.style.backgroundImage = ''
      document.body.style.backgroundSize = ''
      document.body.style.backgroundPosition = ''
      document.body.style.backgroundRepeat = ''
      document.body.style.backgroundAttachment = ''
    }
  }

  const changePassword = async (currentPassword, newPassword) => {
    loading.value = true
    error.value = ''

    try {
      const { data } = await api.post('/changePassword', {
        current_password: currentPassword,
        new_password: newPassword
      })

      if (data.success) {
        if (user.value) {
          user.value = { ...user.value, must_change_password: false }
        }
        return { success: true }
      }

      error.value = data.error || 'Password change failed'
      return { success: false, error: error.value }
    } catch (err) {
      if (err.response?.data?.error) {
        error.value = err.response.data.error
      } else {
        error.value = 'Network error - please try again'
      }
      return { success: false, error: error.value }
    } finally {
      loading.value = false
    }
  }

  const mustChangePassword = computed(() => Boolean(user.value?.must_change_password))

  const clearLogoutTimer = () => {
    if (logoutTimer) {
      clearTimeout(logoutTimer)
      logoutTimer = null
    }
  }

  const scheduleLogout = (expiresAtSeconds) => {
    clearLogoutTimer()
    const expiresMs = Number(expiresAtSeconds) * 1000
    if (!Number.isFinite(expiresMs)) {
      return
    }
    const delay = expiresMs - Date.now()
    if (delay <= 0) {
      logout()
      return
    }
    logoutTimer = setTimeout(() => {
      logout()
    }, delay)
  }

  return {
    user,
    isAuthenticated,
    mustChangePassword,
    loading,
    error,
    checkAuth,
    login,
    changePassword,
    logout
  }
}
