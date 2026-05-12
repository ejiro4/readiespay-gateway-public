import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { settingsApi } from '../api/settings'
import type { MerchantProfileDto, VolumeBand } from '../api/settings'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'

const VOLUME_LABELS: Record<VolumeBand, string> = {
  lt_5m: 'Under ₦5M / month',
  '5m_50m': '₦5M – ₦50M / month',
  '50m_500m': '₦50M – ₦500M / month',
  gt_500m: 'Over ₦500M / month',
}

type FormState = {
  business_name: string
  industry_mcc: string
  website: string
  support_email: string
  support_phone: string
  expected_volume_band: '' | VolumeBand
}

function emptyForm(): FormState {
  return {
    business_name: '',
    industry_mcc: '',
    website: '',
    support_email: '',
    support_phone: '',
    expected_volume_band: '',
  }
}

function fromProfile(p: MerchantProfileDto): FormState {
  return {
    business_name: p.business_name ?? '',
    industry_mcc: p.industry_mcc ?? '',
    website: p.website ?? '',
    support_email: p.support_email ?? '',
    support_phone: p.support_phone ?? '',
    expected_volume_band: (p.expected_volume_band ?? '') as FormState['expected_volume_band'],
  }
}

export default function OnboardingProfilePage() {
  const navigate = useNavigate()
  const qc = useQueryClient()
  const { user } = useAuth()
  const isOwner = user?.role === 'owner'

  const query = useQuery({
    queryKey: ['merchant-profile'],
    queryFn: settingsApi.getProfile,
  })
  const profile = query.data?.data ?? null

  const [form, setForm] = useState<FormState>(emptyForm())
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  useEffect(() => {
    if (profile) setForm(fromProfile(profile))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [profile?.id])

  // If the user landed here but never picked a non-developer type, send them back to pick first.
  useEffect(() => {
    if (profile && profile.type === 'developer') {
      navigate('/onboarding/type', { replace: true })
    }
  }, [profile, navigate])

  const mutation = useMutation({
    mutationFn: settingsApi.updateProfile,
    onSuccess: (res) => {
      qc.setQueryData(['merchant-profile'], res)
      const t = res.data.type
      const next =
        t === 'sole_prop' ? '/onboarding/kyc'
        : t === 'ltd' || t === 'aggregator' ? '/onboarding/kyc-ltd'
        : '/dashboard'
      navigate(next)
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 403) setTopError('Only owners can update the profile.')
        else setTopError(err.message || 'Something went wrong.')
      } else {
        setTopError('Network error. Try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    mutation.mutate({
      business_name: form.business_name.trim() || null,
      industry_mcc: form.industry_mcc.trim() || null,
      website: form.website.trim() || null,
      support_email: form.support_email.trim() || null,
      support_phone: form.support_phone.trim() || null,
      expected_volume_band: form.expected_volume_band || null,
    })
  }

  const canSubmit = isOwner && form.business_name.trim().length > 0

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto"><div className="max-w-2xl mx-auto">
        <header className="mb-6">
          <p className="text-xs uppercase tracking-wider text-brand-700 font-medium">
            Step 2 of 2
          </p>
          <h1 className="mt-1 text-2xl font-semibold text-ink-900 tracking-tight">
            Tell us about your business
          </h1>
          <p className="mt-1 text-sm text-ink-600">
            These details appear on receipts, customer emails, and the compliance review.
            You can refine them later in Settings.
          </p>
        </header>

        {!isOwner && (
          <div className="alert-warn mb-4">
            Only owners can complete onboarding.
          </div>
        )}

        {query.isLoading && <div className="card p-8 text-center text-ink-500">Loading…</div>}

        {query.isError && (
          <div className="card p-8 text-center text-red-600">Failed to load profile.</div>
        )}

        {profile && (
          <form onSubmit={onSubmit} className="card p-6">
            {topError && <div className="alert-error mb-4">{topError}</div>}

            <div className="space-y-4">
              <div>
                <label className="label" htmlFor="o-biz">Business name</label>
                <input
                  id="o-biz"
                  className="input"
                  value={form.business_name}
                  onChange={(e) => setForm((f) => ({ ...f, business_name: e.target.value }))}
                  disabled={!isOwner || mutation.isPending}
                  required
                  autoFocus
                />
                <p className="help">
                  {profile.type === 'ltd'
                    ? 'The name registered with CAC.'
                    : 'The trading name your customers will see.'}
                </p>
                {fieldErrors.business_name && <p className="error-text">{fieldErrors.business_name}</p>}
              </div>

              <div>
                  <label className="label" htmlFor="o-band">Expected monthly volume</label>
                  <select
                    id="o-band"
                    className="input"
                    value={form.expected_volume_band}
                    onChange={(e) =>
                      setForm((f) => ({
                        ...f,
                        expected_volume_band: e.target.value as FormState['expected_volume_band'],
                      }))
                    }
                    disabled={!isOwner || mutation.isPending}
                  >
                    <option value="">—</option>
                    {(Object.keys(VOLUME_LABELS) as VolumeBand[]).map((band) => (
                      <option key={band} value={band}>{VOLUME_LABELS[band]}</option>
                    ))}
                  </select>
                  {fieldErrors.expected_volume_band && (
                    <p className="error-text">{fieldErrors.expected_volume_band}</p>
                  )}
                </div>

              <div>
                <label className="label" htmlFor="o-web">Website</label>
                <input
                  id="o-web"
                  type="url"
                  className="input"
                  value={form.website}
                  onChange={(e) => setForm((f) => ({ ...f, website: e.target.value }))}
                  disabled={!isOwner || mutation.isPending}
                  placeholder="https://yourbusiness.ng"
                />
                <p className="help">Must be HTTPS.</p>
                {fieldErrors.website && <p className="error-text">{fieldErrors.website}</p>}
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="label" htmlFor="o-email">Support email</label>
                  <input
                    id="o-email"
                    type="email"
                    className="input"
                    value={form.support_email}
                    onChange={(e) => setForm((f) => ({ ...f, support_email: e.target.value }))}
                    disabled={!isOwner || mutation.isPending}
                    placeholder="help@yourbusiness.ng"
                  />
                  {fieldErrors.support_email && <p className="error-text">{fieldErrors.support_email}</p>}
                </div>

                <div>
                  <label className="label" htmlFor="o-phone">Support phone</label>
                  <input
                    id="o-phone"
                    className="input"
                    value={form.support_phone}
                    onChange={(e) => setForm((f) => ({ ...f, support_phone: e.target.value }))}
                    disabled={!isOwner || mutation.isPending}
                    placeholder="+2348031234567"
                  />
                  <p className="help">E.164 format.</p>
                  {fieldErrors.support_phone && <p className="error-text">{fieldErrors.support_phone}</p>}
                </div>
              </div>
            </div>

            <div className="mt-6 flex items-center justify-between gap-2">
              <button
                type="button"
                onClick={() => navigate('/onboarding/type')}
                className="btn-ghost px-3 py-2 text-sm"
                disabled={mutation.isPending}
              >
                ← Back
              </button>
              <button
                type="submit"
                disabled={!canSubmit || mutation.isPending}
                className="btn-primary px-4 py-2 text-sm"
              >
                {mutation.isPending ? 'Saving…' : 'Save and continue'}
              </button>
            </div>

            <p className="mt-4 text-xs text-ink-500">
              Next up after onboarding: KYC documents and settlement bank linking. Sandbox
              keys already work — you can keep building while you finish this.
            </p>
          </form>
        )}
        </div>
      </div>
    </DashboardLayout>
  )
}
