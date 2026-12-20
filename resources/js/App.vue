<template>
  <div>
    <!-- Login screen if not authenticated -->
    <LoginScreen 
      v-if="!isAuthenticated && !loading" 
      @login-success="onLoginSuccess"
    />

    <ChangePasswordScreen
      v-else-if="isAuthenticated && mustChangePassword"
      @password-changed="onPasswordChanged"
    />
    
    <!-- Main dashboard if authenticated -->
    <Dashboard 
      v-else-if="isAuthenticated"
      :key="dashboardKey"
      @logout="handleLogout"
    />
  </div>
</template>

<script setup>
import { ref, onMounted, nextTick } from 'vue'
import { useAuth } from './composables/useAuth'
import LoginScreen from './components/auth/LoginScreen.vue'
import ChangePasswordScreen from './components/auth/ChangePasswordScreen.vue'
import Dashboard from './components/layout/Dashboard.vue'

const { isAuthenticated, mustChangePassword, checkAuth, loading } = useAuth()
const dashboardKey = ref(0)

const onLoginSuccess = async (userData) => {
  // Auth state is updated by the login function
  // Force Vue to update by incrementing key
  await nextTick()
  dashboardKey.value++
  // Widgets will be loaded by Dashboard component
}

const onPasswordChanged = async () => {
  await nextTick()
  dashboardKey.value++
}

const handleLogout = () => {
  // Auth state is cleared by logout function
  // Reset dashboard key to force re-render
  dashboardKey.value++
  // Component will automatically show login screen
}

onMounted(async () => {
  // Check if user is already authenticated
  // Don't await - let component render immediately
  checkAuth().catch(() => {
    // Silently handle errors - 401 is expected when not authenticated
  })
})
</script>
