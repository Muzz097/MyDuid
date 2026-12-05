const BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8000'

function xsrf(): string {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)
  return m ? decodeURIComponent(m[1]) : ''
}

export class ApiError extends Error {
  public status: number
  public errors?: Record<string, string[]>
  public data?: unknown

  constructor(
    status: number,
    message: string,
    errors?: Record<string, string[]>,
    data?: unknown,
  ) {
    super(message)
    this.status = status
    this.errors = errors
    this.data = data
  }
}

export async function csrf() {
  await fetch(`${BASE}/sanctum/csrf-cookie`, { credentials: 'include' })
}

export async function api<T = unknown>(path: string, init: RequestInit = {}): Promise<T> {
  const method = (init.method ?? 'GET').toUpperCase()
  const isFormData = init.body instanceof FormData
  let res: Response
  try {
    res = await fetch(`${BASE}/api${path}`, {
      ...init,
      method,
      credentials: 'include',
      headers: {
        Accept: 'application/json',
        ...(!isFormData && init.body ? { 'Content-Type': 'application/json' } : {}),
        ...(method !== 'GET' ? { 'X-XSRF-TOKEN': xsrf() } : {}),
        ...init.headers,
      },
    })
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error
    throw new ApiError(
      0,
      'Koneksi internet gagal atau server tidak dapat dijangkau. Periksa koneksi Anda lalu coba lagi.',
    )
  }
  if (res.status === 204) return undefined as T
  const body = await res.json().catch(() => ({}))
  if (!res.ok) throw new ApiError(res.status, body.message ?? 'Terjadi kesalahan', body.errors, body.data)
  return body as T
}