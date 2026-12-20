<template>
  <div class="widget-quote">
    <div v-if="mode !== 'settings'">
      <!-- Skeleton Loader -->
      <div v-if="isLoading && !hasInitialData" class="skeleton-loader">
        <div class="skeleton-line skeleton-wide"></div>
        <div class="skeleton-line skeleton-meta"></div>
      </div>
      
      <!-- Actual Content -->
      <div v-else class="quote-content">
        <blockquote v-if="widgetData.quote">
          <p>{{ widgetData.quote }}</p>
          <footer v-if="widgetData.author">
            <cite>— {{ widgetData.author }}</cite>
          </footer>
        </blockquote>
        <div v-else class="empty-state">
          No quote available
        </div>
      </div>
    </div>

    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      <button
        class="secondary"
        type="button"
        :disabled="isLoading"
        @click="refreshQuote"
      >
        Refresh quote
      </button>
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

const hasInitialData = computed(() => {
  return props.widgetData && props.widgetData.quote
})

const loadQuote = async () => {
  isLoading.value = true
  try {
    const { data } = await api.get('/services/widgets/quote')
    const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
    if (widgetKey && data[widgetKey]) {
      emit('update-data', data[widgetKey])
    }
  } catch (error) {
    console.error('Failed to load quote widget data:', error)
  } finally {
    isLoading.value = false
  }
}

const refreshQuote = async () => {
  await loadQuote()
}

watch(
  () => props.refreshKey,
  (next, prev) => {
    if (next !== prev) {
      loadQuote()
    }
  }
)

onMounted(async () => {
  if (!hasInitialData.value) {
    await loadQuote()
  }
})
</script>
