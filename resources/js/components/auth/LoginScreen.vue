<template>
  <div class="login-container">
    <div class="login-card">
      <div class="login-header">
        <h1>DopaDash</h1>
        <p>Please sign in to continue</p>
        <div class="theme-toggle">
          <button @click="toggleTheme" class="theme-btn" title="Toggle theme">
            <span v-if="isDark">☀️</span>
            <span v-else>🌙</span>
          </button>
        </div>
      </div>
      
      <form @submit.prevent="handleLogin" class="login-form">
        <div class="form-group">
          <label for="username">Username</label>
          <input 
            ref="usernameInput"
            id="username"
            v-model="username" 
            type="text" 
            placeholder="Enter your username"
            required
            :disabled="loading"
          >
        </div>
        
        <div class="form-group">
          <label for="password">Password</label>
          <input 
            id="password"
            v-model="password" 
            type="password" 
            placeholder="Enter your password"
            required
            :disabled="loading"
          >
        </div>
        
        <div v-if="error" class="error-message">
          {{ error }}
        </div>
        
        <button 
          type="submit" 
          class="login-button"
          :disabled="loading || !username || !password"
        >
          <span v-if="loading">Signing in...</span>
          <span v-else>Sign In</span>
        </button>
      </form>
      
      <div class="login-footer">
        <small>First sign-in asks you to replace the bootstrap password.</small>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useAuth } from '@/composables/useAuth'
import { useTheme } from '@/composables/useTheme'

const emit = defineEmits(['login-success'])

const { login, loading, error } = useAuth()
const { isDark, toggleTheme } = useTheme()

const username = ref('')
const password = ref('')
const usernameInput = ref(null)

const handleLogin = async () => {
  const result = await login(username.value, password.value)
  if (result.success) {
    emit('login-success', result.user)
  }
}

onMounted(() => {
  // Auto-focus username field
  usernameInput.value?.focus()
})
</script>
