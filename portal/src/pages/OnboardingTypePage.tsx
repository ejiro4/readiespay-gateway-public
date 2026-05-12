import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { settingsApi } from '../api/settings'
import type { SelfServiceMerchantType } from '../api/settings'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'

type Choice = {
  type: SelfServiceMerchantType | 'mda'
  title: string
  subtitle: string
  detail: string
  cta: string
}

const CHOICES: Choice[] = [
  {
    type: 'developer',
    title: 'Just exploring the API',
    subtitle: 'Sandbox only',
    detail: 'Build and test against our sandbox keys. You can promote to a live account any time.',
    cta: 'Stay in sandbox',
  },
  {
    type: 'sole_prop',
    title: 'Solo business',
    subtitle: 'Sole proprietor',
    detail: 'Live payments after BVN verification and a settlement NUBAN linked to your name.',
    cta: 'Continue',
  },
  {
    type: 'ltd',
    title: 'Registered business',
    subtitle: 'BN, LTD, PLC, LLP',
    detail: 'Business Name (BN) or limited company. Requires CAC certificate, owners’ / directors’ BVN, utility, and a 6-month bank statement. MEMART required for LTD/PLC/LLP only.',
    cta: 'Continue',
  },
  {
    type: 'aggregator',
    title: 'Platform / aggregator',
    subtitle: 'Sub-merchants',
    detail: 'You onboard merchants of your own. Needs LTD KYC plus a platform agreement.',
    cta: 'Continue',
  },
  {
    type: 'mda',
    title: 'Government / MDA',
    subtitle: 'Revenue collection',
    detail: 'We provision these manually. Reach support to start a gazette-backed account.',
    cta: 'Request setup',
  },
]

export default function OnboardingTypePage() {
  const navigate = useNavigate()
  const qc = useQueryClient()
  const { user, merchant: sessionMerchant } = useAuth()
  const isOwner = user?.role === 'owner'

  const profileQuery = useQuery({
    queryKey: ['merchant-profile'],
    queryFn: settingsApi.getProfile,
  })
  const profile = profileQuery.data?.data ?? null
  const currentType = profile?.type ?? sessionMerchant?.type ?? 'developer'
  const locked = profile !== null && profile.status !== 'sandbox'

  const [topError, setTopError] = useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: (type: SelfServiceMerchantType) => settingsApi.updateProfile({ type }),
    onSuccess: (res, type) => {
      qc.setQueryData(['merchant-profile'], res)
      if (type === 'developer') {
        navigate('/dashboard')
      } else {
        navigate('/onboarding/profile')
      }
    },
    onError: (err: unknown) => {
      if (err instanceof ApiError) {
        setTopError(err.message || 'Could not save. Try again.')
      } else {
        setTopError('Network error. Try again.')
      }
    },
  })

  const pick = (type: Choice['type']) => {
    setTopError(null)
    if (type === 'mda') {
      window.location.href = 'mailto:support@readiespay.com?subject=MDA%20onboarding'
      return
    }
    mutation.mutate(type)
  }

  if (locked) {
    return (
      <DashboardLayout>
        <div className="max-w-6xl mx-auto">
          <div className="card p-8 text-center max-w-2xl mx-auto">
            <div className="mx-auto h-12 w-12 rounded-full bg-brand-50 text-brand-700 grid place-items-center mb-4">
              <svg className="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                <rect x="4" y="11" width="16" height="9" rx="2" />
                <path d="M8 11V7a4 4 0 018 0v4" />
              </svg>
            </div>
            <h1 className="text-xl font-semibold text-ink-900 tracking-tight">
              Business type is locked
            </h1>
            <p className="mt-2 text-sm text-ink-600 max-w-md mx-auto">
              Your account left sandbox on{' '}
              {profile?.live_activation_requested_at
                ? new Date(profile.live_activation_requested_at).toLocaleDateString(undefined, {
                    year: 'numeric', month: 'short', day: 'numeric',
                  })
                : 'submission'}
              {profile?.type ? ` as ${formatType(profile.type)}` : ''}. Type can only be changed
              while in sandbox. Contact{' '}
              <a className="text-brand-700 hover:underline" href="mailto:support@readiespay.com">
                support@readiespay.com
              </a>{' '}
              if this needs to change.
            </p>
            <button
              onClick={() => navigate('/dashboard')}
              className="btn-primary mt-6 px-5 py-2 text-sm"
            >
              Back to dashboard
            </button>
          </div>
        </div>
      </DashboardLayout>
    )
  }

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-8">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">
            What best describes you?
          </h1>
          <p className="mt-1 text-sm text-ink-600">
            This sets the KYC branch you’ll walk before we issue live keys. You can change it
            later while you’re still in sandbox.
          </p>
        </header>

        {!isOwner && (
          <div className="alert-warn mb-4">
            Only owners can set the business type.
          </div>
        )}

        {topError && <div className="alert-error mb-4">{topError}</div>}

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {CHOICES.map((c) => {
            const isCurrent = c.type === currentType
            const disabled = !isOwner || mutation.isPending
            return (
              <button
                key={c.type}
                onClick={() => pick(c.type)}
                disabled={disabled}
                className={`card p-6 text-left transition ${
                  disabled ? 'opacity-70' : 'hover:border-brand-500 hover:shadow-sm'
                } ${isCurrent ? 'border-brand-600 ring-1 ring-brand-200' : ''}`}
              >
                <div className="flex items-center justify-between">
                  <h2 className="text-base font-semibold text-ink-900">{c.title}</h2>
                  {isCurrent && (
                    <span className="text-xs font-medium text-brand-700">Current</span>
                  )}
                </div>
                <p className="mt-0.5 text-xs uppercase tracking-wider text-ink-500">
                  {c.subtitle}
                </p>
                <p className="mt-3 text-sm text-ink-600 leading-relaxed">{c.detail}</p>
                <p className="mt-4 text-sm font-medium text-brand-700">
                  {mutation.isPending && mutation.variables === c.type ? 'Saving…' : c.cta} →
                </p>
              </button>
            )
          })}
        </div>

        <div className="mt-8 text-sm text-ink-500">
          Already know your business details?{' '}
          <button
            className="text-brand-700 hover:underline"
            onClick={() => navigate('/dashboard')}
          >
            Skip for now
          </button>
        </div>
      </div>
    </DashboardLayout>
  )
}

function formatType(type: string): string {
  switch (type) {
    case 'developer': return 'a developer / sandbox account'
    case 'sole_prop': return 'a sole proprietor'
    case 'ltd': return 'a registered business'
    case 'aggregator': return 'a platform / aggregator'
    case 'mda': return 'a government / MDA'
    case 'bank': return 'a bank partner'
    default: return type
  }
}
