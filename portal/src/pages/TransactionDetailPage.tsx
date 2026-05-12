import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import StatusPill from '../components/StatusPill'
import { transactionsApi } from '../api/transactions'
import { formatDateTime, formatMoney } from '../lib/format'

function CopyRef({ value }: { value: string }) {
  return (
    <button
      type="button"
      onClick={() => navigator.clipboard?.writeText(value).catch(() => {})}
      className="inline-flex items-center gap-1 font-mono text-xs text-ink-600 hover:text-ink-900"
      title="Copy reference"
    >
      <svg className="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
        <rect x="9" y="9" width="13" height="13" rx="2" />
        <path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1" />
      </svg>
      {value}
    </button>
  )
}

function KV({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-xs uppercase tracking-wider text-ink-500">{label}</dt>
      <dd className="mt-1 text-sm text-ink-900">{children}</dd>
    </div>
  )
}

export default function TransactionDetailPage() {
  const { reference = '' } = useParams<{ reference: string }>()

  const query = useQuery({
    queryKey: ['transaction', reference],
    queryFn: () => transactionsApi.get(reference),
    enabled: reference.length > 0,
  })

  const tx = query.data?.data

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <div className="mb-6">
          <Link to="/transactions" className="text-sm text-ink-600 hover:text-ink-900">
            ← Back to transactions
          </Link>
        </div>

        {query.isLoading && (
          <div className="card p-10 text-center text-ink-500">Loading…</div>
        )}

        {query.isError && (
          <div className="card p-10 text-center">
            <p className="text-red-600 font-medium">Couldn't load this transaction.</p>
            <p className="text-xs text-ink-500 mt-1">{String(query.error)}</p>
          </div>
        )}

        {tx && (
          <>
            {/* Header */}
            <div className="card p-6 mb-6">
              <div className="flex items-start justify-between gap-4 flex-wrap">
                <div>
                  <div className="flex items-center gap-3 mb-1.5">
                    <span className="text-xs uppercase tracking-wider text-ink-500">{tx.type}</span>
                    <StatusPill status={tx.status} />
                  </div>
                  <div className="text-3xl font-semibold text-ink-900 tabular-nums">
                    {formatMoney(tx.gross)}
                  </div>
                  <div className="mt-2">
                    <CopyRef value={tx.reference} />
                  </div>
                </div>
                <div className="text-right">
                  <div className="text-xs text-ink-500">Rail</div>
                  <div className="text-sm font-medium text-ink-800 uppercase">{tx.rail ?? '—'}</div>
                </div>
              </div>
            </div>

            {/* Money breakdown */}
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
              <div className="card p-4">
                <div className="text-xs uppercase tracking-wider text-ink-500">Gross</div>
                <div className="mt-1 text-lg font-semibold text-ink-900 tabular-nums">{formatMoney(tx.gross)}</div>
              </div>
              <div className="card p-4">
                <div className="text-xs uppercase tracking-wider text-ink-500">Fee</div>
                <div className="mt-1 text-lg font-semibold text-ink-900 tabular-nums">−{formatMoney(tx.fee)}</div>
              </div>
              <div className="card p-4 bg-brand-50/40 border-brand-100">
                <div className="text-xs uppercase tracking-wider text-brand-700">Net to merchant</div>
                <div className="mt-1 text-lg font-semibold text-brand-900 tabular-nums">{formatMoney(tx.net)}</div>
              </div>
            </div>

            {/* Details */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <section className="card p-6">
                <h2 className="text-sm font-semibold text-ink-900 mb-4">Customer</h2>
                <dl className="space-y-4">
                  <KV label="Name">{tx.customer.name ?? '—'}</KV>
                  <KV label="Email">
                    {tx.customer.email ? (
                      <a href={`mailto:${tx.customer.email}`} className="text-brand-700 hover:underline">
                        {tx.customer.email}
                      </a>
                    ) : '—'}
                  </KV>
                  <KV label="Phone">{tx.customer.phone ?? '—'}</KV>
                </dl>
              </section>

              <section className="card p-6">
                <h2 className="text-sm font-semibold text-ink-900 mb-4">Timeline</h2>
                <dl className="space-y-4">
                  <KV label="Created">{formatDateTime(tx.created_at)}</KV>
                  <KV label="Posted">{tx.posted_at ? formatDateTime(tx.posted_at) : '—'}</KV>
                  <KV label="Reversed">{tx.reversed_at ? formatDateTime(tx.reversed_at) : '—'}</KV>
                  {tx.narration && <KV label="Narration">{tx.narration}</KV>}
                  {tx.external_reference && (
                    <KV label="External reference">
                      <span className="font-mono text-xs">{tx.external_reference}</span>
                    </KV>
                  )}
                </dl>
              </section>

              {tx.metadata && Object.keys(tx.metadata).length > 0 && (
                <section className="card p-6 md:col-span-2">
                  <h2 className="text-sm font-semibold text-ink-900 mb-4">Metadata</h2>
                  <pre className="text-xs bg-ink-50 rounded-md p-3 text-ink-800 overflow-x-auto">
{JSON.stringify(tx.metadata, null, 2)}
                  </pre>
                </section>
              )}
            </div>
          </>
        )}
      </div>
    </DashboardLayout>
  )
}
