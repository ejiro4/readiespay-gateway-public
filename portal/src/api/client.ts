import { clearToken, getToken } from '../lib/token'
import { clearAdminToken, getAdminToken } from '../lib/adminToken'

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000'

export type ApiErrorDetail = { field: string; message: string }

export type ApiErrorBody = {
  status: 'error'
  code: string
  message: string
  request_id?: string
  details?: ApiErrorDetail[]
}

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly details: ApiErrorDetail[]
  readonly retryAfter: number | null
  readonly body: ApiErrorBody | unknown

  constructor(status: number, body: ApiErrorBody | unknown, message: string, retryAfter: number | null = null) {
    super(message)
    this.status = status
    this.body = body
    this.code = isEnvelope(body) ? body.code : 'UNKNOWN'
    this.details = isEnvelope(body) ? (body.details ?? []) : []
    this.retryAfter = retryAfter
  }

  fieldErrors(): Record<string, string> {
    const out: Record<string, string> = {}
    for (const d of this.details) {
      if (out[d.field] === undefined) out[d.field] = d.message
    }
    return out
  }
}

function isEnvelope(b: unknown): b is ApiErrorBody {
  return typeof b === 'object' && b !== null && 'status' in b && (b as { status: unknown }).status === 'error'
}

type AuthRealm = 'merchant' | 'admin'
type RequestOpts = { auth?: boolean; realm?: AuthRealm }

async function request<T>(path: string, init: RequestInit = {}, opts: RequestOpts = {}): Promise<T> {
  const isFormData = init.body instanceof FormData
  const realm: AuthRealm = opts.realm ?? 'merchant'
  const headers: Record<string, string> = {
    Accept: 'application/json',
    // Let the browser set Content-Type + boundary for multipart uploads.
    ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
    ...(init.headers as Record<string, string> | undefined),
  }

  if (opts.auth !== false) {
    const token = realm === 'admin' ? getAdminToken() : getToken()
    if (token) headers.Authorization = `Bearer ${token}`
  }

  const res = await fetch(`${API_BASE}${path}`, { ...init, headers })

  const text = await res.text()
  let body: unknown
  try {
    body = text ? JSON.parse(text) : null
  } catch {
    body = text
  }

  if (!res.ok) {
    if (res.status === 401 && opts.auth !== false) {
      if (realm === 'admin') clearAdminToken()
      else clearToken()
    }
    const message = isEnvelope(body) ? body.message : `Request failed: ${res.status}`
    const retryAfterHeader = res.headers.get('Retry-After')
    const retryAfter = retryAfterHeader !== null ? Number.parseInt(retryAfterHeader, 10) || null : null
    throw new ApiError(res.status, body, message, retryAfter)
  }

  return body as T
}

async function fetchBlob(path: string, opts: RequestOpts = {}): Promise<Blob> {
  const realm: AuthRealm = opts.realm ?? 'merchant'
  const headers: Record<string, string> = {}
  if (opts.auth !== false) {
    const token = realm === 'admin' ? getAdminToken() : getToken()
    if (token) headers.Authorization = `Bearer ${token}`
  }

  const res = await fetch(`${API_BASE}${path}`, { method: 'GET', headers })
  if (!res.ok) {
    if (res.status === 401 && opts.auth !== false) {
      if (realm === 'admin') clearAdminToken()
      else clearToken()
    }
    throw new ApiError(res.status, null, `Request failed: ${res.status}`)
  }
  return await res.blob()
}

export const api = {
  post: <T>(path: string, payload: unknown, opts?: RequestOpts) =>
    request<T>(path, { method: 'POST', body: JSON.stringify(payload) }, opts),
  postForm: <T>(path: string, form: FormData, opts?: RequestOpts) =>
    request<T>(path, { method: 'POST', body: form }, opts),
  patch: <T>(path: string, payload: unknown, opts?: RequestOpts) =>
    request<T>(path, { method: 'PATCH', body: JSON.stringify(payload) }, opts),
  get: <T>(path: string, opts?: RequestOpts) =>
    request<T>(path, { method: 'GET' }, opts),
  getBlob: (path: string, opts?: RequestOpts) => fetchBlob(path, opts),
  delete: <T>(path: string, opts?: RequestOpts) =>
    request<T>(path, { method: 'DELETE' }, opts),
}
