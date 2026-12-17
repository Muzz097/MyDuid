import {
  ArrowDownLeft,
  ArrowUpRight,
  Landmark,
  ReceiptText,
  ShoppingBag,
  Tags,
  WalletCards,
} from 'lucide-react'
import type {
  InsightBreakdownItem,
  InsightMetric,
  InsightPeriod,
  InsightSource,
  InsightTransactionReference,
  SpendingTrendsSeries,
  StructuredInsight,
} from '@/features/assistant/apiTypes'
import { PurchaseSimulationInsight } from '@/features/assistant/PurchaseSimulationInsight'
import { SpendingTrendsInsight } from '@/features/assistant/SpendingTrendsInsight'
import { formatRupiah } from '@/lib/money'

type InsightData = Pick<
  InsightSource,
  'metrics' | 'breakdown' | 'references' | 'has_data' | 'period' | 'simulation'
>

type InsightRendererProps = {
  insight: StructuredInsight
}

type InsightSectionProps = {
  title: string
  icon: typeof Tags
  children: React.ReactNode
}

const percentFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 2,
})

function formatPercent(value: number): string {
  const sign = value > 0 ? '+' : ''
  return `${sign}${percentFormatter.format(value)}%`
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
  // "Rentang khusus" hanya penanda jenis periode; tampilkan tanggal aslinya.
  if (period.label && period.label !== 'Rentang khusus') return period.label

  const from = formatDate(period.from)
  const to = formatDate(period.to)
  return from === to ? from : `${from} – ${to}`
}

