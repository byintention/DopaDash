<template>
  <div class="widget-habits">
    <div v-if="mode !== 'settings'">
      <!-- Skeleton Loader (shows instantly) -->
      <div v-if="isLoading && !hasInitialData" class="skeleton-loader">
        <div class="skeleton-item" v-for="n in 3" :key="n">
          <div class="skeleton-line"></div>
          <div class="skeleton-line skeleton-meta"></div>
        </div>
      </div>
      
      <!-- Actual Content -->
      <div v-else>
        <div v-if="widgetData.habits && widgetData.habits.length === 0" class="empty-state">
          <div class="message-info">No habits tracked yet. Add one in Settings.</div>
        </div>
        
        <ul v-else class="habits-list">
          <li 
            v-for="(habit, index) in widgetData.habits" 
            :key="habit.id" 
            class="habit-item"
            :class="{ dragging: draggingIndex === index }"
            draggable="true"
            @dragstart="handleDragStart(index, $event)"
            @dragover.prevent="handleDragOver(index, $event)"
            @drop="handleDrop(index, $event)"
            @dragend="handleDragEnd"
          >
            <div class="habit-row">
              <span>{{ habit.name }}</span>
              <div class="habit-count">
                {{ counts[habit.id] || 0 }} / {{ habit.target }} today
              </div>
              <div class="text-right">
                <button 
                  class="secondary close-btn" 
                  title="Remove habit" 
                  @click="removeHabit(habit.id)"
                ></button>
              </div>
            </div>
            
            <div class="habitProgress">
              <progress 
                :value="Math.min(counts[habit.id] || 0, habit.target)" 
                :max="habit.target" 
                :class="{ complete: (counts[habit.id] || 0) >= habit.target }"
              ></progress>
              <button class="primary butSmPad" type="button" autocomplete="off" @click="decrement(habit)">−</button>
              <button class="primary butSmPad" type="button" autocomplete="off" @click="increment(habit)">+</button>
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
          <label class="small-text">Habit name</label>
          <input 
            type="text" 
            v-model="form.name" 
            placeholder="e.g., Drink water" 
            autocomplete="off"
          >
        </div>
        <div>
          <label class="small-text">Times per day</label>
          <input 
            type="number" 
            min="1" 
            step="1" 
            v-model.number="form.target"
            autocomplete="off"
          >
        </div>
        <div>
          <label>&nbsp;</label>
          <button 
            class="primary" 
            :disabled="!canAddHabit" 
            @click="addHabit" 
            type="button"
          >
            Add Habit
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useApi } from '@/composables/useApi'

// Props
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

// Emits
const emit = defineEmits(['update-data', 'settings-change'])

// Composables
const { api } = useApi()

// Reactive state
const isLoading = ref(false)
const counts = ref({})
const form = ref({
  name: '',
  target: 1
})
const draggingIndex = ref(-1)
const dragOverIndex = ref(-1)

// Computed
const hasInitialData = computed(() => {
  return props.widgetData && props.widgetData.habits && props.widgetData.habits.length > 0
})

const canAddHabit = computed(() => {
  return form.value.name.trim().length > 0 && form.value.target > 0
})

// Methods
const loadCounts = async () => {
  try {
    if (props.widgetData?.counts && Object.keys(props.widgetData.counts).length > 0) {
      counts.value = props.widgetData.counts
    }
    
    // Load counts from today's date path
    const today = new Date()
    const year = today.getFullYear()
    const month = String(today.getMonth() + 1).padStart(2, '0')
    const day = String(today.getDate()).padStart(2, '0')
    const path = `${year}/${month}/${day}/counts.json`
    
    const { data } = await api.get('/readWidgetData', {
      params: { 
        widget: 'widget-habits',
        path: path
      }
    })
    
    let nextCounts = null
    if (data && data.counts && Object.keys(data.counts).length > 0) {
      nextCounts = data.counts
    } else if (data && typeof data === 'object' && !Array.isArray(data)) {
      // If data is the counts object directly
      if (Object.keys(data).length > 0) {
        nextCounts = data
      }
    }
    
    if (nextCounts) {
      counts.value = nextCounts
    }
  } catch (error) {
    // Counts might not exist yet, that's okay
  }
}

