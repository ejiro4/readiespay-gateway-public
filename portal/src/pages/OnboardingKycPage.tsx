import { useEffect, useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { settingsApi } from '../api/settings'
import { kycApi } from '../api/kyc'
import type { KycDocumentDto, KycDocumentKind, KycSubmissionDto } from '../api/kyc'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatDate } from '../lib/format'

type UploadSlotKind = Extract<KycDocumentKind, 'government_id' | 'utility_bill' | 'selfie'>

const SLOT_LABELS: Record<UploadSlotKind, { title: string; hint: string }> = {
  government_id: {
    title: 'Government ID',
    hint: 'NIN slip, international passport, or driver’s license. JPG/PNG/PDF up to 8 MB.',
  },
  utility_bill: {
    title: 'Proof of address',
    hint: 'Utility bill (electricity, water) issued in the last 90 days.',
  },
  selfie: {
    title: 'Selfie (liveness)',
    hint: 'A clear photo of yourself holding the government ID.',
  },
}

type UploadState =
  | { status: 'empty' }
  | { status: 'uploading'; filename: string }
  | { status: 'done'; doc: KycDocumentDto }
  | { status: 'error'; message: string }

type UploadsState = Record<UploadSlotKind, UploadState>

const INITIAL_UPLOADS: UploadsState = {
  government_id: { status: 'empty' },
  utility_bill: { status: 'empty' },
  selfie: { status: 'empty' },
}

function StatusBanner({ submission }: { submission: KycSubmissionDto }) {
  const tone =
    submission.status === 'approved'
      ? 'alert-info'
      : submission.status === 'rejected' || submission.status === 'needs_corrections'
        ? 'alert-error'
        : 'alert-warn'

  const title =
    submission.status === 'approved'
      ? 'Approved — live keys will be issued shortly.'
      : submission.status === 'rejected'
        ? 'Rejected. Review the reasons below, fix, and resubmit.'
        : submission.status === 'needs_corrections'
          ? 'We need a correction before we can approve this.'
          : 'Under review. Typical turnaround is 2 hours for sole proprietors.'

  return (
    <div className={`${tone} mb-4`}>
      <div className="font-medium">{title}</div>
      <div className="text-xs mt-1 opacity-80">
        Submitted {formatDate(submission.submitted_at)} · BVN ending {submission.bvn_last4 ?? '—'}
      </div>
      {submission.risk_flags && submission.risk_flags.length > 0 && (
        <ul className="text-xs mt-2 list-disc list-inside">
          {submission.risk_flags.map((f, i) => (
            <li key={i}>{f.message}</li>
          ))}
        </ul>
      )}
      {submission.rejection_reasons && submission.rejection_reasons.length > 0 && (
        <ul className="text-xs mt-2 list-disc list-inside">
          {submission.rejection_reasons.map((r, i) => (
            <li key={i}>{r.message}</li>
          ))}
        </ul>
      )}
    </div>
  )
}

