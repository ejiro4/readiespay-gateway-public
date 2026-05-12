import { api } from './client'

export type MerchantDto = {
  id: number
  type: 'developer' | 'sole_prop' | 'ltd' | 'mda' | 'aggregator' | 'bank'
  status: 'sandbox' | 'under_review' | 'live' | 'suspended' | 'closed'
  business_name: string | null
  kyc_tier_current: 'tier1' | 'tier2' | 'tier3'
  created_at: string | null
}

export type UserDto = {
  id: number
  name: string | null
  email: string
  role: 'owner' | 'developer' | 'support' | 'viewer'
  email_verified_at: string | null
}

export type ApiKeyDto = {
  id: number
  environment: 'sandbox' | 'live'
  type: 'publishable' | 'secret'
  key: string
  prefix: string
  last_four: string
}

export type SignupRequest = {
  email: string
  password: string
  accepted_tos: boolean
}

export type SignupResponse = {
  status: 'ok'
  merchant: MerchantDto
  user: UserDto
  api_keys: ApiKeyDto[]
}

export type LoginRequest = {
  email: string
  password: string
}

export type LoginResponse = {
  token: string
  user: UserDto
  merchant: MerchantDto
}

export type ForgotPasswordRequest = { email: string }

export type ResetPasswordRequest = {
  email: string
  token: string
  password: string
  password_confirmation: string
}

export type SuccessResponse = { status: 'ok'; message?: string }

export const authApi = {
  signup: (payload: SignupRequest) =>
    api.post<SignupResponse>('/api/v1/auth/signup', payload, { auth: false }),

  login: (payload: LoginRequest) =>
    api.post<LoginResponse>('/api/v1/auth/login', payload, { auth: false }),

  logout: () => api.post<SuccessResponse>('/api/v1/auth/logout', {}),

  forgotPassword: (payload: ForgotPasswordRequest) =>
    api.post<SuccessResponse>('/api/v1/auth/forgot-password', payload, { auth: false }),

  resetPassword: (payload: ResetPasswordRequest) =>
    api.post<SuccessResponse>('/api/v1/auth/reset-password', payload, { auth: false }),
}
