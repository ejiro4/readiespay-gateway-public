export type Money = { amount_minor: number; currency: string }

const currencyFormatters: Record<string, Intl.NumberFormat> = {}

function formatter(currency: string): Intl.NumberFormat {
  const key = currency.toUpperCase()
  if (!currencyFormatters[key]) {
    currencyFormatters[key] = new Intl.NumberFormat('en-NG', {
      style: 'currency',
      currency: key,
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  }
  return currencyFormatters[key]
}

export function formatMoney(money: Money | null | undefined): string {
  if (!money) return '—'
  const major = money.amount_minor / 100
  try {
    return formatter(money.currency).format(major)
  } catch {
    return `${money.currency} ${major.toFixed(2)}`
  }
}

export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  try {
    return new Intl.DateTimeFormat('en-NG', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(iso))
  } catch {
    return iso
  }
}

export function formatDate(iso: string | null | undefined): string {
  if (!iso) return '—'
  try {
    return new Intl.DateTimeFormat('en-NG', { dateStyle: 'medium' }).format(new Date(iso))
  } catch {
    return iso
  }
}

export function relativeTime(iso: string | null | undefined): string {
  if (!iso) return ''
  const then = new Date(iso).getTime()
  const diffSec = Math.round((Date.now() - then) / 1000)
  if (diffSec < 60) return `${diffSec}s ago`
  const m = Math.round(diffSec / 60)
  if (m < 60) return `${m}m ago`
  const h = Math.round(m / 60)
  if (h < 24) return `${h}h ago`
  const d = Math.round(h / 24)
  if (d < 30) return `${d}d ago`
  return formatDate(iso)
}
