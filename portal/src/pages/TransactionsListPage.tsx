import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import StatusPill from '../components/StatusPill'
import { transactionsApi } from '../api/transactions'
import type { Rail, TransactionFilters, TransactionStatus } from '../api/transactions'
import { formatDateTime, formatMoney } from '../lib/format'

type FormState = {
  status: '' | TransactionStatus
  rail: '' | Rail
  reference: string
  customer_email: string
  date_from: string
  date_to: string
}

const EMPTY_FORM: FormState = {
  status: '',
  rail: '',
  reference: '',
  customer_email: '',
  date_from: '',
  date_to: '',
}

function readFiltersFromUrl(params: URLSearchParams): TransactionFilters {
  const out: TransactionFilters = {}
  const status = params.get('status')
  const rail = params.get('rail')
  const reference = params.get('reference')
  const customer_email = params.get('customer_email')
  const date_from = params.get('date_from')
  const date_to = params.get('date_to')
  const page = params.get('page')
  const limit = params.get('limit')

  if (status) out.status = status as TransactionStatus
  if (rail) out.rail = rail as Rail
  if (reference) out.reference = reference
  if (customer_email) out.customer_email = customer_email
  if (date_from) out.date_from = date_from
  if (date_to) out.date_to = date_to
  out.page = page ? Math.max(1, parseInt(page, 10) || 1) : 1
  out.limit = limit ? Math.min(100, Math.max(1, parseInt(limit, 10) || 25)) : 25

  return out
}

function formFromFilters(f: TransactionFilters): FormState {
  return {
    status: (f.status ?? '') as FormState['status'],
    rail: (f.rail ?? '') as FormState['rail'],
    reference: f.reference ?? '',
    customer_email: f.customer_email ?? '',
    date_from: f.date_from ?? '',
    date_to: f.date_to ?? '',
  }
}

function filtersFromForm(f: FormState, page = 1, limit = 25): TransactionFilters {
  const out: TransactionFilters = { page, limit }
  if (f.status) out.status = f.status
  if (f.rail) out.rail = f.rail
  if (f.reference.trim()) out.reference = f.reference.trim()
  if (f.customer_email.trim()) out.customer_email = f.customer_email.trim()
  if (f.date_from) out.date_from = f.date_from
  if (f.date_to) out.date_to = f.date_to
  return out
}

function filtersToParams(f: TransactionFilters): Record<string, string> {
  const out: Record<string, string> = {}
  for (const [k, v] of Object.entries(f)) {
    if (v === undefined || v === null || v === '') continue
    if (k === 'page' && v === 1) continue
    if (k === 'limit' && v === 25) continue
    out[k] = String(v)
  }
  return out
}

