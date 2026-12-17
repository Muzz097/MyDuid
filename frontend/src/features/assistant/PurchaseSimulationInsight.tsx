import { useEffect, useId, useState } from 'react'
import {
  AlertTriangle,
  ArrowRight,
  Calculator,
  Calendar,
  CheckCircle2,
  ChevronDown,
  HelpCircle,
  Info,
  ShieldAlert,
  ShoppingBag,
  Tag,
  Wallet,
  XCircle,
} from 'lucide-react'
import { Badge } from '@/components/ui/Badge'
import type {
  PurchaseSimulationAssessment,
  PurchaseSimulationBudgetItem,
  PurchaseSimulationPayload,
} from '@/features/assistant/apiTypes'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'

type PurchaseSimulationInsightProps = {
  simulation: PurchaseSimulationPayload
}

const percentFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 1,
})

const ASSESSMENT_CONFIG: Record<
  PurchaseSimulationAssessment,
  {
    label: string
    variant: 'income' | 'warn' | 'danger' | 'info'
    Icon: typeof CheckCircle2
    bannerClass: string
  }
> = {
  within_budget: {
    label: 'Dalam anggaran',
    variant: 'income',
    Icon: CheckCircle2,
    bannerClass:
      'border-income-100 bg-income-50/70 dark:border-income-500/20 dark:bg-income-500/10',
  },
  budget_warning: {
    label: 'Mendekati batas',
    variant: 'warn',
    Icon: AlertTriangle,
    bannerClass:
      'border-warn-100 bg-warn-100/60 dark:border-warn-500/25 dark:bg-warn-500/10',
  },
  over_budget: {
    label: 'Melewati anggaran',
    variant: 'danger',
    Icon: XCircle,
    bannerClass:
      'border-danger-100 bg-danger-100/60 dark:border-danger-500/25 dark:bg-danger-500/10',
  },
  insufficient_balance: {
    label: 'Saldo tidak cukup',
    variant: 'danger',
    Icon: Wallet,
    bannerClass:
      'border-danger-100 bg-danger-100/60 dark:border-danger-500/25 dark:bg-danger-500/10',
  },
  insufficient_data: {
    label: 'Data belum cukup',
    variant: 'info',
    Icon: HelpCircle,
    bannerClass:
      'border-info-100 bg-info-50/70 dark:border-info-500/25 dark:bg-info-500/10',
  },
}

const MISSING_LABELS: Record<string, string> = {
  category_not_selected: 'Kategori pembelian belum dipilih',
  wallet_not_selected: 'Dompet sumber dana belum dipilih',
  budget_not_available: 'Anggaran untuk cakupan ini belum tersedia',
  wallet_data_not_available: 'Data dompet aktif belum tersedia',
}

const ASSUMPTION_LABELS: Record<string, string> = {
  current_recorded_balance_is_used_as_the_starting_point:
    'Menggunakan saldo tercatat saat ini sebagai titik awal perhitungan.',
  purchase_is_treated_as_one_expense_without_split_allocations:
    'Pembelian dihitung sebagai satu pengeluaran penuh tanpa pemecahan alokasi.',
  unrecorded_income_and_obligations_are_not_projected:
    'Pemasukan dan kewajiban yang belum tercatat tidak diproyeksikan.',
  balance_is_not_a_historical_snapshot_for_the_selected_purchase_date:
    'Saldo bukan merupakan snapshot historis pada tanggal pembelian yang dipilih.',
}

