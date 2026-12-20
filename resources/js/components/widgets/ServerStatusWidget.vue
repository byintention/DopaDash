<template>
  <div class="widget-serverstatus">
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
        <div v-if="!widgetData.sites || widgetData.sites.length === 0" class="empty-state">
          <div class="message-info">No sites configured. Add one in Settings.</div>
        </div>
        
        <table v-else>
          <thead>
            <tr>
              <th>Site</th>
              <th>Status</th>
              <th>Ping</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="site in widgetData.sites"
              :key="site.id || site.url"
            >
              <td>
                {{ site.name || site.url }}
              </td>
              <td>
                <span :class="statusClass(site.status)">{{ site.status || 'Unknown' }}</span>
                <span
                  class="status-indicator"
                  :class="statusClass(site.status)"
                ></span>
              </td>
              <td class="response-time">
                <span v-if="site.responseTime">{{ site.responseTime }}ms</span>
                <span v-else>—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    
    <!-- Settings Mode -->
    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      <div class="settings-row cols-3">
        <div>
          <label>Site name</label>
          <input 
            type="text" 
            v-model="form.name" 
            placeholder="e.g., My Website" 
            autocomplete="off"
          >
        </div>
        <div>
          <label>URL</label>
          <input 
            type="url" 
            v-model="form.url" 
            placeholder="https://example.com" 
            autocomplete="off"
          >
        </div>
        <div>
          <label>&nbsp;</label>
          <button 
            class="primary" 
            :disabled="!canAddSite" 
            @click="addSite" 
            type="button"
          >
            Add Site
          </button>
        </div>
      </div>
      
      <!-- Configured sites list -->
      <div v-if="widgetData.sites && widgetData.sites.length > 0" class="configured-block">
        <h5>Configured Sites</h5>
        <table>
          <tbody>
            <tr v-for="site in widgetData.sites" :key="site.id || site.url">
              <td>{{ site.name }}</td>
              <td class="site-url">{{ site.url }}</td>
              <td class="text-right">
                <button 
                  class="secondary close-btn" 
                  type="button"
                  title="Remove site"
                  @click="removeSite(site.id || site.url)"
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
  name: '',
  url: ''
})

const hasInitialData = computed(() => {
  return props.widgetData && props.widgetData.sites && props.widgetData.sites.length > 0
})

const canAddSite = computed(() => {
  return form.value.name.trim().length > 0 && form.value.url.trim().length > 0
})

const statusClass = (status) => {
  if (!status) return 'status-unknown'
  const s = status.toLowerCase()
  if (s === 'up' || s === 'online') return 'status-up'
  if (s === 'down' || s === 'offline') return 'status-down'
  return 'status-unknown'
}

const addSite = async () => {
  if (!canAddSite.value) return
  
  const newSite = {
    id: Date.now().toString(),
    name: form.value.name.trim(),
    url: form.value.url.trim(),
    status: 'Unknown',
    responseTime: null
  }
  
  const updatedSites = [
    ...(props.widgetData.sites || []),
    newSite
  ]
  
  try {
    await api.post('/writeWidgetData', { sites: updatedSites }, {
      params: {
        widget: 'widget-serverstatus',
        path: 'settings.json'
      }
    })
    
    // Reset form
    form.value = { name: '', url: '' }
    
    // Reload from backend to get actual status/ping
    await loadSiteData()
  } catch (error) {
    console.error('Failed to add site:', error)
  }
}

const removeSite = async (siteId) => {
  const updatedSites = (props.widgetData.sites || []).filter(
    site => (site.id || site.url) !== siteId
  )
  
  try {
    await api.post('/writeWidgetData', { sites: updatedSites }, {
      params: {
        widget: 'widget-serverstatus',
        path: 'settings.json'
      }
    })
    
    // Reload from backend to update the list
    await loadSiteData()
  } catch (error) {
    console.error('Failed to remove site:', error)
  }
}

const loadSiteData = async () => {
  isLoading.value = true
  try {
    const { data } = await api.get('/services/widgets/serverstatus')
    const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
    if (widgetKey && data[widgetKey]) {
      emit('update-data', data[widgetKey])
    }
  } catch (error) {
    console.error('Failed to load server status widget data:', error)
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  if (!hasInitialData.value) {
    await loadSiteData()
  }
})
</script>
