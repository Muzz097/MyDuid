import { ArrowRight, Calendar, PieChart, Tag, Wallet } from 'lucide-react'
import type {
  SmartActionConfirmedBudget,
  SmartActionDraftResource,
  SmartActionToolDraft,
} from '@/features/assistant/apiTypes'
import {
  formatMonthYearId,
  readNumber,
  readString,
} from '@/features/assistant/smart-actions/smartActionFormatters'
import { formatRupiah } from '@/lib/money'

type BudgetDraftCardProps = {
  draft: SmartActionDraftResource | SmartActionToolDraft
  confirmedBudget?: SmartActionConfirmedBudget | null
}

function isResource(
  draft: SmartActionDraftResource | SmartActionToolDraft,
): draft is SmartActionDraftResource {
  return 'budget' in draft || 'category' in draft || 'wallet' in draft
}

export function BudgetDraftCard({
  draft,
  confirmedBudget,
}: BudgetDraftCardProps) {
  const payload = draft.payload
  const resource = isResource(draft) ? draft : null
  const isUpdate = draft.action_type === 'update_budget'

  const categoryName =
    confirmedBudget?.category?.name ??
    resource?.category?.name ??
    readString(payload.category)
  const walletName =
    confirmedBudget?.wallet?.name ??
    resource?.wallet?.name ??
    readString(payload.wallet)

  const year =
    confirmedBudget?.year ?? resource?.budget?.year ?? readNumber(payload.year)
  const month =
    confirmedBudget?.month ??
    resource?.budget?.month ??
    readNumber(payload.month)
  const limitAmount =
    confirmedBudget?.limit_amount ?? readNumber(payload.limit_amount) ?? 0

  const previousLimit = isUpdate
    ? (resource?.budget?.limit_amount ??
      readNumber(payload.current_limit_amount))
    : null

  const scopeLabel = [categoryName, walletName].filter(Boolean).join(' · ') || 'Anggaran'

  return (
    <div className="space-y-3">
      <div className="flex items-start gap-2.5">
        <span
          className="inline-flex size-9 shrink-0 items-center justify-center rounded-xl border border-brand-200 bg-brand-50 text-brand-600 dark:border-brand-800/60 dark:bg-brand-950/30 dark:text-brand-400"
          aria-hidden
        >
          <PieChart size={18} strokeWidth={2} />
        </span>
        <div className="min-w-0 flex-1">
          <p className="truncate text-xs font-medium text-ink-soft">
            {scopeLabel}
          </p>
          {isUpdate && previousLimit !== null && draft.status !== 'confirmed' ? (
            <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
              <span className="text-sm text-ink-soft line-through tabular-nums">
                {formatRupiah(previousLimit)}
              </span>
              <ArrowRight size={14} className="text-ink-soft" aria-hidden />
              <span className="text-lg font-bold tracking-tight text-ink tabular-nums">
                {formatRupiah(limitAmount)}
              </span>
            </div>
          ) : (
            <p className="text-lg font-bold tracking-tight text-ink tabular-nums">
              {formatRupiah(limitAmount)}
            </p>
          )}
        </div>
      </div>

      <dl className="grid grid-cols-1 gap-2 rounded-xl border border-line/70 bg-muted/40 px-3 py-2.5 text-xs sm:grid-cols-3">
        <div className="flex items-center gap-1.5 text-ink">
          <Calendar size={13} className="shrink-0 text-ink-soft" aria-hidden />
          <dt className="sr-only">Periode</dt>
          <dd className="font-medium">{formatMonthYearId(year, month)}</dd>
        </div>
        <div className="flex items-center gap-1.5 text-ink">
          <Tag size={13} className="shrink-0 text-ink-soft" aria-hidden />
          <dt className="sr-only">Kategori</dt>
          <dd className="truncate">{categoryName ?? 'Semua kategori'}</dd>
        </div>
        <div className="flex items-center gap-1.5 text-ink">
          <Wallet size={13} className="shrink-0 text-ink-soft" aria-hidden />
          <dt className="sr-only">Dompet</dt>
          <dd className="truncate">{walletName ?? 'Semua dompet'}</dd>
        </div>
      </dl>

      {confirmedBudget ? (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-income-200/70 bg-income-50/50 px-3 py-2 text-xs dark:border-income-800/50 dark:bg-income-950/20">
          <span className="text-ink-soft">
            Terpakai:{' '}
            <strong className="font-semibold text-ink tabular-nums">
              {formatRupiah(confirmedBudget.spent)}
            </strong>
          </span>
          <span className="text-ink-soft">
            Sisa:{' '}
            <strong className="font-semibold text-ink tabular-nums">
              {formatRupiah(confirmedBudget.remaining)}
            </strong>{' '}
            ({confirmedBudget.percent}%)
          </span>
        </div>
      ) : null}
    </div>
  )
}