export default function OnboardingKycPage() {
  const navigate = useNavigate()
  const qc = useQueryClient()
  const { user } = useAuth()
  const isOwner = user?.role === 'owner'

  const profileQuery = useQuery({ queryKey: ['merchant-profile'], queryFn: settingsApi.getProfile })
  const submissionsQuery = useQuery({ queryKey: ['kyc-submissions'], queryFn: kycApi.listSubmissions })

  const profile = profileQuery.data?.data ?? null
  const submissions = submissionsQuery.data?.data ?? []
  const latest = submissions[0] ?? null
  const hasOpenSubmission =
    latest !== null && (latest.status === 'pending' || latest.status === 'under_review')

  useEffect(() => {
    if (!profile) return
    if (profile.type === 'developer') {
      navigate('/onboarding/type', { replace: true })
    } else if (!profile.business_name) {
      navigate('/onboarding/profile', { replace: true })
    } else if (profile.type !== 'sole_prop') {
      // LTD / aggregator flows land later; push them back to dashboard for now.
      navigate('/dashboard', { replace: true })
    }
  }, [profile, navigate])

  const [bvn, setBvn] = useState('')
  const [uploads, setUploads] = useState<UploadsState>(INITIAL_UPLOADS)
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const handleFile = async (kind: UploadSlotKind, file: File) => {
    setUploads((u) => ({ ...u, [kind]: { status: 'uploading', filename: file.name } }))
    try {
      const res = await kycApi.uploadDocument(kind, file)
      setUploads((u) => ({ ...u, [kind]: { status: 'done', doc: res.data } }))
    } catch (err) {
      const message = err instanceof ApiError ? err.message : 'Upload failed. Try again.'
      setUploads((u) => ({ ...u, [kind]: { status: 'error', message } }))
    }
  }

  const onFileChange = (kind: UploadSlotKind) => (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]
    if (file) handleFile(kind, file)
  }

  const allUploaded =
    uploads.government_id.status === 'done' &&
    uploads.utility_bill.status === 'done' &&
    uploads.selfie.status === 'done'

  const submitMutation = useMutation({
    mutationFn: kycApi.submit,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['kyc-submissions'] })
      qc.invalidateQueries({ queryKey: ['merchant-profile'] })
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 403) setTopError('Only owners can submit KYC.')
        else setTopError(err.message || 'Could not submit. Try again.')
      } else {
        setTopError('Network error. Try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    if (!allUploaded) return
    const g = uploads.government_id
    const u = uploads.utility_bill
    const s = uploads.selfie
    if (g.status !== 'done' || u.status !== 'done' || s.status !== 'done') return
    submitMutation.mutate({
      bvn,
      documents: {
        government_id: { document_id: g.doc.document_id, path: g.doc.path },
        utility_bill: { document_id: u.doc.document_id, path: u.doc.path },
        selfie: { document_id: s.doc.document_id, path: s.doc.path },
      },
    })
  }

  const canSubmit = isOwner && !hasOpenSubmission && /^[0-9]{11}$/.test(bvn) && allUploaded

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto"><div className="max-w-2xl mx-auto">
        <header className="mb-6">
          <div className="flex items-start justify-between gap-3 flex-wrap">
            <div>
              <p className="text-xs uppercase tracking-wider text-brand-700 font-medium">Identity verification</p>
              <h1 className="mt-1 text-2xl font-semibold text-ink-900 tracking-tight">
                Sole proprietor KYC
              </h1>
            </div>
            {!hasOpenSubmission && (
              <Link
                to="/onboarding/type"
                className="text-xs text-ink-500 hover:text-ink-800 underline whitespace-nowrap mt-1"
              >
                Wrong type? Change it →
              </Link>
            )}
          </div>
          <p className="mt-1 text-sm text-ink-600">
            Your BVN verifies automatically via NIBSS. Documents are reviewed by our compliance team.
          </p>
        </header>

        {latest && <StatusBanner submission={latest} />}

        {!isOwner && <div className="alert-warn mb-4">Only owners can submit KYC.</div>}

        <form onSubmit={onSubmit} className="card p-6 space-y-5">
          {topError && <div className="alert-error">{topError}</div>}

          <div>
            <label className="label" htmlFor="bvn">BVN</label>
            <input
              id="bvn"
              className="input"
              inputMode="numeric"
              autoComplete="off"
              value={bvn}
              onChange={(e) => setBvn(e.target.value.replace(/\D/g, '').slice(0, 11))}
              disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
              placeholder="11 digits"
            />
            <p className="help">We verify your BVN against the name on your account in real time.</p>
            {fieldErrors.bvn && <p className="error-text">{fieldErrors.bvn}</p>}
          </div>

          <div className="space-y-3">
            {(Object.keys(SLOT_LABELS) as UploadSlotKind[]).map((kind) => {
              const slot = uploads[kind]
              const label = SLOT_LABELS[kind]
              return (
                <div key={kind} className="border border-ink-100 rounded-md p-4">
                  <div className="flex items-start justify-between gap-3">
                    <div>
                      <div className="text-sm font-medium text-ink-900">{label.title}</div>
                      <div className="text-xs text-ink-500 mt-0.5">{label.hint}</div>
                    </div>
                    <label
                      className={`btn-ghost px-3 py-1.5 text-xs cursor-pointer whitespace-nowrap ${
                        !isOwner || hasOpenSubmission ? 'opacity-60 pointer-events-none' : ''
                      }`}
                    >
                      {slot.status === 'done' ? 'Replace' : 'Choose file'}
                      <input
                        type="file"
                        className="sr-only"
                        accept="image/jpeg,image/png,image/webp,application/pdf"
                        onChange={onFileChange(kind)}
                        disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
                      />
                    </label>
                  </div>
                  <div className="mt-2 text-xs">
                    {slot.status === 'empty' && (
                      <span className="text-ink-500">No file chosen.</span>
                    )}
                    {slot.status === 'uploading' && (
                      <span className="text-ink-600">Uploading {slot.filename}…</span>
                    )}
                    {slot.status === 'done' && (
                      <span className="text-green-700">
                        ✓ {slot.doc.filename} ({Math.round(slot.doc.size / 1024)} KB)
                      </span>
                    )}
                    {slot.status === 'error' && (
                      <span className="text-red-600">{slot.message}</span>
                    )}
                  </div>
                </div>
              )
            })}
          </div>

          <div className="flex items-center justify-between gap-2 pt-2">
            <button
              type="button"
              onClick={() => navigate('/dashboard')}
              className="btn-ghost px-3 py-2 text-sm"
              disabled={submitMutation.isPending}
            >
              Save for later
            </button>
            <button
              type="submit"
              className="btn-primary px-4 py-2 text-sm"
              disabled={!canSubmit || submitMutation.isPending}
            >
              {submitMutation.isPending ? 'Submitting…' : 'Submit for review'}
            </button>
          </div>

          {hasOpenSubmission && (
            <p className="text-xs text-ink-500">
              You already have a submission under review. You can resubmit once it’s resolved.
            </p>
          )}
        </form>
        </div>
      </div>
    </DashboardLayout>
  )
}