export default function TransactionsListPage() {
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const filters = readFiltersFromUrl(params)
  const [form, setForm] = useState<FormState>(formFromFilters(filters))

  // Re-sync form if URL changes externally (e.g. browser back).
  useEffect(() => {
    setForm(formFromFilters(readFiltersFromUrl(params)))
  }, [params])

  const query = useQuery({
    queryKey: ['transactions', filters],
    queryFn: () => transactionsApi.list(filters),
    placeholderData: (prev) => prev,
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setParams(filtersToParams(filtersFromForm(form, 1, filters.limit ?? 25)))
  }

  const onClear = () => {
    setForm(EMPTY_FORM)
    setParams({})
  }

  const goPage = (p: number) => {
    setParams(filtersToParams(filtersFromForm(form, p, filters.limit ?? 25)))
  }

  const list = query.data?.data ?? []
  const meta = query.data?.meta
  const filtersActive =
    !!filters.status ||
    !!filters.rail ||
    !!filters.reference ||
    !!filters.customer_email ||
    !!filters.date_from ||
    !!filters.date_to

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6 flex items-end justify-between gap-4">
          <div>
            <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">Transactions</h1>
            <p className="mt-1 text-sm text-ink-600">
              {meta ? `${meta.total.toLocaleString()} total` : 'Loading…'} ·
              <span className="ml-1.5">Newest first</span>
            </p>
          </div>
        </header>

        {/* Filters */}
        <form onSubmit={onSubmit} className="card p-4 mb-6">
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div className="lg:col-span-2">
              <label className="label" htmlFor="reference">Reference</label>
              <input
                id="reference"
                value={form.reference}
                onChange={(e) => setForm((f) => ({ ...f, reference: e.target.value }))}
                placeholder="Starts with…"
                className="input"
              />
            </div>
            <div className="lg:col-span-2">
              <label className="label" htmlFor="customer_email">Customer email</label>
              <input
                id="customer_email"
                type="email"
                value={form.customer_email}
                onChange={(e) => setForm((f) => ({ ...f, customer_email: e.target.value }))}
                placeholder="customer@example.com"
                className="input"
              />
            </div>
            <div>
              <label className="label" htmlFor="status">Status</label>
              <select
                id="status"
                value={form.status}
                onChange={(e) => setForm((f) => ({ ...f, status: e.target.value as FormState['status'] }))}
                className="input"
              >
                <option value="">Any</option>
                <option value="posted">Posted</option>
                <option value="pending">Pending</option>
                <option value="failed">Failed</option>
                <option value="reversed">Reversed</option>
              </select>
            </div>
            <div>
              <label className="label" htmlFor="rail">Channel</label>
              <select
                id="rail"
                value={form.rail}
                onChange={(e) => setForm((f) => ({ ...f, rail: e.target.value as FormState['rail'] }))}
                className="input"
              >
                <option value="">Any</option>
                <option value="card">Card</option>
                <option value="nip">NIP</option>
                <option value="ussd">USSD</option>
                <option value="qr">QR</option>
                <option value="internal">Internal</option>
              </select>
            </div>
            <div>
              <label className="label" htmlFor="date_from">From</label>
              <input
                id="date_from"
                type="date"
                value={form.date_from}
                onChange={(e) => setForm((f) => ({ ...f, date_from: e.target.value }))}
                className="input"
              />
            </div>
            <div>
              <label className="label" htmlFor="date_to">To</label>
              <input
                id="date_to"
                type="date"
                value={form.date_to}
                onChange={(e) => setForm((f) => ({ ...f, date_to: e.target.value }))}
                className="input"
              />
            </div>
          </div>
          <div className="mt-4 flex items-center gap-2 justify-end">
            {filtersActive && (
              <button type="button" onClick={onClear} className="btn-ghost px-3 py-1.5 text-xs">
                Clear filters
              </button>
            )}
            <button type="submit" className="btn-primary px-4 py-2 text-sm">
              Apply filters
            </button>
          </div>
        </form>

        {/* Table */}
        <div className="card overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-xs uppercase tracking-wider text-ink-500 border-b border-ink-100">
                  <th className="px-4 py-3 font-medium">Reference</th>
                  <th className="px-4 py-3 font-medium">Customer</th>
                  <th className="px-4 py-3 font-medium">Channel</th>
                  <th className="px-4 py-3 font-medium text-right">Amount</th>
                  <th className="px-4 py-3 font-medium">Status</th>
                  <th className="px-4 py-3 font-medium">Date</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {query.isLoading && !query.data && (
                  <tr><td colSpan={6} className="px-4 py-12 text-center text-ink-500">Loading…</td></tr>
                )}
                {query.isError && (
                  <tr><td colSpan={6} className="px-4 py-12 text-center text-red-600">Failed to load. {String(query.error)}</td></tr>
                )}
                {!query.isLoading && list.length === 0 && (
                  <tr>
                    <td colSpan={6} className="px-4 py-16 text-center">
                      <div className="mx-auto h-10 w-10 rounded-full bg-brand-50 text-brand-700 grid place-items-center mb-3">
                        <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
                          <circle cx="11" cy="11" r="8" />
                          <path d="M21 21l-4.3-4.3" />
                        </svg>
                      </div>
                      <p className="text-sm font-medium text-ink-800">No transactions match</p>
                      <p className="text-xs text-ink-500 mt-1">
                        {filtersActive
                          ? 'Try widening your filters or clearing them.'
                          : 'Charges will appear here once you call /v1/transactions/initialize.'}
                      </p>
                    </td>
                  </tr>
                )}
                {list.map((t) => (
                  <tr
                    key={t.reference}
                    className="hover:bg-ink-50 cursor-pointer transition-colors"
                    onClick={() => navigate(`/transactions/${t.reference}`)}
                  >
                    <td className="px-4 py-3 font-mono text-xs text-ink-800">
                      {t.reference.slice(0, 12)}…
                    </td>
                    <td className="px-4 py-3">
                      <div className="text-ink-900">{t.customer.name ?? '—'}</div>
                      <div className="text-xs text-ink-500">{t.customer.email ?? ''}</div>
                    </td>
                    <td className="px-4 py-3 text-ink-700 uppercase text-xs">{t.rail ?? '—'}</td>
                    <td className="px-4 py-3 text-right tabular-nums">
                      <div className="font-medium text-ink-900">{formatMoney(t.gross)}</div>
                      <div className="text-xs text-ink-500">net {formatMoney(t.net)}</div>
                    </td>
                    <td className="px-4 py-3"><StatusPill status={t.status} /></td>
                    <td className="px-4 py-3 text-ink-600 text-xs">{formatDateTime(t.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {meta && meta.last_page > 1 && (
            <div className="flex items-center justify-between px-4 py-3 border-t border-ink-100 text-xs text-ink-600">
              <div>
                Page <span className="font-medium text-ink-900">{meta.page}</span> of{' '}
                <span className="font-medium text-ink-900">{meta.last_page}</span>
              </div>
              <div className="flex items-center gap-1.5">
                <button
                  onClick={() => goPage(Math.max(1, meta.page - 1))}
                  disabled={meta.page <= 1}
                  className="btn-secondary px-3 py-1.5 text-xs"
                >
                  ← Previous
                </button>
                <button
                  onClick={() => goPage(Math.min(meta.last_page, meta.page + 1))}
                  disabled={meta.page >= meta.last_page}
                  className="btn-secondary px-3 py-1.5 text-xs"
                >
                  Next →
                </button>
              </div>
            </div>
          )}
        </div>

        <p className="mt-4 text-xs text-ink-500">
          Need to seed test data?{' '}
          <Link to="/dashboard" className="text-brand-700 hover:underline">Coming soon from the dashboard</Link>
          {' — for now, hit /v1/transactions/initialize from your sandbox keys.'}
        </p>
      </div>
    </DashboardLayout>
  )
}
