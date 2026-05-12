import { api } from './client'

export type Role = 'owner' | 'developer' | 'support' | 'viewer'

export type MerchantUserDto = {
  id: number
  name: string | null
  email: string
  role: Role
  disabled_at: string | null
  email_verified_at: string | null
  created_at: string | null
}

export type TeamListResponse = { data: MerchantUserDto[] }
export type TeamShowResponse = { data: MerchantUserDto }

export type InviteUserRequest = {
  name: string
  email: string
  role: Role
}

export const teamApi = {
  list: () => api.get<TeamListResponse>('/api/v1/merchant/users'),
  invite: (payload: InviteUserRequest) =>
    api.post<TeamShowResponse>('/api/v1/merchant/users', payload),
  disable: (id: number) =>
    api.delete<TeamShowResponse>(`/api/v1/merchant/users/${id}`),
}
