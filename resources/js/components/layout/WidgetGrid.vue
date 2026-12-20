<template>
  <main id="dashboard" class="container">
    <div class="widgets-grid">
      <section
        class="widgets-col-left"
        @dragover.prevent
        @drop="(event) => emit('drop-column', 'left', event)"
      >
        <article
          v-for="(w, i) in leftWidgets"
          :key="w.uid"
          class="widget-card"
          :class="{ dragging: draggingColumn === 'left' && draggingIndex === i }"
          draggable="false"
          @dragover.prevent="(event) => emit('drag-over', 'left', i, event)"
          @drop="(event) => emit('drag-at', 'left', i, event)"
          @dragend="emit('drag-end')"
        >
          <header
            class="widget-header"
            draggable="true"
            @dragstart="(event) => emit('drag-start', 'left', i, event)"
          >
            <span
              v-if="w.data?.widget_info?.icon"
              class="widget-icon"
              v-html="w.data.widget_info.icon"
              aria-hidden="true"
            ></span>
            <h3>{{ w.name }}</h3>
            <button
              type="button"
              class="settings-btn"
              title="Settings"
              data-test="settings-btn"
              @mousedown.stop
              @click="emit('toggle-widget-settings', w.uid)"
            >
              <span class="settings-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317a1.724 1.724 0 0 1 3.35 0a1.724 1.724 0 0 0 2.573 1.066a1.724 1.724 0 0 1 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572a1.724 1.724 0 0 1 0 3.35a1.724 1.724 0 0 0-1.066 2.573a1.724 1.724 0 0 1-2.37 2.37a1.724 1.724 0 0 0-2.572 1.065a1.724 1.724 0 0 1-3.35 0a1.724 1.724 0 0 0-2.573-1.066a1.724 1.724 0 0 1-2.37-2.37a1.724 1.724 0 0 0-1.065-2.572a1.724 1.724 0 0 1 0-3.35a1.724 1.724 0 0 0 1.066-2.573a1.724 1.724 0 0 1 2.37-2.37a1.724 1.724 0 0 0 2.572-1.065Z" />
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 1 0 0-7a3.5 3.5 0 0 0 0 7Z" />
                </svg>
              </span>
            </button>
            <button
              v-if="isRefreshable(w.type)"
              type="button"
              class="refresh-btn"
              :title="refreshTitle(w.type)"
              data-test="refresh-btn"
              @mousedown.stop
              @click="handleRefreshClick($event, w.uid)"
            >
              <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
              </svg>
            </button>
            <button
              class="close-btn"
              type="button"
              @mousedown.stop
              @click="emit('remove-widget', w.uid)"
              title="Remove"
            >
              ×
            </button>
          </header>
          <div class="widget-content">
            <component
              :is="widgetComponents[w.type]"
              :widget-data="w.data || {}"
              :mode="activeSettingsUid === w.uid ? 'settings' : 'main'"
              v-bind="getRefreshProps(w)"
              @update-data="(data) => emit('update-widget-data', w.uid, data)"
            />
          </div>
        </article>
        <div v-if="leftWidgets.length === 0" class="empty-state">
          <p class="muted">No widgets in left column. Add widgets in Settings.</p>
        </div>
      </section>

      <section
        class="widgets-col-right"
        @dragover.prevent
        @drop="(event) => emit('drop-column', 'right', event)"
      >
        <article
          v-for="(w, i) in rightWidgets"
          :key="w.uid"
          class="widget-card"
          :class="{ dragging: draggingColumn === 'right' && draggingIndex === i }"
          draggable="false"
          @dragover.prevent="(event) => emit('drag-over', 'right', i, event)"
          @drop="(event) => emit('drag-at', 'right', i, event)"
          @dragend="emit('drag-end')"
        >
          <header
            class="widget-header"
            draggable="true"
            @dragstart="(event) => emit('drag-start', 'right', i, event)"
          >
            <span
              v-if="w.data?.widget_info?.icon"
              class="widget-icon"
              v-html="w.data.widget_info.icon"
              aria-hidden="true"
            ></span>
            <h3>{{ w.name }}</h3>
            <button
              type="button"
              class="settings-btn"
              title="Settings"
              data-test="settings-btn"
              @mousedown.stop
              @click="emit('toggle-widget-settings', w.uid)"
            >
              <span class="settings-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317a1.724 1.724 0 0 1 3.35 0a1.724 1.724 0 0 0 2.573 1.066a1.724 1.724 0 0 1 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572a1.724 1.724 0 0 1 0 3.35a1.724 1.724 0 0 0-1.066 2.573a1.724 1.724 0 0 1-2.37 2.37a1.724 1.724 0 0 0-2.572 1.065a1.724 1.724 0 0 1-3.35 0a1.724 1.724 0 0 0-2.573-1.066a1.724 1.724 0 0 1-2.37-2.37a1.724 1.724 0 0 0-1.065-2.572a1.724 1.724 0 0 1 0-3.35a1.724 1.724 0 0 0 1.066-2.573a1.724 1.724 0 0 1 2.37-2.37a1.724 1.724 0 0 0 2.572-1.065Z" />
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 1 0 0-7a3.5 3.5 0 0 0 0 7Z" />
                </svg>
              </span>
            </button>
            <button
              v-if="isRefreshable(w.type)"
              type="button"
              class="refresh-btn"
              :title="refreshTitle(w.type)"
              data-test="refresh-btn"
              @mousedown.stop
              @click="handleRefreshClick($event, w.uid)"
            >
              <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
              </svg>
            </button>
            <button
              class="close-btn"
              type="button"
              @mousedown.stop
              @click="emit('remove-widget', w.uid)"
              title="Remove"
            >
              ×
            </button>
          </header>
          <div class="widget-content">
            <component
              :is="widgetComponents[w.type]"
              :widget-data="w.data || {}"
              :mode="activeSettingsUid === w.uid ? 'settings' : 'main'"
              v-bind="getRefreshProps(w)"
              @update-data="(data) => emit('update-widget-data', w.uid, data)"
            />
          </div>
        </article>
        <div v-if="rightWidgets.length === 0" class="empty-state">
          <p class="muted">No widgets in right column. Add widgets in Settings.</p>
        </div>
      </section>
    </div>
  </main>
</template>

<script setup>
const props = defineProps({
  leftWidgets: {
    type: Array,
    required: true
  },
  rightWidgets: {
    type: Array,
    required: true
  },
  widgetComponents: {
    type: Object,
    required: true
  },
  activeSettingsUid: {
    type: String,
    default: null
  },
  refreshKeys: {
    type: Object,
    default: () => ({})
  },
  showSettings: {
    type: Boolean,
    default: false
  },
  draggingColumn: {
    type: String,
    default: ''
  },
  draggingIndex: {
    type: Number,
    default: -1
  }
})

const emit = defineEmits([
  'remove-widget',
  'update-widget-data',
  'toggle-widget-settings',
  'refresh-widget',
  'drag-start',
  'drag-over',
  'drag-at',
  'drop-column',
  'drag-end'
])

const isRefreshable = (type) => type === 'widget-quote' || type === 'widget-rss'

const refreshTitle = (type) => type === 'widget-rss' ? 'Refresh feed' : 'Refresh quote'

const getRefreshProps = (widget) => {
  if (!isRefreshable(widget.type)) {
    return {}
  }
  return { refreshKey: props.refreshKeys?.[widget.uid] || 0 }
}

const handleRefreshClick = (event, uid) => {
  const button = event.currentTarget
  button.classList.add('spinning')
  setTimeout(() => {
    button.classList.remove('spinning')
  }, 500)
  emit('refresh-widget', uid)
}
</script>
