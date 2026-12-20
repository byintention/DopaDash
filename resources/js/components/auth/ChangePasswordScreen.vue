<template>
  <div class="login-container">
    <article class="login-card">
      <header class="login-header">
        <h1>Set a new password</h1>
        <p>Your account requires a new password before you can use the dashboard.</p>
      </header>

      <form @submit.prevent="handleSubmit" class="login-form">
        <label for="current-password">Current password</label>
        <input
          id="current-password"
          v-model="currentPassword"
          type="password"
          autocomplete="current-password"
          required
          :disabled="loading"
        >

        <label for="new-password">New password</label>
        <input
          id="new-password"
          v-model="newPassword"
          type="password"
          autocomplete="new-password"
          minlength="10"
          required
          :disabled="loading"
        >
        <small>At least 10 characters. Do not reuse the bootstrap password.</small>

        <label for="confirm-password">Confirm new password</label>
        <input
          id="confirm-password"
          v-model="confirmPassword"
          type="password"
          autocomplete="new-password"
          minlength="10"
          required
          :disabled="loading"
        >

        <p v-if="formError" class="error-message">{{ formError }}</p>

        <button
          type="submit"
          :disabled="loading || !currentPassword || !newPassword || !confirmPassword"
        >
          <span v-if="loading">Saving…</span>
          <span v-else>Update password</span>
        </button>
      </form>
    </article>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useAuth } from '@/composables/useAuth'

const emit = defineEmits(['password-changed'])

const { changePassword, loading, error } = useAuth()

const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const localError = ref('')

const formError = computed(() => localError.value || error.value)

const handleSubmit = async () => {
  localError.value = ''

  if (newPassword.value !== confirmPassword.value) {
    localError.value = 'New passwords do not match'
    return
  }

  const result = await changePassword(currentPassword.value, newPassword.value)
  if (result.success) {
    emit('password-changed')
  }
}
</script>
