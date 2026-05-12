import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { webhooksApi } from '../api/webhooks'
import type { DeliveryResultDto, MerchantWebhookDto } from '../api/webhooks'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatDateTime } from '../lib/format'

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

function SecretRow({ secret, onRotate, canRotate }: { secret: string; onRotate: () => void; canRotate: boolean }) {
  const [reveal, setReveal] = useState(false)
  const masked = secret.slice(0, 10) + '…' + secret.slice(-4)
  return (
    <div className="rounded-md border border-ink-200 bg-ink-50 px-4 py-3">
      <div className="flex items-center justify-between gap-3 flex-wrap">
        <div>
          <div className="text-xs uppercase tracking-wider text-ink-500">Signing secret</div>
          <div className="mt-1.5 font-mono text-sm text-ink-800 break-all select-all">
            {reveal ? secret : masked}
          </div>
        </div>
        <div className="flex items-center gap-3 shrink-0">
          <button
            type="button"
            onClick={() => setReveal((v) => !v)}
            className="text-xs font-medium text-ink-600 hover:text-ink-900"
          >
            {reveal ? 'Hide' : 'Reveal'}
          </button>
          <CopyButton value={secret} />
          {canRotate && (
            <button
              type="button"
              onClick={onRotate}
              className="text-xs font-medium text-red-700 hover:text-red-800"
            >
              Rotate
            </button>
          )}
        </div>
      </div>
      <p className="mt-2 text-xs text-ink-500">
        Use this to verify the{' '}
        <span className="font-mono">X-Readies-Signature</span> header
        (HMAC-SHA512 of <span className="font-mono">{`"${'{t}.${rawBody}'}"`}</span>). See
        the dashboard docs for a Node/PHP snippet.
      </p>
    </div>
  )
}

function DeliveryResult({ result }: { result: DeliveryResultDto }) {
  const ok = result.succeeded
  return (
    <div className={`rounded-md border p-4 ${ok ? 'border-brand-200 bg-brand-50' : 'border-red-200 bg-red-50'}`}>
      <div className="flex items-center justify-between">
        <div className="text-sm font-semibold text-ink-900">
          {ok ? '✓ Delivered' : '✗ Delivery failed'}
        </div>
        <div className="text-xs text-ink-600">{result.latency_ms}ms</div>
      </div>
      <div className="mt-2 text-xs text-ink-700 space-y-0.5">
        {result.status !== null && <div>HTTP <span className="font-mono">{result.status}</span></div>}
        <div>Event id <span className="font-mono">{result.event_id}</span></div>
        {result.error && <div className="text-red-700">Error: {result.error}</div>}
      </div>
      {result.body_excerpt && (
        <details className="mt-2">
          <summary className="text-xs text-ink-600 cursor-pointer">Receiver response</summary>
          <pre className="mt-1 text-xs bg-white/60 rounded p-2 overflow-x-auto text-ink-800">{result.body_excerpt}</pre>
        </details>
      )}
    </div>
  )
}

function ConfirmDialog({
  title,
  body,
  confirmLabel,
  danger = false,
  onClose,
  onConfirm,
  pending,
  error,
}: {
  title: string
  body: string
  confirmLabel: string
  danger?: boolean
  onClose: () => void
  onConfirm: () => void
  pending: boolean
  error: string | null
}) {
  return (
    <div className="fixed inset-0 z-30 flex items-center justify-center px-4 bg-ink-900/30 backdrop-blur-sm" onClick={onClose}>
      <div className="card w-full max-w-md p-6" onClick={(e) => e.stopPropagation()}>
        <h2 className="text-lg font-semibold text-ink-900 mb-2">{title}</h2>
        <p className="text-sm text-ink-600 mb-4">{body}</p>
        {error && <div className="alert-error mb-4">{error}</div>}
        <div className="flex items-center justify-end gap-2">
          <button onClick={onClose} className="btn-ghost px-3 py-2 text-sm">Cancel</button>
          <button
            onClick={onConfirm}
            disabled={pending}
            className={
              danger
                ? 'btn-primary bg-red-600 hover:bg-red-700 active:bg-red-800 text-white px-4 py-2 text-sm'
                : 'btn-primary px-4 py-2 text-sm'
            }
          >
            {pending ? 'Working…' : confirmLabel}
          </button>
        </div>
      </div>
    </div>
  )
}

