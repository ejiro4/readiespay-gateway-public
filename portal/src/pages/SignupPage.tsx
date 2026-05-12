import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import { authApi } from '../api/auth'
import type { SignupResponse } from '../api/auth'
import { ApiError } from '../api/client'
import AuthLayout from '../components/AuthLayout'

export default function SignupPage() {
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [acceptedTos, setAcceptedTos] = useState(false)
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [topError, setTopError] = useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: authApi.signup,
    onSuccess: (data: SignupResponse) => {
      navigate('/keys', { state: { signup: data } })
    },
    onError: (err: unknown) => {
      setFieldErrors({})
      setTopError(null)
      if (err instanceof ApiError) {
        if (err.status === 422) setFieldErrors(err.fieldErrors())
        else setTopError(err.message || 'Something went wrong. Try again.')
      } else {
        setTopError('Network error. Check your connection and try again.')
      }
    },
  })

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    setFieldErrors({})
    setTopError(null)
    mutation.mutate({ email, password, accepted_tos: acceptedTos })
  }

  return (
    <AuthLayout
      title="Create your account"
      subtitle="Get sandbox API keys in under a minute. No card required."
      footer={
        <>
          Already have an account?{' '}
          <Link to="/login" className="font-medium text-brand-700 hover:text-brand-800">
            Sign in
          </Link>
        </>
      }
    >
      {topError && <div className="alert-error mb-5">{topError}</div>}

      <form onSubmit={onSubmit} className="space-y-5">
        <div>
          <label className="label" htmlFor="email">Work email</label>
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
          <label className="label" htmlFor="password">Password</label>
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
          <p className="help">At least 8 characters. We'll hash it before storing.</p>
          {fieldErrors.password && <p className="error-text">{fieldErrors.password}</p>}
        </div>

        <label className="flex items-start gap-2.5 text-sm text-ink-700 cursor-pointer select-none">
          <input
            type="checkbox"
            checked={acceptedTos}
            onChange={(e) => setAcceptedTos(e.target.checked)}
            className="mt-0.5 h-4 w-4 rounded border-ink-300 text-brand-700 focus:ring-brand-600"
          />
          <span>
            I agree to the{' '}
            <a href="https://readiespay.com/terms" className="text-brand-700 hover:underline">
              Terms of Service
            </a>{' '}
            and{' '}
            <a href="https://readiespay.com/privacy" className="text-brand-700 hover:underline">
              Privacy Policy
            </a>
            .
          </span>
        </label>
        {fieldErrors.accepted_tos && <p className="error-text">{fieldErrors.accepted_tos}</p>}

        <button type="submit" disabled={mutation.isPending} className="btn-primary w-full py-2.5">
          {mutation.isPending ? 'Creating account…' : 'Create account'}
        </button>
      </form>
    </AuthLayout>
  )
}
