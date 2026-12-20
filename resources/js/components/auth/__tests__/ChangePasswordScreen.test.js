/**
 * @vitest-environment jsdom
 */
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { ref } from 'vue'

const changePassword = vi.fn()
const loading = ref(false)
const error = ref('')

vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    changePassword,
    loading,
    error
  })
}))

import ChangePasswordScreen from '../ChangePasswordScreen.vue'

describe('ChangePasswordScreen', () => {
  it('rejects mismatched confirmation without calling the API', async () => {
    const wrapper = mount(ChangePasswordScreen)

    await wrapper.get('#current-password').setValue('bootstrap-password')
    await wrapper.get('#new-password').setValue('a-stronger-password')
    await wrapper.get('#confirm-password').setValue('does-not-match')
    await wrapper.get('form').trigger('submit')

    expect(changePassword).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('New passwords do not match')
  })

  it('submits current and new passwords', async () => {
    changePassword.mockResolvedValue({ success: true })
    const wrapper = mount(ChangePasswordScreen)

    await wrapper.get('#current-password').setValue('bootstrap-password')
    await wrapper.get('#new-password').setValue('a-stronger-password')
    await wrapper.get('#confirm-password').setValue('a-stronger-password')
    await wrapper.get('form').trigger('submit')

    expect(changePassword).toHaveBeenCalledWith('bootstrap-password', 'a-stronger-password')
  })
})
