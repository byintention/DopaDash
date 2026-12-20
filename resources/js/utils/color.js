const normalizeHexValue = (value) => {
  if (typeof value !== 'string') return ''
  let hex = value.trim().replace(/^#/, '')
  if (hex.length === 3) {
    hex = hex
      .split('')
      .map((char) => char + char)
      .join('')
  }
  if (!/^[0-9a-fA-F]{6}$/.test(hex)) return ''
  return `#${hex.toLowerCase()}`
}

export const normalizeHex = (value) => normalizeHexValue(value)

export const hexToRgb = (value) => {
  const hex = normalizeHexValue(value)
  if (!hex) return null
  const intValue = parseInt(hex.slice(1), 16)
  return {
    r: (intValue >> 16) & 255,
    g: (intValue >> 8) & 255,
    b: intValue & 255
  }
}

export const getLuminance = (value) => {
  const rgb = hexToRgb(value)
  if (!rgb) return null
  const toLinear = (channel) => {
    const normalized = channel / 255
    return normalized <= 0.03928
      ? normalized / 12.92
      : Math.pow((normalized + 0.055) / 1.055, 2.4)
  }
  const r = toLinear(rgb.r)
  const g = toLinear(rgb.g)
  const b = toLinear(rgb.b)
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}
