import { ArrowRight, Calendar, Target, Wallet } from 'lucide-react'
import { ProgressBar } from '@/components/ui/ProgressBar'
import type {
  SmartActionConfirmedWalletGoal,
  SmartActionDraftResource,
  SmartActionToolDraft,
} from '@/features/assistant/apiTypes'
import {
  formatDateId,
  readNumber,
  readString,
} from '@/features/assistant/smart-actions/smartActionFormatters'
import { formatRupiah } from '@/lib/money'

type WalletGoalDraftCardProps = {
  draft: SmartActionDraftResource | SmartActionToolDraft
  confirmedGoal?: SmartActionConfirmedWalletGoal | null
}

function isResource(
  draft: SmartActionDraftResource | SmartActionToolDraft,
): draft is SmartActionDraftResource {
  return 'wallet_goal' in draft || 'wallet' in draft
}

export function WalletGoalDraftCard({
  draft,
  confirmedGoal,
}: WalletGoalDraftCardProps) {
  const payload = draft.payload
  const resource = isResource(draft) ? draft : null
  const isUpdate = draft.action_type === 'update_wallet_goal'

  const walletName =
    confirmedGoal?.wallet?.name ??
    resource?.wallet?.name ??
    readString(payload.wallet) ??
    '-'

  const existingGoal = resource?.wallet_goal ?? null

  const newName =
    confirmedGoal?.name ??
    readString(payload.name) ??
    existingGoal?.name ??
    readString(payload.current_name) ??
    'Goal Tabungan'

  const newTarget =
    confirmedGoal?.target_amount ??
    readNumber(payload.target_amount) ??
    existingGoal?.target_amount ??
    readNumber(payload.current_target_amount) ??
    0

  const hasDeadlineKey = Object.prototype.hasOwnProperty.call(
    payload,
    'deadline',
  )
  const newDeadline = confirmedGoal
    ? confirmedGoal.deadline
    : hasDeadlineKey
      ? readString(payload.deadline)
      : (existingGoal?.deadline ?? readString(payload.current_deadline))

  const previousName = isUpdate
    ? (existingGoal?.name ?? readString(payload.current_name))
    : null
  const previousTarget = isUpdate
    ? (existingGoal?.target_amount ?? readNumber(payload.current_target_amount))
    : null

  const nameChanged =
    isUpdate &&
    draft.status !== 'confirmed' &&
    previousName !== null &&
    readString(payload.name) !== null &&
    previousName !== newName

  const targetChanged =
    isUpdate &&
    draft.status !== 'confirmed' &&
    previousTarget !== null &&
    readNumber(payload.target_amount) !== null &&
    previousTarget !== newTarget

  return (
    <div className="space-y-3">
      <div className="flex items-start gap-2.5">
        <span
          className="inline-flex size-9 shrink-0 items-center justify-center rounded-xl border border-brand-200 bg-brand-50 text-brand-600 dark:border-brand-800/60 dark:bg-brand-950/30 dark:text-brand-400"
          aria-hidden
        >
          <Target size={18} strokeWidth={2} />
        </span>
        <div className="min-w-0 flex-1">
          {nameChanged ? (
            <div className="flex flex-wrap items-center gap-1.5 text-xs">
              <span className="text-ink-soft line-through">{previousName}</span>
              <ArrowRight size={12} className="text-ink-soft" aria-hidden />
              <span className="font-semibold text-ink">{newName}</span>
            </div>
          ) : (
            <p className="truncate text-xs font-medium text-ink-soft">
              {newName}
            </p>
          )}

          {targetChanged && previousTarget !== null ? (
            <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
              <span className="text-sm text-ink-soft line-through tabular-nums">
                {formatRupiah(previousTarget)}
              </span>
              <ArrowRight size={14} className="text-ink-soft" aria-hidden />
              <span className="text-lg font-bold tracking-tight text-ink tabular-nums">
                {formatRupiah(newTarget)}
              </span>
            </div>
          ) : (
            <p className="text-lg font-bold tracking-tight text-ink tabular-nums">
              {formatRupiah(newTarget)}
            </p>
          )}
        </div>
      </div>

      <dl className="grid grid-cols-1 gap-2 rounded-xl border border-line/70 bg-muted/40 px-3 py-2.5 text-xs sm:grid-cols-2">
        <div className="flex items-center gap-1.5 text-ink">
          <Wallet size={13} className="shrink-0 text-ink-soft" aria-hidden />
          <dt className="sr-only">Dompet Tabungan</dt>
          <dd className="truncate font-medium">{walletName}</dd>
        </div>
        <div className="flex items-center gap-1.5 text-ink-soft">
          <Calendar size={13} className="shrink-0" aria-hidden />
          <dt className="sr-only">Tenggat</dt>
          <dd className="tabular-nums">
            {newDeadline ? `Tenggat ${formatDateId(newDeadline)}` : 'Tanpa tenggat'}
          </dd>
        </div>
      </dl>

      {confirmedGoal ? (
        <div className="space-y-2 rounded-lg border border-income-200/70 bg-income-50/50 px-3 py-2.5 text-xs dark:border-income-800/50 dark:bg-income-950/20">
          <div className="flex items-center justify-between gap-2">
            <span className="text-ink-soft">
              Saldo saat ini:{' '}
              <strong className="font-semibold text-ink tabular-nums">
                {formatRupiah(confirmedGoal.balance)}
              </strong>
            </span>
            <span className="font-semibold text-income-700 tabular-nums dark:text-income-300">
              {confirmedGoal.percent}%
            </span>
          </div>
          <ProgressBar value={confirmedGoal.percent} max={100} />
          <p className="text-[11px] text-ink-soft tabular-nums">
            {confirmedGoal.achieved
              ? 'Target tabungan telah tercapai.'
              : `Kurang ${formatRupiah(confirmedGoal.remaining)} lagi`}
          </p>
        </div>
      ) : null}
    </div>
  )
}