function formatPurchaseDate(value: string): string {
  const date = new Date(value.includes('T') ? value : `${value}T00:00:00+07:00`)
  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

function formatBudgetTitle(row: PurchaseSimulationBudgetItem): string {
  if (row.category && row.wallet) {
    return `Anggaran ${row.category} (${row.wallet})`
  }
  if (row.category) return `Anggaran ${row.category}`
  if (row.wallet) return `Anggaran dompet ${row.wallet}`
  return 'Anggaran terkait'
}

function budgetUnavailableMessage(reason: string | null): string {
  switch (reason) {
    case 'no_budget_for_period':
      return 'Belum ada anggaran yang dibuat untuk bulan rencana pembelian ini.'
    case 'selection_incomplete_for_budget_scope':
      return 'Kategori atau dompet belum dipilih, sehingga dampak terhadap anggaran belum dapat dicocokkan.'
    default:
      return 'Tidak ada anggaran yang cocok dengan kategori atau dompet yang dipilih pada bulan ini.'
  }
}

function budgetStatusMeta(row: PurchaseSimulationBudgetItem): {
  label: string
  variant: 'income' | 'warn' | 'danger' | 'neutral'
  Icon: typeof CheckCircle2
  barClass: string
} {
  if (
    row.will_exceed === true ||
    row.status_after_estimate === 'over' ||
    row.status_after_estimate === 'exceeded'
  ) {
    return {
      label: 'Terlampaui',
      variant: 'danger',
      Icon: XCircle,
      barClass: 'bg-danger-500',
    }
  }
  if (row.status_after_estimate === 'warning') {
    return {
      label: 'Mendekati batas',
      variant: 'warn',
      Icon: AlertTriangle,
      barClass: 'bg-warn-500',
    }
  }
  if (
    row.status_after_estimate === 'healthy' ||
    row.status_after_estimate === 'safe' ||
    row.will_exceed === false
  ) {
    return {
      label: 'Aman',
      variant: 'income',
      Icon: CheckCircle2,
      barClass: 'bg-income-500',
    }
  }

  return {
    label: 'Terpantau',
    variant: 'neutral',
    Icon: Info,
    barClass: 'bg-brand-500',
  }
}

function AnimatedRupiah({
  from,
  to,
  className,
}: {
  from?: number | null
  to: number
  className?: string
}) {
  const [display, setDisplay] = useState(to)

  useEffect(() => {
    if (typeof window === 'undefined') return

    const prefersReducedMotion = window.matchMedia(
      '(prefers-reduced-motion: reduce)',
    ).matches
    const startVal = typeof from === 'number' ? from : 0

    if (prefersReducedMotion || startVal === to) {
      const id = window.requestAnimationFrame(() => setDisplay(to))
      return () => window.cancelAnimationFrame(id)
    }

    const duration = 420
    const startTime = performance.now()
    let rafId = 0

    const tick = (now: number) => {
      const elapsed = now - startTime
      const progress = Math.min(1, elapsed / duration)
      const eased = 1 - Math.pow(1 - progress, 3)
      setDisplay(Math.round(startVal + (to - startVal) * eased))
      if (progress < 1) {
        rafId = window.requestAnimationFrame(tick)
      }
    }

    rafId = window.requestAnimationFrame(tick)
    return () => window.cancelAnimationFrame(rafId)
  }, [from, to])

  return <span className={cn('tabular-nums', className)}>{formatRupiah(display)}</span>
}

function CoveragePill({
  covers,
  subject,
}: {
  covers: boolean | null
  subject: string
}) {
  if (covers === null) return null

  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium',
        covers
          ? 'bg-income-50 text-income-700 dark:bg-income-500/15 dark:text-income-400'
          : 'bg-danger-100 text-danger-700 dark:bg-danger-500/15 dark:text-danger-400',
      )}
    >
      {covers ? (
        <CheckCircle2 size={13} strokeWidth={2} aria-hidden />
      ) : (
        <XCircle size={13} strokeWidth={2} aria-hidden />
      )}
      <span>
        {covers ? `${subject} mencukupi` : `${subject} tidak mencukupi`}
      </span>
    </span>
  )
}

