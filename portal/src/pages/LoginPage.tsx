import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import { authApi } from '../api/auth'
import type { LoginResponse } from '../api/auth'
import { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import AuthLayout from '../components/AuthLayout'
import PasswordInput from '../components/PasswordInput'

export default function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { login } = useAuth()
  const redirectTo = (location.state as { redirectTo?: string } | null)?.redirectTo ?? '/dashboard'
  const justReset = (location.state as { justReset?: boolean } | null)?.justReset === true

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)
  const [retryAfter, setRetryAfter] = useState<number | null>(null)

  const mutation = useMutation({
    mutationFn: authApi.login,
    onSuccess: (data: LoginResponse) => {
      login(data.user, data.merchant, data.token)
      navigate(redirectTo, { replace: true })
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      setRetryAfter(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 401) setTopError(err.message || 'The email or password is incorrect.')
        else if (err.status === 429) {
          setTopError(err.message || 'Too many attempts. Please wait and try again.')
          setRetryAfter(err.retryAfter)
        } else setTopError('Something went wrong. Try again.')
      } else {
        setTopError('Network error. Check your connection and try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setFieldErrors({})
    setTopError(null)
    mutation.mutate({ email, password })
  }

  return (
    <AuthLayout
      title="Welcome back"
      subtitle="Sign in to your ReadiesPay merchant dashboard."
      footer={
        <>
          New to ReadiesPay?{' '}
          <Link to="/signup" className="font-medium text-brand-700 hover:text-brand-800">
            Create an account
          </Link>
        </>
      }
    >
      {justReset && (
        <div className="alert-info mb-5">
          Password updated. Sign in with your new password to continue.
        </div>
      )}

      {topError && (
        <div className="alert-error mb-5">
          {topError}
          {retryAfter !== null && <> ({retryAfter}s)</>}
        </div>
      )}

      <form onSubmit={onSubmit} className="space-y-5">
        <div>
          <label className="label" htmlFor="email">Email</label>
          <input
            id="email"
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            className="input"
            required
            autoComplete="email"
            placeholder="you@company.ng"
          />
          {fieldErrors.email && <p className="error-text">{fieldErrors.email}</p>}
        </div>

        <div>
          <div className="flex items-center justify-between mb-1.5">
            <label className="label mb-0" htmlFor="password">Password</label>
            <Link to="/forgot-password" className="text-xs text-brand-700 hover:text-brand-800">
              Forgot?
            </Link>
          </div>
          <PasswordInput
            id="password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
            autoComplete="current-password"
          />
          {fieldErrors.password && <p className="error-text">{fieldErrors.password}</p>}
        </div>

        <button type="submit" disabled={mutation.isPending} className="btn-primary w-full py-2.5">
          {mutation.isPending ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
    </AuthLayout>
  )
}
