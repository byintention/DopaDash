<template>
  <div class="widget-timetracking">
    <div v-if="mode !== 'settings'">
      <!-- Skeleton Loader -->
      <div v-if="isLoading && !hasInitialData" class="skeleton-loader">
        <div class="skeleton-item" v-for="n in 3" :key="n">
          <div class="skeleton-line"></div>
          <div class="skeleton-line skeleton-meta"></div>
        </div>
      </div>
      
      <!-- Actual Content -->
      <div v-else>
        <div class="summary">
          <strong>Today's Total:</strong> 
          <span 
            class="widget-timetracking-hours-today" 
            :class="{ 'hours-goal-met': (widgetData.total_today || 0) >= 3 }"
          >
            {{ formatHours(widgetData.total_today || 0) }}
          </span>
        </div>

        <div class="entry-form">
          <div>
            <label class="small-text">What did you work on?</label>
            <input
              type="text"
              v-model="form.description"
              placeholder="e.g., Client calls"
              autocomplete="off"
            >
          </div>
          <div>
            <label class="small-text">Hours</label>
            <input
              type="number"
              min="0.25"
              step="0.25"
              v-model.number="form.hours"
              autocomplete="off"
            >
          </div>
          <div>
            <label>&nbsp;</label>
            <button
              class="primary"
              :disabled="!canAddEntry"
              @click="addEntry"
              type="button"
            >
              Add Entry
            </button>
          </div>
        </div>
        <small v-if="errorMessage" class="feedback-error">
          {{ errorMessage }}
        </small>
        <small v-if="successMessage" class="feedback-success">
          {{ successMessage }}
        </small>
        <p class="hint">
          See the settings panel for entries and a graph of last 30 days.
        </p>
      </div>
    </div>
    
    <!-- Settings Mode -->
    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      
      <!-- 30-day bar chart -->
      <div class="time-chart" v-if="dailyTotals.length > 0">
        <h5>Last 30 Days</h5>
        <div class="chart-container">
          <div
            v-for="day in dailyTotals"
            :key="day.date"
            class="chart-bar-col"
            :title="`${day.date}: ${formatHours(day.hours)}`"
          >
            <svg class="chart-bar-svg" viewBox="0 0 1 100" preserveAspectRatio="none" aria-hidden="true">
              <rect
                x="0"
                :y="100 - barPercent(day.hours)"
                width="1"
                :height="barPercent(day.hours)"
                :class="day.hours >= 3 ? 'chart-bar-goal-met' : 'chart-bar-default'"
              />
            </svg>
            <span class="bar-label">{{ day.label }}</span>
          </div>
        </div>
      </div>
      
      <div v-if="!widgetData.entries || widgetData.entries.length === 0" class="empty-state">
        No time entries yet.
      </div>

      <div v-else class="scroll-panel">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Task</th>
              <th>Time logged</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="entry in widgetData.entries.slice(0, 25)"
              :key="entry.id || entry.created_at"
            >
              <td>{{ formatDate(entry.created_at) }}</td>
              <td>{{ entry.description || entry.task || 'Untitled' }}</td>
              <td>{{ formatHours((entry.durationSeconds || 0) / 3600) }}</td>
              <td class="text-right">
                <button
                  class="secondary close-btn"
                  type="button"
                  title="Remove entry"
                  @click="removeEntry(entry)"
                ></button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useApi } from '@/composables/useApi'

const props = defineProps({
  widgetData: {
    type: Object,
    default: () => ({})
  },
  mode: {
    type: String,
    default: 'main'
  }
})

const emit = defineEmits(['update-data'])

const { api } = useApi()
const isLoading = ref(false)
const form = ref({
  description: '',
  hours: 0.25
})
const errorMessage = ref('')
const successMessage = ref('')

const hasInitialData = computed(() => {
  return props.widgetData && (props.widgetData.entries || props.widgetData.total_today !== undefined)
})

// Compute daily totals for the last 30 days
const dailyTotals = computed(() => {
  const totals = {}
  // Group entries by date
  for (const entry of props.widgetData.entries || []) {
    const date = entry.created_at?.slice(0, 10)
    if (date) {
      totals[date] = (totals[date] || 0) + (entry.durationSeconds || 0)
    }
  }
  // Build array of last 30 days
  const days = []
  for (let i = 29; i >= 0; i--) {
    const d = new Date()
    d.setDate(d.getDate() - i)
    const dateStr = d.toISOString().slice(0, 10)
    days.push({
      date: dateStr,
      label: d.getDate().toString(),
      hours: (totals[dateStr] || 0) / 3600
    })
  }
  return days
})

const maxHours = computed(() => {
  return Math.max(1, ...dailyTotals.value.map(d => d.hours))
})

const barPercent = (hours) => {
  return Math.max((hours / maxHours.value) * 100, 2)
}

