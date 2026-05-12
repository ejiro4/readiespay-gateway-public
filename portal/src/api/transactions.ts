import { api } from './client'
import type { Money } from '../lib/format'

export type TransactionStatus = 'pending' | 'posted' | 'reversed' | 'failed'
export type Rail = 'nip' | 'card' | 'ussd' | 'qr' | 'internal'
export type TxType =
  | 'payment'
  | 'payout'
  | 'refund'
  | 'chargeback'
  | 'fee'
  | 'reversal'
  | 'fx'
  | 'adjustment'
  | 'reserve_release'

export type TransactionDto = {
  reference: string
  type: TxType
  status: TransactionStatus
  rail: Rail | null
  gross: Money
  fee: Money
  net: Money
  customer: {
    email: string | null
    name: string | null
    phone: string | null
  }
  narration: string | null
  external_reference: string | null
  metadata: Record<string, unknown> | null
  created_at: string
  posted_at: string | null
  reversed_at: string | null
}

export type TransactionListMeta = {
  page: number
  limit: number
  total: number
  last_page: number
}

export type TransactionListResponse = {
  data: TransactionDto[]
  meta: TransactionListMeta
}

export type TransactionShowResponse = {
  data: TransactionDto
}

export type TransactionFilters = {
  status?: TransactionStatus
  rail?: Rail
  reference?: string
  customer_email?: string
  date_from?: string
  date_to?: string
  page?: number
  limit?: number
}

function toQueryString(filters: TransactionFilters): string {
  const params = new URLSearchParams()
  for (const [k, v] of Object.entries(filters)) {
    if (v === undefined || v === null || v === '') continue
    params.set(k, String(v))
  }
  const qs = params.toString()
  return qs === '' ? '' : `?${qs}`
}

export const transactionsApi = {
  list: (filters: TransactionFilters = {}) =>
    api.get<TransactionListResponse>(`/api/v1/transactions${toQueryString(filters)}`),

  get: (reference: string) =>
    api.get<TransactionShowResponse>(`/api/v1/transactions/${encodeURIComponent(reference)}`),
}
