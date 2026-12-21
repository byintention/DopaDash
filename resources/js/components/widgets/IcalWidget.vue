<template>
  <div class="widget-ical">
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
        <div v-if="!sortedEvents.length" class="empty-state">
          <div class="message-info">No events today. Add iCal feeds in Settings.</div>
        </div>
        
        <table v-else>
          <tbody>
            <tr
              v-for="event in sortedEvents"
              :key="event.dtstart + event.summary"
            >
              <td width="1" nowrap="nowrap">
                <mark v-if="event.allDay" class="ical-widget-time">All day</mark>
                <mark v-else class="ical-widget-time">{{ formatTime(event.dtstart) }}</mark>
              </td>
              <td>
                {{ event.summary || 'Untitled Event' }}
                <div v-if="event.location" class="event-location">
                  {{ event.location }}
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    
    <!-- Settings Mode -->
    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      <p class="hint">
        Add as many iCal URLs as you want. All feeds are combined into one list.
      </p>
      <div class="settings-row">
        <div>
          <label>iCal Feed URL</label>
          <input 
            type="url" 
            v-model="form.url" 
            placeholder="https://example.com/calendar.ics or webcal://..." 
            autocomplete="off"
          >
        </div>
        <div>
          <label>&nbsp;</label>
          <button 
            class="primary" 
            :disabled="!canAddFeed" 
            @click="addFeed" 
            type="button"
          >
            Add Feed
          </button>
        </div>
      </div>
      <div v-if="widgetData.feeds && widgetData.feeds.length > 0" class="configured-block">
        <h5>Configured Feeds</h5>
        <ul class="configured-list">
          <li 
            v-for="(feed, index) in widgetData.feeds" 
            :key="index" 
            class="configured-list-item"
          >
            <span class="feed-url">{{ feed.url || feed }}</span>
            <button 
              class="close-btn" 
              @click="removeFeed(index)"
            >
              Remove
            </button>
          </li>
        </ul>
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
  url: ''
})

const hasInitialData = computed(() => {
  if (!props.widgetData) return false
  return (Array.isArray(props.widgetData.events) && props.widgetData.events.length > 0)
    || Array.isArray(props.widgetData.feeds)
})

const sortedEvents = computed(() => {
  const events = Array.isArray(props.widgetData?.events) ? props.widgetData.events : []
  const allDay = events.filter((event) => event.allDay)
  const timed = events.filter((event) => !event.allDay)
  timed.sort((a, b) => {
    return new Date(a.dtstart).getTime() - new Date(b.dtstart).getTime()
  })
  return [...allDay, ...timed]
})

const canAddFeed = computed(() => {
  return form.value.url.trim().length > 0
})

const formatTime = (dateString) => {
  if (!dateString) return ''
  try {
    const date = new Date(dateString)
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
  } catch {
    return dateString
  }
}

const addFeed = async () => {
  if (!canAddFeed.value) return
  
  const newFeed = {
    url: form.value.url.trim()
  }
  
  const updatedFeeds = [
    ...(props.widgetData.feeds || []),
    newFeed
  ]
  
  try {
    await api.post('/writeWidgetData', { feeds: updatedFeeds }, {
      params: {
        widget: 'widget-ical',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      feeds: updatedFeeds
    })
    
    // Reset form
    form.value.url = ''
    
    // Reload event data
    await loadEventData()
  } catch (error) {
    console.error('Failed to add feed:', error)
  }
}

const removeFeed = async (index) => {
  const updatedFeeds = (props.widgetData.feeds || []).filter((_, i) => i !== index)
  
  try {
    await api.post('/writeWidgetData', { feeds: updatedFeeds }, {
      params: {
        widget: 'widget-ical',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      feeds: updatedFeeds
    })
    
    // Reload event data
    await loadEventData()
  } catch (error) {
    console.error('Failed to remove feed:', error)
  }
}

const loadEventData = async () => {
  isLoading.value = true
  try {
    const { data } = await api.get('/services/widgets/ical')
    const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
    if (widgetKey && data[widgetKey]) {
      emit('update-data', data[widgetKey])
    }
  } catch (error) {
    console.error('Failed to load iCal widget data:', error)
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  if (!hasInitialData.value) {
    await loadEventData()
  }
})
</script>
