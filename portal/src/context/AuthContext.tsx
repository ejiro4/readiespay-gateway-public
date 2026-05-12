import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import type { ReactNode } from 'react'
import type { MerchantDto, UserDto } from '../api/auth'
import { authApi } from '../api/auth'
import { clearToken, getToken, onUnauthenticated, setToken } from '../lib/token'

type AuthState = {
  user: UserDto | null
  merchant: MerchantDto | null
  isAuthenticated: boolean
  login: (user: UserDto, merchant: MerchantDto, token: string) => void
  logout: () => Promise<void>
}

const AuthContext = createContext<AuthState | null>(null)

const STORAGE_KEY = 'readiespay_dashboard_session'

type PersistedSession = { user: UserDto; merchant: MerchantDto }

function readSession(): PersistedSession | null {
  if (!getToken()) return null
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY)
    if (!raw) return null
    return JSON.parse(raw) as PersistedSession
  } catch {
    return null
  }
}

function writeSession(session: PersistedSession): void {
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(session))
  } catch {
    /* private-mode fallback: session won't persist across tabs */
  }
}

function dropSession(): void {
  try {
    window.localStorage.removeItem(STORAGE_KEY)
  } catch {
    /* swallow */
  }
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const initial = readSession()
  const [user, setUser] = useState<UserDto | null>(initial?.user ?? null)
  const [merchant, setMerchant] = useState<MerchantDto | null>(initial?.merchant ?? null)

  const clearLocal = useCallback(() => {
    setUser(null)
    setMerchant(null)
    dropSession()
  }, [])

  useEffect(() => onUnauthenticated(clearLocal), [clearLocal])

  const login = useCallback((nextUser: UserDto, nextMerchant: MerchantDto, token: string) => {
    setToken(token)
    setUser(nextUser)
    setMerchant(nextMerchant)
    writeSession({ user: nextUser, merchant: nextMerchant })
  }, [])

  const logout = useCallback(async () => {
    try {
      await authApi.logout()
    } catch {
      /* even if the server call fails, we clear locally */
    }
    clearToken()
    clearLocal()
  }, [clearLocal])

  const value = useMemo<AuthState>(
    () => ({ user, merchant, isAuthenticated: user !== null, login, logout }),
    [user, merchant, login, logout],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext)
  if (ctx === null) {
    throw new Error('useAuth must be used within AuthProvider')
  }
  return ctx
}