const formatHours = (hours) => {
  if (!hours || hours === 0) return '0h'
  const h = Math.floor(hours)
  const m = Math.round((hours - h) * 60)
  if (m === 0) return `${h}h`
  return `${h}h ${m}m`
}

const formatDate = (dateString) => {
  if (!dateString) return ''
  const date = new Date(dateString)
  const now = new Date()
  const diffMs = now - date
  const diffMins = Math.floor(diffMs / 60000)
  const diffHours = Math.floor(diffMs / 3600000)
  const diffDays = Math.floor(diffMs / 86400000)
  
  if (diffMins < 1) return 'Just now'
  if (diffMins < 60) return `${diffMins}m ago`
  if (diffHours < 24) return `${diffHours}h ago`
  if (diffDays < 7) return `${diffDays}d ago`
  
  return date.toLocaleDateString()
}

const canAddEntry = computed(() => {
  const hours = Number(form.value.hours) || 0
  return form.value.description.trim().length > 0 && hours >= 0.25
})

const addEntry = async () => {
  if (!canAddEntry.value) return

  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  const path = `${year}/${month}/${day}/entries.json`

  const hours = Number(form.value.hours) || 0
  const durationSeconds = Math.round(hours * 3600)

  const entry = {
    id: Date.now().toString(),
    description: form.value.description.trim(),
    durationSeconds,
    created_at: now.toISOString()
  }

  const todayPrefix = now.toISOString().slice(0, 10)
  const todayEntries = (props.widgetData.entries || []).filter((item) => {
    return (item.created_at || '').slice(0, 10) === todayPrefix
  })
  const updatedTodayEntries = [...todayEntries, entry]

  try {
    errorMessage.value = ''
    successMessage.value = ''
    await saveEntryData(updatedTodayEntries, path)

    const updatedEntries = [entry, ...(props.widgetData.entries || [])]
    const updatedTotal = Number(props.widgetData.total_today || 0) + (durationSeconds / 3600)
    emit('update-data', {
      ...props.widgetData,
      entries: updatedEntries,
      total_today: Math.round(updatedTotal * 100) / 100
    })

    form.value = { description: '', hours: 0.25 }
    successMessage.value = 'Entry saved.'
    setTimeout(() => {
      successMessage.value = ''
    }, 1500)
  } catch (error) {
    console.error('Failed to add time entry:', error)
    if (error?.response?.status === 401) {
      errorMessage.value = 'Session expired. Please log in again.'
    } else {
      errorMessage.value = 'Failed to save entry.'
    }
  }
}

const saveEntryData = async (entries, path) => {
  try {
    await api.post('/writeWidgetData', entries, {
      params: {
        widget: 'widget-timetracking',
        path
      }
    })
  } catch (error) {
    if (error?.response?.status === 401) {
      await api.get('/currentUser')
      await api.post('/writeWidgetData', entries, {
        params: {
          widget: 'widget-timetracking',
          path
        }
      })
      return
    }
    throw error
  }
}

const removeEntry = async (entry) => {
  if (!entry || !entry.created_at) return

  const entryDate = entry.created_at.slice(0, 10)
  const [year, month, day] = entryDate.split('-')
  if (!year || !month || !day) return

  const path = `${year}/${month}/${day}/entries.json`
  const dayEntries = (props.widgetData.entries || []).filter((item) => {
    return (item.created_at || '').slice(0, 10) === entryDate
  })
  const updatedDayEntries = dayEntries.filter((item) => {
    const sameId = item.id && entry.id && item.id === entry.id
    const sameCreated = item.created_at && entry.created_at && item.created_at === entry.created_at
    return !(sameId || sameCreated)
  })

  try {
    await api.post('/writeWidgetData', updatedDayEntries, {
      params: {
        widget: 'widget-timetracking',
        path
      }
    })

    const updatedEntries = (props.widgetData.entries || []).filter((item) => {
      const sameId = item.id && entry.id && item.id === entry.id
      const sameCreated = item.created_at && entry.created_at && item.created_at === entry.created_at
      return !(sameId || sameCreated)
    })

    const isToday = entryDate === new Date().toISOString().slice(0, 10)
    const updatedTotal = isToday
      ? Math.max(0, Number(props.widgetData.total_today || 0) - ((entry.durationSeconds || 0) / 3600))
      : props.widgetData.total_today

    emit('update-data', {
      ...props.widgetData,
      entries: updatedEntries,
      total_today: Math.round((Number(updatedTotal) || 0) * 100) / 100
    })
  } catch (error) {
    console.error('Failed to remove time entry:', error)
  }
}

onMounted(async () => {
  if (!hasInitialData.value) {
    isLoading.value = true
    try {
      const { data } = await api.get('/services/widgets/timetracking')
      const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
      if (widgetKey && data[widgetKey]) {
        emit('update-data', data[widgetKey])
      }
    } catch (error) {
      console.error('Failed to load time tracking widget data:', error)
    } finally {
      isLoading.value = false
    }
  }
})
</script>
