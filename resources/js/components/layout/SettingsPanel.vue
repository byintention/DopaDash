<template>
  <section class="container settings-panel">
    <div class="card">
      <header class="card-header">
        <h3>Dashboard Settings</h3>
        <button @click="$emit('close')" class="close-btn">&times;</button>
      </header>
      <div class="card-content">
        <div class="grid">
          <div class="settings-box">
            <h4>Appearance</h4>
            <div class="settings-field">
              <label>Background image URL</label>
              <input
                type="url"
                v-model="settings.bgImage"
                placeholder="https://example.com/background.jpg"
                autocomplete="off"
              >
              <button class="secondary" @click="clearBackground" type="button">Clear background</button>
            </div>
            <div class="settings-field">
              <label for="btn-color">Button colour</label>
              <div class="color-field">
                <input
                  id="btn-color"
                  type="color"
                  class="color-input"
                  v-model="colorValue"
                  aria-label="Select button colour"
                >
                <span class="color-value">{{ isDefaultColor ? 'Default' : colorValue }}</span>
              </div>
            </div>
            <div class="settings-actions">
              <!-- preview button should go here -->
              <button class="secondary" @click="resetButtonColor" type="button">Reset button colour</button>
            </div>
          </div>

          <div class="settings-box">
            <h4>Available Widgets</h4>
            <div v-if="serviceWidgets.length === 0" class="no-widgets">
              <small>No widgets available</small>
            </div>
            <div v-else>
              <div v-for="w in serviceWidgets" :key="w.id" class="widget-option">
                <label>
                  <input
                    type="checkbox"
                    role="switch"
                    :checked="hasWidget(w.id)"
                    @change="$emit('toggle-widget', w.id, $event.target.checked)"
                  >
                  {{ w.name }}
                </label>
              </div>
            </div>
          </div>
        </div>
        <footer class="settings-footer">
          <span v-if="saveMessage" class="save-message">{{ saveMessage }}</span>
          <div class="footer-actions">
            <button class="secondary" @click="$emit('close')">Close</button>
            <button class="primary" :disabled="isSaving" @click="saveSettings">
              {{ isSaving ? 'Saving…' : 'Save changes' }}
            </button>
          </div>
        </footer>
      </div>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useAppSettings } from '@/composables/useAppSettings'
import { normalizeHex } from '@/utils/color'

const DEFAULT_BUTTON_COLOR = '#1095c1'

const props = defineProps({
  serviceWidgets: {
    type: Array,
    default: () => []
  },
  dashboardWidgets: {
    type: Array,
    default: () => []
  }
})

defineEmits(['close', 'toggle-widget'])

const { settings, loadAppSettings, saveAppSettings, applyBackground, applyButtonColor } = useAppSettings()
const isSaving = ref(false)
const saveMessage = ref('')

const isDefaultColor = computed(() => !normalizeHex(settings.value.btnColor))

const colorValue = computed({
  get: () => normalizeHex(settings.value.btnColor) || DEFAULT_BUTTON_COLOR,
  set: (value) => {
    settings.value.btnColor = normalizeHex(value) || ''
  }
})

const hasWidget = (widgetId) => {
  return props.dashboardWidgets.some(w => w.type === widgetId)
}

const saveSettings = async () => {
  isSaving.value = true
  saveMessage.value = ''
  try {
    const payload = {
      bgImage: settings.value.bgImage.trim(),
      btnColor: settings.value.btnColor
    }
    await saveAppSettings(payload)
    saveMessage.value = 'Saved!'
    setTimeout(() => {
      saveMessage.value = ''
    }, 1500)
  } catch (error) {
    console.error('Failed to save app settings:', error)
    saveMessage.value = 'Save failed'
  } finally {
    isSaving.value = false
  }
}

const clearBackground = () => {
  settings.value.bgImage = ''
  applyBackground('')
}

const resetButtonColor = () => {
  settings.value.btnColor = ''
  applyButtonColor('')
}

onMounted(() => {
  loadAppSettings()
})
</script>
