import {
  Calendar,
  ChevronDown,
  Info,
  MessageSquareText,
  ReceiptText,
  ShieldCheck,
  Sparkles,
} from 'lucide-react'
import { useState } from 'react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ProgressBar } from '@/components/ui/ProgressBar'
import { Sheet } from '@/components/ui/Sheet'
import type {
  ProactiveBudgetEvidence,
  ProactiveCategoryEvidence,
  ProactiveInsightEvidence,
  ProactiveInsightItem,
  ProactivePeriodComparisonEvidence,
  ProactiveTransactionEvidence,
} from '@/features/assistant/apiTypes'
import {
  buildAskAiPrompt,
  formatIndonesianDate,
  formatIndonesianDateRange,
  formatMetricValue,
  getInsightTypeMeta,
  getSeverityMeta,
  getSourceLabel,
  type AskIntent,
} from '@/features/assistant/proactiveInsightUtils'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'

type ProactiveInsightDetailSheetProps = {
  insight: ProactiveInsightItem | null
  open: boolean
  onClose: () => void
  onAskAi: (prompt: string) => void
  askingDisabled?: boolean
}

function budgetScopeTitle(evidence: ProactiveBudgetEvidence): string {
  if (evidence.scope === 'category_wallet') {
    return `${evidence.category ?? 'Kategori'} · ${evidence.wallet ?? 'Dompet'}`
  }
  if (evidence.scope === 'category') {
    return `Kategori ${evidence.category ?? '-'}`
  }
  return `Dompet ${evidence.wallet ?? '-'}`
}

function PeriodComparisonEvidenceCard({
  evidence,
}: {
  evidence: ProactivePeriodComparisonEvidence
}) {
  const isIncrease = evidence.delta > 0
  return (
    <div className="space-y-3 rounded-[var(--radius-control)] border border-line bg-muted/40 p-3.5">
      <div className="grid grid-cols-2 gap-3">
        <div className="rounded-[var(--radius-control)] bg-card p-2.5 border border-line/70">
          <p className="text-[11px] font-medium text-ink-soft">Periode ini</p>
          <p className="mt-0.5 text-[11px] text-ink-soft">
            {formatIndonesianDateRange(
              evidence.current.from,
              evidence.current.to,
            )}
          </p>
          <p className="mt-1.5 text-sm font-bold tabular-nums text-ink">
            {formatRupiah(evidence.current.expense)}
          </p>
          <p className="mt-0.5 text-[11px] text-ink-soft">
            {evidence.current.transaction_count} transaksi
          </p>
        </div>

        <div className="rounded-[var(--radius-control)] bg-card p-2.5 border border-line/70">
          <p className="text-[11px] font-medium text-ink-soft">
            Periode sebelumnya
          </p>
          <p className="mt-0.5 text-[11px] text-ink-soft">
            {formatIndonesianDateRange(
              evidence.previous.from,
              evidence.previous.to,
            )}
          </p>
          <p className="mt-1.5 text-sm font-bold tabular-nums text-ink">
            {formatRupiah(evidence.previous.expense)}
          </p>
          <p className="mt-0.5 text-[11px] text-ink-soft">
            {evidence.previous.transaction_count} transaksi
          </p>
        </div>
      </div>

      <div className="flex items-center justify-between gap-2 border-t border-line/70 pt-2.5 text-xs">
        <span className="text-ink-soft">Selisih perubahan</span>
        <span
          className={cn(
            'font-semibold tabular-nums',
            isIncrease
              ? 'text-expense-600 dark:text-expense-400'
              : 'text-income-700 dark:text-income-400',
          )}
        >
          {isIncrease ? '+' : '-'}
          {formatRupiah(Math.abs(evidence.delta))} ({evidence.percent > 0 ? '+' : ''}
          {evidence.percent}%)
        </span>
      </div>
    </div>
  )
}

