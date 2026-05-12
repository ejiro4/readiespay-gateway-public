import { api } from './client'

export type KycDocumentKind =
  | 'government_id'
  | 'utility_bill'
  | 'selfie'
  | 'cac_certificate'
  | 'memart'
  | 'bank_statement'
  | 'platform_agreement'

export type KycDocumentDto = {
  document_id: string
  kind: KycDocumentKind
  filename: string
  path: string
  size: number
  mime: string
  sha256: string
  uploaded_at: string
}

export type KycSubmissionStatus =
  | 'pending'
  | 'under_review'
  | 'approved'
  | 'rejected'
  | 'needs_corrections'

export type KycSubmissionDto = {
  id: number
  submission_type: 'sole_prop' | 'ltd' | 'mda' | 'aggregator'
  tier: 'tier1' | 'tier2' | 'tier3'
  status: KycSubmissionStatus
  bvn_last4: string | null
  bvn_verified_at: string | null
  rc_number: string | null
  tin: string | null
  risk_flags: Array<{ code: string; message: string }> | null
  rejection_reasons: Array<{ field?: string; message: string }> | null
  submitted_at: string | null
  reviewed_at: string | null
}

export type SoleProPKycPayload = {
  bvn: string
  documents: {
    government_id: Pick<KycDocumentDto, 'document_id' | 'path'>
    utility_bill: Pick<KycDocumentDto, 'document_id' | 'path'>
    selfie: Pick<KycDocumentDto, 'document_id' | 'path'>
  }
}

export type CacClass = 'BN' | 'LTD' | 'PLC' | 'LLP'

export type LtdKycPayload = {
  cac_class: CacClass
  cac_number: string
  tin?: string | null
  directors: Array<{ name: string; bvn: string }>
  documents: {
    cac_certificate: Pick<KycDocumentDto, 'document_id' | 'path'>
    memart?: Pick<KycDocumentDto, 'document_id' | 'path'>
    bank_statement: Pick<KycDocumentDto, 'document_id' | 'path'>
    utility_bill: Pick<KycDocumentDto, 'document_id' | 'path'>
    platform_agreement?: Pick<KycDocumentDto, 'document_id' | 'path'>
  }
}

export const kycApi = {
  listSubmissions: () =>
    api.get<{ data: KycSubmissionDto[] }>('/api/v1/merchant/kyc/submissions'),

  submit: (payload: SoleProPKycPayload) =>
    api.post<{ data: KycSubmissionDto }>('/api/v1/merchant/kyc/submissions', payload),

  submitLtd: (payload: LtdKycPayload) =>
    api.post<{ data: KycSubmissionDto }>('/api/v1/merchant/kyc/submissions/ltd', payload),

  uploadDocument: (kind: KycDocumentKind, file: File) => {
    const form = new FormData()
    form.append('kind', kind)
    form.append('file', file)
    return api.postForm<{ data: KycDocumentDto }>('/api/v1/merchant/kyc/documents', form)
  },
}
