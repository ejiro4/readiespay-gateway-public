import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import Brand from './Brand'

type Props = {
  title: string
  subtitle?: ReactNode
  footer?: ReactNode
  children: ReactNode
}

export default function AuthLayout({ title, subtitle, footer, children }: Props) {
  return (
    <div className="min-h-screen grid lg:grid-cols-[1.1fr_1fr]">
      {/* Left: brand / trust panel */}
      <aside className="relative hidden lg:flex flex-col justify-between bg-brand-900 text-white p-10 overflow-hidden">
        <div
          aria-hidden
          className="absolute inset-0 opacity-25"
          style={{
            backgroundImage:
              'radial-gradient(800px circle at 0% 0%, var(--color-brand-600) 0%, transparent 40%), radial-gradient(600px circle at 100% 100%, var(--color-brand-700) 0%, transparent 50%)',
          }}
        />
        <div className="relative">
          <Brand size="lg" variant="light" />
        </div>

        <div className="relative max-w-md">
          <h2 className="text-3xl font-semibold leading-tight tracking-tight">
            Nigerian payments infrastructure, unbundled.
          </h2>
          <p className="mt-4 text-brand-100/80 text-sm leading-relaxed">
            Card, bank transfer, USSD and QR rails behind one API. Built for merchants
            who care about settlement speed, double-entry correctness, and a ledger
            that closes every night.
          </p>
        </div>

        <p className="relative text-xs text-brand-200/60">
          © {new Date().getFullYear()} ReadiesPay ·{' '}
          <a href="https://readiespay.com" className="hover:text-white underline underline-offset-2">
            readiespay.com
          </a>
        </p>
      </aside>

      {/* Right: form */}
      <main className="flex flex-col">
        <header className="lg:hidden px-6 py-5 border-b border-ink-100 bg-white">
          <Link to="/" aria-label="ReadiesPay home">
            <Brand size="md" />
          </Link>
        </header>

        <div className="flex-1 flex items-center justify-center px-6 py-10 lg:py-16">
          <div className="w-full max-w-md">
            <div className="mb-8">
              <h1 className="text-2xl font-semibold text-ink-900 tracking-tight">{title}</h1>
              {subtitle && <p className="mt-2 text-sm text-ink-500">{subtitle}</p>}
            </div>

            {children}

            {footer && (
              <div className="mt-8 pt-6 border-t border-ink-100 text-sm text-ink-600 text-center">
                {footer}
              </div>
            )}
          </div>
        </div>
      </main>
    </div>
  )
}
