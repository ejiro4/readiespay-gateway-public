import { api } from './client'

export type SettlementAccountDto = {
  id: number
  nuban: string
  bank_code: string
  bank_name: string | null
  account_name: string
  label: string | null
  is_default: boolean
  is_active: boolean
  verified_at: string | null
  verified_via: string | null
  created_at: string | null
}

export type BearerType = 'account' | 'subaccount' | 'all'

export type SplitEntryDto = {
  id?: number
  subaccount_id: number
  mode: 'percentage' | 'flat'
  value: number
  label: string | null
  sort_order?: number
}

export type SplitGroupDto = {
  id: number
  name: string
  currency: string
  bearer_type: BearerType
  bearer_subaccount_id: number | null
  entries: SplitEntryDto[]
  created_at: string | null
  updated_at: string | null
}

export type SplitGroupInput = {
  name: string
  currency?: string
  bearer_type: BearerType
  bearer_subaccount_id?: number | null
  entries: Array<{
    subaccount_id: number
    mode: 'percentage' | 'flat'
    value: number
    label?: string | null
  }>
}

export type SplitBreakdownLine = {
  subaccount_id: number
  label: string | null
  mode: 'percentage' | 'flat'
  value: number
  raw_minor: number
  fee_borne_minor: number
  net_minor: number
}

export type SplitBreakdown = {
  gross_minor: number
  fee_minor: number
  bearer_type: BearerType
  merchant: {
    gross_minor: number
    fee_borne_minor: number
    net_minor: number
  }
  subaccount_payout_minor: number
  lines: SplitBreakdownLine[]
}

export type SettlementAccountCreate = {
  nuban: string
  bank_code: string
  bank_name?: string
  account_name?: string
  label?: string | null
  is_default?: boolean
}

export const settlementsApi = {
  listAccounts: () =>
    api.get<{ data: SettlementAccountDto[] }>('/api/v1/merchant/settlement-accounts'),
  createAccount: (payload: SettlementAccountCreate) =>
    api.post<{ data: SettlementAccountDto }>('/api/v1/merchant/settlement-accounts', payload),
  deleteAccount: (id: number) =>
    api.delete<{ status: 'ok' }>(`/api/v1/merchant/settlement-accounts/${id}`),

  listGroups: () =>
    api.get<{ data: SplitGroupDto[] }>('/api/v1/merchant/split-groups'),
  createGroup: (payload: SplitGroupInput) =>
    api.post<{ data: SplitGroupDto }>('/api/v1/merchant/split-groups', payload),
  deleteGroup: (id: number) =>
    api.delete<{ status: 'ok' }>(`/api/v1/merchant/split-groups/${id}`),
  preview: (id: number, amount_minor: number, fee_minor: number) =>
    api.post<{ data: SplitBreakdown }>(
      `/api/v1/merchant/split-groups/${id}/preview`,
      { amount_minor, fee_minor },
    ),
}
