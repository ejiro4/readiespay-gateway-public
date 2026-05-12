import { useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { settlementsApi } from '../api/settlements'
import type {
  BearerType,
  SettlementAccountDto,
  SplitBreakdown,
  SplitGroupDto,
  SplitGroupInput,
} from '../api/settlements'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatMoney } from '../lib/format'

type EntryForm = {
  subaccount_id: number | ''
  mode: 'percentage' | 'flat'
  value: string
  label: string
}

function emptyEntry(): EntryForm {
  return { subaccount_id: '', mode: 'percentage', value: '', label: '' }
}

function AddAccountForm({
  onCreated,
  disabled,
}: {
  onCreated: () => void
  disabled: boolean
}) {
  const [nuban, setNuban] = useState('')
  const [bankCode, setBankCode] = useState('')
  const [bankName, setBankName] = useState('')
  const [accountName, setAccountName] = useState('')
  const [label, setLabel] = useState('')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: settlementsApi.createAccount,
    onSuccess: () => {
      setNuban('')
      setBankCode('')
      setBankName('')
      setAccountName('')
      setLabel('')
      setFieldErrors({})
      setTopError(null)
      onCreated()
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 403) setTopError('Only owners can add settlement accounts.')
        else setTopError(err.message)
      } else {
        setTopError('Network error.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    mutation.mutate({
      nuban: nuban.trim(),
      bank_code: bankCode.trim(),
      bank_name: bankName.trim() || undefined,
      account_name: accountName.trim() || undefined,
      label: label.trim() || null,
    })
  }

  return (
    <form onSubmit={onSubmit} className="card p-5">
      <div className="flex items-center justify-between mb-4">
        <h3 className="text-sm font-semibold text-ink-900">Add settlement account</h3>
        <span className="text-[10px] uppercase tracking-wider text-accent-700 bg-accent-100 px-1.5 py-0.5 rounded ring-1 ring-accent-200">
          Stubbed — NIBSS pending
        </span>
      </div>

      {topError && <div className="alert-error mb-3">{topError}</div>}

      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label className="label" htmlFor="nuban">NUBAN (10 digits)</label>
          <input
            id="nuban"
            className="input"
            value={nuban}
            onChange={(e) => setNuban(e.target.value.replace(/\D/g, '').slice(0, 10))}
            required
            pattern="\d{10}"
            disabled={disabled}
          />
          {fieldErrors.nuban && <p className="error-text">{fieldErrors.nuban}</p>}
        </div>
        <div>
          <label className="label" htmlFor="bank_code">Bank code</label>
          <input
            id="bank_code"
            className="input"
            value={bankCode}
            onChange={(e) => setBankCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
            required
            disabled={disabled}
            placeholder="057"
          />
          {fieldErrors.bank_code && <p className="error-text">{fieldErrors.bank_code}</p>}
        </div>
        <div>
          <label className="label" htmlFor="bank_name">Bank name (optional)</label>
          <input
            id="bank_name"
            className="input"
            value={bankName}
            onChange={(e) => setBankName(e.target.value)}
            disabled={disabled}
            placeholder="Zenith Bank"
          />
        </div>
        <div>
          <label className="label" htmlFor="account_name">Account name (optional)</label>
          <input
            id="account_name"
            className="input"
            value={accountName}
            onChange={(e) => setAccountName(e.target.value)}
            disabled={disabled}
            placeholder="Acme Ltd"
          />
        </div>
        <div className="sm:col-span-2">
          <label className="label" htmlFor="label">Label (optional)</label>
          <input
            id="label"
            className="input"
            value={label}
            onChange={(e) => setLabel(e.target.value)}
            disabled={disabled}
            placeholder="Main settlement"
          />
        </div>
      </div>

      <div className="mt-4 flex justify-end">
        <button type="submit" disabled={mutation.isPending || disabled} className="btn-primary px-4 py-2 text-sm">
          {mutation.isPending ? 'Adding…' : 'Add account'}
        </button>
      </div>
    </form>
  )
}

