import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom'
import Brand from './Brand'
import { useAdminAuth } from '../context/AdminAuthContext'

type NavItem = { label: string; to: string }

const NAV: NavItem[] = [
  { label: 'KYC queue', to: '/admin/queue' },
  { label: 'API reference', to: '/admin/docs' },
]

export default function AdminLayout({ children }: { children: ReactNode }) {
  const { admin, logout } = useAdminAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [loggingOut, setLoggingOut] = useState(false)
  const [menuOpen, setMenuOpen] = useState(false)
  const [mobileNavOpen, setMobileNavOpen] = useState(false)

  useEffect(() => setMobileNavOpen(false), [location.pathname])

  useEffect(() => {
    if (!mobileNavOpen) return
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setMobileNavOpen(false) }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [mobileNavOpen])

  const onLogout = async () => {
    setLoggingOut(true)
    await logout()
    navigate('/admin/login', { replace: true })
  }

  const sidebarContents = (
    <>
      <div className="h-16 flex items-center px-5 border-b border-ink-100">
        <Link to="/admin/queue" aria-label="ReadiesPay compliance">
          <Brand size="sm" />
        </Link>
      </div>

      <div className="px-5 pt-4 pb-2">
        <span className="inline-flex items-center gap-1.5 text-[10px] uppercase tracking-wider font-semibold px-2 py-0.5 rounded-full bg-ink-100 text-ink-700">
          <span className="h-1.5 w-1.5 rounded-full bg-ink-700" />
          compliance
        </span>
      </div>

      <nav className="flex-1 px-3 py-2 space-y-0.5 overflow-y-auto">
        {NAV.map((item) => (
          <NavLink
            key={item.to}
            to={item.to}
            className={({ isActive }) =>
              'group flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors ' +
              (isActive
                ? 'bg-brand-50 text-brand-800'
                : 'text-ink-700 hover:text-ink-900 hover:bg-ink-50')
            }
          >
            {item.label}
          </NavLink>
        ))}
      </nav>

      <div className="px-4 py-4 border-t border-ink-100 text-xs text-ink-500">
        Admin console · v1
      </div>
    </>
  )

  return (
    <div className="min-h-screen flex bg-ink-50">
      <aside className="hidden md:flex flex-col w-60 bg-white border-r border-ink-100">
        {sidebarContents}
      </aside>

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

      <div className="flex-1 flex flex-col min-w-0">
        <header className="h-16 bg-white border-b border-ink-100 px-4 md:px-8 flex items-center justify-between sticky top-0 z-10">
          <div className="flex items-center gap-3">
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
              <div className="text-sm font-medium text-ink-800">Admin console</div>
            </div>
          </div>

          <div className="relative">
            <button
              onClick={() => setMenuOpen((v) => !v)}
              className="flex items-center gap-2.5 rounded-full pl-1 pr-3 py-1 hover:bg-ink-50 transition-colors"
            >
              <span className="h-8 w-8 rounded-full bg-ink-800 text-white grid place-items-center text-sm font-semibold">
                {(admin?.name || admin?.email || '?').slice(0, 1).toUpperCase()}
              </span>
              <span className="hidden sm:inline text-sm text-ink-800">{admin?.email}</span>
            </button>

            {menuOpen && (
              <div
                className="absolute right-0 mt-2 w-56 card py-2"
                onMouseLeave={() => setMenuOpen(false)}
              >
                <div className="px-3 py-2 border-b border-ink-100">
                  <div className="text-xs text-ink-500">Signed in as</div>
                  <div className="text-sm font-medium text-ink-900 truncate">{admin?.email}</div>
                  <div className="text-[11px] mt-1 text-ink-500">Role: {admin?.role}</div>
                </div>
                <button
                  onClick={onLogout}
                  disabled={loggingOut}
                  className="w-full text-left px-3 py-2 text-sm text-ink-700 hover:bg-ink-50 disabled:opacity-60"
                >
                  {loggingOut ? 'Signing out…' : 'Sign out'}
                </button>
              </div>
            )}
          </div>
        </header>

        <main className="flex-1 px-4 md:px-8 py-8">{children}</main>
      </div>
    </div>
  )
}