function InsightSection({ title, icon: Icon, children }: InsightSectionProps) {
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

function MetricTile({
  metric,
  emphasis,
}: {
  metric: InsightMetric
  emphasis: 'income' | 'expense' | 'neutral'
}) {
  const tone =
    emphasis === 'income'
      ? 'bg-income-50 text-income-700 dark:bg-income-500/10 dark:text-income-400'
      : emphasis === 'expense'
        ? 'bg-expense-50 text-expense-600 dark:bg-expense-500/10 dark:text-expense-400'
        : 'bg-brand-50 text-brand-700 dark:bg-brand-900/40 dark:text-brand-200'

  return (
    <div className={`min-w-0 rounded-[var(--radius-control)] p-3 ${tone}`}>
      <p className="text-xs font-medium opacity-80">{metric.label}</p>
      <p className="mt-1 break-words text-base font-semibold tabular-nums">
        {formatRupiah(metric.amount)}
      </p>
      {metric.trend_percent !== null ? (
        <p className="mt-1 text-[11px] font-medium tabular-nums">
          {formatPercent(metric.trend_percent)} dari periode sebelumnya
        </p>
      ) : null}
    </div>
  )
}

export function FinancialSummaryInsight({ data }: { data: InsightData }) {
  if (!data.has_data || data.metrics.length === 0) return null

  return (
    <InsightSection title="Ringkasan finansial" icon={Landmark}>
      <div className="grid gap-2 sm:grid-cols-3">
        {data.metrics.map((metric) => {
          const emphasis =
            metric.key === 'income'
              ? 'income'
              : metric.key === 'expense'
                ? 'expense'
                : 'neutral'

          return (
            <MetricTile
              key={`${metric.source_tool}-${metric.key}`}
              metric={metric}
              emphasis={emphasis}
            />
          )
        })}
      </div>
    </InsightSection>
  )
}

function BreakdownBar({ item }: { item: InsightBreakdownItem }) {
  if (item.share_percent === null || item.share_percent === undefined) {
    return null
  }

  const percentage = Math.min(100, Math.max(0, item.share_percent))

  return (
    <div
      className="h-1.5 overflow-hidden rounded-full bg-muted"
      role="progressbar"
      aria-label={`${item.label}: ${percentFormatter.format(item.share_percent)} persen`}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={percentage}
    >
      <div
        className="h-full rounded-full bg-brand-500"
        style={{ width: `${percentage}%` }}
      />
    </div>
  )
}

export function CategoryBreakdownInsight({ data }: { data: InsightData }) {
  const items = data.breakdown.filter((item) => item.kind === 'category')
  if (!data.has_data || items.length === 0) return null

  return (
    <InsightSection title="Rincian kategori" icon={Tags}>
      <div className="space-y-3">
        {items.map((item) => (
          <div
            key={`${item.source_tool}-${item.label}`}
            className="space-y-1.5"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate text-sm font-medium text-ink">
                  {item.label}
                </p>
                {item.count !== null && item.count !== undefined ? (
                  <p className="text-[11px] text-ink-soft">
                    {item.count} transaksi
                  </p>
                ) : null}
              </div>
              <div className="shrink-0 text-right">
                <p className="text-sm font-semibold tabular-nums text-ink">
                  {formatRupiah(item.amount)}
                </p>
                {item.share_percent !== null &&
                item.share_percent !== undefined ? (
                  <p className="text-[11px] tabular-nums text-ink-soft">
                    {percentFormatter.format(item.share_percent)}%
                  </p>
                ) : null}
              </div>
            </div>
            <BreakdownBar item={item} />
          </div>
        ))}
      </div>
    </InsightSection>
  )
}

function WalletDetail({
  label,
  amount,
}: {
  label: string
  amount: number | null
}) {
  if (amount === null) return null

  return (
    <div className="flex items-center justify-between gap-3 text-xs">
      <span className="text-ink-soft">{label}</span>
      <span className="font-medium tabular-nums text-ink">
        {formatRupiah(amount)}
      </span>
    </div>
  )
}

export function WalletActivityInsight({ data }: { data: InsightData }) {
  const wallets = data.breakdown.filter((item) => item.kind === 'wallet')
  const totalBalance = data.metrics.find(
    (metric) => metric.key === 'total_current_balance',
  )
  if (!data.has_data || (wallets.length === 0 && !totalBalance)) return null

  return (
    <InsightSection title="Aktivitas dompet" icon={WalletCards}>
      {totalBalance ? (
        <div className="rounded-[var(--radius-control)] bg-brand-50 px-3 py-2.5 dark:bg-brand-900/40">
          <p className="text-xs text-ink-soft">{totalBalance.label}</p>
          <p className="mt-1 text-lg font-semibold tabular-nums text-ink">
            {formatRupiah(totalBalance.amount)}
          </p>
        </div>
      ) : null}

      {wallets.length > 0 ? (
        <div className="divide-y divide-line rounded-[var(--radius-control)] border border-line">
          {wallets.map((item) => (
            <div
              key={`${item.source_tool}-${item.label}`}
              className="space-y-2 p-3"
            >
              <div className="flex items-start justify-between gap-3">
                <div>
                  <p className="text-sm font-medium text-ink">{item.label}</p>
                  <p className="text-[11px] text-ink-soft">Saldo saat ini</p>
                  {item.count !== null && item.count !== undefined ? (
                    <p className="text-[11px] text-ink-soft">
                      {item.count} transaksi
                    </p>
                  ) : null}
                </div>
                <p className="max-w-[45%] break-words text-right text-sm font-semibold tabular-nums text-ink">
                  {formatRupiah(item.amount)}
                </p>
              </div>
              <WalletDetail label="Pemasukan" amount={item.income ?? null} />
              <WalletDetail label="Pengeluaran" amount={item.expense ?? null} />
              <WalletDetail
                label="Transfer masuk"
                amount={item.transfer_in ?? null}
              />
              <WalletDetail
                label="Transfer keluar"
                amount={item.transfer_out ?? null}
              />
            </div>
          ))}
        </div>
      ) : null}
    </InsightSection>
  )
}

function TransactionMeta({ reference }: { reference: InsightTransactionReference }) {
  const details = [reference.category, reference.wallet].filter(
    (item): item is string => Boolean(item),
  )

  return (
    <p className="text-[11px] text-ink-soft">
      {formatDate(reference.date)}
      {details.length > 0 ? ` · ${details.join(' · ')}` : null}
    </p>
  )
}

export function LargestExpenseInsight({ data }: { data: InsightData }) {
  const reference = data.references[0]
  const metric = data.metrics.find((item) => item.key === 'largest_expense')
  if (!data.has_data || (!reference && !metric)) return null

  const amount = reference?.amount ?? metric?.amount
  if (amount === undefined) return null

  return (
    <InsightSection title="Pengeluaran terbesar" icon={ShoppingBag}>
      <div className="rounded-[var(--radius-control)] border border-expense-100 bg-expense-50 p-3 dark:border-expense-500/30 dark:bg-expense-500/10">
        <p className="text-xl font-semibold tabular-nums text-expense-600 dark:text-expense-400">
          {formatRupiah(amount)}
        </p>
        {reference ? (
          <>
            <TransactionMeta reference={reference} />
            {reference.notes ? (
              <p className="mt-1 text-sm text-ink">{reference.notes}</p>
            ) : null}
          </>
        ) : null}
      </div>
    </InsightSection>
  )
}

export function RecentTransactionsInsight({ data }: { data: InsightData }) {
  if (!data.has_data || data.references.length === 0) return null

  return (
    <InsightSection title="Transaksi terbaru" icon={ArrowDownLeft}>
      <ul className="divide-y divide-line rounded-[var(--radius-control)] border border-line">
        {data.references.map((reference, index) => {
          const isIncome = reference.direction === 'income'
          const isExpense = reference.direction === 'expense'
          const Icon = isIncome
            ? ArrowUpRight
            : isExpense
              ? ArrowDownLeft
              : ReceiptText

          return (
            <li
              key={`${reference.source_tool}-${reference.date}-${reference.amount}-${index}`}
              className="flex items-start gap-2.5 p-3"
            >
              <span
                className={`mt-0.5 inline-flex size-7 shrink-0 items-center justify-center rounded-full ${
                  isIncome
                    ? 'bg-income-50 text-income-700 dark:bg-income-500/10 dark:text-income-400'
                    : isExpense
                      ? 'bg-expense-50 text-expense-600 dark:bg-expense-500/10 dark:text-expense-400'
                      : 'bg-muted text-ink-soft'
                }`}
              >
                <Icon size={14} strokeWidth={2} aria-hidden />
              </span>
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium text-ink">
                  {reference.notes ??
                    reference.category ??
                    (isIncome ? 'Pemasukan' : 'Transaksi')}
                </p>
                <TransactionMeta reference={reference} />
              </div>
              <p
                className={`max-w-[45%] break-words text-right text-sm font-semibold tabular-nums ${
                  isIncome
                    ? 'text-income-700 dark:text-income-400'
                    : isExpense
                      ? 'text-expense-600 dark:text-expense-400'
                      : 'text-ink'
                }`}
              >
                {isIncome ? '+' : isExpense ? '-' : ''}
                {formatRupiah(reference.amount)}
              </p>
            </li>
          )
        })}
      </ul>
    </InsightSection>
  )
}

function resolveSeriesForSource(
  source: InsightSource,
  insightSeries: SpendingTrendsSeries[] | undefined,
  seriesIndex: number,
): SpendingTrendsSeries | null {
  if (source.series) return source.series
  if (!insightSeries || insightSeries.length === 0) return null

  const matching = insightSeries.filter(
    (item) => item.source_tool === source.tool,
  )
  if (matching.length === 1) return matching[0]
  if (matching[seriesIndex]) return matching[seriesIndex]
  return insightSeries[seriesIndex] ?? null
}

function InsightByType({
  type,
  data,
  series = null,
  hidePeriodLabel = false,
}: {
  type: StructuredInsight['type']
  data: InsightData
  series?: SpendingTrendsSeries | null
  hidePeriodLabel?: boolean
}) {
  switch (type) {
    case 'financial_summary':
      return <FinancialSummaryInsight data={data} />
    case 'category_breakdown':
      return <CategoryBreakdownInsight data={data} />
    case 'wallet_activity':
      return <WalletActivityInsight data={data} />
    case 'largest_expense':
      return <LargestExpenseInsight data={data} />
    case 'recent_transactions':
      return <RecentTransactionsInsight data={data} />
    case 'spending_trends':
      return (
        <SpendingTrendsInsight
          metrics={data.metrics}
          has_data={data.has_data}
          series={series}
          period={data.period ?? null}
          hidePeriodLabel={hidePeriodLabel}
        />
      )
    case 'purchase_simulation':
      return data.simulation ? (
        <PurchaseSimulationInsight simulation={data.simulation} />
      ) : null
    case 'combined':
      return null
  }
}

function hasRenderableInsight(type: StructuredInsight['type'], data: InsightData) {
  switch (type) {
    case 'financial_summary':
      return data.metrics.length > 0
    case 'category_breakdown':
      return data.breakdown.some((item) => item.kind === 'category')
    case 'wallet_activity':
      return (
        data.breakdown.some((item) => item.kind === 'wallet') ||
        data.metrics.some((item) => item.key === 'total_current_balance')
      )
    case 'largest_expense':
      return (
        data.references.length > 0 ||
        data.metrics.some((item) => item.key === 'largest_expense')
      )
    case 'recent_transactions':
      return data.references.length > 0
    case 'spending_trends':
      // Empty state tetap ditampilkan agar pengguna tahu data belum cukup.
      return true
    case 'purchase_simulation':
      return Boolean(data.simulation)
    case 'combined':
      return false
  }
}

export function CombinedInsight({ insight }: { insight: StructuredInsight }) {
  const sources = insight.sources.filter(
    (source) =>
      source.has_data ||
      source.insight_type === 'spending_trends' ||
      source.insight_type === 'purchase_simulation',
  )
  if (sources.length === 0) return null

  let trendsSeriesIndex = 0

  return (
    <div className="divide-y divide-line overflow-hidden rounded-[var(--radius-card)] border border-line bg-card shadow-xs">
      {sources.map((source, index) => {
        const period = formatPeriod(source.period)
        const series =
          source.insight_type === 'spending_trends'
            ? resolveSeriesForSource(
                source,
                insight.series,
                trendsSeriesIndex++,
              )
            : null

        return (
          <div key={`${source.tool}-${index}`} className="space-y-3 p-3 sm:p-4">
            {period ? (
              <p className="px-1 text-[11px] font-medium text-ink-soft">
                {period}
              </p>
            ) : null}
            <InsightByType
              type={source.insight_type as StructuredInsight['type']}
              data={source}
              series={series}
              hidePeriodLabel
            />
          </div>
        )
      })}
    </div>
  )
}

export function InsightRenderer({ insight }: InsightRendererProps) {
  const isSpendingTrends = insight.type === 'spending_trends'
  const isPurchaseSimulation = insight.type === 'purchase_simulation'
  if (
    !insight.has_data &&
    !isSpendingTrends &&
    !isPurchaseSimulation &&
    insight.type !== 'combined'
  ) {
    return null
  }
  if (
    insight.type !== 'combined' &&
    !hasRenderableInsight(insight.type, insight)
  ) {
    return null
  }

  // Insight gabungan menampilkan periode per sumber agar dua periode tidak
  // tertukar menjadi satu label.
  const period =
    insight.type === 'combined' ? null : formatPeriod(insight.period)
  const singleSeries =
    insight.type === 'spending_trends'
      ? (insight.series?.[0] ?? null)
      : null
  const content =
    insight.type === 'combined' ? (
      <CombinedInsight insight={insight} />
    ) : (
      <div className="rounded-[var(--radius-card)] border border-line bg-card p-3 shadow-xs sm:p-4">
        <InsightByType
          type={insight.type}
          data={insight}
          series={singleSeries}
          hidePeriodLabel={Boolean(period)}
        />
      </div>
    )

  if (!period) return content

  return (
    <div className="space-y-2">
      <p className="px-1 text-[11px] font-medium text-ink-soft">{period}</p>
      {content}
    </div>
  )
}