function BudgetImpactRow({ row }: { row: PurchaseSimulationBudgetItem }) {
  const [barReady, setBarReady] = useState(false)
  const meta = budgetStatusMeta(row)
  const StatusIcon = meta.Icon

  useEffect(() => {
    const id = window.requestAnimationFrame(() => setBarReady(true))
    return () => window.cancelAnimationFrame(id)
  }, [])

  const limit = row.limit_amount
  const beforePct =
    row.percent_before !== null
      ? Math.max(0, row.percent_before)
      : limit && limit > 0 && row.spent_before !== null
        ? Math.max(0, (row.spent_before / limit) * 100)
        : 0
  const afterPct =
    row.percent_after_estimate !== null
      ? Math.max(0, row.percent_after_estimate)
      : limit && limit > 0 && row.spent_after_estimate !== null
        ? Math.max(0, (row.spent_after_estimate / limit) * 100)
        : beforePct

  const beforeWidth = Math.min(100, beforePct)
  const afterWidth = Math.min(100, Math.max(beforeWidth, afterPct))
  const addedWidth = Math.max(0, afterWidth - beforeWidth)

  return (
    <div className="space-y-2.5 rounded-[var(--radius-control)] border border-line bg-page/60 p-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="text-xs font-semibold text-ink">
            {formatBudgetTitle(row)}
          </p>
          {limit !== null ? (
            <p className="mt-0.5 text-[11px] text-ink-soft tabular-nums">
              Batas: {formatRupiah(limit)}
            </p>
          ) : null}
        </div>
        <Badge variant={meta.variant} size="sm">
          <StatusIcon size={12} strokeWidth={2} aria-hidden />
          <span>{meta.label}</span>
        </Badge>
      </div>

      {limit !== null && row.spent_after_estimate !== null ? (
        <div className="space-y-1.5">
          <div
            role="progressbar"
            aria-label={`${formatBudgetTitle(row)}: estimasi ${percentFormatter.format(afterPct)} persen dari batas anggaran`}
            aria-valuemin={0}
            aria-valuemax={limit}
            aria-valuenow={row.spent_after_estimate}
            className="flex h-2.5 w-full overflow-hidden rounded-full bg-muted"
          >
            <div
              className="h-full bg-ink-soft/45 motion-safe:transition-[width] motion-safe:duration-500 ease-soft"
              style={{ width: barReady ? `${beforeWidth}%` : '0%' }}
            />
            {addedWidth > 0 ? (
              <div
                className={cn(
                  'h-full motion-safe:transition-[width] motion-safe:duration-700 ease-soft',
                  meta.barClass,
                )}
                style={{ width: barReady ? `${addedWidth}%` : '0%' }}
              />
            ) : null}
          </div>

          <div className="flex flex-wrap items-center justify-between gap-1 text-[11px] text-ink-soft tabular-nums">
            <span>
              Sebelum: {percentFormatter.format(beforePct)}% → Sesudah:{' '}
              <strong className="font-semibold text-ink">
                {percentFormatter.format(afterPct)}%
              </strong>
            </span>
            {row.remaining_after_estimate !== null ? (
              <span
                className={cn(
                  'font-medium',
                  row.remaining_after_estimate < 0
                    ? 'text-danger-700 dark:text-danger-400'
                    : 'text-ink-soft',
                )}
              >
                {row.remaining_after_estimate < 0
                  ? `Lebih ${formatRupiah(Math.abs(row.remaining_after_estimate))}`
                  : `Sisa ${formatRupiah(row.remaining_after_estimate)}`}
              </span>
            ) : null}
          </div>
        </div>
      ) : null}

      <div className="grid grid-cols-2 gap-2 border-t border-line/70 pt-2 text-xs">
        {row.spent_before !== null ? (
          <div>
            <p className="text-[11px] text-ink-soft">Terpakai sebelum</p>
            <p className="font-medium text-ink tabular-nums">
              {formatRupiah(row.spent_before)}
            </p>
          </div>
        ) : null}
        {row.spent_after_estimate !== null ? (
          <div>
            <p className="text-[11px] text-ink-soft">Estimasi sesudah</p>
            <p className="font-semibold text-ink tabular-nums">
              {formatRupiah(row.spent_after_estimate)}
            </p>
          </div>
        ) : null}
      </div>
    </div>
  )
}

