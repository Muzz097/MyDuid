import { useEffect, useState } from 'react'
import { Calendar, ChevronRight, ShieldCheck } from 'lucide-react'
import { Badge } from '@/components/ui/Badge'
import type { ProactiveInsightItem } from '@/features/assistant/apiTypes'
import {
  extractPrimaryHighlight,
  getInsightTypeMeta,
  getSeverityMeta,
} from '@/features/assistant/proactiveInsightUtils'
import { cn } from '@/lib/cn'

type ProactiveInsightCardProps = {
  insight: ProactiveInsightItem
  onSelect: (insight: ProactiveInsightItem) => void
  className?: string
}

export function ProactiveInsightCard({
  insight,
  onSelect,
  className,
}: ProactiveInsightCardProps) {
  const typeMeta = getInsightTypeMeta(insight.type, insight.severity)
  const severityMeta = getSeverityMeta(insight.severity)
  const highlight = extractPrimaryHighlight(insight)
  const TypeIcon = typeMeta.Icon
  const SeverityIcon = severityMeta.Icon

  const [barReady, setBarReady] = useState(false)
  useEffect(() => {
    if (highlight?.progressPercent === undefined) return
    const frame = window.requestAnimationFrame(() => setBarReady(true))
    return () => window.cancelAnimationFrame(frame)
  }, [highlight?.progressPercent])

  const progressWidth =
    highlight?.progressPercent !== undefined
      ? Math.min(100, Math.max(0, highlight.progressPercent))
      : 0

  const progressBarColor =
    insight.severity === 'warning'
      ? 'bg-danger-500'
      : insight.severity === 'attention'
        ? 'bg-warn-500'
        : 'bg-income-500'

  return (
    <button
      type="button"
      onClick={() => onSelect(insight)}
      aria-label={`${insight.title}. ${severityMeta.label}. Ketuk untuk melihat detail insight.`}
      className={cn(
        'group flex min-h-[44px] w-full flex-col justify-between gap-3 rounded-[var(--radius-card)] border border-line bg-card p-4 text-left shadow-[var(--shadow-card)]',
        'transition duration-150 ease-soft hover:-translate-y-0.5 hover:shadow-md active:scale-[0.99]',
        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
        'motion-reduce:transition-none motion-reduce:hover:translate-y-0 motion-reduce:active:scale-100',
        typeMeta.accentBorderClass,
        className,
      )}
    >
      <div className="space-y-2.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex min-w-0 items-center gap-2">
            <span
              className={cn(
                'inline-flex size-8 shrink-0 items-center justify-center rounded-full',
                typeMeta.iconBgClass,
                typeMeta.iconTextClass,
              )}
            >
              <TypeIcon size={16} strokeWidth={2} aria-hidden />
            </span>
            <span className="truncate text-xs font-semibold text-ink-soft">
              {typeMeta.label}
            </span>
          </div>

          <Badge variant={severityMeta.variant} size="sm" className="shrink-0">
            <SeverityIcon size={12} strokeWidth={2.2} aria-hidden />
            <span>{severityMeta.label}</span>
          </Badge>
        </div>

        <div>
          <h4 className="text-sm leading-snug font-semibold text-ink sm:text-[15px]">
            {insight.title}
          </h4>
          <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-ink-soft sm:text-[13px]">
            {insight.description}
          </p>
        </div>

        {highlight ? (
          <div className="rounded-[var(--radius-control)] bg-muted/65 px-3 py-2">
            <div className="flex items-baseline justify-between gap-2">
              <span className="truncate text-[11px] font-medium text-ink-soft">
                {highlight.label}
              </span>
              <span className="shrink-0 text-sm font-bold tabular-nums text-ink">
                {highlight.value}
              </span>
            </div>
            {highlight.progressPercent !== undefined ? (
              <div
                className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted"
                aria-hidden="true"
              >
                <div
                  className={cn(
                    'h-full rounded-full transition-[width] duration-700 ease-soft motion-reduce:transition-none',
                    progressBarColor,
                  )}
                  style={{ width: barReady ? `${progressWidth}%` : '0%' }}
                />
              </div>
            ) : null}
          </div>
        ) : null}
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line/70 pt-2.5 text-[11px] text-ink-soft">
        <div className="flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1">
          <span className="inline-flex items-center gap-1 truncate">
            <Calendar size={12} strokeWidth={1.75} aria-hidden />
            <span className="truncate">{insight.period.label}</span>
          </span>
          <span
            className="inline-flex items-center gap-1 text-income-700 dark:text-income-400"
            title="Dihitung dari data transaksi dan anggaran aktual akunmu"
          >
            <ShieldCheck size={12} strokeWidth={2} aria-hidden />
            <span>Data aktual</span>
          </span>
        </div>

        <span className="inline-flex items-center gap-0.5 font-medium text-brand-600 transition-transform duration-150 group-hover:translate-x-0.5 motion-reduce:transition-none motion-reduce:group-hover:translate-x-0 dark:text-brand-400">
          <span>Detail</span>
          <ChevronRight size={13} strokeWidth={2} aria-hidden />
        </span>
      </div>
    </button>
  )
}
