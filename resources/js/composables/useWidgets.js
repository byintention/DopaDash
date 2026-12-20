import { ref, computed } from 'vue'
import { useApi } from './useApi'

// Debounce utility
function debounce(fn, delay) {
  let timeoutId = null
  return function (...args) {
    if (timeoutId) clearTimeout(timeoutId)
    timeoutId = setTimeout(() => {
      fn.apply(this, args)
      timeoutId = null
    }, delay)
  }
}

/**
 * Widget management composable
 * Handles loading widgets, widget data, and widget configuration
 */
export function useWidgets() {
  const { api } = useApi()
  
  const availableWidgets = ref([])
  const serviceWidgets = ref([])
  const dashboardWidgets = ref([])
  const widgetsLoaded = ref(false)
  const lastPositions = ref({})
  const isInitialLoad = ref(true) // Track if we're still in initial load phase

  /**
   * Load widget metadata (Phase 1 - fast, shows dashboard immediately)
   */
  const loadWidgetMetadata = async () => {
    try {
      // Load service widgets from API
      const { data: serviceWidgetsData } = await api.get('/services/widgets')
      
      // Process service widgets
      serviceWidgets.value = []
      availableWidgets.value = []
      
      // For now, we'll create widget entries
      // In the full implementation, this will create component references
      for (const widget of serviceWidgetsData.widgets || []) {
        // API returns { id, displayName } objects
        const widgetId = typeof widget === 'string' ? widget : widget.id
        const displayName = typeof widget === 'string' 
          ? widgetId.charAt(0).toUpperCase() + widgetId.slice(1).replace(/-/g, ' ')
          : widget.displayName
        
        const widgetKey = `widget-${widgetId}`
        const widgetEntry = {
          id: widgetKey,
          name: displayName,
          description: 'Widget description',
          type: widgetKey,
          isService: true,
          widgetName: widgetId,
          data: {}
        }
        
        serviceWidgets.value.push(widgetEntry)
        availableWidgets.value.push(widgetEntry)
      }
      
      // Load saved dashboard layout from database
      try {
        const { data: savedConfigs } = await api.get('/readWidgetConfigs')
        
        // Convert database format to our format
        // DB format: { widget_type, widget_uid, position_column, position_index, settings }
        // Our format: { uid, type, name, data, position: { column, index } }
        dashboardWidgets.value = savedConfigs.map(config => {
          const widget = availableWidgets.value.find(w => w.id === config.widget_type)
          if (!widget) return null
          
          const settings = parseWidgetSettings(config.settings)
          const widgetData = {
            ...widget.data,
            ...(settings?.counts ? { counts: settings.counts } : {})
          }
          
          return {
            uid: config.widget_uid,
            type: config.widget_type,
            name: widget.name,
            data: widgetData,
            position: {
              column: config.position_column,
              index: config.position_index
            }
          }
        }).filter(Boolean)
      } catch (error) {
        console.error('Failed to load widget configs from database:', error)
        // Fallback to localStorage for migration
        try {
          const saved = JSON.parse(localStorage.getItem('dashboard') || '[]')
          dashboardWidgets.value = saved.map(item => {
            const widget = availableWidgets.value.find(w => w.id === item.type)
            if (!widget) return null
            return {
              uid: item.uid,
              type: item.type,
              name: item.name || widget.name,
              data: widget.data,
              position: item.position || { column: 'left', index: 0 }
            }
          }).filter(Boolean)
          
          // Migrate to database if we have localStorage data
          if (dashboardWidgets.value.length > 0) {
            await saveDashboard()
            // Clear localStorage after successful migration
            localStorage.removeItem('dashboard')
          }
        } catch (localError) {
          console.error('Failed to load from localStorage fallback:', localError)
          dashboardWidgets.value = []
        }
      }
      
      await loadLastPositions()
      
      widgetsLoaded.value = true
      
      // Mark initial load as complete after a short delay to let widgets settle
      setTimeout(() => {
        isInitialLoad.value = false
      }, 2000)
    } catch (error) {
      console.error('Failed to load widget metadata:', error)
      // Initialize empty arrays if API fails
      serviceWidgets.value = []
      availableWidgets.value = []
      dashboardWidgets.value = []
      widgetsLoaded.value = true // Still show dashboard even if metadata fails
      isInitialLoad.value = false
    }
  }

  /**
   * Load widget data asynchronously (Phase 2 - progressive loading)
   */
  const loadWidgetDataAsync = async () => {
    if (dashboardWidgets.value.length === 0) {
      return
    }
    
    // Only load data for widgets that are actually on the dashboard
    const widgetsToLoad = dashboardWidgets.value
      .map(dashboardWidget => {
        const serviceWidget = serviceWidgets.value.find(
          sw => sw.id === dashboardWidget.type && sw.isService && sw.widgetName
        )
        return serviceWidget ? { dashboardWidget, serviceWidget, widgetName: serviceWidget.widgetName } : null
      })
      .filter(Boolean)
    
    if (widgetsToLoad.length === 0) {
      return
    }
    
    // Load each widget independently
    widgetsToLoad.forEach(({ dashboardWidget, serviceWidget, widgetName }) => {
      api.get(`/services/widgets/${widgetName}`)
        .then(({ data: widgetData }) => {
          const widgetKey = Object.keys(widgetData).find(k => k.startsWith('widget-'))
          if (widgetKey && widgetData[widgetKey]) {
            const data = widgetData[widgetKey]
            
            // Update widget data
            dashboardWidget.data = data
            serviceWidget.data = data
          } else {
            console.warn(`Widget ${widgetName} returned unexpected data structure:`, widgetData)
          }
        })
        .catch((error) => {
          console.error(`Failed to load ${widgetName}:`, error.response?.status || error.message)
          // Set error state on widget
          dashboardWidget.data = { error: true, message: error.response?.data?.error || 'Failed to load' }
        })
    })
  }

  /**
   * Load all widgets (metadata + data)
   */
  const loadWidgets = async () => {
    try {
      await loadWidgetMetadata()
      // Load widget data in background (don't block)
      loadWidgetDataAsync()
    } catch (error) {
      console.error('Failed to load widgets:', error)
      // Ensure dashboard still shows even if loading fails
      widgetsLoaded.value = true
    }
  }

  const loadLastPositions = async () => {
    try {
      const { data } = await api.get('/readAppSettings')
      if (data?.widgetPositions) {
        const parsed = JSON.parse(data.widgetPositions)
        if (parsed && typeof parsed === 'object') {
          lastPositions.value = parsed
        }
      }
    } catch (error) {
      console.error('Failed to load widget position memory:', error)
    }
  }

  const parseWidgetSettings = (settingsValue) => {
    if (!settingsValue) return null
    if (typeof settingsValue === 'object') return settingsValue
    if (typeof settingsValue !== 'string') return null
    try {
      return JSON.parse(settingsValue)
    } catch (error) {
      console.warn('Failed to parse widget settings:', error)
      return null
    }
  }

  const saveLastPositions = async () => {
    try {
      await api.post('/writeAppSettings', {
        widgetPositions: JSON.stringify(lastPositions.value)
      })
    } catch (error) {
      console.error('Failed to save widget position memory:', error)
    }
  }

  const normalizeColumnPositions = (column) => {
    const columnWidgets = dashboardWidgets.value
      .filter(w => w.position?.column === column)
      .sort((a, b) => (a.position?.index || 0) - (b.position?.index || 0))
    
    columnWidgets.forEach((w, index) => {
      w.position = { column, index }
    })
  }

  const insertWidgetAtPosition = (widget, position) => {
    const column = position?.column || 'left'
    const columnWidgets = dashboardWidgets.value.filter(w => w.position?.column === column)
    const maxIndex = columnWidgets.length
    const desiredIndex = Math.max(0, Math.min(position?.index ?? maxIndex, maxIndex))
    
    columnWidgets.forEach((w) => {
      if ((w.position?.index ?? 0) >= desiredIndex) {
        w.position.index += 1
      }
    })
    
    widget.position = { column, index: desiredIndex }
    dashboardWidgets.value.push(widget)
    
    normalizeColumnPositions(column)
  }

  const rememberWidgetsByType = (widgetId) => {
    const widgetsToRemove = dashboardWidgets.value.filter(w => w.type === widgetId)
    if (widgetsToRemove.length === 0) {
      return
    }
    
    const lastWidget = widgetsToRemove
      .slice()
      .sort((a, b) => (a.position?.index || 0) - (b.position?.index || 0))
      .pop()
    
    if (lastWidget?.position) {
      lastPositions.value[widgetId] = {
        column: lastWidget.position.column,
        index: lastWidget.position.index
      }
    }
  }

  /**
   * Internal save function (not debounced)
   */
  const doSaveDashboard = async ({ force = false } = {}) => {
    // Skip debounced autosaves during initial load to prevent overwhelming the server
    if (isInitialLoad.value && !force) {
      return
    }
    
    try {
      // Convert our format to database format
      const configs = dashboardWidgets.value.map(w => ({
        type: w.type,
        uid: w.uid,
        position: {
          column: w.position?.column || 'left',
          index: w.position?.index || 0
        },
        settings: w.type === 'widget-habits'
          ? { counts: w.data?.counts || {} }
          : {}
      }))
      
      await api.post('/writeWidgetConfigs', configs)
    } catch (error) {
      console.error('Failed to save widget configs to database:', error)
      // Fallback to localStorage if database save fails
      const layout = dashboardWidgets.value.map(w => ({
        uid: w.uid,
        type: w.type,
        name: w.name,
        position: w.position
      }))
      localStorage.setItem('dashboard', JSON.stringify(layout))
    }
  }

  /**
   * Debounced save - batches rapid updates into a single save (500ms delay)
   */
  const saveDashboard = debounce(() => doSaveDashboard(), 500)

  /**
   * Force immediate save (bypasses debounce and the initial-load skip)
   */
  const saveDashboardNow = () => doSaveDashboard({ force: true })

  /**
   * Add widget to dashboard
   */
  const addWidget = async (widgetId) => {
    const widget = availableWidgets.value.find(w => w.id === widgetId)
    if (!widget) return
    
    const savedPosition = lastPositions.value[widgetId]
    const newWidget = {
      uid: widgetId + '-' + Date.now(),
      type: widgetId,
      name: widget.name,
      data: widget.data,
      position: savedPosition ?? { column: 'left', index: dashboardWidgets.value.filter(w => w.position?.column === 'left').length }
    }
    
    if (savedPosition) {
      insertWidgetAtPosition(newWidget, savedPosition)
    } else {
      dashboardWidgets.value.push(newWidget)
      normalizeColumnPositions('left')
    }
    await saveDashboardNow() // Use immediate save for user-initiated action
    
    // If it's a service widget, load its data
    if (widget.isService && widget.widgetName) {
      loadWidgetDataForWidget(newWidget, widget)
    }
  }

  /**
   * Remove widget from dashboard
   */
  const removeWidget = async (uid) => {
    dashboardWidgets.value = dashboardWidgets.value.filter(w => w.uid !== uid)
    normalizeColumnPositions('left')
    normalizeColumnPositions('right')
    await saveDashboardNow() // Use immediate save for user-initiated action
  }

  const removeWidgetsByType = async (widgetId) => {
    rememberWidgetsByType(widgetId)
    dashboardWidgets.value = dashboardWidgets.value.filter(w => w.type !== widgetId)
    normalizeColumnPositions('left')
    normalizeColumnPositions('right')
    await saveDashboardNow() // Use immediate save for user-initiated action
    await saveLastPositions()
  }

  /**
   * Load data for a specific widget
   */
  const loadWidgetDataForWidget = async (dashboardWidget, serviceWidget) => {
    if (!serviceWidget.widgetName) return
    
    try {
      const { data: widgetData } = await api.get(`/services/widgets/${serviceWidget.widgetName}`)
      const widgetKey = Object.keys(widgetData).find(k => k.startsWith('widget-'))
      if (widgetKey && widgetData[widgetKey]) {
        dashboardWidget.data = widgetData[widgetKey]
        serviceWidget.data = widgetData[widgetKey]
      }
    } catch (error) {
      console.error(`Failed to load data for ${serviceWidget.widgetName}:`, error)
    }
  }

  // Computed properties
  const leftWidgets = computed(() => {
    return dashboardWidgets.value
      .filter(w => w.position?.column === 'left')
      .sort((a, b) => (a.position?.index || 0) - (b.position?.index || 0))
  })

  const rightWidgets = computed(() => {
    return dashboardWidgets.value
      .filter(w => w.position?.column === 'right')
      .sort((a, b) => (a.position?.index || 0) - (b.position?.index || 0))
  })

  return {
    availableWidgets,
    serviceWidgets,
    dashboardWidgets,
    widgetsLoaded,
    leftWidgets,
    rightWidgets,
    loadWidgets,
    loadWidgetMetadata,
    loadWidgetDataAsync,
    addWidget,
    removeWidget,
    removeWidgetsByType,
    saveDashboard,
    saveDashboardNow
  }
}
