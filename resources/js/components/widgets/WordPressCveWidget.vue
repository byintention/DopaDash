<template>
  <div class="widget-wordpresscve">
    <div v-if="mode !== 'settings'">
      <div v-if="isLoading && !hasInitialData" class="skeleton-loader">
        <div v-for="n in 3" :key="n" class="skeleton-item">
          <div class="skeleton-line"></div>
          <div class="skeleton-line skeleton-meta"></div>
        </div>
      </div>

      <div v-else>
        <div v-if="widgetData.error" class="message-negative">
          {{ widgetData.message || 'Unable to load WordPress CVE data.' }}
        </div>

        <div v-else-if="!widgetData.configured" class="empty-state">
          <div class="message-info">MainWP is not configured.</div>
          <p class="hint">
            Add <code>MAINWP_URL</code> and <code>MAINWP_API_KEY</code> to <code>.env</code>,
            then run <code>bin/refresh-wp-vulns.php</code>.
          </p>
        </div>

        <div v-else-if="!widgetData.generated_at" class="empty-state">
          <div class="message-info">No vulnerability report has been generated yet.</div>
          <p class="hint">Run <code>bin/refresh-wp-vulns.php</code> from the project root.</p>
          <div v-if="widgetData.last_error" class="message-negative">
            Last refresh failed: {{ widgetData.last_error }}
          </div>
        </div>

        <div v-else class="wp-cve-report">
          <div class="wp-cve-summary" :class="{ 'all-clear': !hasExposures }">
            <p class="wp-cve-summary-text">{{ summaryText }}</p>
            <small class="wp-cve-updated">Last checked {{ formatTimestamp(widgetData.generated_at) }}</small>
          </div>

          <div v-if="widgetData.last_error" class="message-negative wp-cve-message">
            Last refresh failed: {{ widgetData.last_error }}. Showing the previous report.
          </div>

          <ul v-if="warnings.length" class="wp-cve-warnings">
            <li v-for="warning in warnings" :key="warning">
              <div class="message-info">{{ warning }}</div>
            </li>
          </ul>

          <ul v-if="hasExposures" class="wp-cve-list">
            <li
              v-for="(exposure, index) in visibleExposures"
              :key="exposureKey(exposure, index)"
              class="wp-cve-item"
            >
              <div class="wp-cve-item-header">
                <mark class="wp-cve-badge" :class="severityClass(exposure)">
                  {{ formatScore(exposure.score) }} {{ exposure.severity }}
                </mark>
                <strong class="wp-cve-slug">{{ exposure.slug }}</strong>
              </div>

              <p class="wp-cve-title">{{ exposure.title }}</p>

              <div v-if="exposure.cve || exposure.date" class="wp-cve-meta">
                <span v-if="exposure.cve">{{ exposure.cve }}</span>
                <span v-if="exposure.date">{{ exposure.date }}</span>
              </div>

              <p class="wp-cve-fix">{{ exposure.fix }}</p>

              <p class="wp-cve-hit-count">
                {{ exposure.hits.length }} site{{ exposure.hits.length === 1 ? '' : 's' }} affected
              </p>
              <ul class="wp-cve-hits">
                <li
                  v-for="hit in visibleHits(exposure, index)"
                  :key="(hit.site_id || hit.url || hit.name) + '|' + hit.version"
                >
                  <span class="wp-cve-hit-name">{{ hit.name || hit.url }}</span>
                  <span class="wp-cve-version">{{ hit.version || 'unknown' }}</span>
                  <span v-if="!hit.active" class="wp-cve-inactive">inactive</span>
                </li>
              </ul>
              <button
                v-if="hiddenHitCount(exposure) > 0"
                type="button"
                class="secondary outline wp-cve-more"
                @click="toggleHits(exposure, index)"
              >
                {{ hitsExpanded(exposure, index) ? 'Show fewer sites' : `Show ${hiddenHitCount(exposure)} more site${hiddenHitCount(exposure) === 1 ? '' : 's'}` }}
              </button>
            </li>
          </ul>

          <button
            v-if="hiddenExposureCount > 0"
            type="button"
            class="secondary outline wp-cve-more-all"
            @click="showAll = !showAll"
          >
            {{ showAll ? 'Show fewer vulnerabilities' : `Show all ${widgetData.exposures.length} vulnerabilities` }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      <div class="settings-row cols-3">
        <div>
          <label for="wp-cve-threshold">CVSS threshold</label>
          <input
            id="wp-cve-threshold"
            v-model.number="form.threshold"
            type="number"
            min="0"
            max="10"
            step="0.1"
            autocomplete="off"
          >
        </div>
        <div>
          <label for="wp-cve-inactive">Inactive plugins</label>
          <label class="wp-cve-checkbox">
            <input
              id="wp-cve-inactive"
              v-model="form.includeInactive"
              type="checkbox"
            >
            Include installations
          </label>
        </div>
        <div>
          <button
            class="primary"
            type="button"
            :disabled="!canSave || isSaving"
            @click="saveSettings"
          >
            {{ isSaving ? 'Saving...' : 'Save' }}
          </button>
        </div>
      </div>
      <p v-if="saveMessage" class="wp-cve-save-message">{{ saveMessage }}</p>
      <p class="hint">
        Changing the threshold filters the existing report; no MainWP refresh is needed.
        Reports are refreshed by the scheduled <code>bin/refresh-wp-vulns.php</code> job.
      </p>
      <div v-if="widgetData.generated_at" class="configured-block">
        <h5>Report status</h5>
        <p class="small-text">
          Last successful refresh: {{ formatTimestamp(widgetData.generated_at) }}
        </p>
        <p v-if="widgetData.inventory_fetched_at" class="small-text">
          Inventory from: {{ formatTimestamp(widgetData.inventory_fetched_at) }}
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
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
const isSaving = ref(false)
const saveMessage = ref('')
const showAll = ref(false)
const expandedHits = ref({})
const form = ref({
  threshold: 8,
  includeInactive: true
})

const hasInitialData = computed(() => {
  return Boolean(props.widgetData && (
    typeof props.widgetData.configured === 'boolean' || props.widgetData.error
  ))
})

const exposures = computed(() => {
  return Array.isArray(props.widgetData.exposures) ? props.widgetData.exposures : []
})

const hasExposures = computed(() => exposures.value.length > 0)
const warnings = computed(() => Array.isArray(props.widgetData.warnings) ? props.widgetData.warnings : [])
const threshold = computed(() => Number(props.widgetData.settings?.threshold ?? 8))
const summary = computed(() => props.widgetData.summary || {})

const summaryText = computed(() => {
  if (summary.value.pairs > 0) {
    return `${summary.value.pairs} open at CVSS >= ${threshold.value.toFixed(1)} (${summary.value.critical} critical) · ${summary.value.exposed_sites} of ${summary.value.total_sites} sites`
  }

  return `No CVSS >= ${threshold.value.toFixed(1)} exposure across ${summary.value.total_sites || 0} sites (${summary.value.plugin_installs || 0} plugin installs).`
})

const visibleExposures = computed(() => {
  return showAll.value ? exposures.value : exposures.value.slice(0, 12)
})

const hiddenExposureCount = computed(() => {
  return Math.max(0, exposures.value.length - 12)
})

const canSave = computed(() => {
  const value = form.value.threshold
  if (value === '' || value === null || value === undefined) return false
  const number = Number(value)
  return Number.isFinite(number) && number >= 0 && number <= 10
})

watch(
  () => props.widgetData.settings,
  (settings) => {
    if (!settings) return
    form.value.threshold = Number(settings.threshold ?? 8)
    form.value.includeInactive = settings.include_inactive !== false
  },
  { immediate: true, deep: true }
)

const formatTimestamp = (value) => {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' })
}

const formatScore = (score) => Number(score || 0).toFixed(1)

const severityClass = (exposure) => {
  const score = Number(exposure.score || 0)
  if (score >= 9) return 'critical'
  if (score >= 7) return 'high'
  if (score >= 4) return 'medium'
  if (score > 0) return 'low'
  return 'none'
}

const exposureKey = (exposure, index) => {
  return `${exposure.uuid || exposure.slug || 'exposure'}-${index}`
}

const hitsExpanded = (exposure, index) => {
  return Boolean(expandedHits.value[exposureKey(exposure, index)])
}

const visibleHits = (exposure, index) => {
  if (hitsExpanded(exposure, index)) return exposure.hits || []
  return (exposure.hits || []).slice(0, 8)
}

const hiddenHitCount = (exposure) => {
  return Math.max(0, (exposure.hits || []).length - 8)
}

const toggleHits = (exposure, index) => {
  const key = exposureKey(exposure, index)
  expandedHits.value = {
    ...expandedHits.value,
    [key]: !expandedHits.value[key]
  }
}

const loadData = async () => {
  isLoading.value = true
  try {
    const { data } = await api.get('/services/widgets/wordpresscve')
    const widgetKey = Object.keys(data || {}).find(key => key.startsWith('widget-'))
    if (widgetKey && data[widgetKey]) {
      emit('update-data', data[widgetKey])
    }
  } catch (error) {
    console.error('Failed to load WordPress CVE widget data:', error)
  } finally {
    isLoading.value = false
  }
}

const saveSettings = async () => {
  if (!canSave.value) return
  isSaving.value = true
  saveMessage.value = ''
  try {
    await api.post('/writeWidgetData', {
      threshold: Number(form.value.threshold),
      include_inactive: Boolean(form.value.includeInactive)
    }, {
      params: {
        widget: 'widget-wordpresscve',
        path: 'settings.json'
      }
    })
    await loadData()
    saveMessage.value = 'Saved'
    setTimeout(() => {
      saveMessage.value = ''
    }, 1500)
  } catch (error) {
    console.error('Failed to save WordPress CVE settings:', error)
    saveMessage.value = 'Save failed'
  } finally {
    isSaving.value = false
  }
}

onMounted(async () => {
  if (!hasInitialData.value) {
    await loadData()
  }
})
</script>
