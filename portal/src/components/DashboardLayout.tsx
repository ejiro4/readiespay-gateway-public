import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { Link, NavLink, useLocation } from 'react-router-dom'
import Brand from './Brand'
import { useAuth } from '../context/AuthContext'

type NavItem = {
  label: string
  to: string
  iconPath: string
  disabled?: boolean
  comingSoon?: boolean
}

const NAV: NavItem[] = [
  { label: 'Overview',     to: '/dashboard',      iconPath: 'M3 12l9-9 9 9M5 10v10h14V10' },
  { label: 'Transactions', to: '/transactions',   iconPath: 'M4 7h16M4 12h16M4 17h10' },
  { label: 'API keys',     to: '/api-keys',       iconPath: 'M15 7a4 4 0 11-8 0 4 4 0 018 0zM21 21l-5.2-5.2M15 11l6 6' },
  { label: 'Webhooks',     to: '/webhooks',       iconPath: 'M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.72M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.72-1.72' },
  { label: 'Settlements',  to: '/settlements',    iconPath: 'M3 7h18M3 12h18M3 17h18' },
  { label: 'Team',         to: '/team',           iconPath: 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75' },
  { label: 'Settings',     to: '/settings',       iconPath: 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 01-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09a1.65 1.65 0 00-1-1.51 1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09a1.65 1.65 0 001.51-1 1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06a1.65 1.65 0 001.82.33h0a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51h0a1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82v0a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z' },
]

function EnvBadge({ mode }: { mode: 'sandbox' | 'live' }) {
  return (
    <span
      className={
        'inline-flex items-center gap-1.5 text-[10px] uppercase tracking-wider font-semibold px-2 py-0.5 rounded-full ' +
        (mode === 'live'
          ? 'bg-brand-100 text-brand-800'
          : 'bg-accent-100 text-accent-700 ring-1 ring-accent-200/80')
      }
    >
      <span className={'h-1.5 w-1.5 rounded-full ' + (mode === 'live' ? 'bg-brand-600' : 'bg-accent-500')} />
      {mode}
    </span>
  )
}

export default function DashboardLayout({ children }: { children: ReactNode }) {
  const { user, merchant, logout } = useAuth()
  const location = useLocation()
  const [loggingOut, setLoggingOut] = useState(false)
  const [menuOpen, setMenuOpen] = useState(false)
  const [mobileNavOpen, setMobileNavOpen] = useState(false)

  // Close mobile drawer on route change.
  useEffect(() => setMobileNavOpen(false), [location.pathname])

  // Close on Escape.
  useEffect(() => {
    if (!mobileNavOpen) return
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setMobileNavOpen(false) }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [mobileNavOpen])

  const mode: 'sandbox' | 'live' = merchant?.status === 'live' ? 'live' : 'sandbox'

  const onLogout = async () => {
    setLoggingOut(true)
    await logout()
  }

  const sidebarContents = (
    <>
      <div className="h-16 flex items-center px-5 border-b border-ink-100">
        <Link to="/dashboard" aria-label="ReadiesPay">
          <Brand size="sm" />
        </Link>
      </div>

      <nav className="flex-1 px-3 py-4 space-y-0.5 overflow-y-auto">
        {NAV.map((item) => (
          <SidebarLink key={item.to} item={item} />
        ))}
      </nav>

      <div className="px-4 py-4 border-t border-ink-100 text-xs text-ink-500">
        API base:{' '}
        <span className="font-mono text-ink-700 break-all">api.readiespay.com</span>
      </div>
    </>
  )

  return (
    <div className="min-h-screen flex bg-ink-50">
      {/* Desktop sidebar */}
      <aside className="hidden md:flex flex-col w-60 bg-white border-r border-ink-100">
        {sidebarContents}
      </aside>

      {/* Mobile drawer */}
      {mobileNavOpen && (
        <div className="md:hidden fixed inset-0 z-30">
          <div
            className="absolute inset-0 bg-ink-900/40"
            onClick={() => setMobileNavOpen(false)}
            aria-hidden
          />
          <aside className="absolute inset-y-0 left-0 w-64 bg-white border-r border-ink-100 flex flex-col shadow-xl">
            {sidebarContents}
          </aside>
        </div>
      )}

      {/* Main column */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Topbar */}
        <header className="h-16 bg-white border-b border-ink-100 px-4 md:px-8 flex items-center justify-between sticky top-0 z-10">
          <div className="flex items-center gap-3 md:gap-4">
            <button
              type="button"
              className="md:hidden -ml-1 p-2 rounded-md text-ink-700 hover:bg-ink-50"
              aria-label="Open navigation"
              aria-expanded={mobileNavOpen}
              onClick={() => setMobileNavOpen(true)}
            >
              <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden>
                <path d="M4 6h16M4 12h16M4 18h16" />
              </svg>
            </button>
            <div className="md:hidden">
              <Brand size="sm" />
            </div>
            <div className="hidden md:flex items-center gap-3">
              <div className="text-sm font-medium text-ink-800">
                {merchant?.business_name ?? `Merchant #${merchant?.id}`}
              </div>
              <EnvBadge mode={mode} />
            </div>
          </div>

          <div className="relative">
            <button
              onClick={() => setMenuOpen((v) => !v)}
              className="flex items-center gap-2.5 rounded-full pl-1 pr-3 py-1 hover:bg-ink-50 transition-colors"
              aria-haspopup="menu"
              aria-expanded={menuOpen}
            >
              <span className="h-8 w-8 rounded-full bg-brand-700 text-white grid place-items-center text-sm font-semibold">
                {(user?.name || user?.email || '?').slice(0, 1).toUpperCase()}
              </span>
              <span className="hidden sm:inline text-sm text-ink-800">{user?.email}</span>
              <svg className="h-4 w-4 text-ink-500" viewBox="0 0 20 20" fill="currentColor">
                <path fillRule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clipRule="evenodd" />
              </svg>
            </button>

            {menuOpen && (
              <div
                className="absolute right-0 mt-2 w-56 card py-2"
                role="menu"
                onMouseLeave={() => setMenuOpen(false)}
              >
                <div className="px-3 py-2 border-b border-ink-100">
                  <div className="text-xs text-ink-500">Signed in as</div>
                  <div className="text-sm font-medium text-ink-900 truncate">{user?.email}</div>
                  <div className="text-[11px] mt-1 text-ink-500">Role: {user?.role}</div>
                </div>
                <button
                  onClick={onLogout}
                  disabled={loggingOut}
                  className="w-full text-left px-3 py-2 text-sm text-ink-700 hover:bg-ink-50 disabled:opacity-60"
                  role="menuitem"
                >
                  {loggingOut ? 'Signing out…' : 'Sign out'}
                </button>
              </div>
            )}
          </div>
        </header>

        {/* Page body */}
        <main className="flex-1 px-4 md:px-8 py-8">{children}</main>
      </div>
    </div>
  )
}

function SidebarLink({ item }: { item: NavItem }) {
  const base =
    'group flex items-center justify-between gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors'

  if (item.disabled) {
    return (
      <div
        className={base + ' text-ink-400 cursor-not-allowed'}
        title={item.comingSoon ? 'Coming soon' : undefined}
      >
        <span className="flex items-center gap-3">
          <Icon path={item.iconPath} />
          <span>{item.label}</span>
        </span>
        {item.comingSoon && (
          <span className="text-[10px] uppercase tracking-wider text-ink-400">Soon</span>
        )}
      </div>
    )
  }

  return (
    <NavLink
      to={item.to}
      end
      className={({ isActive }) =>
        base +
        ' ' +
        (isActive
          ? 'bg-brand-50 text-brand-800'
          : 'text-ink-700 hover:text-ink-900 hover:bg-ink-50')
      }
    >
      <span className="flex items-center gap-3">
        <Icon path={item.iconPath} />
        <span>{item.label}</span>
      </span>
    </NavLink>
  )
}

function Icon({ path }: { path: string }) {
  return (
    <svg
      className="h-4 w-4 shrink-0"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={1.8}
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden
    >
      <path d={path} />
    </svg>
  )
}