function AccountsSection({
  accounts,
  isOwner,
  onDeleted,
}: {
  accounts: SettlementAccountDto[]
  isOwner: boolean
  onDeleted: () => void
}) {
  const [error, setError] = useState<string | null>(null)

  const deleteMutation = useMutation({
    mutationFn: (id: number) => settlementsApi.deleteAccount(id),
    onSuccess: () => {
      setError(null)
      onDeleted()
    },
    onError: (err: unknown) => {
      setError(err instanceof ApiError ? err.message : 'Something went wrong.')
    },
  })

  if (accounts.length === 0) {
    return (
      <div className="card p-8 text-center">
        <p className="text-sm text-ink-700">No settlement accounts yet.</p>
        <p className="text-xs text-ink-500 mt-1">Add one to receive settlement deposits.</p>
      </div>
    )
  }

  return (
    <div className="card overflow-hidden">
      {error && <div className="alert-error m-4">{error}</div>}
      <table className="w-full text-sm">
        <thead>
          <tr className="text-left text-xs uppercase tracking-wider text-ink-500 border-b border-ink-100">
            <th className="px-4 py-3 font-medium">Account</th>
            <th className="px-4 py-3 font-medium">Bank</th>
            <th className="px-4 py-3 font-medium">NUBAN</th>
            <th className="px-4 py-3 font-medium">Default</th>
            <th className="px-4 py-3"></th>
          </tr>
        </thead>
        <tbody className="divide-y divide-ink-100">
          {accounts.map((a) => (
            <tr key={a.id}>
              <td className="px-4 py-3">
                <div className="text-ink-900 font-medium">{a.account_name}</div>
                {a.label && <div className="text-xs text-ink-500">{a.label}</div>}
                {!a.verified_at && (
                  <div className="text-[10px] uppercase tracking-wider text-accent-700 mt-0.5">Unverified</div>
                )}
              </td>
              <td className="px-4 py-3 text-ink-700">
                <div>{a.bank_name ?? 'Bank '+a.bank_code}</div>
                <div className="text-xs text-ink-500 font-mono">{a.bank_code}</div>
              </td>
              <td className="px-4 py-3 font-mono text-xs text-ink-800">{a.nuban}</td>
              <td className="px-4 py-3">
                {a.is_default && (
                  <span className="inline-flex text-[11px] uppercase tracking-wider font-semibold px-2 py-0.5 rounded-full ring-1 bg-brand-100 text-brand-800 ring-brand-200">
                    Default
                  </span>
                )}
              </td>
              <td className="px-4 py-3 text-right">
                {isOwner && (
                  <button
                    onClick={() => deleteMutation.mutate(a.id)}
                    disabled={deleteMutation.isPending}
                    className="text-xs text-red-700 hover:text-red-800"
                  >
                    Remove
                  </button>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function SplitGroupForm({
  accounts,
  onCreated,
  disabled,
}: {
  accounts: SettlementAccountDto[]
  onCreated: () => void
  disabled: boolean
}) {
  const [name, setName] = useState('')
  const [bearer, setBearer] = useState<BearerType>('account')
  const [bearerId, setBearerId] = useState<number | ''>('')
  const [entries, setEntries] = useState<EntryForm[]>([emptyEntry()])
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: (payload: SplitGroupInput) => settlementsApi.createGroup(payload),
    onSuccess: () => {
      setName('')
      setBearer('account')
      setBearerId('')
      setEntries([emptyEntry()])
      setFieldErrors({})
      setTopError(null)
      onCreated()
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) {
          const fe = err.fieldErrors()
          setFieldErrors(fe)
          if (fe.entries) setTopError(fe.entries)
        } else if (err.status === 403) setTopError('Only owners can create split groups.')
        else setTopError(err.message)
      } else setTopError('Network error.')
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    mutation.mutate({
      name: name.trim(),
      bearer_type: bearer,
      bearer_subaccount_id: bearer === 'subaccount' ? (bearerId === '' ? undefined : bearerId) : undefined,
      entries: entries
        .filter((e) => e.subaccount_id !== '')
        .map((e) => ({
          subaccount_id: Number(e.subaccount_id),
          mode: e.mode,
          value: Number(e.value) || 0,
          label: e.label.trim() || null,
        })),
    })
  }

  return (
    <form onSubmit={onSubmit} className="card p-5">
      <h3 className="text-sm font-semibold text-ink-900 mb-4">Create split group</h3>

      {topError && <div className="alert-error mb-3">{topError}</div>}

      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
        <div>
          <label className="label" htmlFor="sg-name">Name</label>
          <input
            id="sg-name"
            className="input"
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
            disabled={disabled}
            placeholder="Marketplace 70/30"
          />
          {fieldErrors.name && <p className="error-text">{fieldErrors.name}</p>}
        </div>
        <div>
          <label className="label" htmlFor="sg-bearer">Fee bearer (COT)</label>
          <select
            id="sg-bearer"
            className="input"
            value={bearer}
            onChange={(e) => setBearer(e.target.value as BearerType)}
            disabled={disabled}
          >
            <option value="account">Merchant (default)</option>
            <option value="subaccount">Specific subaccount</option>
            <option value="all">Prorated across all subaccounts</option>
          </select>
          <p className="help">
            {bearer === 'account' && 'Your residual is reduced by the full fee.'}
            {bearer === 'subaccount' && 'The chosen subaccount absorbs the fee from their share.'}
            {bearer === 'all' && 'Fee prorated across subaccounts by their share of the split sum.'}
          </p>
        </div>
        {bearer === 'subaccount' && (
          <div className="sm:col-span-2">
            <label className="label" htmlFor="sg-bearer-id">Which subaccount bears the fee?</label>
            <select
              id="sg-bearer-id"
              className="input"
              value={bearerId}
              onChange={(e) => setBearerId(e.target.value === '' ? '' : Number(e.target.value))}
              required
              disabled={disabled}
            >
              <option value="">Choose…</option>
              {accounts.map((a) => (
                <option key={a.id} value={a.id}>{a.account_name} · {a.nuban}</option>
              ))}
            </select>
          </div>
        )}
      </div>

      <div className="space-y-2">
        <div className="text-xs uppercase tracking-wider text-ink-500">Entries</div>
        {entries.map((entry, i) => (
          <div key={i} className="grid grid-cols-12 gap-2 items-end">
            <div className="col-span-4">
              <select
                className="input"
                value={entry.subaccount_id}
                onChange={(e) => {
                  const v = e.target.value === '' ? '' : Number(e.target.value)
                  setEntries((list) => list.map((x, idx) => idx === i ? { ...x, subaccount_id: v } : x))
                }}
                disabled={disabled}
              >
                <option value="">Subaccount…</option>
                {accounts.map((a) => (
                  <option key={a.id} value={a.id}>{a.account_name}</option>
                ))}
              </select>
            </div>
            <div className="col-span-3">
              <select
                className="input"
                value={entry.mode}
                onChange={(e) => {
                  const v = e.target.value as 'percentage' | 'flat'
                  setEntries((list) => list.map((x, idx) => idx === i ? { ...x, mode: v } : x))
                }}
                disabled={disabled}
              >
                <option value="percentage">Percentage</option>
                <option value="flat">Flat (kobo)</option>
              </select>
            </div>
            <div className="col-span-3">
              <input
                type="number"
                min={1}
                className="input"
                value={entry.value}
                onChange={(e) => {
                  const v = e.target.value
                  setEntries((list) => list.map((x, idx) => idx === i ? { ...x, value: v } : x))
                }}
                required
                disabled={disabled}
                placeholder={entry.mode === 'percentage' ? '2000 bps = 20%' : 'minor units'}
              />
            </div>
            <div className="col-span-2 flex items-center gap-1">
              <input
                className="input"
                value={entry.label}
                onChange={(e) => {
                  const v = e.target.value
                  setEntries((list) => list.map((x, idx) => idx === i ? { ...x, label: v } : x))
                }}
                disabled={disabled}
                placeholder="Label"
              />
              {entries.length > 1 && (
                <button
                  type="button"
                  onClick={() => setEntries((list) => list.filter((_, idx) => idx !== i))}
                  className="text-xs text-ink-500 hover:text-red-700 shrink-0"
                  disabled={disabled}
                  aria-label="Remove entry"
                >
                  ✕
                </button>
              )}
            </div>
          </div>
        ))}
        <button
          type="button"
          onClick={() => setEntries((list) => [...list, emptyEntry()])}
          className="btn-ghost px-3 py-1.5 text-xs"
          disabled={disabled}
        >
          + Add entry
        </button>
      </div>

      <div className="mt-4 flex justify-end">
        <button type="submit" disabled={mutation.isPending || disabled || accounts.length === 0} className="btn-primary px-4 py-2 text-sm">
          {mutation.isPending ? 'Creating…' : 'Create split group'}
        </button>
      </div>
    </form>
  )
}

function PreviewPanel({ group, accounts }: { group: SplitGroupDto; accounts: SettlementAccountDto[] }) {
  const [amount, setAmount] = useState('100000') // ₦1,000
  const [fee, setFee] = useState('1500') // ₦15
  const [breakdown, setBreakdown] = useState<SplitBreakdown | null>(null)
  const [error, setError] = useState<string | null>(null)

  const accountById = useMemo(() => {
    const m: Record<number, SettlementAccountDto> = {}
    accounts.forEach((a) => (m[a.id] = a))
    return m
  }, [accounts])

  const previewMutation = useMutation({
    mutationFn: () =>
      settlementsApi.preview(group.id, Number(amount) || 0, Number(fee) || 0),
    onSuccess: (res) => {
      setBreakdown(res.data)
      setError(null)
    },
    onError: (err: unknown) => {
      setBreakdown(null)
      setError(err instanceof ApiError ? err.message : 'Preview failed.')
    },
  })

  return (
    <div className="rounded-md border border-ink-200 bg-ink-50 p-4 space-y-3">
      <div className="text-xs uppercase tracking-wider text-ink-500">Preview breakdown</div>
      <div className="flex items-end gap-2 flex-wrap">
        <div>
          <label className="text-xs text-ink-600 block mb-1">Amount (kobo)</label>
          <input
            className="input"
            type="number"
            min={0}
            value={amount}
            onChange={(e) => setAmount(e.target.value)}
            style={{ width: 140 }}
          />
        </div>
        <div>
          <label className="text-xs text-ink-600 block mb-1">Fee (kobo)</label>
          <input
            className="input"
            type="number"
            min={0}
            value={fee}
            onChange={(e) => setFee(e.target.value)}
            style={{ width: 120 }}
          />
        </div>
        <button
          type="button"
          onClick={() => previewMutation.mutate()}
          disabled={previewMutation.isPending}
          className="btn-secondary px-3 py-2 text-sm"
        >
          {previewMutation.isPending ? 'Computing…' : 'Preview'}
        </button>
      </div>

      {error && <div className="alert-error">{error}</div>}

      {breakdown && (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div className="bg-white rounded-md border border-ink-100 p-3">
            <div className="text-xs uppercase tracking-wider text-ink-500 mb-1">Merchant residual</div>
            <div className="font-medium text-ink-900">{formatMoney({ amount_minor: breakdown.merchant.net_minor, currency: 'NGN' })}</div>
            <div className="text-xs text-ink-500 mt-1">
              Gross {formatMoney({ amount_minor: breakdown.merchant.gross_minor, currency: 'NGN' })} ·
              Fee borne {formatMoney({ amount_minor: breakdown.merchant.fee_borne_minor, currency: 'NGN' })}
            </div>
          </div>
          <div className="bg-white rounded-md border border-ink-100 p-3">
            <div className="text-xs uppercase tracking-wider text-ink-500 mb-1">Subaccount payouts total</div>
            <div className="font-medium text-ink-900">{formatMoney({ amount_minor: breakdown.subaccount_payout_minor, currency: 'NGN' })}</div>
            <div className="text-xs text-ink-500 mt-1">Across {breakdown.lines.length} entr{breakdown.lines.length === 1 ? 'y' : 'ies'}</div>
          </div>
          <div className="md:col-span-2 bg-white rounded-md border border-ink-100 overflow-hidden">
            <table className="w-full text-sm">
              <thead className="text-left text-xs uppercase tracking-wider text-ink-500 border-b border-ink-100">
                <tr>
                  <th className="px-3 py-2 font-medium">Recipient</th>
                  <th className="px-3 py-2 font-medium">Rule</th>
                  <th className="px-3 py-2 font-medium text-right">Raw</th>
                  <th className="px-3 py-2 font-medium text-right">Fee borne</th>
                  <th className="px-3 py-2 font-medium text-right">Net</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {breakdown.lines.map((l, i) => {
                  const acc = accountById[l.subaccount_id]
                  return (
                    <tr key={i}>
                      <td className="px-3 py-2">
                        {acc?.account_name ?? `#${l.subaccount_id}`}
                        {l.label && <div className="text-xs text-ink-500">{l.label}</div>}
                      </td>
                      <td className="px-3 py-2 text-xs text-ink-600">
                        {l.mode === 'percentage' ? `${(l.value / 100).toFixed(2)}%` : `₦${(l.value / 100).toLocaleString()}`}
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums">{formatMoney({ amount_minor: l.raw_minor, currency: 'NGN' })}</td>
                      <td className="px-3 py-2 text-right tabular-nums">{l.fee_borne_minor > 0 ? '−' + formatMoney({ amount_minor: l.fee_borne_minor, currency: 'NGN' }) : '—'}</td>
                      <td className="px-3 py-2 text-right tabular-nums font-medium">{formatMoney({ amount_minor: l.net_minor, currency: 'NGN' })}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  )
}

function GroupsSection({
  groups,
  accounts,
  isOwner,
  onDeleted,
}: {
  groups: SplitGroupDto[]
  accounts: SettlementAccountDto[]
  isOwner: boolean
  onDeleted: () => void
}) {
  const [error, setError] = useState<string | null>(null)

  const deleteMutation = useMutation({
    mutationFn: (id: number) => settlementsApi.deleteGroup(id),
    onSuccess: () => {
      setError(null)
      onDeleted()
    },
    onError: (err: unknown) => {
      setError(err instanceof ApiError ? err.message : 'Something went wrong.')
    },
  })

  if (groups.length === 0) {
    return (
      <div className="card p-8 text-center">
        <p className="text-sm text-ink-700">No split groups yet.</p>
        <p className="text-xs text-ink-500 mt-1">
          {accounts.length === 0
            ? 'Add at least one settlement account first.'
            : 'Create one to start routing collections.'}
        </p>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      {error && <div className="alert-error">{error}</div>}
      {groups.map((g) => (
        <div key={g.id} className="card p-5">
          <div className="flex items-center justify-between mb-3 flex-wrap gap-2">
            <div>
              <div className="text-base font-semibold text-ink-900">{g.name}</div>
              <div className="text-xs text-ink-500 mt-0.5">
                Bearer: <span className="font-medium text-ink-700">{g.bearer_type}</span>
                {g.bearer_type === 'subaccount' && g.bearer_subaccount_id !== null && (
                  <> · {accounts.find((a) => a.id === g.bearer_subaccount_id)?.account_name ?? '#' + g.bearer_subaccount_id}</>
                )}
              </div>
            </div>
            {isOwner && (
              <button
                onClick={() => deleteMutation.mutate(g.id)}
                disabled={deleteMutation.isPending}
                className="text-xs text-red-700 hover:text-red-800"
              >
                Delete group
              </button>
            )}
          </div>
          <div className="rounded-md border border-ink-100 overflow-hidden mb-3">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-xs uppercase tracking-wider text-ink-500 border-b border-ink-100">
                  <th className="px-3 py-2 font-medium">Recipient</th>
                  <th className="px-3 py-2 font-medium">Mode</th>
                  <th className="px-3 py-2 font-medium">Value</th>
                  <th className="px-3 py-2 font-medium">Label</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {g.entries.map((e) => {
                  const acc = accounts.find((a) => a.id === e.subaccount_id)
                  return (
                    <tr key={e.id ?? `${e.subaccount_id}-${e.mode}`}>
                      <td className="px-3 py-2">{acc?.account_name ?? `#${e.subaccount_id}`}</td>
                      <td className="px-3 py-2 text-xs">{e.mode}</td>
                      <td className="px-3 py-2 font-mono text-xs">
                        {e.mode === 'percentage' ? `${(e.value / 100).toFixed(2)}%` : `₦${(e.value / 100).toLocaleString()}`}
                      </td>
                      <td className="px-3 py-2 text-xs text-ink-600">{e.label ?? '—'}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
          <PreviewPanel group={g} accounts={accounts} />
        </div>
      ))}
    </div>
  )
}

export default function SettlementsPage() {
  const { user } = useAuth()
  const qc = useQueryClient()
  const isOwner = user?.role === 'owner'

  const accountsQuery = useQuery({
    queryKey: ['settlement-accounts'],
    queryFn: settlementsApi.listAccounts,
  })
  const groupsQuery = useQuery({
    queryKey: ['split-groups'],
    queryFn: settlementsApi.listGroups,
  })

  const accounts = accountsQuery.data?.data ?? []
  const groups = groupsQuery.data?.data ?? []

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6">
          <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">Settlements &amp; splits</h1>
          <p className="mt-1 text-sm text-ink-600">
            Configure where collection money lands and how it's divided across recipients.
          </p>
        </header>

        <section className="mb-10">
          <h2 className="text-lg font-semibold text-ink-900 mb-3">Settlement accounts</h2>
          {accountsQuery.isLoading ? (
            <div className="card p-8 text-center text-ink-500">Loading…</div>
          ) : (
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
              <AccountsSection
                accounts={accounts}
                isOwner={isOwner}
                onDeleted={() => qc.invalidateQueries({ queryKey: ['settlement-accounts'] })}
              />
              {isOwner && (
                <AddAccountForm
                  disabled={!isOwner}
                  onCreated={() => qc.invalidateQueries({ queryKey: ['settlement-accounts'] })}
                />
              )}
            </div>
          )}
        </section>

        <section>
          <h2 className="text-lg font-semibold text-ink-900 mb-3">Split groups</h2>
          {groupsQuery.isLoading ? (
            <div className="card p-8 text-center text-ink-500">Loading…</div>
          ) : (
            <div className="grid grid-cols-1 gap-6">
              <GroupsSection
                groups={groups}
                accounts={accounts}
                isOwner={isOwner}
                onDeleted={() => qc.invalidateQueries({ queryKey: ['split-groups'] })}
              />
              {isOwner && (
                <SplitGroupForm
                  accounts={accounts}
                  disabled={accounts.length === 0}
                  onCreated={() => qc.invalidateQueries({ queryKey: ['split-groups'] })}
                />
              )}
            </div>
          )}
        </section>
      </div>
    </DashboardLayout>
  )
}
