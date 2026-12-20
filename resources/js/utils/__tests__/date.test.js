import { describe, expect, it } from 'vitest'
import { formatDate, formatTime, toIsoDate } from '../date'

describe('date utils', () => {
  it('returns empty string for invalid input', () => {
    expect(formatDate('')).toBe('')
    expect(formatTime(null)).toBe('')
    expect(toIsoDate('not-a-date')).toBe('')
  })

  it('formats date values', () => {
    const date = new Date('2025-01-15T10:30:00Z')
    expect(toIsoDate(date)).toBe('2025-01-15')
    expect(formatDate(date)).toMatch(/2025/)
    expect(formatTime(date)).toMatch(/\d/)
  })
})
