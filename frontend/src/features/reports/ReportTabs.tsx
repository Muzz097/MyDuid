import { useRef, type KeyboardEvent } from 'react'
import {
  ArrowLeftRight,
  BarChart3,
  Sparkles,
  Tag,
  TrendingUp,
  Wallet,
  type LucideIcon,
} from 'lucide-react'
import { cn } from '@/lib/cn'
import type { ReportTab } from '@/features/reports/types'

export type ReportTabItem = {
  id: ReportTab
  label: string
  icon: LucideIcon
  disabled?: boolean
}

export const REPORT_TABS: ReportTabItem[] = [
  { id: 'summary', label: 'Ringkasan', icon: BarChart3 },
  { id: 'categories', label: 'Kategori', icon: Tag },
  { id: 'trends', label: 'Tren', icon: TrendingUp },
  { id: 'wallets', label: 'Dompet', icon: Wallet },
  { id: 'compare', label: 'Bandingkan', icon: ArrowLeftRight },
  { id: 'wrapped', label: 'Wrapped', icon: Sparkles },
]

export type ReportTabsProps = {
  activeTab: ReportTab
  onSelectTab: (tab: ReportTab) => void
}

export function ReportTabs({ activeTab, onSelectTab }: ReportTabsProps) {
  const tabRefs = useRef<(HTMLButtonElement | null)[]>([])

  function handleKeyDown(e: KeyboardEvent<HTMLButtonElement>, index: number) {
    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return
    e.preventDefault()

    const step = e.key === 'ArrowRight' ? 1 : -1
    let nextIndex = (index + step + REPORT_TABS.length) % REPORT_TABS.length
    while (REPORT_TABS[nextIndex].disabled && nextIndex !== index) {
      nextIndex = (nextIndex + step + REPORT_TABS.length) % REPORT_TABS.length
    }

    const nextTab = REPORT_TABS[nextIndex]
    if (!nextTab.disabled) {
      onSelectTab(nextTab.id)
      tabRefs.current[nextIndex]?.focus()
    }
  }

  return (
    <div
      role="tablist"
      aria-label="Bagian laporan"
      className="-mx-4 flex w-[calc(100%+2rem)] items-center gap-0.5 rounded-[var(--radius-card)] border border-line bg-muted/50 p-1 sm:mx-0 sm:w-full sm:gap-1 sm:p-1.5"
    >
      {REPORT_TABS.map((tab, index) => {
        const selected = activeTab === tab.id
        const Icon = tab.icon
        return (
          <button
            key={tab.id}
            ref={(el) => {
              tabRefs.current[index] = el
            }}
            type="button"
            role="tab"
            id={`report-tab-${tab.id}`}
            aria-selected={selected}
            aria-controls={`report-panel-${tab.id}`}
            aria-disabled={tab.disabled || undefined}
            disabled={tab.disabled}
            tabIndex={selected ? 0 : -1}
            onClick={() => {
              if (!tab.disabled) onSelectTab(tab.id)
            }}
            onKeyDown={(e) => handleKeyDown(e, index)}
            className={cn(
              'group inline-flex min-h-11 min-w-11 flex-1 items-center justify-center gap-1 overflow-hidden rounded-[var(--radius-control)] px-1 text-[10px] font-medium transition-[flex,background-color,color,box-shadow] duration-300 ease-[var(--ease-soft)] focus-visible:z-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 sm:gap-2 sm:px-3 sm:text-sm motion-reduce:transition-none',
              selected
                ? 'flex-[2.1_1_0%] bg-card font-semibold text-brand-700 shadow-sm ring-1 ring-line/70 dark:text-brand-400'
                : tab.disabled
                  ? 'cursor-not-allowed text-ink-soft/60'
                  : 'text-ink-soft hover:bg-card/60 hover:text-ink',
            )}
          >
            <Icon
              size={18}
              strokeWidth={selected ? 2 : 1.75}
              className={cn(
                'shrink-0 transition-transform duration-300 ease-[var(--ease-soft)] motion-reduce:transition-none',
                selected && 'scale-105',
              )}
              aria-hidden
            />
            <span
              className={cn(
                'overflow-hidden whitespace-nowrap text-left transition-[max-width,opacity,transform] duration-300 ease-[var(--ease-soft)] motion-reduce:transition-none',
                selected
                  ? 'max-w-24 translate-x-0 opacity-100'
                  : 'max-w-0 translate-x-1 opacity-0',
              )}
            >
              {tab.label}
            </span>
            {tab.disabled && (
              <span className="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-ink-soft">
                Segera Hadir
              </span>
            )}
          </button>
        )
      })}
    </div>
  )
}
