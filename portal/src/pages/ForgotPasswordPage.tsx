import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import { authApi } from '../api/auth'
import { ApiError } from '../api/client'
import AuthLayout from '../components/AuthLayout'

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)
  const [sent, setSent] = useState(false)

  const mutation = useMutation({
    mutationFn: authApi.forgotPassword,
    onSuccess: () => setSent(true),
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else if (err.status === 429) setTopError(err.message)
        else setTopError('Something went wrong. Try again.')
      } else {
        setTopError('Network error. Check your connection and try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setFieldErrors({})
    setTopError(null)
    mutation.mutate({ email })
  }

  if (sent) {
    return (
      <AuthLayout title="Check your inbox">
        <div className="alert-info mb-6">
          If an account exists for <span className="font-medium">{email}</span>, we've sent a
          reset link. It expires in 60 minutes.
        </div>
        <Link to="/login" className="btn-secondary w-full justify-center">
          ← Back to sign in
        </Link>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout
      title="Reset your password"
      subtitle="Enter the email linked to your account and we'll send you a reset link."
      footer={
        <Link to="/login" className="font-medium text-brand-700 hover:text-brand-800">
          ← Back to sign in
        </Link>
      }
    >
      {topError && <div className="alert-error mb-5">{topError}</div>}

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

        <button type="submit" disabled={mutation.isPending} className="btn-primary w-full py-2.5">
          {mutation.isPending ? 'Sending…' : 'Send reset link'}
        </button>
      </form>
    </AuthLayout>
  )
}
