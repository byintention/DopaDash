import axios from 'axios'

/**
 * Axios instance with defaults for API calls
 */
const api = axios.create({
  baseURL: '/api',
  withCredentials: true, // Send cookies with requests
  timeout: 30000, // 30 second timeout
  headers: {
    'Content-Type': 'application/json'
  }
})

// Response interceptor for error handling
api.interceptors.response.use(
  response => response, // Return response as-is for success
  error => {
    // Handle 401 errors silently (expected when not authenticated)
    if (error.response?.status === 401) {
      // Don't log 401 errors - they're expected
      return Promise.reject(error)
    }
    // Log other errors
    if (error.response) {
      console.error('API Error:', error.response.status, error.response.data)
    } else if (error.request) {
      console.error('Network Error:', error.message)
    } else {
      console.error('Error:', error.message)
    }
    return Promise.reject(error)
  }
)

/**
 * Composable for API access
 * @returns {Object} API instance and helper methods
 */
export function useApi() {
  return {
    api
  }
}
