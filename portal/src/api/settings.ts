import { api } from './client'

export type VolumeBand = 'lt_5m' | '5m_50m' | '50m_500m' | 'gt_500m'

export type MerchantProfileDto = {
  id: number
  type: 'developer' | 'sole_prop' | 'ltd' | 'mda' | 'aggregator' | 'bank'
  status: 'sandbox' | 'under_review' | 'live' | 'suspended' | 'closed'
  business_name: string | null
  industry_mcc: string | null
  website: string | null
  support_email: string | null
  support_phone: string | null
  expected_volume_band: VolumeBand | null
  kyc_tier_current: 'tier1' | 'tier2' | 'tier3'
  kyc_tier_target: 'tier1' | 'tier2' | 'tier3'
  live_activation_requested_at: string | null
  created_at: string | null
  editable_fields: string[]
}

export type SelfServiceMerchantType = 'developer' | 'sole_prop' | 'ltd' | 'aggregator'

export type MerchantProfileUpdate = Partial<{
  business_name: string | null
  industry_mcc: string | null
  website: string | null
  support_email: string | null
  support_phone: string | null
  expected_volume_band: VolumeBand | null
  type: SelfServiceMerchantType
}>

export const settingsApi = {
  getProfile: () => api.get<{ data: MerchantProfileDto }>('/api/v1/merchant/profile'),
  updateProfile: (payload: MerchantProfileUpdate) =>
    api.patch<{ data: MerchantProfileDto }>('/api/v1/merchant/profile', payload),
}
