import { useState } from 'react'
import { AlertCircle, CheckCircle2, RefreshCw, Sparkles } from 'lucide-react'
import { Button } from '@/components/ui/Button'
import { StaggerContainer, StaggerItem } from '@/components/ui/Motion'
import { Skeleton } from '@/components/ui/Skeleton'
import type { ProactiveInsightItem } from '@/features/assistant/apiTypes'
import { ProactiveInsightCard } from '@/features/assistant/ProactiveInsightCard'
import { ProactiveInsightDetailSheet } from '@/features/assistant/ProactiveInsightDetailSheet'
import type { ProactiveInsightsState } from '@/features/assistant/useProactiveInsights'
import { cn } from '@/lib/cn'

type ProactiveInsightsSectionProps = {
  state: ProactiveInsightsState
  onAskAi: (prompt: string) => void
  askingDisabled?: boolean
}

function InsightsSkeleton() {
  return (
    <div
      className="space-y-2.5"
      aria-label="Memuat insight keuangan"
      aria-busy="true"
    >
      {[0, 1, 2].map((item) => (
        <div
          key={item}
          className="rounded-[var(--radius-card)] border border-line bg-card p-4 shadow-[var(--shadow-card)]"
        >
          <div className="flex items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <Skeleton rounded="full" className="size-8" />
              <Skeleton rounded="sm" className="h-3.5 w-28" />
            </div>
            <Skeleton rounded="full" className="h-5 w-24" />
          </div>
          <Skeleton rounded="sm" className="mt-3 h-4 w-3/4" />
          <Skeleton rounded="sm" className="mt-2 h-3.5 w-full" />
          <Skeleton rounded="control" className="mt-3 h-10 w-full" />
          <div className="mt-3 flex items-center justify-between border-t border-line/70 pt-2.5">
            <Skeleton rounded="sm" className="h-3 w-36" />
            <Skeleton rounded="sm" className="h-3 w-12" />
          </div>
        </div>
      ))}
    </div>
  )
}

export function ProactiveInsightsSection({
  state,
  onAskAi,
  askingDisabled = false,
}: ProactiveInsightsSectionProps) {
  const [selectedInsight, setSelectedInsight] =
    useState<ProactiveInsightItem | null>(null)

  const insights = state.data?.insights ?? []
  const isInitialLoading = state.loading && !state.data
  const hasErrorWithoutData = Boolean(state.error) && !state.data

  return (
    <section aria-labelledby="proactive-insights-heading" className="w-full">
      <div className="mb-3 flex items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <Sparkles
            size={15}
            strokeWidth={2}
            className="text-brand-600 dark:text-brand-400"
            aria-hidden
          />
          <h3
            id="proactive-insights-heading"
            className="text-xs font-semibold tracking-wider text-ink-soft uppercase"
          >
            Insight keuanganmu
          </h3>
        </div>

        <button
          type="button"
          onClick={state.refresh}
          disabled={isInitialLoading || state.refreshing}
          aria-label="Perbarui insight keuangan"
          className={cn(
            'inline-flex min-h-[36px] items-center gap-1.5 rounded-[var(--radius-control)] px-2.5 py-1 text-xs font-medium text-ink-soft',
            'transition hover:bg-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
            'disabled:pointer-events-none disabled:opacity-50',
          )}
        >
          <RefreshCw
            size={13}
            strokeWidth={2}
            className={cn(
              state.refreshing && 'motion-safe:animate-spin',
            )}
            aria-hidden
          />
          <span>{state.refreshing ? 'Memperbarui…' : 'Perbarui'}</span>
        </button>
      </div>

      {isInitialLoading ? (
        <InsightsSkeleton />
      ) : hasErrorWithoutData ? (
        <div
          role="alert"
          className="flex flex-col items-start justify-between gap-3 rounded-[var(--radius-card)] border border-danger-100 bg-card p-4 sm:flex-row sm:items-center dark:border-danger-700/40"
        >
          <div className="flex items-start gap-3">
            <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-danger-100 text-danger-700 dark:bg-danger-500/15 dark:text-danger-500">
              <AlertCircle size={16} strokeWidth={2} aria-hidden />
            </span>
            <div>
              <p className="text-sm font-semibold text-ink">
                Insight belum bisa dimuat
              </p>
              <p className="mt-0.5 text-xs leading-relaxed text-ink-soft">
                {state.error}
              </p>
            </div>
          </div>
          <Button
            type="button"
            variant="secondary"
            size="sm"
            onClick={state.refresh}
            className="shrink-0"
          >
            Coba lagi
          </Button>
        </div>
      ) : state.error && state.data ? (
        <div
          role="alert"
          className="mb-2.5 flex items-center justify-between gap-2 rounded-[var(--radius-control)] border border-danger-100 bg-danger-100/40 px-3 py-2 text-xs text-danger-700 dark:border-danger-700/40 dark:bg-danger-500/10 dark:text-danger-500"
        >
          <span>{state.error}</span>
          <button
            type="button"
            onClick={state.refresh}
            className="shrink-0 font-semibold underline underline-offset-2"
          >
            Coba lagi
          </button>
        </div>
      ) : null}

      {!isInitialLoading && !hasErrorWithoutData && insights.length === 0 ? (
        <div className="flex items-start gap-3 rounded-[var(--radius-card)] border border-dashed border-line bg-card/70 p-4">
          <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-income-50 text-income-700 dark:bg-income-500/15 dark:text-income-400">
            <CheckCircle2 size={16} strokeWidth={2} aria-hidden />
          </span>
          <div>
            <p className="text-sm font-semibold text-ink">
              Belum ada hal khusus yang perlu diperhatikan
            </p>
            <p className="mt-0.5 text-xs leading-relaxed text-ink-soft">
              Kondisi pengeluaran dan anggaranmu saat ini terlihat stabil, atau
              catat lebih banyak transaksi agar i-AI bisa menemukan pola yang
              bermakna.
            </p>
          </div>
        </div>
      ) : null}

      {!isInitialLoading && insights.length > 0 ? (
        <StaggerContainer className="space-y-2.5">
          {insights.map((insight, index) => (
            <StaggerItem key={insight.id} index={index}>
              <ProactiveInsightCard
                insight={insight}
                onSelect={setSelectedInsight}
              />
            </StaggerItem>
          ))}
        </StaggerContainer>
      ) : null}

      <ProactiveInsightDetailSheet
        insight={selectedInsight}
        open={selectedInsight !== null}
        onClose={() => setSelectedInsight(null)}
        onAskAi={onAskAi}
        askingDisabled={askingDisabled}
      />
    </section>
  )
}