const increment = async (habit) => {
  const today = new Date()
  const year = today.getFullYear()
  const month = String(today.getMonth() + 1).padStart(2, '0')
  const day = String(today.getDate()).padStart(2, '0')
  const path = `${year}/${month}/${day}/counts.json`
  
  const currentCount = counts.value[habit.id] || 0
  counts.value[habit.id] = currentCount + 1
  
  try {
    await api.post('/writeWidgetData', counts.value, {
      params: {
        widget: 'widget-habits',
        path: path
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      counts: counts.value
    })
  } catch (error) {
    console.error('Failed to save habit count:', error)
    // Revert on error
    counts.value[habit.id] = currentCount
  }
}

const decrement = async (habit) => {
  const currentCount = counts.value[habit.id] || 0
  if (currentCount > 0) {
    const today = new Date()
    const year = today.getFullYear()
    const month = String(today.getMonth() + 1).padStart(2, '0')
    const day = String(today.getDate()).padStart(2, '0')
    const path = `${year}/${month}/${day}/counts.json`
    
    counts.value[habit.id] = currentCount - 1
    
    try {
      await api.post('/writeWidgetData', counts.value, {
        params: {
          widget: 'widget-habits',
          path: path
        }
      })
      
      emit('update-data', {
        ...props.widgetData,
        counts: counts.value
      })
    } catch (error) {
      console.error('Failed to save habit count:', error)
      // Revert on error
      counts.value[habit.id] = currentCount
    }
  }
}

const addHabit = async () => {
  if (!canAddHabit.value) return
  
  const newHabit = {
    id: Date.now().toString(),
    name: form.value.name.trim(),
    target: form.value.target
  }
  
  const updatedHabits = [
    ...(props.widgetData.habits || []),
    newHabit
  ]
  
  try {
    await api.post('/writeWidgetData', updatedHabits, {
      params: {
        widget: 'widget-habits',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      habits: updatedHabits
    })
    
    // Reset form
    form.value = { name: '', target: 1 }
  } catch (error) {
    console.error('Failed to add habit:', error)
  }
}

const removeHabit = async (habitId) => {
  const updatedHabits = (props.widgetData.habits || []).filter(h => h.id !== habitId)
  
  try {
    await api.post('/writeWidgetData', updatedHabits, {
      params: {
        widget: 'widget-habits',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      habits: updatedHabits
    })
  } catch (error) {
    console.error('Failed to remove habit:', error)
  }
}

const handleDragStart = (index, event) => {
  draggingIndex.value = index
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', index)
}

const handleDragOver = (index, event) => {
  dragOverIndex.value = index
}

const handleDrop = async (dropIndex, event) => {
  event.preventDefault()
  const dragIndex = draggingIndex.value
  
  if (dragIndex === dropIndex || dragIndex === -1) {
    return
  }
  
  const habits = [...(props.widgetData.habits || [])]
  const [draggedItem] = habits.splice(dragIndex, 1)
  habits.splice(dropIndex, 0, draggedItem)
  
  try {
    await api.post('/writeWidgetData', habits, {
      params: {
        widget: 'widget-habits',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      habits
    })
  } catch (error) {
    console.error('Failed to reorder habits:', error)
  }
}

const handleDragEnd = () => {
  draggingIndex.value = -1
  dragOverIndex.value = -1
}

// Lifecycle
onMounted(async () => {
  // Load counts immediately (non-blocking)
  loadCounts()
  
  // If no initial data, fetch widget data
  if (!hasInitialData.value) {
    isLoading.value = true
    try {
      const { data } = await api.get('/services/widgets/habits')
      const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
      if (widgetKey && data[widgetKey]) {
        emit('update-data', data[widgetKey])
      }
    } catch (error) {
      console.error('Failed to load habits widget data:', error)
    } finally {
      isLoading.value = false
    }
  }
})
</script>
