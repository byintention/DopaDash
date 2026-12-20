import { describe, expect, it } from 'vitest'
import { getLuminance, hexToRgb, normalizeHex } from '../color'

describe('color utils', () => {
  it('normalizes hex values', () => {
    expect(normalizeHex('#abc')).toBe('#aabbcc')
    expect(normalizeHex('A1B2C3')).toBe('#a1b2c3')
    expect(normalizeHex('zzzzzz')).toBe('')
  })

  it('converts hex to rgb', () => {
    expect(hexToRgb('#ffffff')).toEqual({ r: 255, g: 255, b: 255 })
    expect(hexToRgb('invalid')).toBeNull()
  })

  it('computes luminance for valid colors', () => {
    expect(getLuminance('#000000')).toBeCloseTo(0)
    expect(getLuminance('#ffffff')).toBeCloseTo(1)
    expect(getLuminance('nope')).toBeNull()
  })
})
