import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import AdminLayout from '../../components/AdminLayout'
import { adminApi } from '../../api/admin'
import type { AdminKycSubmissionDto } from '../../api/admin'
import { ApiError } from '../../api/client'
import { formatDate } from '../../lib/format'

function Row({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div>
      <dt className="text-xs uppercase tracking-wider text-ink-500">{label}</dt>
      <dd className="mt-1 text-sm text-ink-900 break-words">{value ?? '—'}</dd>
    </div>
  )
}

function canAct(status: AdminKycSubmissionDto['status']): boolean {
  return status === 'pending' || status === 'under_review' || status === 'needs_corrections'
}

export default function AdminSubmissionDetailPage() {
  const { id } = useParams<{ id: string }>()
  const submissionId = Number(id)
  const navigate = useNavigate()
  const qc = useQueryClient()

  const query = useQuery({
    queryKey: ['admin-kyc-submission', submissionId],
    queryFn: () => adminApi.getSubmission(submissionId),
    enabled: Number.isFinite(submissionId),
  })

  const submission = query.data?.data ?? null

  const [rejectOpen, setRejectOpen] = useState(false)
  const [rejectMessage, setRejectMessage] = useState('')
  const [needsCorrections, setNeedsCorrections] = useState(true)
  const [revokeOpen, setRevokeOpen] = useState(false)
  const [revokeReason, setRevokeReason] = useState('')
  const [banner, setBanner] = useState<string | null>(null)
  const [topError, setTopError] = useState<string | null>(null)
  const [openingDoc, setOpeningDoc] = useState<string | null>(null)

  async function openDocument(kind: string) {
    setOpeningDoc(kind)
    setTopError(null)
    try {
      const blob = await adminApi.fetchDocument(submissionId, kind)
      const url = URL.createObjectURL(blob)
      const w = window.open(url, '_blank', 'noopener,noreferrer')
      if (w === null) setTopError('Popup blocked. Allow popups for this site to view documents.')
      // Revoke after a delay so the new tab has time to load.
      setTimeout(() => URL.revokeObjectURL(url), 60_000)
    } catch (err) {
      setTopError(err instanceof ApiError ? err.message : 'Could not load document.')
    } finally {
      setOpeningDoc(null)
    }
  }

  const approve = useMutation({
    mutationFn: () => adminApi.approve(submissionId),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['admin-kyc-queue'] })
      qc.setQueryData(['admin-kyc-submission', submissionId], { data: res.data })
      const keysNote = res.keys_issued.length > 0
        ? `Live keys issued (${res.keys_issued.length}). First 12 chars: ${res.keys_issued.map((k) => k.prefix).join(', ')}.`
        : 'Live keys were already present.'
      setBanner(`Approved. ${keysNote}`)
      setTopError(null)
    },
    onError: (err) => setTopError(err instanceof ApiError ? err.message : 'Approval failed.'),
  })

  const reject = useMutation({
    mutationFn: () =>
      adminApi.reject(submissionId, {
        reasons: [{ message: rejectMessage.trim() }],
        needs_corrections: needsCorrections,
      }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['admin-kyc-queue'] })
      qc.invalidateQueries({ queryKey: ['admin-kyc-submission', submissionId] })
      setBanner(`Submission ${needsCorrections ? 'sent back for corrections' : 'rejected'}. Merchant returned to sandbox.`)
      setTopError(null)
      setRejectOpen(false)
      setRejectMessage('')
    },
    onError: (err) => setTopError(err instanceof ApiError ? err.message : 'Rejection failed.'),
  })

  const revoke = useMutation({
    mutationFn: () => adminApi.revokeApproval(submissionId, revokeReason.trim()),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['admin-kyc-queue'] })
      qc.setQueryData(['admin-kyc-submission', submissionId], { data: res.data })
      setBanner('Approval revoked. Merchant moved back to sandbox and live keys revoked.')
      setTopError(null)
      setRevokeOpen(false)
      setRevokeReason('')
    },
    onError: (err) => setTopError(err instanceof ApiError ? err.message : 'Revoking approval failed.'),
  })

  return (
    <AdminLayout>
      <div className="max-w-6xl mx-auto">
        <button
          onClick={() => navigate('/admin/queue')}
          className="text-xs text-ink-500 hover:text-ink-700 mb-2"
        >
          ← Back to queue
        </button>

        <header className="mb-6">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">
            Submission #{submissionId}
          </h1>
          <p className="mt-1 text-sm text-ink-600">
            Verify auto-checks, inspect documents, then approve or request corrections.
          </p>
        </header>

        {banner && <div className="alert-info mb-4">{banner}</div>}
        {topError && <div className="alert-error mb-4">{topError}</div>}

        {query.isLoading && <div className="card p-8 text-center text-ink-500">Loading…</div>}

        {query.isError && (
          <div className="card p-8 text-center text-red-600">Submission not found or access denied.</div>
        )}

        {submission && (
          <div className="space-y-6">
            <section className="card p-6">
              <h2 className="text-sm font-semibold text-ink-900 mb-4">Merchant</h2>
              <dl className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <Row label="Business name" value={submission.merchant?.business_name} />
                <Row label="Merchant type" value={submission.merchant?.type} />
                <Row label="Current status" value={submission.merchant?.status} />
                <Row label="MCC" value={submission.merchant?.industry_mcc} />
                <Row label="Expected volume" value={submission.merchant?.expected_volume_band} />
                <Row label="Support email" value={submission.merchant?.support_email} />
                <Row label="Website" value={submission.merchant?.website} />
              </dl>
            </section>

            <section className="card p-6">
              <h2 className="text-sm font-semibold text-ink-900 mb-4">Identity checks</h2>
              <dl className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                {submission.submission_type === 'sole_prop' ? (
                  <>
                    <Row label="BVN" value={submission.bvn ? <span className="font-mono">{submission.bvn}</span> : null} />
                    <Row
                      label="BVN verified"
                      value={
                        submission.bvn_verified_at ? (
                          <span className="text-green-700">✓ {formatDate(submission.bvn_verified_at)}</span>
                        ) : (
                          <span className="text-red-600">Not verified</span>
                        )
                      }
                    />
                  </>
                ) : (
                  <>
                    <Row label="CAC class" value={submission.cac_class} />
                    <Row label={submission.cac_class === 'BN' ? 'BN number' : 'RC number'} value={submission.rc_number ? <span className="font-mono">{submission.rc_number}</span> : null} />
                    <Row label="TIN" value={submission.tin ? <span className="font-mono">{submission.tin}</span> : null} />
                    <Row
                      label="All BVNs verified"
                      value={
                        submission.bvn_verified_at ? (
                          <span className="text-green-700">✓ {formatDate(submission.bvn_verified_at)}</span>
                        ) : (
                          <span className="text-red-600">Not all verified — check directors below</span>
                        )
                      }
                    />
                  </>
                )}
                <Row label="Submitted" value={formatDate(submission.submitted_at)} />
                <Row label="Status" value={submission.status} />
              </dl>

              {submission.submission_type !== 'sole_prop' && submission.directors && submission.directors.length > 0 && (
                <div className="mt-4">
                  <div className="text-xs uppercase tracking-wider text-ink-500 mb-2">
                    {submission.cac_class === 'BN' ? 'Owners' : 'Directors'}
                  </div>
                  <ul className="space-y-1">
                    {submission.directors.map((d, i) => (
                      <li key={i} className="flex items-center justify-between gap-3 border border-ink-100 rounded-md px-3 py-2 text-sm">
                        <div>
                          <div className="font-medium text-ink-900">{d.name ?? '—'}</div>
                          <div className="text-xs text-ink-500 font-mono">BVN ending {d.bvn_last4 ?? '—'}</div>
                        </div>
                        <div className="text-xs">
                          {d.bvn_verified_at
                            ? <span className="text-green-700">✓ verified</span>
                            : <span className="text-red-600">Not verified</span>}
                        </div>
                      </li>
                    ))}
                  </ul>
                </div>
              )}

              {submission.risk_flags && submission.risk_flags.length > 0 && (
                <div className="mt-4 border-l-4 border-accent-400 bg-accent-50 px-3 py-2 rounded">
                  <div className="text-xs font-semibold text-accent-800 mb-1">Risk flags</div>
                  <ul className="text-xs text-accent-800 list-disc list-inside space-y-0.5">
                    {submission.risk_flags.map((f, i) => (
                      <li key={i}>
                        <span className="font-mono">{f.code}</span>: {f.message}
                      </li>
                    ))}
                  </ul>
                </div>
              )}

              {submission.rejection_reasons && submission.rejection_reasons.length > 0 && (
                <div className="mt-4 border-l-4 border-red-400 bg-red-50 px-3 py-2 rounded">
                  <div className="text-xs font-semibold text-red-800 mb-1">Rejection reasons (previous)</div>
                  <ul className="text-xs text-red-800 list-disc list-inside space-y-0.5">
                    {submission.rejection_reasons.map((r, i) => (
                      <li key={i}>{r.message}</li>
                    ))}
                  </ul>
                </div>
              )}
            </section>

            <section className="card p-6">
              <h2 className="text-sm font-semibold text-ink-900 mb-4">Documents</h2>
              {submission.documents ? (
                <ul className="space-y-2">
                  {Object.entries(submission.documents).map(([kind, doc]) => (
                    <li key={kind} className="flex items-center justify-between gap-3 border border-ink-100 rounded-md px-3 py-2">
                      <div>
                        <div className="text-sm font-medium text-ink-900">{kind.replace('_', ' ')}</div>
                        <div className="text-xs text-ink-500 font-mono break-all">{doc.path}</div>
                      </div>
                      <button
                        onClick={() => openDocument(kind)}
                        disabled={openingDoc === kind}
                        className="text-xs text-brand-700 hover:text-brand-800 whitespace-nowrap disabled:opacity-50"
                      >
                        {openingDoc === kind ? 'Opening…' : 'View →'}
                      </button>
                    </li>
                  ))}
                </ul>
              ) : (
                <div className="text-sm text-ink-500">No documents attached.</div>
              )}
            </section>

            {canAct(submission.status) && (
              <section className="card p-6">
                <h2 className="text-sm font-semibold text-ink-900 mb-4">Decision</h2>
                <div className="flex flex-wrap gap-2">
                  <button
                    onClick={() => approve.mutate()}
                    disabled={approve.isPending || reject.isPending}
                    className="btn-primary px-4 py-2 text-sm"
                  >
                    {approve.isPending ? 'Approving…' : 'Approve & issue live keys'}
                  </button>
                  <button
                    onClick={() => setRejectOpen((v) => !v)}
                    disabled={approve.isPending || reject.isPending}
                    className="btn-ghost px-4 py-2 text-sm"
                  >
                    {rejectOpen ? 'Cancel' : 'Reject / request corrections'}
                  </button>
                </div>

                {rejectOpen && (
                  <div className="mt-4 space-y-3">
                    <label className="block">
                      <span className="label">Reason (shown to merchant)</span>
                      <textarea
                        className="input"
                        rows={3}
                        value={rejectMessage}
                        onChange={(e) => setRejectMessage(e.target.value)}
                        placeholder="e.g. Utility bill is older than 90 days. Please upload one from the last three months."
                      />
                    </label>
                    <label className="flex items-center gap-2 text-sm text-ink-700">
                      <input
                        type="checkbox"
                        checked={needsCorrections}
                        onChange={(e) => setNeedsCorrections(e.target.checked)}
                      />
                      <span>
                        Mark as <strong>needs corrections</strong> (merchant can fix and resubmit); uncheck for hard reject.
                      </span>
                    </label>
                    <button
                      onClick={() => reject.mutate()}
                      disabled={reject.isPending || rejectMessage.trim().length < 3}
                      className="btn-primary px-4 py-2 text-sm"
                    >
                      {reject.isPending ? 'Sending…' : needsCorrections ? 'Send back for corrections' : 'Reject'}
                    </button>
                  </div>
                )}
              </section>
            )}

            {!canAct(submission.status) && submission.status !== 'approved' && (
              <section className="card p-6">
                <h2 className="text-sm font-semibold text-ink-900 mb-2">Resolved</h2>
                <p className="text-sm text-ink-600">
                  This submission is already <strong>{submission.status}</strong>
                  {submission.reviewed_at ? ` (reviewed ${formatDate(submission.reviewed_at)})` : ''}. No further action available.
                </p>
              </section>
            )}

            {submission.status === 'approved' && (
              <section className="card p-6">
                <h2 className="text-sm font-semibold text-ink-900 mb-2">Approved</h2>
                <p className="text-sm text-ink-600">
                  Merchant is live{submission.reviewed_at ? ` (approved ${formatDate(submission.reviewed_at)})` : ''}.
                  Revoking approval moves them back to sandbox and revokes all live API keys.
                </p>
                <div className="mt-4">
                  <button
                    onClick={() => setRevokeOpen((v) => !v)}
                    disabled={revoke.isPending}
                    className="btn-ghost px-4 py-2 text-sm text-red-700 hover:text-red-800"
                  >
                    {revokeOpen ? 'Cancel' : 'Revoke approval'}
                  </button>
                </div>
                {revokeOpen && (
                  <div className="mt-4 space-y-3">
                    <label className="block">
                      <span className="label">Reason (recorded on the submission)</span>
                      <textarea
                        className="input"
                        rows={3}
                        value={revokeReason}
                        onChange={(e) => setRevokeReason(e.target.value)}
                        placeholder="e.g. Compliance flag raised after approval; merchant is being moved back to sandbox pending review."
                      />
                    </label>
                    <div className="text-xs text-red-700">
                      This will revoke all live API keys for this merchant and set their status back to sandbox. They will need a new approval to go live again.
                    </div>
                    <button
                      onClick={() => revoke.mutate()}
                      disabled={revoke.isPending || revokeReason.trim().length < 3}
                      className="btn-primary px-4 py-2 text-sm"
                    >
                      {revoke.isPending ? 'Revoking…' : 'Confirm revoke'}
                    </button>
                  </div>
                )}
              </section>
            )}
          </div>
        )}
      </div>
    </AdminLayout>
  )
}
