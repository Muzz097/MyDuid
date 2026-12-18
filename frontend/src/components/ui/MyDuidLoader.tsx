import { useEffect, useId, useState, type CSSProperties } from 'react'
import { cn } from '@/lib/cn'

export type MyDuidLoaderVariant = 'inline' | 'section' | 'full'
export type MyDuidLoaderSize = 'xs' | 'sm' | 'md' | 'lg' | 'xl'

export type MyDuidLoaderProps = {
  /** Variant of the loader depending on layout context */
  variant?: MyDuidLoaderVariant
  /** Dimension size (inline usually xs or sm, section usually md or lg, full usually lg or xl) */
  size?: MyDuidLoaderSize
  /** Optional descriptive message (e.g. "Menyiapkan keuanganmu...") */
  message?: string
  /** Custom className for container */
  className?: string
  /** Accessible label for screen readers */
  label?: string
  /** Optional delay in ms before displaying the loader (useful to prevent navigation flicker) */
  delayMs?: number
}

const sizeConfig: Record<
  MyDuidLoaderSize,
  { width: number; height: number; textClass: string }
> = {
  xs: { width: 58, height: 18, textClass: 'text-xs' },
  sm: { width: 78, height: 24, textClass: 'text-xs' },
  md: { width: 142, height: 44, textClass: 'text-sm' },
  lg: { width: 194, height: 60, textClass: 'text-sm' },
  xl: { width: 246, height: 76, textClass: 'text-base' },
}

function usePrefersReducedMotion(): boolean {
  const [reduced, setReduced] = useState(() => {
    if (typeof window === 'undefined' || !window.matchMedia) return false
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches
  })

  useEffect(() => {
    if (typeof window === 'undefined' || !window.matchMedia) return
    const mq = window.matchMedia('(prefers-reduced-motion: reduce)')
    const onChange = (event: MediaQueryListEvent) => setReduced(event.matches)
    mq.addEventListener('change', onChange)
    return () => mq.removeEventListener('change', onChange)
  }, [])

  return reduced
}

const letterPaths: Array<{ id: string; d: string; index: number }> = [
  {
    id: 'm',
    index: 0,
    d: 'M 14 50 L 14 18 C 14 14 18 14 20 17 L 33 35 L 46 17 C 48 14 52 14 52 18 L 52 50',
  },
  {
    id: 'y',
    index: 1,
    d: 'M 64 26 L 64 39 C 64 46 69 50 76 50 C 82 50 88 46 88 39 L 88 26 L 88 52 C 88 58 82 62 74 61',
  },
  {
    id: 'D',
    index: 2,
    d: 'M 102 50 L 102 14 L 115 14 C 127 14 134 21 134 32 C 134 43 127 50 115 50 Z',
  },
  {
    id: 'u',
    index: 3,
    d: 'M 144 26 L 144 39 C 144 46 149 50 156 50 C 163 50 168 46 168 39 L 168 26 L 168 50',
  },
  {
    id: 'i-stem',
    index: 4,
    d: 'M 180 26 L 180 50',
  },
  {
    id: 'd',
    index: 5,
    d: 'M 216 38 C 216 30 211 26 204 26 C 197 26 192 31 192 38 C 192 45 197 50 204 50 C 211 50 216 46 216 38 L 216 14 L 216 50',
  },
]

