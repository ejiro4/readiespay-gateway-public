import { useEffect, useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { settingsApi } from '../api/settings'
import { kycApi } from '../api/kyc'
import type { CacClass, KycDocumentDto, KycDocumentKind, KycSubmissionDto } from '../api/kyc'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatDate } from '../lib/format'

type LtdSlotKind = Extract<
  KycDocumentKind,
  'cac_certificate' | 'memart' | 'bank_statement' | 'utility_bill' | 'platform_agreement'
>

const SLOT_LABELS: Record<LtdSlotKind, { title: string; hint: string }> = {
  cac_certificate: {
    title: 'CAC certificate',
    hint: 'Certificate of incorporation (LTD/PLC/LLP) or business name certificate (BN). PDF/JPG/PNG up to 8 MB.',
  },
  memart: {
    title: 'MEMART',
    hint: 'Memorandum and Articles of Association. Required for LTD, PLC, and LLP only.',
  },
  bank_statement: {
    title: '6-month bank statement',
    hint: 'Most recent six months for the business operating account.',
  },
  utility_bill: {
    title: 'Proof of business address',
    hint: 'Utility bill or tenancy agreement issued in the last 90 days.',
  },
  platform_agreement: {
    title: 'Signed platform agreement',
    hint: 'Our aggregator MSA, signed by an authorised director. Email support@readiespay.com if you need a fresh copy.',
  },
}

const CAC_CLASS_LABELS: Record<CacClass, string> = {
  BN: 'Business Name (BN)',
  LTD: 'Limited Company (LTD)',
  PLC: 'Public Limited Company (PLC)',
  LLP: 'Limited Liability Partnership (LLP)',
}

type UploadState =
  | { status: 'empty' }
  | { status: 'uploading'; filename: string }
  | { status: 'done'; doc: KycDocumentDto }
  | { status: 'error'; message: string }