export function PurchaseSimulationInsight({
  simulation,
}: PurchaseSimulationInsightProps) {
  const [detailsOpen, setDetailsOpen] = useState(false)
  const detailsId = useId()

  const { input, balance_impact, budget_impact, risk_indicators, data_quality } =
    simulation
  const assessmentMeta = ASSESSMENT_CONFIG[simulation.assessment]
  const AssessmentIcon = assessmentMeta.Icon

  const hasTotalBalance =
    balance_impact.total_before !== null &&
    balance_impact.total_after_estimate !== null
  const totalDelta =
    hasTotalBalance &&
    balance_impact.total_before !== null &&
    balance_impact.total_after_estimate !== null
      ? balance_impact.total_after_estimate - balance_impact.total_before
      : input.amount !== null
        ? -input.amount
        : null

  const walletImpact = balance_impact.wallet
  const hasWalletBalance =
    walletImpact !== null &&
    (walletImpact.before !== null || walletImpact.after_estimate !== null)

  const hasAssumptions = data_quality.assumptions.length > 0
  const hasLimitations = data_quality.limitations.length > 0
  const hasMissing = data_quality.missing.length > 0

  return (
    <div className="space-y-4 motion-safe:animate-fade-up">
      {/* A. Ringkasan simulasi */}
      <section className="space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <span className="inline-flex size-7 items-center justify-center rounded-full bg-brand-50 text-brand-700 dark:bg-brand-900/40 dark:text-brand-200">
              <ShoppingBag size={15} strokeWidth={2} aria-hidden />
            </span>
            <h3 className="text-sm font-semibold text-ink">
              Simulasi pembelian
            </h3>
          </div>

          <Badge variant={assessmentMeta.variant} size="md">
            <AssessmentIcon size={13} strokeWidth={2} aria-hidden />
            <span>{assessmentMeta.label}</span>
          </Badge>
        </div>

        <div
          className={cn(
            'rounded-[var(--radius-control)] border p-3',
            assessmentMeta.bannerClass,
          )}
        >
          <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            {input.description ? (
              <p className="text-sm font-semibold text-ink">
                {input.description}
              </p>
            ) : (
              <p className="text-xs font-medium text-ink-soft">
                Rencana pembelian
              </p>
            )}
            {input.amount !== null ? (
              <p className="text-lg font-bold text-ink tabular-nums">
                {formatRupiah(input.amount)}
              </p>
            ) : null}
          </div>

          {input.purchase_date || input.category || input.wallet ? (
            <div className="mt-2 flex flex-wrap gap-1.5">
              {input.purchase_date ? (
                <span className="inline-flex items-center gap-1 rounded-full border border-line bg-card/85 px-2 py-0.5 text-[11px] font-medium text-ink-soft">
                  <Calendar size={11} strokeWidth={2} aria-hidden />
                  <span>{formatPurchaseDate(input.purchase_date)}</span>
                </span>
              ) : null}
              {input.category ? (
                <span className="inline-flex items-center gap-1 rounded-full border border-line bg-card/85 px-2 py-0.5 text-[11px] font-medium text-ink-soft">
                  <Tag size={11} strokeWidth={2} aria-hidden />
                  <span>{input.category}</span>
                </span>
              ) : null}
              {input.wallet ? (
                <span className="inline-flex items-center gap-1 rounded-full border border-line bg-card/85 px-2 py-0.5 text-[11px] font-medium text-ink-soft">
                  <Wallet size={11} strokeWidth={2} aria-hidden />
                  <span>{input.wallet}</span>
                </span>
              ) : null}
            </div>
          ) : null}

          {simulation.summary ? (
            <p className="mt-2.5 text-xs leading-relaxed text-ink">
              {simulation.summary}
            </p>
          ) : null}
        </div>
      </section>

      {/* B. Dampak terhadap saldo */}
      <section className="space-y-2.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <span className="inline-flex size-7 items-center justify-center rounded-full bg-brand-50 text-brand-700 dark:bg-brand-900/40 dark:text-brand-200">
              <Wallet size={15} strokeWidth={2} aria-hidden />
            </span>
            <h4 className="text-sm font-semibold text-ink">
              Dampak terhadap saldo
            </h4>
          </div>
          <CoveragePill
            covers={balance_impact.total_covers_purchase}
            subject="Saldo total"
          />
        </div>

        {hasTotalBalance ? (
          <div className="rounded-[var(--radius-control)] border border-line bg-page/60 p-3">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
              <div>
                <p className="text-[11px] font-medium text-ink-soft">
                  Total saldo sebelum
                </p>
                <p className="mt-0.5 text-sm font-semibold text-ink tabular-nums">
                  {formatRupiah(balance_impact.total_before!)}
                </p>
              </div>

              <div className="flex items-center gap-1.5 text-xs font-medium text-expense-600 dark:text-expense-400">
                <ArrowRight size={14} strokeWidth={2} aria-hidden />
                {totalDelta !== null ? (
                  <span className="tabular-nums">
                    {totalDelta < 0 ? '−' : '+'}
                    {formatRupiah(Math.abs(totalDelta))}
                  </span>
                ) : null}
              </div>

              <div className="sm:text-right">
                <p className="text-[11px] font-medium text-ink-soft">
                  Estimasi saldo setelah
                </p>
                <p
                  className={cn(
                    'mt-0.5 text-base font-bold',
                    balance_impact.total_after_estimate! < 0
                      ? 'text-danger-700 dark:text-danger-400'
                      : 'text-ink',
                  )}
                >
                  <AnimatedRupiah
                    from={balance_impact.total_before}
                    to={balance_impact.total_after_estimate!}
                  />
                </p>
              </div>
            </div>
          </div>
        ) : (
          <p className="rounded-[var(--radius-control)] border border-line bg-muted/40 px-3 py-2.5 text-xs text-ink-soft">
            Data total saldo saat ini belum tersedia untuk dihitung.
          </p>
        )}

        {hasWalletBalance && walletImpact ? (
          <div className="rounded-[var(--radius-control)] border border-line bg-page/60 p-3">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
              <p className="text-xs font-semibold text-ink">
                {walletImpact.name
                  ? `Dompet ${walletImpact.name}`
                  : 'Dompet terpilih'}
              </p>
              <CoveragePill
                covers={walletImpact.covers_purchase}
                subject="Saldo dompet"
              />
            </div>

            <div className="grid grid-cols-2 gap-3 text-xs">
              {walletImpact.before !== null ? (
                <div>
                  <p className="text-[11px] text-ink-soft">Saldo sebelum</p>
                  <p className="mt-0.5 font-semibold text-ink tabular-nums">
                    {formatRupiah(walletImpact.before)}
                  </p>
                </div>
              ) : null}
              {walletImpact.after_estimate !== null ? (
                <div>
                  <p className="text-[11px] text-ink-soft">Estimasi setelah</p>
                  <p
                    className={cn(
                      'mt-0.5 font-bold',
                      walletImpact.after_estimate < 0
                        ? 'text-danger-700 dark:text-danger-400'
                        : 'text-ink',
                    )}
                  >
                    <AnimatedRupiah
                      from={walletImpact.before}
                      to={walletImpact.after_estimate}
                    />
                  </p>
                </div>
              ) : null}
            </div>
          </div>
        ) : null}
      </section>

      {/* C. Dampak terhadap anggaran */}
      <section className="space-y-2.5">
        <div className="flex items-center gap-2">
          <span className="inline-flex size-7 items-center justify-center rounded-full bg-brand-50 text-brand-700 dark:bg-brand-900/40 dark:text-brand-200">
            <Calculator size={15} strokeWidth={2} aria-hidden />
          </span>
          <h4 className="text-sm font-semibold text-ink">
            Dampak terhadap anggaran
          </h4>
        </div>

        {budget_impact.has_data && budget_impact.budgets.length > 0 ? (
          <div className="space-y-2">
            {budget_impact.budgets.map((row, index) => (
              <BudgetImpactRow
                key={`${row.scope ?? 'budget'}-${row.category ?? ''}-${row.wallet ?? ''}-${index}`}
                row={row}
              />
            ))}
          </div>
        ) : (
          <div className="flex items-start gap-2.5 rounded-[var(--radius-control)] border border-line bg-muted/40 p-3 text-xs text-ink-soft">
            <Info size={15} strokeWidth={2} className="mt-0.5 shrink-0" aria-hidden />
            <p className="leading-relaxed">
              {budgetUnavailableMessage(budget_impact.reason)}
            </p>
          </div>
        )}
      </section>

      {/* D. Risiko dan kualitas data */}
      {risk_indicators.length > 0 || hasMissing || hasAssumptions || hasLimitations ? (
        <section className="space-y-2.5">
          {risk_indicators.length > 0 ? (
            <div className="space-y-1.5">
              <div className="flex items-center gap-2">
                <span className="inline-flex size-7 items-center justify-center rounded-full bg-warn-100 text-warn-700 dark:bg-warn-500/15 dark:text-warn-400">
                  <ShieldAlert size={15} strokeWidth={2} aria-hidden />
                </span>
                <h4 className="text-sm font-semibold text-ink">
                  Hal yang perlu diperhatikan
                </h4>
              </div>

              <ul className="space-y-1.5">
                {risk_indicators.map((risk, index) => {
                  const isHigh = risk.level === 'high'
                  const isMedium = risk.level === 'medium'
                  return (
                    <li
                      key={`${risk.key}-${index}`}
                      className={cn(
                        'flex items-start gap-2 rounded-[var(--radius-control)] border px-3 py-2 text-xs leading-relaxed',
                        isHigh
                          ? 'border-danger-100 bg-danger-100/50 text-danger-700 dark:border-danger-500/25 dark:bg-danger-500/10 dark:text-danger-400'
                          : isMedium
                            ? 'border-warn-100 bg-warn-100/50 text-warn-700 dark:border-warn-500/25 dark:bg-warn-500/10 dark:text-warn-400'
                            : 'border-info-100 bg-info-50/50 text-info-700 dark:border-info-500/25 dark:bg-info-500/10 dark:text-info-400',
                      )}
                    >
                      {isHigh ? (
                        <XCircle
                          size={14}
                          strokeWidth={2}
                          className="mt-0.5 shrink-0"
                          aria-hidden
                        />
                      ) : (
                        <AlertTriangle
                          size={14}
                          strokeWidth={2}
                          className="mt-0.5 shrink-0"
                          aria-hidden
                        />
                      )}
                      <span>{risk.message}</span>
                    </li>
                  )
                })}
              </ul>
            </div>
          ) : null}

          {hasMissing ? (
            <div className="rounded-[var(--radius-control)] border border-line bg-muted/40 px-3 py-2.5 text-xs text-ink-soft">
              <p className="font-semibold text-ink">Data yang belum lengkap:</p>
              <ul className="mt-1 list-disc space-y-0.5 pl-4">
                {data_quality.missing.map((item) => (
                  <li key={item}>{MISSING_LABELS[item] ?? item}</li>
                ))}
              </ul>
            </div>
          ) : null}

          <div>
            <button
              type="button"
              aria-expanded={detailsOpen}
              aria-controls={detailsId}
              onClick={() => setDetailsOpen((prev) => !prev)}
              className="flex min-h-11 w-full items-center justify-between gap-2 rounded-[var(--radius-control)] border border-line bg-page/60 px-3 py-2 text-left text-xs font-medium text-ink transition hover:bg-muted/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
            >
              <span>Asumsi, dasar perhitungan &amp; keterbatasan simulasi</span>
              <ChevronDown
                size={15}
                strokeWidth={2}
                aria-hidden
                className={cn(
                  'shrink-0 text-ink-soft motion-safe:transition-transform motion-safe:duration-200',
                  detailsOpen && 'rotate-180',
                )}
              />
            </button>

            {detailsOpen ? (
              <div
                id={detailsId}
                className="mt-2 space-y-3 rounded-[var(--radius-control)] border border-line bg-page/40 p-3 text-xs leading-relaxed text-ink-soft motion-safe:animate-fade-in"
              >
                <div>
                  <p className="font-semibold text-ink">Dasar perhitungan</p>
                  <p className="mt-1">
                    Simulasi menghitung selisih dari saldo dompet aktif saat ini
                    serta membandingkan nominal pembelian terhadap anggaran yang
                    berlaku pada bulan rencana.
                  </p>
                </div>

                {hasAssumptions ? (
                  <div>
                    <p className="font-semibold text-ink">Asumsi simulasi</p>
                    <ul className="mt-1 list-disc space-y-1 pl-4">
                      {data_quality.assumptions.map((item) => (
                        <li key={item}>{ASSUMPTION_LABELS[item] ?? item}</li>
                      ))}
                    </ul>
                  </div>
                ) : null}

                {hasLimitations ? (
                  <div>
                    <p className="font-semibold text-ink">
                      Keterbatasan simulasi
                    </p>
                    <ul className="mt-1 list-disc space-y-1 pl-4">
                      {data_quality.limitations.map((item, idx) => (
                        <li key={idx}>{item}</li>
                      ))}
                    </ul>
                  </div>
                ) : (
                  <p className="font-medium text-ink">
                    Simulasi ini hanya bersifat estimasi dan bukan jaminan bahwa
                    pembelian aman secara finansial.
                  </p>
                )}
              </div>
            ) : null}
          </div>
        </section>
      ) : null}

      {/* E. Akses lanjut percakapan */}
      <p className="border-t border-line/70 pt-2.5 text-[11px] leading-relaxed text-ink-soft">
        Ingin mencoba nominal, kategori, atau dompet lain? Lanjutkan konsultasi
        langsung melalui kolom chat i-AI di bawah.
      </p>
    </div>
  )
}
