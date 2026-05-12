import { useLocation, Navigate, Link } from 'react-router-dom'
import { useState } from 'react'
import type { SignupResponse } from '../api/auth'
import Brand from '../components/Brand'

function CopyButton({ value }: { value: string }) {
  const [copied, setCopied] = useState(false)
  const onClick = async () => {
    try {
      await navigator.clipboard.writeText(value)
      setCopied(true)
      setTimeout(() => setCopied(false), 1500)
    } catch {
      /* ignore — permissions or non-secure context */
    }
  }
  return (
    <button
      type="button"
      onClick={onClick}
      className="text-xs font-medium text-brand-700 hover:text-brand-800"
    >
      {copied ? 'Copied ✓' : 'Copy'}
    </button>
  )
}

function KeyCard({
  label,
  env,
  value,
  initiallyRevealed,
}: {
  label: string
  env: string
  value: string
  initiallyRevealed: boolean
}) {
  const [shown, setShown] = useState(initiallyRevealed)
  const masked = value.slice(0, 10) + '…' + value.slice(-4)

  return (
    <div className="rounded-md border border-ink-200 bg-ink-50 px-4 py-3">
      <div className="flex items-center justify-between mb-1.5">
        <div className="flex items-center gap-2">
          <span className="text-sm font-medium text-ink-900">{label}</span>
          <span className="text-[10px] uppercase tracking-wider font-semibold text-accent-700 bg-accent-100 px-1.5 py-0.5 rounded ring-1 ring-accent-200">
            {env}
          </span>
        </div>
        <div className="flex items-center gap-3">
          {!shown && (
            <button
              type="button"
              onClick={() => setShown(true)}
              className="text-xs font-medium text-ink-600 hover:text-ink-900"
            >
              Reveal
            </button>
          )}
          <CopyButton value={value} />
        </div>
      </div>
      <div className="font-mono text-sm text-ink-800 select-all break-all">
        {shown ? value : masked}
      </div>
    </div>
  )
}

export default function KeysPage() {
  const location = useLocation()
  const signup = (location.state as { signup?: SignupResponse } | null)?.signup

  if (!signup) return <Navigate to="/signup" replace />

  const publishable = signup.api_keys.find((k) => k.type === 'publishable')!
  const secret = signup.api_keys.find((k) => k.type === 'secret')!

  return (
    <div className="min-h-screen bg-ink-50">
      <header className="bg-white border-b border-ink-100">
        <div className="max-w-2xl mx-auto px-6 h-16 flex items-center">
          <Brand size="sm" />
        </div>
      </header>

      <main className="max-w-2xl mx-auto px-6 py-10">
        <div className="card p-8">
          <div className="flex items-start gap-4 mb-6">
            <div className="shrink-0 h-11 w-11 rounded-full bg-brand-100 text-brand-700 grid place-items-center">
              <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
                <path d="M20 6L9 17l-5-5" />
              </svg>
            </div>
            <div>
              <h1 className="text-xl font-semibold text-ink-900 tracking-tight">
                Account created — your sandbox keys are ready
              </h1>
              <p className="text-sm text-ink-600 mt-1">
                Signed up as <span className="font-medium text-ink-800">{signup.user.email}</span>.
                You're in sandbox mode; no KYC gate until you switch to live.
              </p>
            </div>
          </div>

          <div className="alert-warn mb-5">
            <div className="flex items-start gap-2">
              <svg className="h-4 w-4 mt-0.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                <line x1="12" y1="9" x2="12" y2="13" />
                <line x1="12" y1="17" x2="12.01" y2="17" />
              </svg>
              <div>
                <div className="font-semibold">Save the secret key now.</div>
                <div className="mt-0.5 text-xs text-accent-700/90">
                  It's shown here once. If you lose it, you'll need to rotate keys from the API Keys page (available after login).
                </div>
              </div>
            </div>
          </div>

          <div className="space-y-3">
            <KeyCard
              label="Publishable key"
              env={publishable.environment}
              value={publishable.key}
              initiallyRevealed={true}
            />
            <KeyCard
              label="Secret key"
              env={secret.environment}
              value={secret.key}
              initiallyRevealed={false}
            />
          </div>

          <Link to="/login" className="btn-primary w-full justify-center mt-7 py-2.5">
            Continue to sign in →
          </Link>

          <div className="mt-6 pt-5 border-t border-ink-100 flex flex-wrap gap-x-5 gap-y-1 text-xs text-ink-500">
            <span>Merchant <span className="font-mono text-ink-700">#{signup.merchant.id}</span></span>
            <span>Type <span className="font-mono text-ink-700">{signup.merchant.type}</span></span>
            <span>Status <span className="font-mono text-ink-700">{signup.merchant.status}</span></span>
          </div>
        </div>
      </main>
    </div>
  )
}
