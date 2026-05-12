import { useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import { authApi } from '../api/auth'
import { ApiError } from '../api/client'
import AuthLayout from '../components/AuthLayout'

export default function ResetPasswordPage() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const emailFromLink = params.get('email') ?? ''
  const tokenFromLink = params.get('token') ?? ''

  const [email] = useState(emailFromLink)
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const linkLooksValid = useMemo(
    () => tokenFromLink.length > 0 && emailFromLink.length > 0,
    [tokenFromLink, emailFromLink],
  )

  const mutation = useMutation({
    mutationFn: authApi.resetPassword,
    onSuccess: () => navigate('/login', { replace: true, state: { justReset: true } }),
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) {
          const fe = err.fieldErrors()
          setFieldErrors(fe)
          if (fe.token && !fe.password) setTopError(fe.token)
        } else {
          setTopError('Something went wrong. Try again.')
        }
      } else {
        setTopError('Network error. Check your connection and try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setFieldErrors({})
    setTopError(null)
    mutation.mutate({
      email,
      token: tokenFromLink,
      password,
      password_confirmation: confirm,
    })
  }

  if (!linkLooksValid) {
    return (
      <AuthLayout title="Invalid reset link">
        <p className="text-sm text-ink-600 mb-6">
          This link is missing a token or email. Request a new one from the forgot-password page.
        </p>
        <Link to="/forgot-password" className="btn-primary w-full justify-center">
          Request a new link →
        </Link>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout
      title="Set a new password"
      subtitle="You'll be signed out of other devices after resetting."
    >
      {topError && <div className="alert-error mb-5">{topError}</div>}

      <form onSubmit={onSubmit} className="space-y-5">
        <div>
          <label className="label" htmlFor="email">Email</label>
          <input
            id="email"
            type="email"
            value={email}
            className="input-readonly"
            readOnly
          />
        </div>

        <div>
          <label className="label" htmlFor="password">New password</label>
          <input
            id="password"
            type="password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            className="input"
            required
            minLength={8}
            autoComplete="new-password"
          />
          {fieldErrors.password && <p className="error-text">{fieldErrors.password}</p>}
        </div>

        <div>
          <label className="label" htmlFor="confirm">Confirm new password</label>
          <input
            id="confirm"
            type="password"
            value={confirm}
            onChange={(e) => setConfirm(e.target.value)}
            className="input"
            required
            minLength={8}
            autoComplete="new-password"
          />
        </div>

        <button type="submit" disabled={mutation.isPending} className="btn-primary w-full py-2.5">
          {mutation.isPending ? 'Updating…' : 'Update password'}
        </button>
      </form>
    </AuthLayout>
  )
}
