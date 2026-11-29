import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Sparkles, Wallet, X } from 'lucide-react'
import { cn } from '@/lib/cn'
import { formatMonthYear, previousCompletedMonthJakarta } from './copy'
import { useWrappedMonths } from './useWrapped'

function openedKey(month: string): string {
  return `myduid.wrapped.opened.${month}`
}

function isPreviouslyOpened(month: string): boolean {
  try {
    return window.localStorage.getItem(openedKey(month)) === '1'
  } catch {
    return false
  }
}

function prefersReducedMotion(): boolean {
  return (
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
  )
}

export function WrappedHomeCard() {
  const targetMonth = previousCompletedMonthJakarta()
  const [reducedMotion, setReducedMotion] = useState(prefersReducedMotion)
  const [opened, setOpened] = useState(
    () => prefersReducedMotion() || isPreviouslyOpened(targetMonth),
  )
  const { data, loading, error } = useWrappedMonths(true)

  useEffect(() => {
    const mq = window.matchMedia('(prefers-reduced-motion: reduce)')
    const onChange = () => {
      setReducedMotion(mq.matches)
      if (mq.matches) {
        setOpened(true)
      }
    }
    mq.addEventListener('change', onChange)
    return () => mq.removeEventListener('change', onChange)
  }, [])

  if (loading || error || !data) {
    return null
  }

  const hasTargetMonth = data.months.some((m) => m.month === targetMonth)
  if (!hasTargetMonth) {
    return null
  }

  const monthYearLabel = formatMonthYear(targetMonth)

  function handleOpen() {
    try {
      window.localStorage.setItem(openedKey(targetMonth), '1')
    } catch {
      // Ignore storage failure
    }
    setOpened(true)
  }

  function handleCollapse() {
    try {
      window.localStorage.removeItem(openedKey(targetMonth))
    } catch {
      // Ignore storage failure
    }
    setOpened(false)
  }

  const isExpanded = reducedMotion || opened

  return (
    <div className="min-h-[76px] w-full">
      {!isExpanded ? (
        <button
          type="button"
          onClick={handleOpen}
          aria-expanded={false}
          aria-label={`Buka dompet Wrapped ${monthYearLabel}`}
          className={cn(
            'group relative flex min-h-[76px] w-[34%] min-w-[118px] sm:w-40 flex-col justify-between overflow-hidden rounded-[var(--radius-card)] border border-brand-300/70 bg-gradient-to-br from-brand-600 via-brand-700 to-brand-800 px-3.5 py-3 text-left text-white shadow-sm transition-all duration-300 ease-[var(--ease-soft)] hover:brightness-105 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus',
            'wrapped-wallet-glow',
          )}
        >
          {/* Wallet top flap */}
          <span
            aria-hidden="true"
            className="pointer-events-none absolute inset-x-0 top-0 h-3 rounded-b-xl border-b border-white/20 bg-white/10 transition-transform duration-300 ease-[var(--ease-soft)] group-hover:-translate-y-0.5"
          />

          <div className="relative z-10 flex items-center justify-between pt-1">
            <Wallet className="size-4 text-white/90" aria-hidden="true" />
            <span
              aria-hidden="true"
              className="size-2 rounded-full bg-brand-200"
            />
          </div>

          <span className="relative z-10 text-xs font-bold tracking-wide text-white">
            Wrapped
          </span>
        </button>
      ) : (
        <div
          aria-expanded={true}
          className="flex min-h-[76px] w-full items-center justify-between gap-3 rounded-[var(--radius-card)] border border-brand-200/80 bg-gradient-to-r from-brand-500/12 via-card to-accent/12 p-3.5 shadow-sm transition-all duration-300 ease-[var(--ease-soft)] sm:px-4"
        >
          <div className="flex min-w-0 items-center gap-3">
            <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white">
              <Sparkles className="size-5" aria-hidden="true" />
            </div>
            <div className="min-w-0">
              <p className="truncate text-sm font-bold text-ink">
                Wrapped {monthYearLabel} sudah tersedia
              </p>
              <p className="truncate text-xs text-ink-soft">
                Lihat kilas balik keuanganmu bulan lalu
              </p>
            </div>
          </div>

          <div className="flex shrink-0 items-center gap-1.5">
            <Link
              to={`/laporan/wrapped/${targetMonth}`}
              className="inline-flex min-h-11 items-center justify-center rounded-[var(--radius-control)] bg-brand-600 px-4 text-sm font-semibold text-white transition hover:bg-brand-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
            >
              Lihat
            </Link>
            {!reducedMotion && (
              <button
                type="button"
                onClick={handleCollapse}
                aria-label={`Tutup banner Wrapped ${monthYearLabel}`}
                className="inline-flex size-11 items-center justify-center rounded-[var(--radius-control)] text-ink-soft transition hover:bg-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
              >
                <X className="size-4" aria-hidden="true" />
              </button>
            )}
          </div>
        </div>
      )}
    </div>
  )
}