export default function WebhooksPage() {
  const { user } = useAuth()
  const qc = useQueryClient()
  const isOwner = user?.role === 'owner'

  const [url, setUrl] = useState('')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [delivery, setDelivery] = useState<DeliveryResultDto | null>(null)
  const [confirm, setConfirm] = useState<'rotate' | 'delete' | null>(null)
  const [confirmError, setConfirmError] = useState<string | null>(null)
  const [banner, setBanner] = useState<string | null>(null)

  const query = useQuery({
    queryKey: ['webhooks'],
    queryFn: webhooksApi.list,
  })

  const webhook: MerchantWebhookDto | null = query.data?.data[0] ?? null

  // Sync the URL input to the loaded config, once.
  useEffect(() => {
    if (webhook && url === '') setUrl(webhook.url)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [webhook?.id])

  const upsertMutation = useMutation({
    mutationFn: (nextUrl: string) => webhooksApi.upsert(nextUrl),
    onSuccess: () => {
      setFieldErrors({})
      setFormError(null)
      setBanner(webhook ? 'Webhook URL updated.' : 'Webhook created.')
      setTimeout(() => setBanner(null), 3500)
      qc.invalidateQueries({ queryKey: ['webhooks'] })
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setFormError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 403) setFormError('Only owners can manage webhooks.')
        else setFormError(err.message || 'Something went wrong.')
      } else {
        setFormError('Network error. Try again.')
      }
    },
  })

  const testMutation = useMutation({
    mutationFn: webhooksApi.test,
    onSuccess: (res) => {
      setDelivery(res.delivery)
      qc.invalidateQueries({ queryKey: ['webhooks'] })
    },
    onError: (err: unknown) => {
      if (err instanceof ApiError) {
        setFormError(err.message)
      } else {
        setFormError('Network error. Try again.')
      }
    },
  })

  const rotateMutation = useMutation({
    mutationFn: (id: number) => webhooksApi.rotateSecret(id),
    onSuccess: () => {
      setConfirm(null)
      setConfirmError(null)
      setBanner('Signing secret rotated. Update your receiver.')
      setTimeout(() => setBanner(null), 6000)
      qc.invalidateQueries({ queryKey: ['webhooks'] })
    },
    onError: (err: unknown) => {
      setConfirmError(err instanceof ApiError ? err.message : 'Something went wrong.')
    },
  })

  const destroyMutation = useMutation({
    mutationFn: (id: number) => webhooksApi.destroy(id),
    onSuccess: () => {
      setConfirm(null)
      setConfirmError(null)
      setUrl('')
      setDelivery(null)
      setBanner('Webhook removed.')
      setTimeout(() => setBanner(null), 3500)
      qc.invalidateQueries({ queryKey: ['webhooks'] })
    },
    onError: (err: unknown) => {
      setConfirmError(err instanceof ApiError ? err.message : 'Something went wrong.')
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setFieldErrors({})
    setFormError(null)
    upsertMutation.mutate(url.trim())
  }

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">Webhooks</h1>
          <p className="mt-1 text-sm text-ink-600">
            Receive server-to-server notifications when transactions settle or fail.
          </p>
        </header>

        {banner && <div className="alert-info mb-4">{banner}</div>}

        {!isOwner && (
          <div className="alert-warn mb-4">
            Only owners can configure webhooks. You can still view the current config.
          </div>
        )}

        {query.isLoading && <div className="card p-8 text-center text-ink-500">Loading…</div>}

        {!query.isLoading && (
          <div className="space-y-5">
            <form onSubmit={onSubmit} className="card p-6">
              <label className="label" htmlFor="wh-url">Receiver URL</label>
              <input
                id="wh-url"
                type="url"
                value={url}
                onChange={(e) => setUrl(e.target.value)}
                placeholder="https://your-backend.com/webhooks/readies"
                className="input"
                required
                disabled={!isOwner}
              />
              <p className="help">Must be HTTPS. We POST signed JSON events here.</p>
              {fieldErrors.url && <p className="error-text">{fieldErrors.url}</p>}
              {formError && <div className="alert-error mt-3">{formError}</div>}

              <div className="mt-4 flex items-center justify-between gap-2 flex-wrap">
                <div className="text-xs text-ink-500">
                  {webhook?.last_delivered_at && (
                    <>
                      Last delivery attempt{' '}
                      <span className="font-medium text-ink-700">
                        {formatDateTime(webhook.last_delivered_at)}
                      </span>{' '}
                      {webhook.last_response_status !== null && (
                        <>— HTTP <span className="font-mono">{webhook.last_response_status}</span></>
                      )}
                    </>
                  )}
                </div>
                <div className="flex items-center gap-2">
                  {webhook && isOwner && (
                    <button
                      type="button"
                      onClick={() => testMutation.mutate()}
                      disabled={testMutation.isPending}
                      className="btn-secondary px-3 py-2 text-sm"
                    >
                      {testMutation.isPending ? 'Sending…' : 'Send test event'}
                    </button>
                  )}
                  {isOwner && (
                    <button type="submit" disabled={upsertMutation.isPending} className="btn-primary px-4 py-2 text-sm">
                      {upsertMutation.isPending ? 'Saving…' : webhook ? 'Update URL' : 'Save webhook'}
                    </button>
                  )}
                </div>
              </div>
            </form>

            {delivery && <DeliveryResult result={delivery} />}

            {webhook && (
              <SecretRow
                secret={webhook.signing_secret}
                onRotate={() => {
                  setConfirm('rotate')
                  setConfirmError(null)
                }}
                canRotate={isOwner}
              />
            )}

            {webhook && isOwner && (
              <div className="flex items-center justify-end">
                <button
                  type="button"
                  onClick={() => {
                    setConfirm('delete')
                    setConfirmError(null)
                  }}
                  className="text-xs font-medium text-red-700 hover:text-red-800"
                >
                  Remove webhook configuration
                </button>
              </div>
            )}
          </div>
        )}
      </div>

      {confirm === 'rotate' && webhook && (
        <ConfirmDialog
          title="Rotate signing secret?"
          body="The current secret stops working immediately. Update your receiver before the next delivery or signature checks will fail."
          confirmLabel="Rotate secret"
          pending={rotateMutation.isPending}
          error={confirmError}
          onClose={() => {
            setConfirm(null)
            setConfirmError(null)
          }}
          onConfirm={() => rotateMutation.mutate(webhook.id)}
        />
      )}

      {confirm === 'delete' && webhook && (
        <ConfirmDialog
          title="Remove webhook?"
          body="Future events won't be delivered until you configure a new URL."
          confirmLabel="Remove"
          danger
          pending={destroyMutation.isPending}
          error={confirmError}
          onClose={() => {
            setConfirm(null)
            setConfirmError(null)
          }}
          onConfirm={() => destroyMutation.mutate(webhook.id)}
        />
      )}
    </DashboardLayout>
  )
}
