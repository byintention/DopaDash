import { createApp } from 'vue'
import App from './App.vue'

// Import CSS
import '../css/pico.css'
import '../css/pico.colors.min.css'
import '../css/main.css'

// Import moment.js for date handling (used by widgets)
import moment from 'moment'
import 'moment-timezone'

// Make moment available globally for widgets that need it
window.moment = moment

// Create and mount Vue app
const app = createApp(App)
app.mount('#app')
