<template>
  <div class="dashboard">
    <!-- Loading state -->
    <div v-if="!widgetsLoaded" class="loading-container">
      <div class="loading">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="loading-spinner" width="32" height="32" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/>
        </svg>
      </div>
    </div>
    
    <!-- Dashboard content -->
    <template v-else>
      <header id="header">
        <div class="container">
          <nav>
            <ul>
              <li><h1>Dashboard</h1></li>
              <li><small>Welcome, {{ user?.username }}</small></li>
            </ul>
            <ul>
              <li><button @click="handleLogout" class="pico-background-red-600">Logout</button></li>
              <li><button @click="toggleMainSettings" class="primary" title="Settings">Settings</button></li>
              <li>
                <button @click="toggleTheme" class="theme-btn" title="Toggle theme">
                  <span v-if="isDark">☀️</span>
                  <span v-else>🌙</span>
                </button>
              </li>
            </ul>
          </nav>
        </div>
      </header>

      <!-- Settings Panel -->
      <SettingsPanel 
        v-if="showSettings" 
        :service-widgets="serviceWidgets"
        :dashboard-widgets="dashboardWidgets"
        @close="showSettings = false"
        @toggle-widget="onToggleWidget"
      />

      <WidgetGrid
        :left-widgets="leftWidgets"
        :right-widgets="rightWidgets"
        :widget-components="widgetComponents"
        :show-settings="showSettings"
        :active-settings-uid="activeWidgetSettingsUid"
        :refresh-keys="widgetRefreshKeys"
        :dragging-column="draggingColumn"
        :dragging-index="draggingIndex"
        @remove-widget="removeWidget"
        @update-widget-data="updateWidgetData"
        @toggle-widget-settings="onToggleWidgetSettings"
        @refresh-widget="onRefreshWidget"
        @drag-start="onDragStart"
        @drag-over="onDragOver"
        @drag-at="onDragAt"
        @drop-column="onDropColumn"
        @drag-end="onDragEnd"
      />
    </template>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useAuth } from '@/composables/useAuth'
import { useTheme } from '@/composables/useTheme'
import { useWidgets } from '@/composables/useWidgets'
import { useAppSettings } from '@/composables/useAppSettings'
import SettingsPanel from './SettingsPanel.vue'
import WidgetGrid from './WidgetGrid.vue'

// Import widget components
import HabitsWidget from '../widgets/HabitsWidget.vue'
import QuoteWidget from '../widgets/QuoteWidget.vue'
import GoalsWidget from '../widgets/GoalsWidget.vue'
import RssWidget from '../widgets/RssWidget.vue'
import IcalWidget from '../widgets/IcalWidget.vue'
import ServerStatusWidget from '../widgets/ServerStatusWidget.vue'
import TimeTrackingWidget from '../widgets/TimeTrackingWidget.vue'
import BasecampWidget from '../widgets/BasecampWidget.vue'
import WordPressCveWidget from '../widgets/WordPressCveWidget.vue'

const emit = defineEmits(['logout'])

const { user, logout: authLogout } = useAuth()
const { isDark, toggleTheme } = useTheme()
const { loadAppSettings } = useAppSettings()
const {
  serviceWidgets,
  dashboardWidgets,
  widgetsLoaded,
  leftWidgets,
  rightWidgets,
  loadWidgets,
  removeWidget,
  addWidget,
  removeWidgetsByType,
  saveDashboard,
  saveDashboardNow
} = useWidgets()

const showSettings = ref(false)
const activeWidgetSettingsUid = ref(null)
const widgetRefreshKeys = ref({})

// Drag and drop state
const draggingIndex = ref(-1)
const draggingColumn = ref('')

// Widget component mapping
const widgetComponents = {
  'widget-habits': HabitsWidget,
  'widget-quote': QuoteWidget,
  'widget-goals': GoalsWidget,
  'widget-rss': RssWidget,
  'widget-ical': IcalWidget,
  'widget-serverstatus': ServerStatusWidget,
  'widget-timetracking': TimeTrackingWidget,
  'widget-basecamp': BasecampWidget,
  'widget-wordpresscve': WordPressCveWidget
}

const updateWidgetData = async (uid, data) => {
  const widget = dashboardWidgets.value.find(w => w.uid === uid)
  if (widget) {
    widget.data = { ...widget.data, ...data }
    await saveDashboard()
  }
}

// Drag and drop methods
const onDragStart = (column, index, event) => {
  draggingIndex.value = index
  draggingColumn.value = column
  event.dataTransfer.effectAllowed = 'move'
  
  const sourceWidgets = column === 'left' ? leftWidgets.value : rightWidgets.value
  const draggingWidget = sourceWidgets[index]
  if (draggingWidget) {
    event.dataTransfer.setData('text/plain', draggingWidget.uid)
  }
}

