import { ref } from 'vue'
import { useApi } from './useApi'
import { normalizeHex, getLuminance, hexToRgb } from '@/utils/color'

export function useAppSettings() {
  const { api } = useApi()
  const settings = ref({
    bgImage: '',
    btnColor: ''
  })

  const applyBackground = (value) => {
    const trimmed = value.trim()
    if (trimmed) {
      document.body.style.backgroundImage = `url(${trimmed})`
      document.body.style.backgroundSize = 'cover'
      document.body.style.backgroundPosition = 'center'
      document.body.style.backgroundRepeat = 'no-repeat'
    } else {
      document.body.style.backgroundImage = ''
      document.body.style.backgroundSize = ''
      document.body.style.backgroundPosition = ''
      document.body.style.backgroundRepeat = ''
    }
  }

  const mixColors = (base, mix, weight = 0.15) => {
    const baseRgb = hexToRgb(base)
    const mixRgb = hexToRgb(mix)
    if (!baseRgb || !mixRgb) return base
    const blend = (channel) => Math.round((1 - weight) * baseRgb[channel] + weight * mixRgb[channel])
    const toHex = (channel) => blend(channel).toString(16).padStart(2, '0')
    return `#${toHex('r')}${toHex('g')}${toHex('b')}`
  }

  const applyButtonColor = (value) => {
    const normalized = normalizeHex(value)
    if (normalized) {
      document.body.dataset.btnColor = 'true'
      document.body.style.setProperty('--btn-bg', normalized)

      const luminance = getLuminance(normalized)
      const hoverMix = luminance !== null && luminance > 0.5 ? '#000000' : '#ffffff'
      const hoverColor = mixColors(normalized, hoverMix, 0.12)
      document.body.style.setProperty('--primary-hover', hoverColor)
    } else {
      delete document.body.dataset.btnColor
      document.body.style.removeProperty('--btn-bg')
      document.body.style.removeProperty('--primary-hover')
    }
  }

  const applySettings = (currentSettings) => {
    applyBackground(currentSettings.bgImage || '')
    applyButtonColor(currentSettings.btnColor || '')
  }

  const loadAppSettings = async () => {
    try {
      const { data } = await api.get('/readAppSettings')
      settings.value = {
        bgImage: data?.bgImage ?? '',
        btnColor: data?.btnColor ?? ''
      }
      applySettings(settings.value)
    } catch (error) {
      console.error('Failed to load app settings:', error)
    }
  }

  const saveAppSettings = async (payload) => {
    await api.post('/writeAppSettings', payload)
    settings.value = {
      ...settings.value,
      ...payload
    }
    applySettings(settings.value)
  }

  return {
    settings,
    loadAppSettings,
    saveAppSettings,
    applyBackground,
    applyButtonColor
  }
}
