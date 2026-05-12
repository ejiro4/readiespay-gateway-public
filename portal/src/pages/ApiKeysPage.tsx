import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { keysApi } from '../api/keys'
import type { IssuedKey, StoredApiKey } from '../api/keys'
import { kycApi } from '../api/kyc'
import { settingsApi } from '../api/settings'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatDate, formatDateTime } from '../lib/format'

type Tab = 'test' | 'live'

function CopyButton({ value, label = 'Copy' }: { value: string; label?: string }) {
  const [copied, setCopied] = useState(false)
  return (
    <button
      type="button"
      onClick={async () => {
        try {
          await navigator.clipboard.writeText(value)
          setCopied(true)
          setTimeout(() => setCopied(false), 1500)
        } catch {
          /* ignore */
        }
      }}
      className="text-xs font-medium text-brand-700 hover:text-brand-800"
    >
      {copied ? 'Copied ✓' : label}
    </button>
  )
}

function KeyRow({
  k,
  isOwner,
  onRotate,
  freshPlaintext,
}: {
  k: StoredApiKey
  isOwner: boolean
  onRotate: (id: number) => void
  freshPlaintext: string | null
}) {
  const [revealFresh, setRevealFresh] = useState(true)
  const [revealStored, setRevealStored] = useState(k.type === 'publishable')

  // Decide what to show:
  // - if we just rotated this specific key, we have the plaintext in freshPlaintext
  // - else if publishable, we have k.key populated from the server
  // - else (secret without rotation): show masked prefix+last_four only
  const displayValue = freshPlaintext ?? k.key
  const masked = `${k.prefix}…${k.last_four}`
  const isSecret = k.type === 'secret'
  const canReveal = displayValue !== null

  const revealed = freshPlaintext !== null ? revealFresh : revealStored
  const setRevealed = freshPlaintext !== null ? setRevealFresh : setRevealStored

  return (
    <div className="rounded-md border border-ink-200 bg-ink-50 px-4 py-3">
      <div className="flex items-start justify-between gap-4 flex-wrap">
        <div className="min-w-0">
          <div className="flex items-center gap-2">
            <span className="text-sm font-medium text-ink-900">
              {k.type === 'publishable' ? 'Publishable key' : 'Secret key'}
            </span>
            <span className="text-[10px] uppercase tracking-wider font-semibold text-accent-700 bg-accent-100 px-1.5 py-0.5 rounded ring-1 ring-accent-200">
              {k.environment === 'sandbox' ? 'test' : 'live'}
            </span>
          </div>
          <div className="mt-2 font-mono text-sm text-ink-800 break-all select-all">
            {canReveal && revealed ? displayValue : masked}
          </div>
          <div className="mt-1.5 flex items-center gap-3 text-xs text-ink-500">
            <span>Created {formatDate(k.created_at)}</span>
            {k.last_used_at && <span>Last used {formatDateTime(k.last_used_at)}</span>}
          </div>
          {freshPlaintext !== null && isSecret && (
            <p className="mt-2 text-xs text-accent-700 font-medium">
              ⚠ This is the only chance to copy this secret. Save it now.
            </p>
          )}
        </div>

        <div className="flex items-center gap-3 shrink-0">
          {canReveal && (
            <button
              onClick={() => setRevealed(!revealed)}
              className="text-xs font-medium text-ink-600 hover:text-ink-900"
            >
              {revealed ? 'Hide' : 'Reveal'}
            </button>
          )}
          {canReveal && <CopyButton value={displayValue!} />}
          {isOwner && (
            <button
              onClick={() => onRotate(k.id)}
              className="text-xs font-medium text-red-700 hover:text-red-800"
              title={isSecret ? 'Invalidates the current secret; new plaintext shown once.' : 'Generates a new publishable key; old one stops working.'}
            >
              Rotate
            </button>
          )}
        </div>
      </div>
    </div>
  )
}

