import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import AdminLayout from '../../components/AdminLayout'
import { adminApi } from '../../api/admin'
import type { AdminKycSubmissionDto } from '../../api/admin'
import { formatDate } from '../../lib/format'

const FILTERS: Array<{ label: string; value: string | undefined }> = [
  { label: 'Open', value: undefined },
  { label: 'Pending', value: 'pending' },
  { label: 'Under review', value: 'under_review' },
  { label: 'Needs corrections', value: 'needs_corrections' },
  { label: 'Approved', value: 'approved' },
  { label: 'Rejected', value: 'rejected' },
]

function StatusPill({ status }: { status: AdminKycSubmissionDto['status'] }) {
  const className =
    status === 'approved'
      ? 'bg-brand-50 text-brand-800 ring-brand-200'
      : status === 'rejected' || status === 'needs_corrections'
        ? 'bg-red-50 text-red-700 ring-red-200'
        : 'bg-accent-50 text-accent-800 ring-accent-200'
  return (
    <span className={'inline-flex items-center text-[10px] uppercase tracking-wider font-semibold px-2 py-0.5 rounded-full ring-1 ' + className}>
      {status.replace('_', ' ')}
    </span>
  )
}

export default function AdminQueuePage() {
  const [filter, setFilter] = useState<string | undefined>(undefined)

  const query = useQuery({
    queryKey: ['admin-kyc-queue', filter ?? 'open'],
    queryFn: () => adminApi.listSubmissions(filter),
  })

  const rows = query.data?.data ?? []

  return (
    <AdminLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">KYC queue</h1>
          <p className="mt-1 text-sm text-ink-600">
            Review merchant KYC submissions. Approve issues live keys; reject routes the merchant back to sandbox.
          </p>
        </header>

        <div className="flex flex-wrap gap-2 mb-4">
          {FILTERS.map((f) => {
            const active = filter === f.value
            return (
              <button
                key={f.label}
                onClick={() => setFilter(f.value)}
                className={
                  'px-3 py-1.5 text-xs rounded-full border transition-colors ' +
                  (active
                    ? 'bg-brand-700 text-white border-brand-700'
                    : 'bg-white text-ink-700 border-ink-200 hover:bg-ink-50')
                }
              >
                {f.label}
              </button>
            )
          })}
        </div>

        {query.isLoading && (
          <div className="card p-8 text-center text-ink-500">Loading…</div>
        )}

        {query.isError && (
          <div className="card p-8 text-center text-red-600">Failed to load queue.</div>
        )}

        {!query.isLoading && !query.isError && rows.length === 0 && (
          <div className="card p-8 text-center text-ink-500">
            Nothing here. Queue is clean.
          </div>
        )}

        {rows.length > 0 && (
          <div className="card overflow-hidden">
            <table className="min-w-full divide-y divide-ink-100 text-sm">
              <thead className="bg-ink-50/50">
                <tr>
                  <th className="text-left text-xs uppercase tracking-wider text-ink-500 font-medium px-4 py-3">Merchant</th>
                  <th className="text-left text-xs uppercase tracking-wider text-ink-500 font-medium px-4 py-3">Type</th>
                  <th className="text-left text-xs uppercase tracking-wider text-ink-500 font-medium px-4 py-3">Status</th>
                  <th className="text-left text-xs uppercase tracking-wider text-ink-500 font-medium px-4 py-3">Risk flags</th>
                  <th className="text-left text-xs uppercase tracking-wider text-ink-500 font-medium px-4 py-3">Submitted</th>
                  <th className="px-4 py-3" />
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {rows.map((row) => (
                  <tr key={row.id} className="hover:bg-ink-50/40">
                    <td className="px-4 py-3">
                      <div className="font-medium text-ink-900">
                        {row.merchant?.business_name ?? `Merchant #${row.merchant?.id ?? '?'}`}
                      </div>
                      <div className="text-xs text-ink-500">
                        MCC {row.merchant?.industry_mcc ?? '—'} · {row.merchant?.expected_volume_band ?? '—'}
                      </div>
                    </td>
                    <td className="px-4 py-3 text-ink-700">{row.submission_type}</td>
                    <td className="px-4 py-3">
                      <StatusPill status={row.status} />
                    </td>
                    <td className="px-4 py-3 text-xs text-ink-600">
                      {row.risk_flags && row.risk_flags.length > 0
                        ? row.risk_flags.map((f) => f.code).join(', ')
                        : <span className="text-ink-400">none</span>}
                    </td>
                    <td className="px-4 py-3 text-xs text-ink-600 whitespace-nowrap">
                      {formatDate(row.submitted_at)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Link to={`/admin/queue/${row.id}`} className="text-brand-700 hover:text-brand-800 text-xs font-medium">
                        Review →
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </AdminLayout>
  )
}
