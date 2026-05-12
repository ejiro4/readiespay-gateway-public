import { api } from './client'

export type AdminRole = 'super_admin' | 'compliance' | 'support'

export type AdminDto = {
  id: number
  email: string
  name: string | null
  role: AdminRole
  last_login_at?: string | null
}

export type AdminLoginResponse = {
  token: string
  admin: AdminDto
}

export type AdminKycSubmissionDto = {
  id: number
  submission_type: 'sole_prop' | 'ltd' | 'mda' | 'aggregator'
  tier: 'tier1' | 'tier2' | 'tier3'
  status: 'pending' | 'under_review' | 'approved' | 'rejected' | 'needs_corrections'
  bvn: string | null
  bvn_verified_at: string | null
  cac_class: 'BN' | 'LTD' | 'PLC' | 'LLP' | null
  rc_number: string | null
  tin: string | null
  directors: Array<{ name?: string; bvn_last4?: string; bvn_verified_at?: string | null }> | null
  documents: Record<string, { document_id?: string; path?: string; filename?: string }> | null
  risk_flags: Array<{ code: string; message: string }> | null
  rejection_reasons: Array<{ field?: string; message: string }> | null
  submitted_at: string | null
  reviewed_at: string | null
  reviewer_id: number | null
  merchant: {
    id: number
    type: string
    status: string
    business_name: string | null
    industry_mcc: string | null
    support_email: string | null
    website: string | null
    expected_volume_band: string | null
  } | null
}

export type RejectPayload = {
  reasons: Array<{ field?: string; message: string }>
  needs_corrections?: boolean
}

const ADMIN = { realm: 'admin' as const }

export const adminApi = {
  login: (email: string, password: string) =>
    api.post<AdminLoginResponse>(
      '/api/v1/admin/auth/login',
      { email, password },
      { auth: false },
    ),

  me: () => api.get<{ data: AdminDto }>('/api/v1/admin/me', ADMIN),

  logout: () => api.post<{ status: 'ok' }>('/api/v1/admin/logout', {}, ADMIN),

  listSubmissions: (status?: string) => {
    const q = status ? `?status=${encodeURIComponent(status)}` : ''
    return api.get<{ data: AdminKycSubmissionDto[] }>(`/api/v1/admin/kyc-submissions${q}`, ADMIN)
  },

  getSubmission: (id: number) =>
    api.get<{ data: AdminKycSubmissionDto }>(`/api/v1/admin/kyc-submissions/${id}`, ADMIN),

  approve: (id: number) =>
    api.post<{ data: AdminKycSubmissionDto; keys_issued: Array<{ prefix: string; last_four: string; key_type: string }> }>(
      `/api/v1/admin/kyc-submissions/${id}/approve`,
      {},
      ADMIN,
    ),

  reject: (id: number, payload: RejectPayload) =>
    api.post<{ data: AdminKycSubmissionDto }>(
      `/api/v1/admin/kyc-submissions/${id}/reject`,
      payload,
      ADMIN,
    ),

  revokeApproval: (id: number, reason: string) =>
    api.post<{ data: AdminKycSubmissionDto }>(
      `/api/v1/admin/kyc-submissions/${id}/revoke-approval`,
      { reason },
      ADMIN,
    ),

  fetchDocument: (id: number, kind: string) =>
    api.getBlob(`/api/v1/admin/kyc-submissions/${id}/documents/${kind}`, ADMIN),

  openapi: () => api.get<Record<string, unknown>>('/api/v1/admin/openapi', ADMIN),
}