function RotateConfirm({
  keyLabel,
  onClose,
  onConfirm,
  pending,
  error,
}: {
  keyLabel: string
  onClose: () => void
  onConfirm: () => void
  pending: boolean
  error: string | null
}) {
  return (
    <div className="fixed inset-0 z-30 flex items-center justify-center px-4 bg-ink-900/30 backdrop-blur-sm" onClick={onClose}>
      <div className="card w-full max-w-md p-6" onClick={(e) => e.stopPropagation()}>
        <h2 className="text-lg font-semibold text-ink-900 mb-2">Rotate {keyLabel}?</h2>
        <p className="text-sm text-ink-600 mb-4">
          The current key will stop working immediately. If it's embedded in running code,
          that code will start failing until the new key replaces it.
        </p>
        {error && <div className="alert-error mb-4">{error}</div>}
        <div className="flex items-center justify-end gap-2">
          <button onClick={onClose} className="btn-ghost px-3 py-2 text-sm">Cancel</button>
          <button onClick={onConfirm} disabled={pending} className="btn-primary px-4 py-2 text-sm">
            {pending ? 'Rotating…' : 'Rotate key'}
          </button>
        </div>
      </div>
    </div>
  )
}

export default function ApiKeysPage() {
  const { user } = useAuth()
  const qc = useQueryClient()
  const isOwner = user?.role === 'owner'

  const [tab, setTab] = useState<Tab>('test')
  const [rotating, setRotating] = useState<StoredApiKey | null>(null)
  const [rotateError, setRotateError] = useState<string | null>(null)
  const [freshByKeyId, setFreshByKeyId] = useState<Record<number, string>>({})
  const [requestError, setRequestError] = useState<string | null>(null)
  const [liveBlocked, setLiveBlocked] = useState(false)

  const testQuery = useQuery({
    queryKey: ['keys', 'test'],
    queryFn: keysApi.listTest,
  })

  const liveQuery = useQuery({
    queryKey: ['keys', 'live'],
    queryFn: keysApi.listLive,
  })

  const profileQuery = useQuery({
    queryKey: ['merchant-profile'],
    queryFn: settingsApi.getProfile,
  })
  const submissionsQuery = useQuery({
    queryKey: ['kyc-submissions'],
    queryFn: kycApi.listSubmissions,
  })

  const profile = profileQuery.data?.data ?? null
  const submissions = submissionsQuery.data?.data ?? []
  const hasReviewableSubmission = submissions.some(
    (s) => s.status !== 'rejected',
  )

  const onTabClick = (t: Tab) => {
    if (t === 'live' && !hasReviewableSubmission && profile?.status === 'sandbox') {
      setLiveBlocked(true)
      setTab('test')
      return
    }
    setLiveBlocked(false)
    setTab(t)
  }

  const rotateMutation = useMutation({
    mutationFn: (id: number) => keysApi.rotate(id),
    onSuccess: (res) => {
      const issued: IssuedKey = res.data
      // Store plaintext under the *new* key's id so the UI can show it inline
      setFreshByKeyId((prev) => ({ ...prev, [issued.id]: issued.key }))
      setRotating(null)
      setRotateError(null)
      qc.invalidateQueries({ queryKey: ['keys'] })
    },
    onError: (err: unknown) => {
      setRotateError(err instanceof ApiError ? err.message : 'Something went wrong.')
    },
  })

  const requestMutation = useMutation({
    mutationFn: keysApi.requestLive,
    onSuccess: () => {
      setRequestError(null)
      qc.invalidateQueries({ queryKey: ['keys', 'live'] })
    },
    onError: (err: unknown) => {
      setRequestError(err instanceof ApiError ? err.message : 'Something went wrong.')
    },
  })

  const activeQuery = tab === 'test' ? testQuery : liveQuery
  const keys = activeQuery.data?.data ?? []
  const liveActivation = liveQuery.data?.activation
  const merchantStatus = liveActivation?.merchant_status

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">API keys</h1>
          <p className="mt-1 text-sm text-ink-600">
            Use test keys while building. Live keys unlock once your account passes review.
          </p>
        </header>

        <div className="flex items-center gap-1 mb-3 bg-ink-100 p-1 rounded-lg w-fit">
          {(['test', 'live'] as Tab[]).map((t) => (
            <button
              key={t}
              onClick={() => onTabClick(t)}
              className={
                'px-4 py-1.5 rounded-md text-sm font-medium transition-colors ' +
                (tab === t
                  ? 'bg-white text-ink-900 shadow-sm'
                  : 'text-ink-600 hover:text-ink-900')
              }
            >
              {t === 'test' ? 'Test mode' : 'Live mode'}
            </button>
          ))}
        </div>

        {liveBlocked && (
          <div className="alert-warn mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
              <div className="font-medium">Live mode is locked until KYC is complete.</div>
              <div className="text-xs mt-0.5 opacity-90">
                Pick your business type and walk through KYC. We’ll notify you once compliance approves.
              </div>
            </div>
            <Link to="/onboarding/type" className="btn-primary px-4 py-2 text-sm whitespace-nowrap text-center">
              Complete KYC →
            </Link>
          </div>
        )}

        {activeQuery.isLoading && <div className="card p-8 text-center text-ink-500">Loading keys…</div>}

        {activeQuery.isError && (
          <div className="card p-8 text-center text-red-600">Failed to load keys.</div>
        )}

        {tab === 'test' && activeQuery.data && keys.length > 0 && (
          <div className="space-y-3">
            {keys.map((k) => (
              <KeyRow
                key={k.id}
                k={k}
                isOwner={isOwner}
                onRotate={() => {
                  setRotating(k)
                  setRotateError(null)
                }}
                freshPlaintext={freshByKeyId[k.id] ?? null}
              />
            ))}
            <p className="mt-4 text-xs text-ink-500">
              Attach these keys as <span className="font-mono">Authorization: Bearer sk_test_…</span>{' '}
              on server-side calls. Publishable keys go into client-side SDKs.
            </p>
          </div>
        )}

        {tab === 'live' && liveQuery.data && (
          <>
            {keys.length === 0 && merchantStatus === 'sandbox' && (
              <div className="card p-8">
                <h2 className="text-lg font-semibold text-ink-900 mb-2">You're in sandbox</h2>
                <p className="text-sm text-ink-600 mb-5">
                  Live keys are issued after your account passes a compliance review. Complete KYC
                  and click below to start the process. We'll email you when review is complete.
                </p>
                {requestError && <div className="alert-error mb-4">{requestError}</div>}
                <button
                  onClick={() => requestMutation.mutate()}
                  disabled={!isOwner || requestMutation.isPending}
                  className="btn-primary px-4 py-2 text-sm"
                >
                  {requestMutation.isPending ? 'Requesting…' : 'Request live activation'}
                </button>
                {!isOwner && (
                  <p className="mt-2 text-xs text-ink-500">Only owners can request activation.</p>
                )}
              </div>
            )}

            {keys.length === 0 && merchantStatus === 'under_review' && (
              <div className="card p-8">
                <div className="flex items-start gap-3">
                  <div className="h-10 w-10 rounded-full bg-accent-100 text-accent-700 grid place-items-center shrink-0">
                    <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
                      <circle cx="12" cy="12" r="10" />
                      <path d="M12 6v6l4 2" />
                    </svg>
                  </div>
                  <div>
                    <h2 className="text-lg font-semibold text-ink-900">Under review</h2>
                    <p className="mt-1 text-sm text-ink-600">
                      We received your activation request
                      {liveActivation?.requested_at &&
                        ` on ${formatDate(liveActivation.requested_at)}`}
                      . We'll email you when review is complete.
                    </p>
                  </div>
                </div>
              </div>
            )}

            {keys.length > 0 && (
              <div className="space-y-3">
                {keys.map((k) => (
                  <KeyRow
                    key={k.id}
                    k={k}
                    isOwner={isOwner}
                    onRotate={() => {
                      setRotating(k)
                      setRotateError(null)
                    }}
                    freshPlaintext={freshByKeyId[k.id] ?? null}
                  />
                ))}
                <p className="mt-4 text-xs text-ink-500">
                  Live keys move real money. Never commit them to source control.
                </p>
              </div>
            )}
          </>
        )}
      </div>

      {rotating && (
        <RotateConfirm
          keyLabel={rotating.type === 'publishable' ? 'publishable key' : 'secret key'}
          pending={rotateMutation.isPending}
          error={rotateError}
          onClose={() => {
            setRotating(null)
            setRotateError(null)
          }}
          onConfirm={() => rotateMutation.mutate(rotating.id)}
        />
      )}
    </DashboardLayout>
  )
}
