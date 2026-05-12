import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import type { ReactNode } from 'react'
import type { AdminDto } from '../api/admin'
import { adminApi } from '../api/admin'
import {
  clearAdminToken,
  getAdminToken,
  onAdminUnauthenticated,
  setAdminToken,
} from '../lib/adminToken'

type AdminAuthState = {
  admin: AdminDto | null
  isAuthenticated: boolean
  login: (admin: AdminDto, token: string) => void
  logout: () => Promise<void>
}

const AdminAuthContext = createContext<AdminAuthState | null>(null)

const STORAGE_KEY = 'readiespay_admin_session'

function readSession(): AdminDto | null {
  if (!getAdminToken()) return null
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY)
    if (!raw) return null
    return JSON.parse(raw) as AdminDto
  } catch {
    return null
  }
}

function writeSession(admin: AdminDto): void {
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(admin))
  } catch {
    /* swallow */
  }
}

function dropSession(): void {
  try {
    window.localStorage.removeItem(STORAGE_KEY)
  } catch {
    /* swallow */
  }
}

export function AdminAuthProvider({ children }: { children: ReactNode }) {
  const [admin, setAdmin] = useState<AdminDto | null>(readSession())

  const clearLocal = useCallback(() => {
    setAdmin(null)
    dropSession()
  }, [])

  useEffect(() => onAdminUnauthenticated(clearLocal), [clearLocal])

  const login = useCallback((next: AdminDto, token: string) => {
    setAdminToken(token)
    setAdmin(next)
    writeSession(next)
  }, [])

  const logout = useCallback(async () => {
    try {
      await adminApi.logout()
    } catch {
      /* server rejection still clears local state */
    }
    clearAdminToken()
    clearLocal()
  }, [clearLocal])

  const value = useMemo<AdminAuthState>(
    () => ({ admin, isAuthenticated: admin !== null, login, logout }),
    [admin, login, logout],
  )

  return <AdminAuthContext.Provider value={value}>{children}</AdminAuthContext.Provider>
}

export function useAdminAuth(): AdminAuthState {
  const ctx = useContext(AdminAuthContext)
  if (ctx === null) {
    throw new Error('useAdminAuth must be used within AdminAuthProvider')
  }
  return ctx
}
