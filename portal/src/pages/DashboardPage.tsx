import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../context/AuthContext'
import DashboardLayout from '../components/DashboardLayout'
import { settingsApi } from '../api/settings'
import { kycApi } from '../api/kyc'

function StatCard({
  label,
  value,
  helper,
}: {
  label: string
  value: string
  helper?: string
}) {
  return (
    <div className="card p-5">
      <div className="text-xs uppercase tracking-wider text-ink-500">{label}</div>
      <div className="mt-2 text-2xl font-semibold text-ink-900 tabular-nums">{value}</div>
      {helper && <div className="mt-1 text-xs text-ink-500">{helper}</div>}
    </div>
  )
}

export default function DashboardPage() {
  const { user, merchant } = useAuth()
  const firstName = user?.name?.split(' ')[0] ?? null

  const profileQuery = useQuery({
    queryKey: ['merchant-profile'],
    queryFn: settingsApi.getProfile,
  })
  const submissionsQuery = useQuery({
    queryKey: ['kyc-submissions'],
    queryFn: kycApi.listSubmissions,
    // Profile needs to exist before we care about submissions; keep it simple and always fetch.
  })
  const profile = profileQuery.data?.data ?? null
  const latestSubmission = submissionsQuery.data?.data[0] ?? null

  type Nudge = { title: string; body: string; cta: string; to: string } | null
  const nudge: Nudge = (() => {
    if (profile === null) return null
    if (profile.status !== 'sandbox' && profile.status !== 'under_review') return null
    if (profile.type === 'developer') {
      return {
        title: 'Start KYC to unlock live payments',
        body: 'Pick your business type — sole proprietor, registered company, or platform — to begin compliance verification. Sandbox stays available the whole way.',
        cta: 'Start KYC →',
        to: '/onboarding/type',
      }
    }
    if (profile.business_name === null) {
      return {
        title: 'Add your business details',
        body: 'These fields appear on receipts and drive the compliance review.',
        cta: 'Continue onboarding →',
        to: '/onboarding/profile',
      }
    }
    if (profile.type === 'sole_prop' && latestSubmission === null) {
      return {
        title: 'Submit identity verification',
        body: 'BVN, a government ID, a utility bill, and a selfie. We auto-verify BVN and review docs in about 2 hours.',
        cta: 'Start KYC →',
        to: '/onboarding/kyc',
      }
    }
    if ((profile.type === 'ltd' || profile.type === 'aggregator') && latestSubmission === null) {
      return {
        title: 'Continue your KYC',
        body: 'Confirm your business type and walk through the registered-business KYC — CAC, directors’ BVN, and the document package. BN, LTD, PLC, and LLP are all supported.',
        cta: 'Continue →',
        to: '/onboarding/type',
      }
    }
    if (latestSubmission && (latestSubmission.status === 'pending' || latestSubmission.status === 'under_review')) {
      return {
        title: 'KYC under review',
        body: 'We typically finish sole-prop reviews within 2 hours. Sandbox stays fully available meanwhile.',
        cta: 'View status →',
        to: '/onboarding/kyc',
      }
    }
    if (latestSubmission && (latestSubmission.status === 'rejected' || latestSubmission.status === 'needs_corrections')) {
      return {
        title: 'KYC needs attention',
        body: 'Review the rejection reasons and resubmit.',
        cta: 'Fix and resubmit →',
        to: '/onboarding/kyc',
      }
    }
    return null
  })()

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-8">
          <h1 className="text-2xl md:text-3xl font-semibold text-ink-900 tracking-tight">
            Welcome{firstName ? `, ${firstName}` : ''}.
          </h1>
          <p className="mt-1.5 text-sm text-ink-600">
            You're in <span className="font-medium text-ink-800">sandbox</span> mode.
            Integrate and test freely — no KYC gate until you're ready to go live.
          </p>
        </header>

        {nudge && (
          <div className="card p-6 mb-6 border-brand-300 bg-brand-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div className="flex items-start gap-4">
              <div className="hidden sm:grid shrink-0 h-10 w-10 rounded-full bg-brand-100 text-brand-700 place-items-center">
                <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                  <path d="M9 12l2 2 4-4" />
                  <circle cx="12" cy="12" r="9" />
                </svg>
              </div>
              <div>
                <h2 className="text-base font-semibold text-ink-900">{nudge.title}</h2>
                <p className="mt-1 text-sm text-ink-600">{nudge.body}</p>
              </div>
            </div>
            {nudge.to.startsWith('mailto:') || nudge.to.startsWith('http')
              ? (
                <a
                  href={nudge.to}
                  className="btn-primary px-5 py-2.5 text-sm whitespace-nowrap self-stretch sm:self-auto text-center"
                >
                  {nudge.cta}
                </a>
              )
              : (
                <Link
                  to={nudge.to}
                  className="btn-primary px-5 py-2.5 text-sm whitespace-nowrap self-stretch sm:self-auto text-center"
                >
                  {nudge.cta}
                </Link>
              )
            }
          </div>
        )}

        <section className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
          <StatCard label="Wallet balance" value="₦0.00" helper="Sandbox" />
          <StatCard label="Pending" value="₦0.00" helper="In fraud/hold window" />
          <StatCard label="Transactions today" value="0" helper="Across all rails" />
          <StatCard label="KYC tier" value={merchant?.kyc_tier_current ?? 'tier1'} helper="Upgrade to lift limits" />
        </section>

        <section className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <div className="lg:col-span-2 card p-6">
            <div className="flex items-center justify-between mb-4">
              <h2 className="text-base font-semibold text-ink-900">Recent activity</h2>
              <Link to="/transactions" className="text-xs text-brand-700 hover:text-brand-800 font-medium">
                View all →
              </Link>
            </div>
            <div className="rounded-md border border-dashed border-ink-200 py-14 text-center">
              <div className="mx-auto h-10 w-10 rounded-full bg-brand-50 text-brand-700 grid place-items-center mb-3">
                <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                  <path d="M3 3v18h18" />
                  <path d="M7 15l4-4 4 4 5-5" />
                </svg>
              </div>
              <p className="text-sm font-medium text-ink-800">No transactions yet</p>
              <p className="text-xs text-ink-500 mt-1">
                Initialize your first payment using your sandbox keys to see activity here.
              </p>
              <Link to="/transactions" className="inline-block mt-4 text-xs text-brand-700 hover:text-brand-800 font-medium">
                Go to transactions →
              </Link>
            </div>
          </div>

          <aside className="card p-6">
            <h2 className="text-base font-semibold text-ink-900 mb-1">Next steps</h2>
            <p className="text-xs text-ink-500 mb-4">Three minutes to your first sandbox charge.</p>
            <ol className="space-y-3 text-sm">
              <Step n={1} title="Grab your sandbox keys" body="From the API Keys page (arriving soon — they were shown once at signup)." />
              <Step n={2} title="Call /v1/transactions/initialize" body="Choose rail = card, nip, ussd, or qr." />
              <Step n={3} title="Register a webhook URL" body="Receive charge.success events — coming with the Webhooks module." />
            </ol>
          </aside>
        </section>
      </div>
    </DashboardLayout>
  )
}

function Step({ n, title, body }: { n: number; title: string; body: string }) {
  return (
    <li className="flex gap-3">
      <span className="shrink-0 h-6 w-6 rounded-full bg-brand-700 text-white grid place-items-center text-xs font-semibold">
        {n}
      </span>
      <div>
        <div className="font-medium text-ink-900">{title}</div>
        <div className="text-ink-500 text-xs mt-0.5">{body}</div>
      </div>
    </li>
  )
}
