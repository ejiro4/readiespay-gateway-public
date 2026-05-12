import type { TransactionStatus } from '../api/transactions'

const styles: Record<TransactionStatus, string> = {
  posted:   'bg-brand-100  text-brand-800  ring-brand-200',
  pending:  'bg-accent-100 text-accent-700 ring-accent-200',
  failed:   'bg-red-100    text-red-800    ring-red-200',
  reversed: 'bg-ink-100    text-ink-700    ring-ink-200',
}

const dotStyles: Record<TransactionStatus, string> = {
  posted:   'bg-brand-600',
  pending:  'bg-accent-500',
  failed:   'bg-red-600',
  reversed: 'bg-ink-400',
}

export default function StatusPill({ status }: { status: TransactionStatus }) {
  return (
    <span
      className={
        'inline-flex items-center gap-1.5 text-[11px] uppercase tracking-wider font-semibold px-2 py-0.5 rounded-full ring-1 ' +
        styles[status]
      }
    >
      <span className={'h-1.5 w-1.5 rounded-full ' + dotStyles[status]} />
      {status}
    </span>
  )
}