const onDragOver = (column, index, event) => {
  event.preventDefault()
  event.dataTransfer.dropEffect = 'move'
}

const onDragAt = async (column, index, event) => {
  event.preventDefault()
  if (draggingColumn.value === column && draggingIndex.value === index) return
  
  // Get the dragging widget
  const sourceWidgets = draggingColumn.value === 'left' ? leftWidgets.value : rightWidgets.value
  const targetWidgets = column === 'left' ? leftWidgets.value : rightWidgets.value
  const draggingWidget = sourceWidgets[draggingIndex.value]
  
  if (!draggingWidget) return
  
  // Create a copy of dashboard widgets to work with
  const newDashboardWidgets = [...dashboardWidgets.value]
  
  // Remove the dragging widget from its current position
  const removeIndex = newDashboardWidgets.findIndex(w => w.uid === draggingWidget.uid)
  if (removeIndex !== -1) {
    newDashboardWidgets.splice(removeIndex, 1)
  }
  
  // Find the target widget to insert before
  const targetWidget = targetWidgets[index]
  let insertIndex = newDashboardWidgets.length
  
  if (targetWidget) {
    insertIndex = newDashboardWidgets.findIndex(w => w.uid === targetWidget.uid)
    if (insertIndex === -1) insertIndex = newDashboardWidgets.length
  }
  
  // Insert the dragging widget at the new position
  const updatedWidget = {
    ...draggingWidget,
    position: { column, index }
  }
  newDashboardWidgets.splice(insertIndex, 0, updatedWidget)
  
  // Update the dashboard widgets
  dashboardWidgets.value = newDashboardWidgets
  
  // Update positions for all widgets
  updateWidgetPositions()
  await saveDashboardNow() // Use immediate save for user-initiated drag action
}

const onDropColumn = async (column, event) => {
  event.preventDefault()
  if (draggingColumn.value === column) return
  
  const sourceWidgets = draggingColumn.value === 'left' ? leftWidgets.value : rightWidgets.value
  const draggingWidget = sourceWidgets[draggingIndex.value]
  if (!draggingWidget) return
  
  // Create a copy of dashboard widgets to work with
  const newDashboardWidgets = [...dashboardWidgets.value]
  
  // Remove the dragging widget from its current position
  const removeIndex = newDashboardWidgets.findIndex(w => w.uid === draggingWidget.uid)
  if (removeIndex !== -1) {
    newDashboardWidgets.splice(removeIndex, 1)
  }
  
  // Add to new column at the end
  const targetWidgets = column === 'left' ? leftWidgets.value : rightWidgets.value
  const updatedWidget = {
    ...draggingWidget,
    position: { column, index: targetWidgets.length }
  }
  newDashboardWidgets.push(updatedWidget)
  
  // Update the dashboard widgets
  dashboardWidgets.value = newDashboardWidgets
  
  updateWidgetPositions()
  await saveDashboardNow() // Use immediate save for user-initiated drag action
}

const onDragEnd = () => {
  draggingIndex.value = -1
  draggingColumn.value = ''
}

const updateWidgetPositions = () => {
  // Re-sort dashboardWidgets to match the computed order, then update indices
  const left = dashboardWidgets.value.filter(w => w.position?.column === 'left')
  const right = dashboardWidgets.value.filter(w => w.position?.column === 'right')
  
  // Update indices for left column
  left.forEach((w, i) => {
    w.position = { column: 'left', index: i }
  })
  
  // Update indices for right column
  right.forEach((w, i) => {
    w.position = { column: 'right', index: i }
  })
  
  // Reorder dashboardWidgets array to match: left widgets first, then right widgets
  dashboardWidgets.value = [...left, ...right]
}

const handleLogout = async () => {
  await authLogout()
  emit('logout')
}

const onToggleWidget = async (widgetId, enabled) => {
  if (enabled) {
    await addWidget(widgetId)
  } else {
    await removeWidgetsByType(widgetId)
  }
}

const toggleMainSettings = () => {
  showSettings.value = !showSettings.value
  if (showSettings.value) {
    activeWidgetSettingsUid.value = null
  }
}

const onToggleWidgetSettings = (uid) => {
  if (showSettings.value) {
    showSettings.value = false
  }
  activeWidgetSettingsUid.value = activeWidgetSettingsUid.value === uid ? null : uid
}

const onRefreshWidget = (uid) => {
  widgetRefreshKeys.value = {
    ...widgetRefreshKeys.value,
    [uid]: (widgetRefreshKeys.value[uid] || 0) + 1
  }
}

onMounted(async () => {
  await Promise.all([
    loadWidgets(),
    loadAppSettings()
  ])
})
</script>
