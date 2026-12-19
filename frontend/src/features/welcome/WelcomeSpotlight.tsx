import { ChevronLeft, ChevronRight } from 'lucide-react'
import type { WelcomeFeature } from '@/features/welcome/welcomeFeatures'
import { cn } from '@/lib/cn'

interface WelcomeSpotlightProps {
  features: readonly WelcomeFeature[]
  activeIndex: number
  onSelect: (index: number) => void
  onPrev: () => void
  onNext: () => void
}

export function WelcomeSpotlight({
  features,
  activeIndex,
  onSelect,
  onPrev,
  onNext,
}: WelcomeSpotlightProps) {
  const active = features[activeIndex] ?? features[0]
  const Icon = active.icon

  return (
    <section
      aria-label="Detail fitur aktif"
      className="mx-auto flex w-full max-w-2xl flex-col items-center px-4 text-center"
    >
      {/* Dot indicators */}
      <div
        className="mb-4 flex items-center gap-1.5"
        role="tablist"
        aria-label="Pilih fitur"
      >
        {features.map((feature, idx) => {
          const isActive = idx === activeIndex
          return (
            <button
              key={feature.id}
              type="button"
              role="tab"
              aria-selected={isActive}
              aria-label={`Tampilkan ${feature.title}`}
              onClick={() => onSelect(idx)}
              className={cn(
                'flex h-6 min-w-5 items-center justify-center rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              )}
            >
              <span
                className={cn(
                  'h-1.5 rounded-full transition-all duration-300',
                  isActive
                    ? 'w-6 bg-brand-500'
                    : 'w-1.5 bg-ink-soft/25 hover:bg-ink-soft/50',
                )}
              />
            </button>
          )
        })}
      </div>

      {/* Prev / Spotlight text / Next */}
      <div className="flex w-full items-center justify-between gap-2 sm:gap-5">
        <button
          type="button"
          onClick={onPrev}
          aria-label="Fitur sebelumnya"
          className={cn(
            'inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-line bg-card/85 text-ink-soft',
            'transition duration-150 hover:border-brand-300 hover:text-brand-600 active:scale-95',
            'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 dark:hover:text-brand-300',
          )}
        >
          <ChevronLeft size={19} strokeWidth={1.85} aria-hidden />
        </button>

        {/* Live region updates only when activeIndex settles (not per animation frame) */}
        <div
          aria-live="polite"
          aria-atomic="true"
          className="min-h-[96px] min-w-0 flex-1 overflow-hidden sm:min-h-[88px]"
        >
          <div
            key={active.id}
            className="welcome-spotlight-enter flex flex-col items-center gap-1.5"
          >
            <div className="inline-flex items-center gap-2 text-xs font-semibold text-brand-600 dark:text-brand-400">
              <Icon size={14} strokeWidth={2} aria-hidden />
              <span className="tabular tracking-wide">{active.indexLabel}</span>
              <span className="text-ink-soft/40" aria-hidden>
                ·
              </span>
              <span className="text-ink-soft">{active.pillar}</span>
            </div>

            <h2 className="text-xl font-bold tracking-tight text-ink sm:text-2xl">
              {active.title}
            </h2>

            <p className="max-w-lg text-sm leading-relaxed text-ink-soft">
              {active.description}
            </p>
          </div>
        </div>

        <button
          type="button"
          onClick={onNext}
          aria-label="Fitur berikutnya"
          className={cn(
            'inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-line bg-card/85 text-ink-soft',
            'transition duration-150 hover:border-brand-300 hover:text-brand-600 active:scale-95',
            'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 dark:hover:text-brand-300',
          )}
        >
          <ChevronRight size={19} strokeWidth={1.85} aria-hidden />
        </button>
      </div>
    </section>
  )
}
