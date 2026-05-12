import { useState } from 'react'
import type { FormEvent } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import AuthLayout from '../../components/AuthLayout'
import PasswordInput from '../../components/PasswordInput'
import { adminApi } from '../../api/admin'
import { ApiError } from '../../api/client'
import { useAdminAuth } from '../../context/AdminAuthContext'

export default function AdminLoginPage() {
  const navigate = useNavigate()
  const { isAuthenticated, login } = useAdminAuth()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [topError, setTopError] = useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: ({ e, p }: { e: string; p: string }) => adminApi.login(e, p),
    onSuccess: (res) => {
      login(res.admin, res.token)
      navigate('/admin/queue', { replace: true })
    },
    onError: (err: unknown) => {
      if (err instanceof ApiError) {
        setTopError(err.message || 'Invalid credentials.')
      } else {
        setTopError('Network error. Try again.')
      }
    },
  })

  if (isAuthenticated) {
    return <Navigate to="/admin/queue" replace />
  }

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setTopError(null)
    mutation.mutate({ e: email, p: password })
  }

  return (
    <AuthLayout
      title="Admin console"
      subtitle="Admin-only area. Merchant accounts sign in at /login."
    >
      {topError && <div className="alert-error mb-5">{topError}</div>}

      <form onSubmit={onSubmit} className="space-y-5">
        <div>
          <label className="label" htmlFor="admin-email">Email</label>
          <input
            id="admin-email"
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            className="input"
            required
            autoComplete="email"
          />
        </div>

        <div>
          <label className="label" htmlFor="admin-password">Password</label>
          <PasswordInput
            id="admin-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
            autoComplete="current-password"
          />
        </div>

        <button type="submit" disabled={mutation.isPending} className="btn-primary w-full py-2.5">
          {mutation.isPending ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
    </AuthLayout>
  )
}
