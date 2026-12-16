import { useCallback, useEffect, useState } from 'react'
import { ApiError, api } from '@/lib/api'
import type {
  ProactiveInsightsResponse,
  ResourceResponse,
} from '@/features/assistant/apiTypes'

const CACHE_TTL_MS = 2 * 60 * 1000

type CachedEntry = {
  data: ProactiveInsightsResponse
  fetchedAt: number
}

// In-memory cache keyed by userId; never persisted to localStorage.
const insightsCache = new Map<number, CachedEntry>()

function getCached(userId: number): ProactiveInsightsResponse | null {
  const entry = insightsCache.get(userId)
  if (!entry) return null
  if (Date.now() - entry.fetchedAt > CACHE_TTL_MS) {
    insightsCache.delete(userId)
    return null
  }
  return entry.data
}

function errorMessage(error: unknown): string {
  if (!(error instanceof ApiError)) {
    return 'Gagal memuat insight keuangan. Silakan coba lagi.'
  }

  if (error.status === 0) return error.message
  if (error.status === 401) return 'Sesi berakhir. Silakan masuk kembali.'
  if (error.status === 429) {
    return 'Terlalu banyak permintaan. Coba lagi beberapa saat lagi.'
  }
  return 'Insight keuangan sedang tidak dapat dimuat. Silakan coba lagi.'
}

export type ProactiveInsightsState = {
  data: ProactiveInsightsResponse | null
  loading: boolean
  refreshing: boolean
  error: string | null
  refresh: () => void
}

export function useProactiveInsights(
  userId: number | null,
): ProactiveInsightsState {
  const cached = userId !== null ? getCached(userId) : null
  const [data, setData] = useState<ProactiveInsightsResponse | null>(cached)
  const [loading, setLoading] = useState<boolean>(
    userId !== null && cached === null,
  )
  const [refreshing, setRefreshing] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [reloadToken, setReloadToken] = useState(0)

  const refresh = useCallback(() => {
    if (userId === null) return
    insightsCache.delete(userId)
    setReloadToken((token) => token + 1)
  }, [userId])

  useEffect(() => {
    if (userId === null) {
      setData(null)
      setLoading(false)
      setRefreshing(false)
      setError(null)
      return
    }

    const currentUserId = userId
    const existing = getCached(currentUserId)
    if (existing) {
      setData(existing)
      setLoading(false)
      setRefreshing(false)
      setError(null)
      return
    }

    const controller = new AbortController()
    let active = true
    const hasExistingData = data !== null

    async function load() {
      try {
        if (hasExistingData) {
          setRefreshing(true)
        } else {
          setLoading(true)
        }
        setError(null)

        const response = await api<ResourceResponse<ProactiveInsightsResponse>>(
          '/insights',
          { signal: controller.signal },
        )
        if (!active) return

        const normalized: ProactiveInsightsResponse = {
          ...response.data,
          insights: response.data.insights.slice(0, 3),
        }

        insightsCache.set(currentUserId, {
          data: normalized,
          fetchedAt: Date.now(),
        })
        setData(normalized)
      } catch (err) {
        if (
          !active ||
          (err instanceof DOMException && err.name === 'AbortError')
        ) {
          return
        }
        setError(errorMessage(err))
      } finally {
        if (active) {
          setLoading(false)
          setRefreshing(false)
        }
      }
    }

    void load()

    return () => {
      active = false
      controller.abort()
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [userId, reloadToken])

  return {
    data,
    loading,
    refreshing,
    error,
    refresh,
  }
}
