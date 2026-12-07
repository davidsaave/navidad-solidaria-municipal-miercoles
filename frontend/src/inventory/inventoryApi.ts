import { useEffect, useState } from 'react'
import { api, onApiMutation, responseMessage } from '../lib/api'

export type Option = { id: number; name: string; is_active?: boolean }
export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number }

export function queryString(filters: Record<string, string | number>) {
  return new URLSearchParams(Object.entries(filters)
    .filter(([, value]) => value !== '')
    .map(([name, value]) => [name, String(value)])).toString()
}

export function useInventoryPage<T>(path: string, filters: Record<string, string | number>, revision: number, keepOnRefresh = false) {
  const request = path + '?' + queryString(filters)
  const [result, setResult] = useState<{ request: string; revision: number; page?: Page<T>; error?: string }>()
  useEffect(() => {
    const controller = new AbortController()
    api.get<Page<T>>(request, { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult({ request, revision, page: data }) })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) setResult({ request, revision, error: responseMessage(error) })
      })
    return () => controller.abort()
  }, [request, revision])

  return result?.request === request && (keepOnRefresh || result.revision === revision) ? result : undefined
}

const OPTIONS_TTL = 60_000
const optionsCache = new Map<string, { at: number; request: Promise<Option[]> }>()
onApiMutation(() => optionsCache.clear())

function loadOptions(endpoint: string, labelField: 'name' | 'legal_name'): Promise<Option[]> {
  const key = labelField + ' ' + endpoint
  const cached = optionsCache.get(key)
  if (cached && Date.now() - cached.at < OPTIONS_TTL) return cached.request
  const request = (async () => {
    const options: Option[] = []
    let page = 1
    let lastPage = 1
    while (page <= lastPage) {
      const response = await api.get<Page<Omit<Option, 'name'> & Partial<Record<typeof labelField, string>>>>(endpoint, { params: { page, per_page: 100 } })
      options.push(...response.data.data.map((record) => ({ ...record, name: record[labelField] ?? String(record.id) })))
      lastPage = response.data.last_page
      page++
    }
    return options
  })()
  optionsCache.set(key, { at: Date.now(), request })
  request.catch(() => { if (optionsCache.get(key)?.request === request) optionsCache.delete(key) })
  return request
}

export function useInventoryOptions(path: string | null, labelField: 'name' | 'legal_name' = 'name') {
  const [result, setResult] = useState<{ path: string; options: Option[]; error?: string }>()
  useEffect(() => {
    if (!path) return
    let active = true
    loadOptions(path, labelField)
      .then((options) => { if (active) setResult({ path, options }) })
      .catch((error: unknown) => { if (active) setResult({ path, options: [], error: responseMessage(error) }) })
    return () => { active = false }
  }, [path, labelField])
  return result?.path === path ? result : undefined
}
