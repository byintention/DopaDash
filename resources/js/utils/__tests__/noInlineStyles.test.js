import { describe, expect, it } from 'vitest'
import { readdirSync, readFileSync } from 'node:fs'
import { dirname, extname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const jsRoot = join(dirname(fileURLToPath(import.meta.url)), '../..')

function vueFiles(dir) {
  const files = []
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const path = join(dir, entry.name)
    if (entry.isDirectory()) {
      files.push(...vueFiles(path))
    } else if (extname(entry.name) === '.vue') {
      files.push(path)
    }
  }
  return files
}

describe('inline styles', () => {
  it('does not put style or :style on Vue templates', () => {
    const offenders = []
    for (const file of vueFiles(jsRoot)) {
      const src = readFileSync(file, 'utf8')
      const template = src.match(/<template[\s\S]*?<\/template>/i)?.[0] ?? ''
      if (/\sstyle="|:style\s*=/.test(template)) {
        offenders.push(file.slice(jsRoot.length + 1))
      }
    }
    expect(offenders).toEqual([])
  })
})
