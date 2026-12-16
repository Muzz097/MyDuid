import { BarChart3, CalendarClock, TrendingDown, TrendingUp } from 'lucide-react'
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import type {
  InsightMetric,
  InsightPeriod,
  SpendingTrendsSeries,
} from '@/features/assistant/apiTypes'
import { formatCompact, formatRupiah } from '@/lib/money'

type SpendingTrendsInsightProps = {
  metrics: InsightMetric[]
  has_data: boolean
  series: SpendingTrendsSeries | null
  /** Periode sumber; dipakai bila series.period kosong. */
  period?: InsightPeriod | null
  /** Sembunyikan label periode bila sudah ditampilkan di luar komponen. */
  hidePeriodLabel?: boolean
}

const WEEKDAY_LABELS: Record<string, { short: string; full: string }> = {
  monday: { short: 'Sen', full: 'Senin' },
  tuesday: { short: 'Sel', full: 'Selasa' },
  wednesday: { short: 'Rab', full: 'Rabu' },
  thursday: { short: 'Kam', full: 'Kamis' },
  friday: { short: 'Jum', full: 'Jumat' },
  saturday: { short: 'Sab', full: 'Sabtu' },
  sunday: { short: 'Min', full: 'Minggu' },
}

const percentFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 2,
})

function formatMonthShort(ym: string): string {
  const [y, m] = ym.split('-').map(Number)
  if (!y || !m) return ym

  return new Date(Date.UTC(y, m - 1, 1)).toLocaleDateString('id-ID', {
    month: 'short',
    year: '2-digit',
    timeZone: 'UTC',
  })
}

function formatMonthLong(ym: string): string {
  const [y, m] = ym.split('-').map(Number)
  if (!y || !m) return ym

  return new Date(Date.UTC(y, m - 1, 1)).toLocaleDateString('id-ID', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  })
}

