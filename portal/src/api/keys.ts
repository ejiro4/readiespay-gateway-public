import { api } from './client'

export type StoredApiKey = {
  id: number
  environment: 'sandbox' | 'live'
  type: 'publishable' | 'secret'
  key: string | null
  prefix: string
  last_four: string
  name: string | null
  last_used_at: string | null
  created_at: string
}

export type EnvironmentKeysResponse = {
  environment: 'test' | 'live'
  data: StoredApiKey[]
}

export type LiveKeysResponse = EnvironmentKeysResponse & {
  activation: {
    merchant_status: 'sandbox' | 'under_review' | 'live' | 'suspended' | 'closed'
    requested_at: string | null
  }
}

export type IssuedKey = StoredApiKey & { key: string }

export type RotateResponse = { data: IssuedKey }

export type RequestLiveResponse = {
  status: 'ok'
  message: string
  merchant: {
    id: number
    status: 'under_review'
    live_activation_requested_at: string
  }
}

export const keysApi = {
  listTest: () => api.get<EnvironmentKeysResponse>('/api/v1/merchant/keys/test'),
  listLive: () => api.get<LiveKeysResponse>('/api/v1/merchant/keys/live'),
  rotate: (id: number) =>
    api.post<RotateResponse>(`/api/v1/merchant/keys/${id}/rotate`, {}),
  requestLive: () =>
    api.post<RequestLiveResponse>('/api/v1/merchant/keys/live/request', {}),
}
