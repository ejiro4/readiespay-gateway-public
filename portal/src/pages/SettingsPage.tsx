import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { settingsApi } from '../api/settings'
import type { MerchantProfileDto, VolumeBand } from '../api/settings'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatDate } from '../lib/format'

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

function ReadOnlyCard({ profile }: { profile: MerchantProfileDto }) {
  return (
    <section className="card p-6">
      <div className="flex items-center justify-between mb-4">
        <h2 className="text-sm font-semibold text-ink-900">Account info</h2>
        <span className="text-xs text-ink-500">Read-only</span>
      </div>
      <dl className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
        <div>
          <dt className="text-xs uppercase tracking-wider text-ink-500">Merchant ID</dt>
          <dd className="mt-1 text-ink-900 font-mono">#{profile.id}</dd>
        </div>
        <div>
          <dt className="text-xs uppercase tracking-wider text-ink-500">Type</dt>
          <dd className="mt-1 text-ink-900 font-mono">{profile.type}</dd>
        </div>
        <div>
          <dt className="text-xs uppercase tracking-wider text-ink-500">Status</dt>
          <dd className="mt-1 text-ink-900 font-mono">{profile.status}</dd>
        </div>
        <div>
          <dt className="text-xs uppercase tracking-wider text-ink-500">KYC tier</dt>
          <dd className="mt-1 text-ink-900 font-mono">{profile.kyc_tier_current}</dd>
        </div>
        <div>
          <dt className="text-xs uppercase tracking-wider text-ink-500">Live activation</dt>
          <dd className="mt-1 text-ink-900">
            {profile.live_activation_requested_at
              ? `Requested ${formatDate(profile.live_activation_requested_at)}`
              : 'Not requested'}
          </dd>
        </div>
        <div>
          <dt className="text-xs uppercase tracking-wider text-ink-500">Created</dt>
          <dd className="mt-1 text-ink-900">{formatDate(profile.created_at)}</dd>
        </div>
      </dl>
      <p className="mt-4 text-xs text-ink-500">
        Type and status move via the activation flow on the API keys page.
      </p>
    </section>
  )
}

export default function SettingsPage() {
  const { user } = useAuth()
  const qc = useQueryClient()
  const isOwner = user?.role === 'owner'

  const query = useQuery({
    queryKey: ['merchant-profile'],
    queryFn: settingsApi.getProfile,
  })

  const profile = query.data?.data ?? null

  const [form, setForm] = useState<FormState>(emptyForm())
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)
  const [banner, setBanner] = useState<string | null>(null)

  // Seed form once, when profile first arrives.
  useEffect(() => {
    if (profile) setForm(fromProfile(profile))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [profile?.id])

  const mutation = useMutation({
    mutationFn: settingsApi.updateProfile,
    onSuccess: (res) => {
      setForm(fromProfile(res.data))
      setFieldErrors({})
      setTopError(null)
      setBanner('Profile saved.')
      setTimeout(() => setBanner(null), 3500)
      qc.invalidateQueries({ queryKey: ['merchant-profile'] })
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
    // Send empty strings as null so clearing a field actually clears it server-side.
    mutation.mutate({
      business_name: form.business_name.trim() || null,
      industry_mcc: form.industry_mcc.trim() || null,
      website: form.website.trim() || null,
      support_email: form.support_email.trim() || null,
      support_phone: form.support_phone.trim() || null,
      expected_volume_band: form.expected_volume_band || null,
    })
  }

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">Settings</h1>
          <p className="mt-1 text-sm text-ink-600">
            Your business profile — the fields that appear on receipts, emails, and support.
          </p>
        </header>

        {banner && <div className="alert-info mb-4">{banner}</div>}

        {!isOwner && (
          <div className="alert-warn mb-4">
            Only owners can edit the profile. You can still see current values below.
          </div>
        )}

        {query.isLoading && <div className="card p-8 text-center text-ink-500">Loading…</div>}

        {query.isError && (
          <div className="card p-8 text-center text-red-600">Failed to load profile.</div>
        )}

        {profile && (
          <div className="space-y-6">
            <form onSubmit={onSubmit} className="card p-6">
              <h2 className="text-sm font-semibold text-ink-900 mb-4">Business profile</h2>

              {topError && <div className="alert-error mb-4">{topError}</div>}

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="sm:col-span-2">
                  <label className="label" htmlFor="s-biz">Business name</label>
                  <input
                    id="s-biz"
                    className="input"
                    value={form.business_name}
                    onChange={(e) => setForm((f) => ({ ...f, business_name: e.target.value }))}
                    disabled={!isOwner}
                  />
                  {fieldErrors.business_name && <p className="error-text">{fieldErrors.business_name}</p>}
                </div>

                <div>
                  <label className="label" htmlFor="s-band">Expected monthly volume</label>
                  <select
                    id="s-band"
                    className="input"
                    value={form.expected_volume_band}
                    onChange={(e) =>
                      setForm((f) => ({ ...f, expected_volume_band: e.target.value as FormState['expected_volume_band'] }))
                    }
                    disabled={!isOwner}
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

                <div className="sm:col-span-2">
                  <label className="label" htmlFor="s-web">Website</label>
                  <input
                    id="s-web"
                    type="url"
                    className="input"
                    value={form.website}
                    onChange={(e) => setForm((f) => ({ ...f, website: e.target.value }))}
                    disabled={!isOwner}
                    placeholder="https://yourbusiness.ng"
                  />
                  <p className="help">Must be HTTPS.</p>
                  {fieldErrors.website && <p className="error-text">{fieldErrors.website}</p>}
                </div>

                <div>
                  <label className="label" htmlFor="s-email">Support email</label>
                  <input
                    id="s-email"
                    type="email"
                    className="input"
                    value={form.support_email}
                    onChange={(e) => setForm((f) => ({ ...f, support_email: e.target.value }))}
                    disabled={!isOwner}
                    placeholder="help@yourbusiness.ng"
                  />
                  {fieldErrors.support_email && <p className="error-text">{fieldErrors.support_email}</p>}
                </div>

                <div>
                  <label className="label" htmlFor="s-phone">Support phone</label>
                  <input
                    id="s-phone"
                    className="input"
                    value={form.support_phone}
                    onChange={(e) => setForm((f) => ({ ...f, support_phone: e.target.value }))}
                    disabled={!isOwner}
                    placeholder="+2348031234567"
                  />
                  <p className="help">E.164 format.</p>
                  {fieldErrors.support_phone && <p className="error-text">{fieldErrors.support_phone}</p>}
                </div>
              </div>

              {isOwner && (
                <div className="mt-6 flex items-center justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => setForm(fromProfile(profile))}
                    className="btn-ghost px-3 py-2 text-sm"
                    disabled={mutation.isPending}
                  >
                    Reset
                  </button>
                  <button
                    type="submit"
                    disabled={mutation.isPending}
                    className="btn-primary px-4 py-2 text-sm"
                  >
                    {mutation.isPending ? 'Saving…' : 'Save profile'}
                  </button>
                </div>
              )}
            </form>

            <ReadOnlyCard profile={profile} />
          </div>
        )}
      </div>
    </DashboardLayout>
  )
}