function formatDate(value: string): string {
  const date = new Date(value.includes('T') ? value : `${value}T00:00:00`)
  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

function formatPeriod(period: InsightPeriod | null): string | null {
  if (!period) return null
  if (period.label && period.label !== 'Rentang khusus') return period.label

  const from = formatDate(period.from)
  const to = formatDate(period.to)
  return from === to ? from : `${from} – ${to}`
}

function formatMomChange(value: number): string {
  if (value > 0) return `naik ${percentFormatter.format(value)}%`
  if (value < 0) return `turun ${percentFormatter.format(Math.abs(value))}%`
  return 'sama (0%)'
}

function InsightSection({
  title,
  icon: Icon,
  children,
}: {
  title: string
  icon: typeof BarChart3
  children: React.ReactNode
}) {
  return (
    <section className="space-y-3">
      <div className="flex items-center gap-2">
        <span className="inline-flex size-7 items-center justify-center rounded-full bg-brand-50 text-brand-700 dark:bg-brand-900/40 dark:text-brand-200">
          <Icon size={15} strokeWidth={2} aria-hidden />
        </span>
        <h3 className="text-sm font-semibold text-ink">{title}</h3>
      </div>
      {children}
    </section>
  )
}

function EmptyTrendsState() {
  return (
    <div className="flex flex-col items-center justify-center py-8 text-center">
      <span className="mb-2 inline-flex size-10 items-center justify-center rounded-xl bg-muted text-ink-soft">
        <BarChart3 size={20} strokeWidth={1.75} aria-hidden />
      </span>
      <p className="text-sm font-medium text-ink">Belum ada data tren</p>
      <p className="mt-0.5 max-w-xs text-xs text-ink-soft">
        Catat transaksi di beberapa bulan agar pola pemasukan dan pengeluaran
        dapat ditampilkan.
      </p>
    </div>
  )
}

export function SpendingTrendsInsight({
  metrics,
  has_data,
  series,
  period = null,
  hidePeriodLabel = false,
}: SpendingTrendsInsightProps) {
  const monthly = series?.monthly ?? []
  const weekdayPattern = series?.weekday_pattern ?? []
  const partialMonths = series?.partial_months ?? []
  const momChange = series?.month_over_month_change_percent ?? null

  const monthlyChartData = monthly.map((row) => ({
    label: formatMonthShort(row.month),
    fullLabel: row.is_partial
      ? `${formatMonthLong(row.month)} (bulan berjalan)`
      : formatMonthLong(row.month),
    income: row.income,
    expense: row.expense,
    isPartial: row.is_partial,
  }))

  const weekdayChartData = weekdayPattern.map((row) => {
    const labels = WEEKDAY_LABELS[row.key] ?? {
      short: row.key,
      full: row.key,
    }
    return {
      label: labels.short,
      fullLabel: labels.full,
      total: row.total,
      count: row.count,
      average: row.average_per_occurrence,
    }
  })

  const hasMonthlyActivity = monthlyChartData.some(
    (row) => row.income > 0 || row.expense > 0,
  )
  const hasWeekdayActivity = weekdayChartData.some((row) => row.total > 0)

  const averageMetric = metrics.find(
    (metric) => metric.key === 'average_monthly_expense',
  )
  const highestMetric = metrics.find(
    (metric) => metric.key === 'highest_expense_month',
  )
  const lowestMetric = metrics.find(
    (metric) => metric.key === 'lowest_expense_month',
  )
  const hasSummary =
    Boolean(averageMetric) ||
    Boolean(highestMetric) ||
    Boolean(lowestMetric) ||
    momChange !== null

  const resolvedPeriod = formatPeriod(series?.period ?? period)
  const showContent = has_data && (hasMonthlyActivity || hasSummary || hasWeekdayActivity)

  if (!showContent) {
    return (
      <InsightSection title="Tren pengeluaran" icon={BarChart3}>
        {!hidePeriodLabel && resolvedPeriod ? (
          <p className="text-[11px] font-medium text-ink-soft">{resolvedPeriod}</p>
        ) : null}
        <EmptyTrendsState />
      </InsightSection>
    )
  }

  const denseMonths = monthlyChartData.length > 6

  return (
    <InsightSection title="Tren pengeluaran" icon={BarChart3}>
      <div className="space-y-4">
        {!hidePeriodLabel && resolvedPeriod ? (
          <p className="text-[11px] font-medium text-ink-soft">{resolvedPeriod}</p>
        ) : null}

        {partialMonths.length > 0 ? (
          <p className="rounded-[var(--radius-control)] bg-muted/70 px-2.5 py-2 text-[11px] leading-relaxed text-ink-soft">
            Bulan{' '}
            {partialMonths.map((month) => formatMonthLong(month)).join(', ')}{' '}
            masih berjalan (parsial), jadi angkanya belum mewakili satu bulan
            penuh.
          </p>
        ) : null}

        {hasMonthlyActivity ? (
          <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-3 text-[11px] text-ink-soft">
              <span className="inline-flex items-center gap-1.5">
                <span
                  className="size-2.5 rounded-full bg-income-500"
                  aria-hidden
                />
                Pemasukan
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span
                  className="size-2.5 rounded-full bg-expense-500"
                  aria-hidden
                />
                Pengeluaran
              </span>
              {partialMonths.length > 0 ? (
                <span className="inline-flex items-center gap-1.5">
                  <span
                    className="size-2.5 rounded-sm border border-dashed border-ink-soft/50 bg-muted"
                    aria-hidden
                  />
                  Bulan parsial
                </span>
              ) : null}
            </div>

            <div className="h-48 w-full min-w-0 sm:h-56">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart
                  data={monthlyChartData}
                  margin={{
                    top: 8,
                    right: 4,
                    left: denseMonths ? -16 : -8,
                    bottom: 0,
                  }}
                  barCategoryGap={denseMonths ? '18%' : '24%'}
                >
                  <CartesianGrid
                    strokeDasharray="3 3"
                    vertical={false}
                    stroke="var(--color-line)"
                  />
                  <XAxis
                    dataKey="label"
                    interval={denseMonths ? 'preserveStartEnd' : 0}
                    tick={{ fill: 'var(--color-ink-soft)', fontSize: 10 }}
                    tickLine={false}
                    axisLine={false}
                  />
                  <YAxis
                    tickFormatter={(value: number) =>
                      formatCompact(value).replace('Rp', '')
                    }
                    tick={{ fill: 'var(--color-ink-soft)', fontSize: 10 }}
                    tickLine={false}
                    axisLine={false}
                    width={48}
                  />
                  <Tooltip
                    cursor={{ fill: 'var(--color-muted)', opacity: 0.45 }}
                    content={({ active, payload }) => {
                      if (!active || !payload?.length) return null
                      const row = payload[0]?.payload as
                        | (typeof monthlyChartData)[number]
                        | undefined
                      if (!row) return null

                      return (
                        <div className="rounded-[var(--radius-control)] border border-line bg-card px-3 py-2 text-xs shadow-md">
                          <p className="font-semibold text-ink">{row.fullLabel}</p>
                          <div className="mt-1.5 space-y-1 tabular-nums">
                            <p className="flex items-center justify-between gap-4 text-income-600 dark:text-income-400">
                              <span>Pemasukan</span>
                              <span className="font-semibold">
                                {formatRupiah(row.income)}
                              </span>
                            </p>
                            <p className="flex items-center justify-between gap-4 text-expense-600 dark:text-expense-400">
                              <span>Pengeluaran</span>
                              <span className="font-semibold">
                                {formatRupiah(row.expense)}
                              </span>
                            </p>
                          </div>
                        </div>
                      )
                    }}
                  />
                  <Bar
                    dataKey="income"
                    name="Pemasukan"
                    radius={[4, 4, 0, 0]}
                    maxBarSize={denseMonths ? 16 : 22}
                  >
                    {monthlyChartData.map((row, index) => (
                      <Cell
                        key={`income-${row.label}-${index}`}
                        fill="var(--color-income-500)"
                        fillOpacity={row.isPartial ? 0.45 : 1}
                      />
                    ))}
                  </Bar>
                  <Bar
                    dataKey="expense"
                    name="Pengeluaran"
                    radius={[4, 4, 0, 0]}
                    maxBarSize={denseMonths ? 16 : 22}
                  >
                    {monthlyChartData.map((row, index) => (
                      <Cell
                        key={`expense-${row.label}-${index}`}
                        fill="var(--color-expense-500)"
                        fillOpacity={row.isPartial ? 0.45 : 1}
                      />
                    ))}
                  </Bar>
                </BarChart>
              </ResponsiveContainer>
            </div>
          </div>
        ) : null}

        {hasSummary ? (
          <div className="grid gap-2 sm:grid-cols-2">
            {averageMetric ? (
              <div className="rounded-[var(--radius-control)] bg-muted/70 p-3">
                <p className="text-[11px] font-medium text-ink-soft">
                  {averageMetric.label}
                </p>
                <p className="mt-1 text-base font-semibold tabular-nums text-ink">
                  {formatRupiah(averageMetric.amount)}
                </p>
                {momChange !== null ? (
                  <p className="mt-1 text-[11px] tabular-nums text-ink-soft">
                    Perubahan antarbulan penuh terakhir:{' '}
                    {formatMomChange(momChange)}
                  </p>
                ) : null}
              </div>
            ) : momChange !== null ? (
              <div className="rounded-[var(--radius-control)] bg-muted/70 p-3">
                <p className="text-[11px] font-medium text-ink-soft">
                  Perubahan antarbulan
                </p>
                <p className="mt-1 text-sm font-semibold tabular-nums text-ink">
                  {formatMomChange(momChange)}
                </p>
              </div>
            ) : null}

            {highestMetric ? (
              <div className="rounded-[var(--radius-control)] bg-expense-50 p-3 dark:bg-expense-500/10">
                <div className="flex items-center justify-between gap-2">
                  <p className="text-[11px] font-medium text-ink-soft">
                    {highestMetric.label}
                  </p>
                  <TrendingUp
                    size={14}
                    className="text-expense-500"
                    aria-hidden
                  />
                </div>
                <p className="mt-1 text-base font-semibold tabular-nums text-expense-600 dark:text-expense-400">
                  {formatRupiah(highestMetric.amount)}
                </p>
                {highestMetric.month ? (
                  <p className="mt-1 text-[11px] text-ink-soft">
                    {formatMonthLong(highestMetric.month)}
                  </p>
                ) : null}
              </div>
            ) : null}

            {lowestMetric ? (
              <div className="rounded-[var(--radius-control)] bg-income-50 p-3 dark:bg-income-500/10">
                <div className="flex items-center justify-between gap-2">
                  <p className="text-[11px] font-medium text-ink-soft">
                    {lowestMetric.label}
                  </p>
                  <TrendingDown
                    size={14}
                    className="text-income-500"
                    aria-hidden
                  />
                </div>
                <p className="mt-1 text-base font-semibold tabular-nums text-income-700 dark:text-income-400">
                  {formatRupiah(lowestMetric.amount)}
                </p>
                {lowestMetric.month ? (
                  <p className="mt-1 text-[11px] text-ink-soft">
                    {formatMonthLong(lowestMetric.month)}
                  </p>
                ) : null}
              </div>
            ) : null}
          </div>
        ) : null}

        {hasWeekdayActivity ? (
          <div className="space-y-2 border-t border-line pt-3">
            <div className="flex items-center gap-2">
              <CalendarClock
                size={14}
                className="text-ink-soft"
                aria-hidden
              />
              <p className="text-xs font-semibold text-ink">
                Pola pengeluaran per hari
              </p>
            </div>

            <div className="h-40 w-full min-w-0 sm:h-44">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart
                  data={weekdayChartData}
                  margin={{ top: 8, right: 4, left: -8, bottom: 0 }}
                >
                  <CartesianGrid
                    strokeDasharray="3 3"
                    vertical={false}
                    stroke="var(--color-line)"
                  />
                  <XAxis
                    dataKey="label"
                    tick={{ fill: 'var(--color-ink-soft)', fontSize: 10 }}
                    tickLine={false}
                    axisLine={false}
                  />
                  <YAxis
                    tickFormatter={(value: number) =>
                      formatCompact(value).replace('Rp', '')
                    }
                    tick={{ fill: 'var(--color-ink-soft)', fontSize: 10 }}
                    tickLine={false}
                    axisLine={false}
                    width={48}
                  />
                  <Tooltip
                    cursor={{ fill: 'var(--color-muted)', opacity: 0.45 }}
                    content={({ active, payload }) => {
                      if (!active || !payload?.length) return null
                      const row = payload[0]?.payload as
                        | (typeof weekdayChartData)[number]
                        | undefined
                      if (!row) return null

                      return (
                        <div className="rounded-[var(--radius-control)] border border-line bg-card px-3 py-2 text-xs shadow-md">
                          <p className="font-semibold text-ink">{row.fullLabel}</p>
                          <div className="mt-1 space-y-0.5 tabular-nums text-ink-soft">
                            <p>
                              Total:{' '}
                              <span className="font-semibold text-ink">
                                {formatRupiah(row.total)}
                              </span>
                            </p>
                            <p>{row.count} transaksi</p>
                            <p>
                              Rata-rata:{' '}
                              <span className="font-semibold text-ink">
                                {formatRupiah(row.average)}
                              </span>
                            </p>
                          </div>
                        </div>
                      )
                    }}
                  />
                  <Bar
                    dataKey="total"
                    name="Total"
                    fill="var(--color-brand-500)"
                    radius={[4, 4, 0, 0]}
                    maxBarSize={28}
                  />
                </BarChart>
              </ResponsiveContainer>
            </div>
          </div>
        ) : null}
      </div>
    </InsightSection>
  )
}
