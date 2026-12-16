import {
  AlertTriangle,
  CheckCircle2,
  CircleAlert,
  Sparkles,
  Tags,
  TrendingDown,
  TrendingUp,
  Zap,
  type LucideIcon,
} from 'lucide-react'
import type {
  ProactiveInsightItem,
  ProactiveInsightMetric,
  ProactiveInsightSeverity,
  ProactiveInsightType,
} from '@/features/assistant/apiTypes'
import { formatRupiah } from '@/lib/money'

const TZ = 'Asia/Jakarta'

const percentFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 1,
})

const countFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 0,
})

export function formatIndonesianDate(iso: string): string {
  const date = new Date(iso.includes('T') ? iso : `${iso}T00:00:00+07:00`)
  if (Number.isNaN(date.getTime())) return iso

  return new Intl.DateTimeFormat('id-ID', {
    timeZone: TZ,
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

export function formatIndonesianDateRange(from: string, to: string): string {
  const fromDate = new Date(`${from}T00:00:00+07:00`)
  const toDate = new Date(`${to}T00:00:00+07:00`)
  if (Number.isNaN(fromDate.getTime()) || Number.isNaN(toDate.getTime())) {
    return `${from} – ${to}`
  }

  if (from === to) {
    return formatIndonesianDate(from)
  }

  const sameMonth =
    fromDate.getFullYear() === toDate.getFullYear() &&
    fromDate.getMonth() === toDate.getMonth()

  if (sameMonth) {
    const startDay = new Intl.DateTimeFormat('id-ID', {
      timeZone: TZ,
      day: 'numeric',
    }).format(fromDate)
    const endFull = formatIndonesianDate(to)
    return `${startDay}–${endFull}`
  }

  return `${formatIndonesianDate(from)} – ${formatIndonesianDate(to)}`
}

export function formatMetricValue(metric: ProactiveInsightMetric): string {
  if (metric.unit === 'currency') {
    const prefix = metric.key.includes('delta') && metric.value > 0 ? '+' : ''
    return `${prefix}${formatRupiah(metric.value)}`
  }

  if (metric.unit === 'percent') {
    const isChange = metric.key.includes('change')
    const prefix = isChange && metric.value > 0 ? '+' : ''
    return `${prefix}${percentFormatter.format(metric.value)}%`
  }

  return countFormatter.format(metric.value)
}

export type InsightTypeMeta = {
  label: string
  Icon: LucideIcon
  iconBgClass: string
  iconTextClass: string
  accentBorderClass: string
}

export function getInsightTypeMeta(
  type: ProactiveInsightType,
  severity: ProactiveInsightSeverity,
): InsightTypeMeta {
  switch (type) {
    case 'spending_change':
      return {
        label: 'Perubahan pengeluaran',
        Icon: TrendingUp,
        iconBgClass:
          'bg-expense-50 dark:bg-expense-500/15',
        iconTextClass: 'text-expense-600 dark:text-expense-400',
        accentBorderClass: 'hover:border-expense-400/60',
      }
    case 'positive_progress':
      return {
        label: 'Perkembangan positif',
        Icon: TrendingDown,
        iconBgClass: 'bg-income-50 dark:bg-income-500/15',
        iconTextClass: 'text-income-700 dark:text-income-400',
        accentBorderClass: 'hover:border-income-400/60',
      }
    case 'category_change': {
      const isPositive = severity === 'positive'
      return {
        label: 'Perubahan kategori',
        Icon: Tags,
        iconBgClass: isPositive
          ? 'bg-income-50 dark:bg-income-500/15'
          : 'bg-warn-100/80 dark:bg-warn-500/15',
        iconTextClass: isPositive
          ? 'text-income-700 dark:text-income-400'
          : 'text-warn-700 dark:text-warn-500',
        accentBorderClass: isPositive
          ? 'hover:border-income-400/60'
          : 'hover:border-warn-500/50',
      }
    }
    case 'budget_alert': {
      const isWarning = severity === 'warning'
      return {
        label: 'Perhatian anggaran',
        Icon: AlertTriangle,
        iconBgClass: isWarning
          ? 'bg-danger-100 dark:bg-danger-500/15'
          : 'bg-warn-100 dark:bg-warn-500/15',
        iconTextClass: isWarning
          ? 'text-danger-700 dark:text-danger-500'
          : 'text-warn-700 dark:text-warn-500',
        accentBorderClass: isWarning
          ? 'hover:border-danger-500/50'
          : 'hover:border-warn-500/50',
      }
    }
    case 'unusual_spending':
      return {
        label: 'Pengeluaran tidak biasa',
        Icon: Zap,
        iconBgClass: 'bg-expense-50 dark:bg-expense-500/15',
        iconTextClass: 'text-expense-600 dark:text-expense-400',
        accentBorderClass: 'hover:border-expense-400/60',
      }
  }
}

export type SeverityMeta = {
  label: string
  variant: 'danger' | 'warn' | 'income'
  Icon: LucideIcon
}

export function getSeverityMeta(
  severity: ProactiveInsightSeverity,
): SeverityMeta {
  switch (severity) {
    case 'warning':
      return {
        label: 'Peringatan',
        variant: 'danger',
        Icon: AlertTriangle,
      }
    case 'attention':
      return {
        label: 'Perlu perhatian',
        variant: 'warn',
        Icon: CircleAlert,
      }
    case 'positive':
      return {
        label: 'Positif',
        variant: 'income',
        Icon: CheckCircle2,
      }
  }
}

export function getSourceLabel(service: string): string {
  switch (service) {
    case 'ReportService::summary':
      return 'Ringkasan Laporan Keuangan'
    case 'ReportService::categoryChanges':
      return 'Perbandingan Pengeluaran Kategori'
    case 'BudgetProgressService::forBudgets':
      return 'Pelacakan Anggaran Berjalan'
    case 'ProactiveInsightService::unusualSpending':
      return 'Analisis Riwayat Transaksi'
    default:
      return 'Data Keuangan Terverifikasi'
  }
}

export type PrimaryHighlight = {
  label: string
  value: string
  progressPercent?: number
}

export function extractPrimaryHighlight(
  insight: ProactiveInsightItem,
): PrimaryHighlight | null {
  const findMetric = (key: string) =>
    insight.supporting_metrics.find((m) => m.key === key)

  switch (insight.type) {
    case 'budget_alert': {
      const highest = findMetric('highest_budget_usage_percent')
      if (!highest) return null
      return {
        label: 'Penggunaan anggaran tertinggi',
        value: formatMetricValue(highest),
        progressPercent: highest.value,
      }
    }
    case 'spending_change':
    case 'positive_progress': {
      const current = findMetric('current_expense')
      const change = findMetric('expense_change_percent')
      if (!current) return null
      return {
        label: change
          ? `Periode ini (${formatMetricValue(change)})`
          : 'Pengeluaran periode ini',
        value: formatMetricValue(current),
      }
    }
    case 'category_change': {
      const current = findMetric('current_amount')
      const change = findMetric('change_percent')
      if (!current) return null
      return {
        label: change
          ? `Periode ini (${formatMetricValue(change)})`
          : 'Pengeluaran kategori',
        value: formatMetricValue(current),
      }
    }
    case 'unusual_spending': {
      const amount = findMetric('transaction_amount')
      const ratio = findMetric('ratio_to_median_percent')
      if (!amount) return null
      return {
        label: ratio
          ? `Nominal transaksi (${formatMetricValue(ratio)} dari median)`
          : 'Nominal transaksi',
        value: formatMetricValue(amount),
      }
    }
  }
}

export type AskIntent = 'explain' | 'action' | 'general'

export function buildAskAiPrompt(
  insight: ProactiveInsightItem,
  intent: AskIntent = 'general',
): string {
  const periodLabel = insight.period.label

  switch (intent) {
    case 'explain':
      return `Jelaskan lebih lanjut tentang insight "${insight.title}" pada periode ${periodLabel}. Apa penyebab utamanya berdasarkan data keuanganku?`
    case 'action':
      return `Terkait insight "${insight.title}" (${periodLabel}), langkah praktis apa yang bisa saya lakukan selanjutnya untuk mengelola keuanganku?`
    case 'general':
      return `Bantu aku memahami insight ini: "${insight.title}" (${periodLabel}). ${insight.description}`
  }
}

export function getInsightActionIcon(): LucideIcon {
  return Sparkles
}
