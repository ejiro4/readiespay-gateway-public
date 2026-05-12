const TOKEN_KEY = 'readiespay_admin_token'

type Listener = () => void
const listeners = new Set<Listener>()

export function getAdminToken(): string | null {
  try {
    return window.localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

export function setAdminToken(token: string): void {
  try {
    window.localStorage.setItem(TOKEN_KEY, token)
  } catch {
    /* swallow */
  }
}

export function clearAdminToken(): void {
  try {
    window.localStorage.removeItem(TOKEN_KEY)
  } catch {
    /* swallow */
  }
  for (const listener of listeners) listener()
}

export function onAdminUnauthenticated(listener: Listener): () => void {
  listeners.add(listener)
  return () => listeners.delete(listener)
}
