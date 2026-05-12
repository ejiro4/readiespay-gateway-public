import { useState } from 'react'
import type { FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import DashboardLayout from '../components/DashboardLayout'
import { teamApi } from '../api/team'
import type { MerchantUserDto, Role } from '../api/team'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import { formatDate } from '../lib/format'

const ROLE_LABELS: Record<Role, string> = {
  owner: 'Owner',
  developer: 'Developer',
  support: 'Support',
  viewer: 'Viewer',
}

const ROLE_DESCRIPTIONS: Record<Role, string> = {
  owner: 'Full control, including team management',
  developer: 'Build and debug — all read + most write access',
  support: 'Read-only view of transactions and events',
  viewer: 'Read-only — narrowest access',
}

function RolePill({ role }: { role: Role }) {
  const styles: Record<Role, string> = {
    owner: 'bg-brand-100 text-brand-800 ring-brand-200',
    developer: 'bg-ink-100 text-ink-800 ring-ink-200',
    support: 'bg-accent-100 text-accent-700 ring-accent-200',
    viewer: 'bg-ink-50 text-ink-600 ring-ink-200',
  }
  return (
    <span className={`inline-flex text-[11px] uppercase tracking-wider font-semibold px-2 py-0.5 rounded-full ring-1 ${styles[role]}`}>
      {ROLE_LABELS[role]}
    </span>
  )
}

function InviteModal({
  onClose,
  onSuccess,
}: {
  onClose: () => void
  onSuccess: (user: MerchantUserDto) => void
}) {
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [role, setRole] = useState<Role>('developer')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: teamApi.invite,
    onSuccess: (data) => {
      onSuccess(data.data)
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 403) setTopError('Only owners can invite team members.')
        else setTopError(err.message || 'Something went wrong.')
      } else {
        setTopError('Network error. Check your connection and try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setFieldErrors({})
    setTopError(null)
    mutation.mutate({ name, email, role })
  }

  return (
    <div className="fixed inset-0 z-30 flex items-center justify-center px-4 bg-ink-900/30 backdrop-blur-sm" onClick={onClose}>
      <div className="card w-full max-w-md p-6" onClick={(e) => e.stopPropagation()}>
        <div className="mb-5">
          <h2 className="text-lg font-semibold text-ink-900">Invite a team member</h2>
          <p className="text-xs text-ink-500 mt-1">
            They'll get an email to set their own password and sign in.
          </p>
        </div>

        {topError && <div className="alert-error mb-4">{topError}</div>}

        <form onSubmit={onSubmit} className="space-y-4">
          <div>
            <label className="label" htmlFor="invite-name">Full name</label>
            <input
              id="invite-name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="input"
              required
              placeholder="Devon Developer"
            />
            {fieldErrors.name && <p className="error-text">{fieldErrors.name}</p>}
          </div>

          <div>
            <label className="label" htmlFor="invite-email">Email</label>
            <input
              id="invite-email"
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="input"
              required
              placeholder="devon@company.ng"
            />
            {fieldErrors.email && <p className="error-text">{fieldErrors.email}</p>}
          </div>

          <div>
            <label className="label" htmlFor="invite-role">Role</label>
            <select
              id="invite-role"
              value={role}
              onChange={(e) => setRole(e.target.value as Role)}
              className="input"
            >
              <option value="owner">Owner</option>
              <option value="developer">Developer</option>
              <option value="support">Support</option>
              <option value="viewer">Viewer</option>
            </select>
            <p className="help">{ROLE_DESCRIPTIONS[role]}</p>
            {fieldErrors.role && <p className="error-text">{fieldErrors.role}</p>}
          </div>

          <div className="flex items-center justify-end gap-2 pt-2">
            <button type="button" onClick={onClose} className="btn-ghost px-3 py-2 text-sm">
              Cancel
            </button>
            <button type="submit" disabled={mutation.isPending} className="btn-primary px-4 py-2 text-sm">
              {mutation.isPending ? 'Sending invite…' : 'Send invite'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

function DisableDialog({
  user,
  onClose,
  onConfirm,
  pending,
  error,
}: {
  user: MerchantUserDto
  onClose: () => void
  onConfirm: () => void
  pending: boolean
  error: string | null
}) {
  return (
    <div className="fixed inset-0 z-30 flex items-center justify-center px-4 bg-ink-900/30 backdrop-blur-sm" onClick={onClose}>
      <div className="card w-full max-w-md p-6" onClick={(e) => e.stopPropagation()}>
        <h2 className="text-lg font-semibold text-ink-900 mb-2">Disable this user?</h2>
        <p className="text-sm text-ink-600 mb-4">
          <span className="font-medium text-ink-900">{user.name ?? user.email}</span> will be signed
          out immediately and won't be able to log in again. Their audit trail stays intact.
        </p>
        {error && <div className="alert-error mb-4">{error}</div>}
        <div className="flex items-center justify-end gap-2">
          <button onClick={onClose} className="btn-ghost px-3 py-2 text-sm">Cancel</button>
          <button
            onClick={onConfirm}
            disabled={pending}
            className="btn-primary bg-red-600 hover:bg-red-700 active:bg-red-800 text-white px-4 py-2 text-sm"
          >
            {pending ? 'Disabling…' : 'Disable user'}
          </button>
        </div>
      </div>
    </div>
  )
}

export default function TeamPage() {
  const { user } = useAuth()
  const qc = useQueryClient()
  const [inviteOpen, setInviteOpen] = useState(false)
  const [banner, setBanner] = useState<string | null>(null)
  const [confirming, setConfirming] = useState<MerchantUserDto | null>(null)
  const [disableError, setDisableError] = useState<string | null>(null)

  const query = useQuery({
    queryKey: ['team'],
    queryFn: teamApi.list,
  })

  const disableMutation = useMutation({
    mutationFn: (id: number) => teamApi.disable(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['team'] })
      setConfirming(null)
      setDisableError(null)
      setBanner('User disabled.')
      setTimeout(() => setBanner(null), 3000)
    },
    onError: (err: unknown) => {
      if (err instanceof ApiError) setDisableError(err.message)
      else setDisableError('Something went wrong.')
    },
  })

  const members = query.data?.data ?? []
  const isOwner = user?.role === 'owner'

  return (
    <DashboardLayout>
      <div className="max-w-6xl mx-auto">
        <header className="mb-6 flex items-end justify-between gap-4 flex-wrap">
          <div>
            <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">Team</h1>
            <p className="mt-1 text-sm text-ink-600">
              {query.isLoading ? 'Loading…' : `${members.length} ${members.length === 1 ? 'member' : 'members'}`}
            </p>
          </div>
          {isOwner && (
            <button
              onClick={() => setInviteOpen(true)}
              className="btn-primary px-4 py-2 text-sm"
            >
              + Invite user
            </button>
          )}
        </header>

        {banner && <div className="alert-info mb-4">{banner}</div>}

        {!isOwner && (
          <div className="alert-warn mb-4">
            Only owners can invite or disable team members. You can view the list below.
          </div>
        )}

        <div className="card overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-xs uppercase tracking-wider text-ink-500 border-b border-ink-100">
                  <th className="px-4 py-3 font-medium">Name</th>
                  <th className="px-4 py-3 font-medium">Email</th>
                  <th className="px-4 py-3 font-medium">Role</th>
                  <th className="px-4 py-3 font-medium">Joined</th>
                  <th className="px-4 py-3 font-medium text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {query.isLoading && (
                  <tr><td colSpan={5} className="px-4 py-12 text-center text-ink-500">Loading…</td></tr>
                )}
                {query.isError && (
                  <tr><td colSpan={5} className="px-4 py-12 text-center text-red-600">Failed to load team.</td></tr>
                )}
                {members.map((m) => {
                  const isSelf = user?.id === m.id
                  const disabled = m.disabled_at !== null
                  return (
                    <tr key={m.id} className={disabled ? 'opacity-60' : ''}>
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <span className="h-7 w-7 rounded-full bg-ink-200 text-ink-700 grid place-items-center text-xs font-semibold">
                            {(m.name || m.email).slice(0, 1).toUpperCase()}
                          </span>
                          <div>
                            <div className="text-ink-900 font-medium">
                              {m.name ?? '—'}
                              {isSelf && <span className="ml-1.5 text-xs text-ink-500">(you)</span>}
                            </div>
                            {disabled && (
                              <div className="text-[11px] uppercase tracking-wider text-red-700">Disabled</div>
                            )}
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-ink-700">{m.email}</td>
                      <td className="px-4 py-3"><RolePill role={m.role} /></td>
                      <td className="px-4 py-3 text-ink-600 text-xs">{formatDate(m.created_at)}</td>
                      <td className="px-4 py-3 text-right">
                        {isOwner && !disabled && !isSelf && (
                          <button
                            onClick={() => {
                              setConfirming(m)
                              setDisableError(null)
                            }}
                            className="text-xs text-red-700 hover:text-red-800 font-medium"
                          >
                            Disable
                          </button>
                        )}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      {inviteOpen && (
        <InviteModal
          onClose={() => setInviteOpen(false)}
          onSuccess={() => {
            setInviteOpen(false)
            qc.invalidateQueries({ queryKey: ['team'] })
            setBanner('Invite sent. They\'ll receive an email to set their password.')
            setTimeout(() => setBanner(null), 5000)
          }}
        />
      )}

      {confirming && (
        <DisableDialog
          user={confirming}
          pending={disableMutation.isPending}
          error={disableError}
          onClose={() => {
            setConfirming(null)
            setDisableError(null)
          }}
          onConfirm={() => disableMutation.mutate(confirming.id)}
        />
      )}
    </DashboardLayout>
  )
}