function BudgetEvidenceCard({
  evidence,
}: {
  evidence: ProactiveBudgetEvidence
}) {
  const isOver = evidence.status === 'over'
  return (
    <div className="space-y-2.5 rounded-[var(--radius-control)] border border-line bg-muted/40 p-3.5">
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold text-ink">
            {budgetScopeTitle(evidence)}
          </p>
          <p className="text-xs text-ink-soft">Periode {evidence.month}</p>
        </div>
        <Badge variant={isOver ? 'danger' : 'warn'} size="sm">
          {evidence.percent}% terpakai
        </Badge>
      </div>

      <ProgressBar
        value={evidence.spent}
        max={evidence.limit_amount}
        label={undefined}
      />

      <div className="grid grid-cols-3 gap-2 pt-1 text-xs">
        <div>
          <p className="text-[11px] text-ink-soft">Terpakai</p>
          <p className="font-semibold tabular-nums text-ink">
            {formatRupiah(evidence.spent)}
          </p>
        </div>
        <div>
          <p className="text-[11px] text-ink-soft">Batas</p>
          <p className="font-semibold tabular-nums text-ink">
            {formatRupiah(evidence.limit_amount)}
          </p>
        </div>
        <div>
          <p className="text-[11px] text-ink-soft">
            {evidence.remaining < 0 ? 'Kelebihan' : 'Sisa'}
          </p>
          <p
            className={cn(
              'font-semibold tabular-nums',
              evidence.remaining < 0
                ? 'text-danger-700 dark:text-danger-500'
                : 'text-ink',
            )}
          >
            {formatRupiah(Math.abs(evidence.remaining))}
          </p>
        </div>
      </div>
    </div>
  )
}

function TransactionEvidenceCard({
  evidence,
}: {
  evidence: ProactiveTransactionEvidence
}) {
  return (
    <div className="space-y-2.5 rounded-[var(--radius-control)] border border-line bg-muted/40 p-3.5">
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 items-start gap-2.5">
          <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-expense-50 text-expense-600 dark:bg-expense-500/15 dark:text-expense-400">
            <ReceiptText size={15} strokeWidth={2} aria-hidden />
          </span>
          <div className="min-w-0">
            <p className="text-sm font-semibold text-ink">
              {evidence.category}
            </p>
            <p className="text-xs text-ink-soft">
              {formatIndonesianDate(evidence.transaction_date)}
            </p>
            {evidence.notes ? (
              <p className="mt-1 text-xs text-ink">{evidence.notes}</p>
            ) : null}
          </div>
        </div>
        <p className="shrink-0 text-sm font-bold tabular-nums text-expense-600 dark:text-expense-400">
          {formatRupiah(evidence.amount)}
        </p>
      </div>

      <div className="grid grid-cols-2 gap-2 border-t border-line/70 pt-2.5 text-xs">
        <div>
          <p className="text-[11px] text-ink-soft">Median historis kategori</p>
          <p className="font-semibold tabular-nums text-ink">
            {formatRupiah(evidence.historical_median)}
          </p>
        </div>
        <div>
          <p className="text-[11px] text-ink-soft">Basis pembanding</p>
          <p className="font-semibold tabular-nums text-ink">
            {evidence.historical_transaction_count} transaksi (
            {evidence.ratio_percent}% dari median)
          </p>
        </div>
      </div>
    </div>
  )
}

function CategoryEvidenceCard({
  evidence,
}: {
  evidence: ProactiveCategoryEvidence
}) {
  const isIncrease = evidence.delta_amount > 0
  return (
    <div className="space-y-3 rounded-[var(--radius-control)] border border-line bg-muted/40 p-3.5">
      <div className="flex items-center justify-between gap-2">
        <p className="text-sm font-semibold text-ink">{evidence.category}</p>
        <Badge variant={isIncrease ? 'warn' : 'income'} size="sm">
          {evidence.change_percent > 0 ? '+' : ''}
          {evidence.change_percent}%
        </Badge>
      </div>

      <div className="grid grid-cols-2 gap-3">
        <div className="rounded-[var(--radius-control)] border border-line/70 bg-card p-2.5">
          <p className="text-[11px] font-medium text-ink-soft">Periode ini</p>
          <p className="mt-1 text-sm font-bold tabular-nums text-ink">
            {formatRupiah(evidence.current.amount)}
          </p>
          <p className="mt-0.5 text-[11px] text-ink-soft">
            {evidence.current.transaction_count} transaksi
          </p>
        </div>

        <div className="rounded-[var(--radius-control)] border border-line/70 bg-card p-2.5">
          <p className="text-[11px] font-medium text-ink-soft">
            Periode sebelumnya
          </p>
          <p className="mt-1 text-sm font-bold tabular-nums text-ink">
            {formatRupiah(evidence.previous.amount)}
          </p>
          <p className="mt-0.5 text-[11px] text-ink-soft">
            {evidence.previous.transaction_count} transaksi
          </p>
        </div>
      </div>

      <div className="flex items-center justify-between gap-2 border-t border-line/70 pt-2.5 text-xs">
        <span className="text-ink-soft">Selisih nominal</span>
        <span
          className={cn(
            'font-semibold tabular-nums',
            isIncrease
              ? 'text-expense-600 dark:text-expense-400'
              : 'text-income-700 dark:text-income-400',
          )}
        >
          {isIncrease ? '+' : '-'}
          {formatRupiah(Math.abs(evidence.delta_amount))}
        </span>
      </div>
    </div>
  )
}

