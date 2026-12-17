import {
  ArrowDownLeft,
  ArrowUpRight,
  Calendar,
  FileText,
  Tag,
  Wallet,
} from 'lucide-react'
import type {
  SmartActionConfirmedTransaction,
  SmartActionDraftResource,
  SmartActionToolDraft,
} from '@/features/assistant/apiTypes'
import {
  formatDateId,
  readNumber,
  readString,
} from '@/features/assistant/smart-actions/smartActionFormatters'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'

type TransactionDraftCardProps = {
  draft: SmartActionDraftResource | SmartActionToolDraft
  confirmedTransaction?: SmartActionConfirmedTransaction | null
}

function isResource(
  draft: SmartActionDraftResource | SmartActionToolDraft,
): draft is SmartActionDraftResource {
  return 'category' in draft || 'wallet' in draft
}

export function TransactionDraftCard({
  draft,
  confirmedTransaction,
}: TransactionDraftCardProps) {
  const payload = draft.payload
  const resource = isResource(draft) ? draft : null

  const type =
    confirmedTransaction?.type ??
    (readString(payload.type) === 'income' ? 'income' : 'expense')
  const isIncome = type === 'income'

  const amount =
    confirmedTransaction?.amount ?? readNumber(payload.amount) ?? 0
  const date =
    confirmedTransaction?.transaction_date ??
    readString(payload.transaction_date)
  const categoryName =
    confirmedTransaction?.category?.name ??
    resource?.category?.name ??
    readString(payload.category) ??
    '-'
  const walletName =
    confirmedTransaction?.wallet?.name ??
    resource?.wallet?.name ??
    readString(payload.wallet) ??
    '-'
  const notes = confirmedTransaction?.notes ?? readString(payload.notes)

  return (
    <div className="space-y-3">
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-center gap-2.5">
          <span
            className={cn(
              'inline-flex size-9 shrink-0 items-center justify-center rounded-xl border',
              isIncome
                ? 'border-income-200 bg-income-50 text-income-600 dark:border-income-800/60 dark:bg-income-950/30 dark:text-income-400'
                : 'border-expense-200 bg-expense-50 text-expense-600 dark:border-expense-800/60 dark:bg-expense-950/30 dark:text-expense-400',
            )}
            aria-hidden
          >
            {isIncome ? (
              <ArrowDownLeft size={18} strokeWidth={2} />
            ) : (
              <ArrowUpRight size={18} strokeWidth={2} />
            )}
          </span>
          <div>
            <p className="text-xs font-medium text-ink-soft">
              {isIncome ? 'Pemasukan' : 'Pengeluaran'}
            </p>
            <p
              className={cn(
                'text-lg font-bold tracking-tight tabular-nums',
                isIncome
                  ? 'text-income-600 dark:text-income-400'
                  : 'text-expense-600 dark:text-expense-400',
              )}
            >
              {isIncome ? '+' : '-'}
              {formatRupiah(amount)}
            </p>
          </div>
        </div>
      </div>

      <dl className="grid grid-cols-1 gap-2 rounded-xl border border-line/70 bg-muted/40 px-3 py-2.5 text-xs sm:grid-cols-3">
        <div className="flex items-center gap-1.5 text-ink">
          <Tag size={13} className="shrink-0 text-ink-soft" aria-hidden />
          <dt className="sr-only">Kategori</dt>
          <dd className="truncate font-medium">{categoryName}</dd>
        </div>
        <div className="flex items-center gap-1.5 text-ink">
          <Wallet size={13} className="shrink-0 text-ink-soft" aria-hidden />
          <dt className="sr-only">Dompet</dt>
          <dd className="truncate font-medium">{walletName}</dd>
        </div>
        <div className="flex items-center gap-1.5 text-ink-soft">
          <Calendar size={13} className="shrink-0" aria-hidden />
          <dt className="sr-only">Tanggal</dt>
          <dd className="tabular-nums">{formatDateId(date)}</dd>
        </div>
      </dl>

      {notes ? (
        <div className="flex items-start gap-2 rounded-lg bg-muted/30 px-2.5 py-2 text-xs text-ink-soft">
          <FileText size={13} className="mt-0.5 shrink-0" aria-hidden />
          <p className="leading-relaxed break-words">{notes}</p>
        </div>
      ) : null}
    </div>
  )
}
