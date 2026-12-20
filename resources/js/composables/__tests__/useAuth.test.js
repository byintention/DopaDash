/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest'

const apiPost = vi.fn()
const apiGet = vi.fn()

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({
    api: {
      post: apiPost,
      get: apiGet
    }
  })
}))

import { useAuth } from '../useAuth'

describe('useAuth singleton', () => {
  beforeEach(() => {
    apiPost.mockReset()
    apiGet.mockReset()
  })

  afterEach(async () => {
    vi.useRealTimers()
    const auth = useAuth()
    await auth.logout()
  })

  it('shares auth state across composable instances', async () => {
    apiPost.mockResolvedValue({
      data: { success: true, user: { id: 1, username: 'admin' } }
    })

    const authA = useAuth()
    const authB = useAuth()

    expect(authA.isAuthenticated.value).toBe(false)
    expect(authB.isAuthenticated.value).toBe(false)

    const result = await authA.login('admin', 'bootstrap-password')

    expect(result.success).toBe(true)
    expect(authA.isAuthenticated.value).toBe(true)
    expect(authB.isAuthenticated.value).toBe(true)
    expect(authB.user.value.username).toBe('admin')
    expect(authA.mustChangePassword.value).toBe(false)
  })

  it('exposes mustChangePassword after login when the server requires it', async () => {
    apiPost.mockResolvedValue({
      data: {
        success: true,
        user: { id: 1, username: 'admin', must_change_password: true }
      }
    })

    const auth = useAuth()
    await auth.login('admin', 'bootstrap-password')

    expect(auth.isAuthenticated.value).toBe(true)
    expect(auth.mustChangePassword.value).toBe(true)
  })

  it('clears mustChangePassword after a successful change', async () => {
    apiPost
      .mockResolvedValueOnce({
        data: {
          success: true,
          user: { id: 1, username: 'admin', must_change_password: true }
        }
      })
      .mockResolvedValueOnce({
        data: { success: true, must_change_password: false }
      })

    const auth = useAuth()
    await auth.login('admin', 'bootstrap-password')
    const result = await auth.changePassword('bootstrap-password', 'a-stronger-password')

    expect(result.success).toBe(true)
    expect(auth.mustChangePassword.value).toBe(false)
    expect(apiPost).toHaveBeenLastCalledWith('/changePassword', {
      current_password: 'bootstrap-password',
      new_password: 'a-stronger-password'
    })
  })

  it('logs out when session expires', async () => {
    vi.useFakeTimers()
    const now = Date.now()
    apiPost.mockResolvedValue({
      data: {
        success: true,
        user: { id: 1, username: 'admin' },
        session_expires_at: Math.floor((now + 1000) / 1000)
      }
    })

    const auth = useAuth()
    await auth.login('admin', 'bootstrap-password')
    expect(auth.isAuthenticated.value).toBe(true)

    await vi.advanceTimersByTimeAsync(1200)
    expect(auth.isAuthenticated.value).toBe(false)
  })
})