type Director = { name: string; bvn: string }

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
          : 'Under review. Compliance will reach out if anything is missing.'

  return (
    <div className={`${tone} mb-4`}>
      <div className="font-medium">{title}</div>
      <div className="text-xs mt-1 opacity-80">
        Submitted {formatDate(submission.submitted_at)} · CAC ending {submission.rc_number?.slice(-4) ?? '—'}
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

export default function OnboardingKycLtdPage() {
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
    } else if (profile.type === 'sole_prop') {
      navigate('/onboarding/kyc', { replace: true })
    } else if (profile.type !== 'ltd' && profile.type !== 'aggregator') {
      navigate('/dashboard', { replace: true })
    }
  }, [profile, navigate])

  const [cacClass, setCacClass] = useState<CacClass>('LTD')
  const [cacNumber, setCacNumber] = useState('')
  const [tin, setTin] = useState('')
  const [directors, setDirectors] = useState<Director[]>([{ name: '', bvn: '' }])
  const [uploads, setUploads] = useState<Record<LtdSlotKind, UploadState>>({
    cac_certificate: { status: 'empty' },
    memart: { status: 'empty' },
    bank_statement: { status: 'empty' },
    utility_bill: { status: 'empty' },
    platform_agreement: { status: 'empty' },
  })
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const isAggregator = profile?.type === 'aggregator'
  const memartRequired = cacClass !== 'BN'

  const handleFile = async (kind: LtdSlotKind, file: File) => {
    setUploads((u) => ({ ...u, [kind]: { status: 'uploading', filename: file.name } }))
    try {
      const res = await kycApi.uploadDocument(kind, file)
      setUploads((u) => ({ ...u, [kind]: { status: 'done', doc: res.data } }))
    } catch (err) {
      const message = err instanceof ApiError ? err.message : 'Upload failed. Try again.'
      setUploads((u) => ({ ...u, [kind]: { status: 'error', message } }))
    }
  }

  const onFileChange = (kind: LtdSlotKind) => (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]
    if (file) handleFile(kind, file)
  }

  const updateDirector = (index: number, field: keyof Director, value: string) => {
    setDirectors((arr) =>
      arr.map((d, i) =>
        i === index
          ? { ...d, [field]: field === 'bvn' ? value.replace(/\D/g, '').slice(0, 11) : value }
          : d,
      ),
    )
  }

  const addDirector = () => {
    if (directors.length >= 10) return
    setDirectors((arr) => [...arr, { name: '', bvn: '' }])
  }

  const removeDirector = (index: number) => {
    if (directors.length <= 1) return
    setDirectors((arr) => arr.filter((_, i) => i !== index))
  }

  const requiredSlots: LtdSlotKind[] = [
    'cac_certificate',
    ...(memartRequired ? (['memart'] as const) : []),
    'bank_statement',
    'utility_bill',
    ...(isAggregator ? (['platform_agreement'] as const) : []),
  ]
  const allUploaded = requiredSlots.every((k) => uploads[k].status === 'done')
  const directorsValid =
    directors.length >= 1 &&
    directors.every((d) => d.name.trim().length >= 2 && /^[0-9]{11}$/.test(d.bvn))
  const cacNumberValid = /^[0-9]{1,12}$/.test(cacNumber)
  const tinValid = tin === '' || /^[0-9]{8,15}$/.test(tin)

  const submitMutation = useMutation({
    mutationFn: kycApi.submitLtd,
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
    if (!canSubmit) return
    const cac = uploads.cac_certificate
    const bank = uploads.bank_statement
    const util = uploads.utility_bill
    const memart = uploads.memart
    const platform = uploads.platform_agreement
    if (cac.status !== 'done' || bank.status !== 'done' || util.status !== 'done') return
    if (memartRequired && memart.status !== 'done') return
    if (isAggregator && platform.status !== 'done') return

    submitMutation.mutate({
      cac_class: cacClass,
      cac_number: cacNumber,
      tin: tin.trim() === '' ? null : tin.trim(),
      directors: directors.map((d) => ({ name: d.name.trim(), bvn: d.bvn })),
      documents: {
        cac_certificate: { document_id: cac.doc.document_id, path: cac.doc.path },
        ...(memartRequired && memart.status === 'done'
          ? { memart: { document_id: memart.doc.document_id, path: memart.doc.path } }
          : {}),
        bank_statement: { document_id: bank.doc.document_id, path: bank.doc.path },
        utility_bill: { document_id: util.doc.document_id, path: util.doc.path },
        ...(isAggregator && platform.status === 'done'
          ? { platform_agreement: { document_id: platform.doc.document_id, path: platform.doc.path } }
          : {}),
      },
    })
  }

  const canSubmit =
    isOwner &&
    !hasOpenSubmission &&
    cacNumberValid &&
    tinValid &&
    directorsValid &&
    allUploaded

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto"><div className="max-w-3xl mx-auto">
        <header className="mb-6">
          <div className="flex items-start justify-between gap-3 flex-wrap">
            <div>
              <p className="text-xs uppercase tracking-wider text-brand-700 font-medium">Identity verification</p>
              <h1 className="mt-1 text-2xl font-semibold text-ink-900 tracking-tight">
                {isAggregator ? 'Platform / aggregator KYC' : 'Registered business KYC'}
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
            {isAggregator
              ? 'Aggregators provide the registered-business package plus a signed platform agreement. Compliance reviews submissions within one business day.'
              : 'CAC verification, directors’ BVN, and the registered-business document package. Compliance reviews submissions within one business day.'}
          </p>
        </header>

        {latest && <StatusBanner submission={latest} />}

        {!isOwner && <div className="alert-warn mb-4">Only owners can submit KYC.</div>}

        <form onSubmit={onSubmit} className="card p-6 space-y-6">
          {topError && <div className="alert-error">{topError}</div>}

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="label" htmlFor="ltd-class">Registration class</label>
              <select
                id="ltd-class"
                className="input"
                value={cacClass}
                onChange={(e) => setCacClass(e.target.value as CacClass)}
                disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
              >
                {(Object.keys(CAC_CLASS_LABELS) as CacClass[]).map((k) => (
                  <option key={k} value={k}>{CAC_CLASS_LABELS[k]}</option>
                ))}
              </select>
              <p className="help">
                {cacClass === 'BN'
                  ? 'BN registrations skip MEMART; one owner BVN is enough.'
                  : 'LTD/PLC/LLP requires MEMART and at least one director BVN.'}
              </p>
              {fieldErrors.cac_class && <p className="error-text">{fieldErrors.cac_class}</p>}
            </div>

            <div>
              <label className="label" htmlFor="ltd-number">
                {cacClass === 'BN' ? 'BN number' : 'RC number'}
              </label>
              <input
                id="ltd-number"
                className="input"
                inputMode="numeric"
                autoComplete="off"
                value={cacNumber}
                onChange={(e) => setCacNumber(e.target.value.replace(/\D/g, '').slice(0, 12))}
                disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
                placeholder={cacClass === 'BN' ? 'e.g. 12345678' : 'e.g. 1234567'}
              />
              <p className="help">CAC registration number, digits only.</p>
              {fieldErrors.cac_number && <p className="error-text">{fieldErrors.cac_number}</p>}
            </div>
          </div>

          <div>
            <label className="label" htmlFor="ltd-tin">
              TIN <span className="text-ink-400 text-xs">(optional)</span>
            </label>
            <input
              id="ltd-tin"
              className="input"
              inputMode="numeric"
              autoComplete="off"
              value={tin}
              onChange={(e) => setTin(e.target.value.replace(/\D/g, '').slice(0, 15))}
              disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
              placeholder="8-15 digits"
            />
            <p className="help">Tax Identification Number (FIRS). Required at promotion to live in a future release.</p>
            {fieldErrors.tin && <p className="error-text">{fieldErrors.tin}</p>}
          </div>

          <div>
            <div className="flex items-center justify-between mb-2">
              <div>
                <div className="text-sm font-medium text-ink-900">
                  {cacClass === 'BN' ? 'Owner' : 'Directors'}
                </div>
                <div className="text-xs text-ink-500">
                  {cacClass === 'BN'
                    ? 'BN merchants list the registered owner. Add partners if applicable.'
                    : 'List every signatory director. Each BVN is verified inline.'}
                </div>
              </div>
              <button
                type="button"
                onClick={addDirector}
                className="btn-ghost px-3 py-1.5 text-xs"
                disabled={!isOwner || hasOpenSubmission || directors.length >= 10}
              >
                + Add {cacClass === 'BN' ? 'partner' : 'director'}
              </button>
            </div>
            <div className="space-y-2">
              {directors.map((d, i) => (
                <div key={i} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-start">
                  <div className="sm:col-span-5">
                    <input
                      className="input"
                      value={d.name}
                      onChange={(e) => updateDirector(i, 'name', e.target.value)}
                      disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
                      placeholder="Full name"
                    />
                  </div>
                  <div className="sm:col-span-6">
                    <input
                      className="input"
                      inputMode="numeric"
                      autoComplete="off"
                      value={d.bvn}
                      onChange={(e) => updateDirector(i, 'bvn', e.target.value)}
                      disabled={!isOwner || hasOpenSubmission || submitMutation.isPending}
                      placeholder="BVN (11 digits)"
                    />
                  </div>
                  <div className="sm:col-span-1 flex sm:justify-end">
                    {directors.length > 1 && (
                      <button
                        type="button"
                        onClick={() => removeDirector(i)}
                        className="text-xs text-red-600 hover:underline px-2 py-2"
                        disabled={!isOwner || hasOpenSubmission}
                        aria-label={`Remove ${cacClass === 'BN' ? 'partner' : 'director'} ${i + 1}`}
                      >
                        Remove
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
            {fieldErrors['directors'] && (
              <p className="error-text mt-2">{fieldErrors['directors']}</p>
            )}
          </div>

          <div className="space-y-3">
            {requiredSlots.map((kind) => {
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
                    {slot.status === 'empty' && <span className="text-ink-500">No file chosen.</span>}
                    {slot.status === 'uploading' && (
                      <span className="text-ink-600">Uploading {slot.filename}…</span>
                    )}
                    {slot.status === 'done' && (
                      <span className="text-green-700">
                        ✓ {slot.doc.filename} ({Math.round(slot.doc.size / 1024)} KB)
                      </span>
                    )}
                    {slot.status === 'error' && <span className="text-red-600">{slot.message}</span>}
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
