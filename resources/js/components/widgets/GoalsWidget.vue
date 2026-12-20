<template>
  <div class="widget-goals">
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
        <div v-if="goalsList.length === 0" class="empty-state">
          No goals set yet. Add one in Settings.
        </div>
        
        <table v-else>
          <thead>
            <tr>
              <th>Timescale</th>
              <th>Goal</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr 
              v-for="(goal, index) in goalsList" 
              :key="goal.id"
              :class="{ dragging: draggingIndex === index }"
              draggable="true"
              @dragstart="handleDragStart(index, $event)"
              @dragover.prevent="handleDragOver(index, $event)"
              @drop="handleDrop(index, $event)"
              @dragend="handleDragEnd"
            >
              <td>
                <mark>
                  {{ formatScale(goal.scale || goal.timescale) }}
                </mark>
              </td>
              <td>
                <strong>{{ goal.title || goal.name || 'Untitled goal' }}</strong>
                <div v-if="goal.description" class="goal-description">
                  {{ goal.description }}
                </div>
              </td>
              <td class="text-right">
                <button
                  class="secondary close-btn"
                  type="button"
                  title="Remove goal"
                  @click="removeGoal(goal.id)"
                ></button>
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
          <label>Goal title</label>
          <input 
            type="text" 
            v-model="form.title" 
            placeholder="e.g., Learn Vue.js" 
            autocomplete="off"
          >
        </div>
        <div>
          <label>Timescale</label>
          <input
            type="text"
            v-model="form.scale"
            placeholder="e.g., daily"
            autocomplete="off"
          >
        </div>
        <div>
          <label>&nbsp;</label>
          <button 
            class="primary" 
            :disabled="!canAddGoal" 
            @click="addGoal" 
            type="button"
          >
            Add Goal
          </button>
        </div>
      </div>
      <div v-if="form.title" class="optional-field">
        <label>Description (optional)</label>
        <input 
          type="text" 
          v-model="form.description" 
          placeholder="Optional description" 
          autocomplete="off"
        >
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
  title: '',
  description: '',
  scale: 'daily'
})
const draggingIndex = ref(-1)
const dragOverIndex = ref(-1)

const goalsList = computed(() => {
  if (Array.isArray(props.widgetData?.goals)) {
    return props.widgetData.goals
  }
  if (props.widgetData?.goals && Array.isArray(props.widgetData.goals.goals)) {
    return props.widgetData.goals.goals
  }
  return []
})

const hasInitialData = computed(() => {
  return goalsList.value.length > 0
})

const canAddGoal = computed(() => {
  return form.value.title.trim().length > 0
})

const formatScale = (scale) => {
  if (!scale) return 'Daily'
  const value = String(scale).toLowerCase()
  return value.charAt(0).toUpperCase() + value.slice(1)
}

const addGoal = async () => {
  if (!canAddGoal.value) return
  
  const newGoal = {
    id: Date.now().toString(),
    title: form.value.title.trim(),
    description: form.value.description.trim() || '',
    scale: form.value.scale,
    completed: false,
    createdAt: new Date().toISOString()
  }
  
  const updatedGoals = [...goalsList.value, newGoal]
  
  try {
    await api.post('/writeWidgetData', updatedGoals, {
      params: {
        widget: 'widget-goals',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      goals: updatedGoals
    })
    
    // Reset form
    form.value = { title: '', description: '', scale: 'daily' }
  } catch (error) {
    console.error('Failed to add goal:', error)
  }
}

const removeGoal = async (goalId) => {
  const updatedGoals = goalsList.value.filter(goal => goal.id !== goalId)
  try {
    await api.post('/writeWidgetData', updatedGoals, {
      params: {
        widget: 'widget-goals',
        path: 'settings.json'
      }
    })

    emit('update-data', {
      ...props.widgetData,
      goals: updatedGoals
    })
  } catch (error) {
    console.error('Failed to remove goal:', error)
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
  
  const goals = [...goalsList.value]
  const [draggedItem] = goals.splice(dragIndex, 1)
  goals.splice(dropIndex, 0, draggedItem)
  
  try {
    await api.post('/writeWidgetData', goals, {
      params: {
        widget: 'widget-goals',
        path: 'settings.json'
      }
    })
    
    emit('update-data', {
      ...props.widgetData,
      goals
    })
  } catch (error) {
    console.error('Failed to reorder goals:', error)
  }
}

const handleDragEnd = () => {
  draggingIndex.value = -1
  dragOverIndex.value = -1
}

onMounted(async () => {
  if (!hasInitialData.value) {
    isLoading.value = true
    try {
      const { data } = await api.get('/services/widgets/goals')
      const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
      if (widgetKey && data[widgetKey]) {
        emit('update-data', data[widgetKey])
      }
    } catch (error) {
      console.error('Failed to load goals widget data:', error)
    } finally {
      isLoading.value = false
    }
  }
})
</script>