function EvidenceItem({ evidence }: { evidence: ProactiveInsightEvidence }) {
  switch (evidence.kind) {
    case 'period_comparison':
      return <PeriodComparisonEvidenceCard evidence={evidence} />
    case 'budget':
      return <BudgetEvidenceCard evidence={evidence} />
    case 'transaction':
      return <TransactionEvidenceCard evidence={evidence} />
    case 'category':
      return <CategoryEvidenceCard evidence={evidence} />
  }
}

export function ProactiveInsightDetailSheet({
  insight,
  open,
  onClose,
  onAskAi,
  askingDisabled = false,
}: ProactiveInsightDetailSheetProps) {
  const [basisExpanded, setBasisExpanded] = useState(false)

  if (!insight) {
    return (
      <Sheet open={open} onClose={onClose} title="Detail Insight" variant="drawer">
        <div />
      </Sheet>
    )
  }

  const typeMeta = getInsightTypeMeta(insight.type, insight.severity)
  const severityMeta = getSeverityMeta(insight.severity)
  const TypeIcon = typeMeta.Icon
  const SeverityIcon = severityMeta.Icon
  const periodRange = formatIndonesianDateRange(
    insight.period.from,
    insight.period.to,
  )
  const comparisonRange = insight.period.comparison
    ? formatIndonesianDateRange(
        insight.period.comparison.from,
        insight.period.comparison.to,
      )
    : null

  function handleAsk(intent: AskIntent) {
    if (!insight) return
    onClose()
    onAskAi(buildAskAiPrompt(insight, intent))
  }

  return (
    <Sheet
      open={open}
      onClose={onClose}
      title="Detail insight keuangan"
      variant="drawer"
    >
      <div className="space-y-5 pb-2">
        {/* Header badges & title */}
        <div className="space-y-3">
          <div className="flex flex-wrap items-center gap-2">
            <span
              className={cn(
                'inline-flex size-8 items-center justify-center rounded-full',
                typeMeta.iconBgClass,
                typeMeta.iconTextClass,
              )}
            >
              <TypeIcon size={16} strokeWidth={2} aria-hidden />
            </span>
            <Badge variant="neutral" size="sm">
              {typeMeta.label}
            </Badge>
            <Badge variant={severityMeta.variant} size="sm">
              <SeverityIcon size={12} strokeWidth={2.2} aria-hidden />
              <span>{severityMeta.label}</span>
            </Badge>
          </div>

          <h3 className="text-lg leading-snug font-bold text-ink">
            {insight.title}
          </h3>

          <p className="text-sm leading-relaxed text-ink-soft">
            {insight.description}
          </p>
        </div>

        {/* Period & Data Origin */}
        <div className="grid gap-2.5 rounded-[var(--radius-control)] border border-line bg-muted/40 p-3.5 text-xs sm:grid-cols-2">
          <div className="flex items-start gap-2">
            <Calendar
              size={15}
              strokeWidth={1.75}
              className="mt-0.5 shrink-0 text-ink-soft"
              aria-hidden
            />
            <div>
              <p className="font-semibold text-ink">Periode analisis</p>
              <p className="mt-0.5 text-ink-soft">{insight.period.label}</p>
              <p className="text-ink-soft tabular-nums">{periodRange}</p>
              {comparisonRange ? (
                <p className="mt-1 text-[11px] text-ink-soft">
                  Pembanding: {comparisonRange}
                </p>
              ) : null}
            </div>
          </div>

          <div className="flex items-start gap-2">
            <ShieldCheck
              size={15}
              strokeWidth={1.75}
              className="mt-0.5 shrink-0 text-income-600 dark:text-income-400"
              aria-hidden
            />
            <div>
              <p className="font-semibold text-ink">Sumber perhitungan</p>
              <p className="mt-0.5 text-ink-soft">
                {getSourceLabel(insight.source.service)}
              </p>
              {insight.source.record_count > 0 ? (
                <p className="text-ink-soft tabular-nums">
                  Berdasarkan {insight.source.record_count} data tercatat
                </p>
              ) : null}
            </div>
          </div>
        </div>

        {/* Supporting Metrics */}
        {insight.supporting_metrics.length > 0 ? (
          <section className="space-y-2.5">
            <h4 className="text-xs font-semibold tracking-wider text-ink-soft uppercase">
              Metrik pendukung
            </h4>
            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
              {insight.supporting_metrics.map((metric) => (
                <div
                  key={metric.key}
                  className="rounded-[var(--radius-control)] border border-line bg-card px-3 py-2.5"
                >
                  <p className="text-[11px] leading-snug text-ink-soft">
                    {metric.label}
                  </p>
                  <p className="mt-1 text-sm font-bold tabular-nums text-ink">
                    {formatMetricValue(metric)}
                  </p>
                </div>
              ))}
            </div>
          </section>
        ) : null}

        {/* Evidence */}
        <section className="space-y-2.5">
          <h4 className="text-xs font-semibold tracking-wider text-ink-soft uppercase">
            Bukti & rincian data
          </h4>
          {insight.evidence.length > 0 ? (
            <div className="space-y-2.5">
              {insight.evidence.map((item, idx) => (
                <EvidenceItem key={`${item.kind}-${idx}`} evidence={item} />
              ))}
            </div>
          ) : (
            <div className="rounded-[var(--radius-control)] border border-dashed border-line bg-muted/30 px-3.5 py-3 text-xs leading-relaxed text-ink-soft">
              Rincian bukti transaksi tidak tersedia untuk insight ini, namun
              ringkasan tetap dihitung dari data keuangan aktualmu.
            </div>
          )}
        </section>

        {/* Calculation Basis (progressive disclosure) */}
        {insight.calculation_basis ? (
          <div className="rounded-[var(--radius-control)] border border-line bg-card">
            <button
              type="button"
              onClick={() => setBasisExpanded((prev) => !prev)}
              aria-expanded={basisExpanded}
              className="flex min-h-[44px] w-full items-center justify-between gap-2 px-3.5 py-2.5 text-left text-xs font-semibold text-ink hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
            >
              <span className="inline-flex items-center gap-2">
                <Info size={14} strokeWidth={1.75} className="text-ink-soft" aria-hidden />
                <span>Dasar perhitungan</span>
              </span>
              <ChevronDown
                size={15}
                className={cn(
                  'text-ink-soft transition-transform duration-200 motion-reduce:transition-none',
                  basisExpanded && 'rotate-180',
                )}
                aria-hidden
              />
            </button>
            {basisExpanded ? (
              <div className="border-t border-line/70 px-3.5 py-3 text-xs leading-relaxed text-ink-soft motion-safe:animate-fade-in">
                {insight.calculation_basis}
              </div>
            ) : null}
          </div>
        ) : null}

        {/* Ask i-AI Actions */}
        <section className="space-y-2.5 border-t border-line pt-4">
          <p className="text-xs font-semibold text-ink">
            Bahas insight ini bersama i-AI
          </p>

          <Button
            type="button"
            variant="primary"
            className="w-full"
            disabled={askingDisabled}
            onClick={() => handleAsk('general')}
          >
            <Sparkles size={16} strokeWidth={2} aria-hidden />
            <span>Tanyakan ke i-AI</span>
          </Button>

          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <Button
              type="button"
              variant="secondary"
              size="sm"
              disabled={askingDisabled}
              onClick={() => handleAsk('explain')}
              className="justify-start"
            >
              <MessageSquareText size={14} strokeWidth={1.75} aria-hidden />
              <span>Jelaskan lebih lanjut</span>
            </Button>
            <Button
              type="button"
              variant="secondary"
              size="sm"
              disabled={askingDisabled}
              onClick={() => handleAsk('action')}
              className="justify-start"
            >
              <MessageSquareText size={14} strokeWidth={1.75} aria-hidden />
              <span>Apa yang bisa saya lakukan?</span>
            </Button>
          </div>
        </section>
      </div>
    </Sheet>
  )
}
