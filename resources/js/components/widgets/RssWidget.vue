<template>
  <div class="widget-rss">
    <div v-if="mode !== 'settings'">
      <!-- Skeleton Loader -->
      <div v-if="isLoading && !hasInitialData" class="skeleton-loader">
        <div class="skeleton-item" v-for="n in 5" :key="n">
          <div class="skeleton-line skeleton-wide"></div>
          <div class="skeleton-line skeleton-body"></div>
          <div class="skeleton-line skeleton-meta"></div>
        </div>
      </div>
      
      <!-- Actual Content -->
      <div v-else>
        <div v-if="!widgetData.items || widgetData.items.length === 0" class="empty-state">
          No feed items available. Add RSS feeds in Settings.
        </div>
        
        <ul v-else class="feed-items">
          <li 
            v-for="item in widgetData.items" 
            :key="item.link || item.title" 
            class="feed-item"
          >
            
              <h4>
                <a 
              :href="item.link" 
              target="_blank" 
              rel="noopener noreferrer"
            >
                {{ item.title }}
              </a>
              </h4>
              
              <div v-if="item.link || item.pubDate" class="feed-meta">
                <a
                  v-if="item.link"
                  :href="item.link"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="feed-source-link"
                >
                  <mark class="feed-source" :class="sourceClass(item.link)">{{ sourceName(item.link) }}</mark>
                </a>
                <small v-if="item.pubDate" class="muted">
                  {{ item.pubDate }}
                </small>
              </div>
            
          </li>
        </ul>
      </div>
    </div>
    
    <!-- Settings Mode -->
    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      <div class="settings-row">
        <div>
          <label>RSS Feed URL</label>
          <input 
            type="url" 
            v-model="form.url" 
            placeholder="https://example.com/feed.xml" 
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
      <div>
        <label>Items to show</label>
        <input 
          type="number" 
          class="limit-input"
          v-model.number="form.limit" 
          min="1" 
          max="50"
        >
      </div>
      <div v-if="widgetData.feeds && widgetData.feeds.length > 0" class="configured-block">
        <h5>Configured Feeds</h5>
        <ul class="configured-list">
          <li 
            v-for="feed in widgetData.feeds" 
            :key="feed" 
            class="configured-list-item"
          >
            <span class="feed-url">{{ feed }}</span>
            <button 
              class="close-btn" 
              @click="removeFeed(feed)"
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
import { ref, computed, onMounted, watch } from 'vue'
import { useApi } from '@/composables/useApi'

const props = defineProps({
  widgetData: {
    type: Object,
    default: () => ({})
  },
  refreshKey: {
    type: Number,
    default: 0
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
  url: '',
  limit: props.widgetData.limit || 10
})

const SOURCE_COLOR_COUNT = 8

const sourceName = (link) => {
  try {
    return new URL(link).hostname.replace(/^www\./i, '') || 'Unknown source'
  } catch {
    return 'Unknown source'
  }
}

const sourceClass = (link) => {
  const name = sourceName(link)
  let hash = 2166136261
  for (const char of name) {
    hash ^= char.charCodeAt(0)
    hash = Math.imul(hash, 16777619) >>> 0
  }
  return `feed-source-${hash % SOURCE_COLOR_COUNT}`
}

const hasInitialData = computed(() => {
  return props.widgetData && props.widgetData.items && props.widgetData.items.length > 0
})

const canAddFeed = computed(() => {
  return form.value.url.trim().length > 0
})

const addFeed = async () => {
  if (!canAddFeed.value) return
  
  const updatedFeeds = [
    ...(props.widgetData.feeds || []),
    form.value.url.trim()
  ]
  
  try {
    await api.post('/writeWidgetData', { feeds: updatedFeeds, limit: form.value.limit }, {
      params: {
        widget: 'widget-rss',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      feeds: updatedFeeds,
      limit: form.value.limit
    })
    
    // Reset form
    form.value.url = ''
    
    // Reload feed data
    await loadFeedData()
  } catch (error) {
    console.error('Failed to add feed:', error)
  }
}

const removeFeed = async (feedUrl) => {
  const updatedFeeds = (props.widgetData.feeds || []).filter(f => f !== feedUrl)
  
  try {
    await api.post('/writeWidgetData', { feeds: updatedFeeds, limit: form.value.limit }, {
      params: {
        widget: 'widget-rss',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      feeds: updatedFeeds
    })
    
    // Reload feed data
    await loadFeedData()
  } catch (error) {
    console.error('Failed to remove feed:', error)
  }
}

const loadFeedData = async (forceRefresh = false) => {
  isLoading.value = true
  try {
    const { data } = await api.get('/services/widgets/rss', {
      params: forceRefresh ? { refresh: 'true' } : {}
    })
    const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
    if (widgetKey && data[widgetKey]) {
      emit('update-data', data[widgetKey])
      form.value.limit = data[widgetKey].limit || 10
    }
  } catch (error) {
    console.error('Failed to load RSS widget data:', error)
  } finally {
    isLoading.value = false
  }
}

watch(
  () => props.refreshKey,
  (next, prev) => {
    if (next !== prev) {
      loadFeedData(true)
    }
  }
)

watch(() => props.widgetData.limit, (newLimit) => {
  if (newLimit) {
    form.value.limit = newLimit
  }
})

onMounted(async () => {
  if (!hasInitialData.value) {
    await loadFeedData()
  } else {
    form.value.limit = props.widgetData.limit || 10
  }
})
</script>