export function MyDuidLoader({
  variant = 'section',
  size = variant === 'inline' ? 'sm' : variant === 'full' ? 'xl' : 'md',
  message,
  className,
  label = 'Memuat MyDuid...',
  delayMs = 0,
}: MyDuidLoaderProps) {
  const rawId = useId()
  const uid = rawId.replace(/[^a-zA-Z0-9_-]/g, '')
  const labelId = `${uid}-label`
  const strokeGradId = `${uid}-stroke-grad`
  const coinGradId = `${uid}-coin-grad`

  const prefersReducedMotion = usePrefersReducedMotion()
  const [delayedVisible, setDelayedVisible] = useState(false)

  useEffect(() => {
    if (delayMs <= 0) return
    const timer = window.setTimeout(() => {
      setDelayedVisible(true)
    }, delayMs)
    return () => {
      window.clearTimeout(timer)
      setDelayedVisible(false)
    }
  }, [delayMs])

  if (delayMs > 0 && !delayedVisible) {
    return null
  }

  const cfg = sizeConfig[size]
  const isInline = variant === 'inline'
  const strokeWidth = isInline ? 6.5 : 5.5
  const letterStroke = isInline ? 'currentColor' : `url(#${strokeGradId})`
  const coinFill = isInline ? 'currentColor' : `url(#${coinGradId})`

  const wordmarkVisual = (
    <div
      className="relative flex items-center justify-center shrink-0 max-w-full"
      style={{ width: cfg.width, height: cfg.height }}
      aria-hidden="true"
    >
      {(size === 'lg' || size === 'xl') && !isInline && (
        <div
          className="pointer-events-none absolute inset-x-4 inset-y-2 rounded-full bg-brand-500/12 blur-xl motion-reduce:hidden"
        />
      )}

      <svg
        viewBox="0 0 230 68"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        className="w-full h-full overflow-visible"
      >
        <defs>
          <linearGradient
            id={strokeGradId}
            gradientUnits="userSpaceOnUse"
            x1="0"
            y1="0"
            x2="230"
            y2="68"
          >
            <stop offset="0%" stopColor="var(--brand-400)" />
            <stop offset="50%" stopColor="var(--brand-500)" />
            <stop offset="100%" stopColor="var(--accent)" />
            {!prefersReducedMotion && (
              <animateTransform
                attributeName="gradientTransform"
                type="rotate"
                from="0 115 34"
                to="360 115 34"
                dur="6s"
                repeatCount="indefinite"
              />
            )}
          </linearGradient>

          <linearGradient
            id={coinGradId}
            gradientUnits="userSpaceOnUse"
            x1="174"
            y1="8"
            x2="186"
            y2="20"
          >
            <stop offset="0%" stopColor="var(--brand-300)" />
            <stop offset="55%" stopColor="var(--brand-500)" />
            <stop offset="100%" stopColor="var(--brand-700)" />
          </linearGradient>
        </defs>

        {letterPaths.map((letter) => (
          <path
            key={letter.id}
            d={letter.d}
            pathLength={360}
            stroke={letterStroke}
            strokeWidth={strokeWidth}
            strokeLinecap="round"
            strokeLinejoin="round"
            className="myduid-stroke-letter"
            style={{ '--letter-index': letter.index } as CSSProperties}
          />
        ))}

        <g className="myduid-coin-dot">
          <circle cx="180" cy="14" r="5.2" fill={coinFill} />
          {!isInline && (
            <line
              x1="180"
              y1="11.6"
              x2="180"
              y2="16.4"
              stroke="var(--surface-card)"
              strokeWidth="1.4"
              strokeLinecap="round"
              strokeOpacity="0.85"
            />
          )}
        </g>
      </svg>
    </div>
  )

  if (variant === 'inline') {
    return (
      <span
        role="status"
        aria-live="polite"
        aria-label={label}
        className={cn('inline-flex items-center gap-2 align-middle', className)}
      >
        {wordmarkVisual}
        {message ? (
          <span className={cn('text-ink-soft select-none font-medium', cfg.textClass)}>
            {message}
          </span>
        ) : (
          <span className="sr-only">{label}</span>
        )}
      </span>
    )
  }

  if (variant === 'full') {
    return (
      <div
        role="status"
        aria-live="polite"
        aria-labelledby={message ? labelId : undefined}
        aria-label={!message ? label : undefined}
        className={cn(
          'fixed inset-0 z-40 flex flex-col items-center justify-center bg-page/88 backdrop-blur-sm px-4',
          'motion-reduce:backdrop-blur-none animate-fade-in',
          className,
        )}
      >
        <div className="flex flex-col items-center justify-center p-6 text-center max-w-full">
          {wordmarkVisual}
          {message && (
            <p
              id={labelId}
              className={cn(
                'mt-4 font-medium text-ink tracking-tight animate-fade-up',
                cfg.textClass,
              )}
            >
              {message}
            </p>
          )}
          <span className="sr-only">{label}</span>
        </div>
      </div>
    )
  }

  // Variant: section (default)
  return (
    <div
      role="status"
      aria-live="polite"
      aria-labelledby={message ? labelId : undefined}
      aria-label={!message ? label : undefined}
      className={cn(
        'flex flex-col items-center justify-center py-10 px-4 text-center w-full min-h-[140px]',
        className,
      )}
    >
      {wordmarkVisual}
      {message && (
        <p
          id={labelId}
          className={cn(
            'mt-3.5 font-medium text-ink-soft tracking-tight',
            cfg.textClass,
          )}
        >
          {message}
        </p>
      )}
      <span className="sr-only">{label}</span>
    </div>
  )
}
