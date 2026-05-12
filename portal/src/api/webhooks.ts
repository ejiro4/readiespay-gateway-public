import { api } from './client'

export type MerchantWebhookDto = {
  id: number
  url: string
  signing_secret: string
  last_delivered_at: string | null
  last_response_status: number | null
  created_at: string | null
  updated_at: string | null
}

export type WebhookListResponse = { data: MerchantWebhookDto[] }
export type WebhookShowResponse = { data: MerchantWebhookDto }

export type DeliveryResultDto = {
  status: number | null
  latency_ms: number
  event_id: string
  body_excerpt: string | null
  error: string | null
  succeeded: boolean
}

export type TestWebhookResponse = {
  delivery: DeliveryResultDto
  webhook: MerchantWebhookDto
}

export const webhooksApi = {
  list: () => api.get<WebhookListResponse>('/api/v1/merchant/webhooks'),
  upsert: (url: string) =>
    api.post<WebhookShowResponse>('/api/v1/merchant/webhooks', { url }),
  test: () =>
    api.post<TestWebhookResponse>('/api/v1/merchant/webhooks/test', {}),
  destroy: (id: number) =>
    api.delete<{ status: 'ok' }>(`/api/v1/merchant/webhooks/${id}`),
  rotateSecret: (id: number) =>
    api.post<WebhookShowResponse>(`/api/v1/merchant/webhooks/${id}/rotate-secret`, {}),
}
