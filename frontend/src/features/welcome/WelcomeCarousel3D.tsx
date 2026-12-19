import {
  useCallback,
  useEffect,
  useImperativeHandle,
  useRef,
  useState,
  type KeyboardEvent,
  type PointerEvent,
  type Ref,
} from 'react'
import { WelcomeFeatureArt } from '@/features/welcome/WelcomeFeatureArt'
import type { WelcomeFeature } from '@/features/welcome/welcomeFeatures'
import { cn } from '@/lib/cn'

const CARD_COUNT = 7
const ANGLE_STEP = 360 / CARD_COUNT
const FULL_ROTATION_SECONDS = 42
const AUTO_SPEED_DEG_PER_SEC = 360 / FULL_ROTATION_SECONDS
const MANUAL_PAUSE_MS = 2200
const DRAG_THRESHOLD_PX = 6

export interface WelcomeCarouselHandle {
  goToIndex: (index: number) => void
  next: () => void
  prev: () => void
}

interface WelcomeCarousel3DProps {
  features: readonly WelcomeFeature[]
  activeIndex: number
  onActiveIndexChange: (index: number) => void
  onUserInteract?: () => void
  carouselRef?: Ref<WelcomeCarouselHandle>
}

interface ResponsiveDimensions {
  cardWidth: number
  cardHeight: number
  radius: number
  perspective: number
}

function getDimensions(viewportWidth: number): ResponsiveDimensions {
  if (viewportWidth < 400) {
    return { cardWidth: 162, cardHeight: 228, radius: 196, perspective: 760 }
  }
  if (viewportWidth < 640) {
    return { cardWidth: 174, cardHeight: 244, radius: 224, perspective: 860 }
  }
  if (viewportWidth < 1024) {
    return { cardWidth: 196, cardHeight: 274, radius: 288, perspective: 1080 }
  }
  return { cardWidth: 222, cardHeight: 308, radius: 348, perspective: 1280 }
}

function normalizeIndex(index: number): number {
  return ((index % CARD_COUNT) + CARD_COUNT) % CARD_COUNT
}

function shortestAngleDelta(fromDeg: number, toDeg: number): number {
  return ((((toDeg - fromDeg) % 360) + 540) % 360) - 180
}

function usePrefersReducedMotion(): boolean {
  const [reduced, setReduced] = useState(() =>
    typeof window !== 'undefined'
      ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
      : false,
  )

  useEffect(() => {
    const mq = window.matchMedia('(prefers-reduced-motion: reduce)')
    const onChange = () => setReduced(mq.matches)
    mq.addEventListener('change', onChange)
    return () => mq.removeEventListener('change', onChange)
  }, [])

  return reduced
}

export function WelcomeCarousel3D({
  features,
  activeIndex,
  onActiveIndexChange,
  onUserInteract,
  carouselRef,
}: WelcomeCarousel3DProps) {
  const prefersReducedMotion = usePrefersReducedMotion()
  const [dims, setDims] = useState<ResponsiveDimensions>(() =>
    getDimensions(typeof window !== 'undefined' ? window.innerWidth : 1280),
  )

  const ringRef = useRef<HTMLDivElement | null>(null)
  const cardRefs = useRef<Array<HTMLButtonElement | null>>([])

  const rotationDegRef = useRef<number>(-activeIndex * ANGLE_STEP)
  const targetDegRef = useRef<number | null>(null)
  const activeIndexRef = useRef<number>(activeIndex)
  const hoveredRef = useRef<boolean>(false)
  const focusedRef = useRef<boolean>(false)
  const draggingRef = useRef<boolean>(false)
  const didDragRef = useRef<boolean>(false)
  const dragStartXRef = useRef<number>(0)
  const dragStartAngleRef = useRef<number>(0)
  const resumeAtRef = useRef<number>(0)
  const dimsRef = useRef<ResponsiveDimensions>(dims)

  useEffect(() => {
    dimsRef.current = dims
  }, [dims])

  useEffect(() => {
    const handleResize = () => setDims(getDimensions(window.innerWidth))
    window.addEventListener('resize', handleResize, { passive: true })
    return () => window.removeEventListener('resize', handleResize)
  }, [])

  // Applies the current rotation and position-synced brightness directly to the DOM
  // so every animation frame stays 60fps with zero React re-renders.
  const applyTransforms = useCallback((deg: number) => {
    const ring = ringRef.current
    const { radius } = dimsRef.current
    if (ring) {
      ring.style.transform = `translateZ(${-radius}px) rotateY(${deg}deg)`
    }

    let frontIdx = 0
    let bestCos = -Infinity

    for (let i = 0; i < CARD_COUNT; i += 1) {
      const cardEl = cardRefs.current[i]
      const baseAngle = i * ANGLE_STEP
      const effectiveRad = ((baseAngle + deg) * Math.PI) / 180
      const cos = Math.cos(effectiveRad)

      if (cos > bestCos) {
        bestCos = cos
        frontIdx = i
      }

      if (!cardEl) continue

      const frontFactor = (cos + 1) / 2
      const brightness = 0.56 + 0.44 * Math.pow(frontFactor, 0.85)
      const opacity = 0.7 + 0.3 * frontFactor
      const scale = 0.96 + 0.04 * frontFactor

      cardEl.style.transform = `rotateY(${baseAngle}deg) translateZ(${radius}px) scale(${scale.toFixed(4)})`
      cardEl.style.setProperty('--card-brightness', brightness.toFixed(4))
      cardEl.style.setProperty('--card-opacity', opacity.toFixed(4))
      cardEl.style.zIndex = String(Math.round(frontFactor * 100))
    }

    if (frontIdx !== activeIndexRef.current) {
      activeIndexRef.current = frontIdx
      onActiveIndexChange(frontIdx)
    }
  }, [onActiveIndexChange])

  // Keep transforms aligned when dimensions change
  useEffect(() => {
    if (!prefersReducedMotion) {
      applyTransforms(rotationDegRef.current)
    }
  }, [dims, prefersReducedMotion, applyTransforms])

  const goToIndex = useCallback(
    (index: number) => {
      const normalized = normalizeIndex(index)
      onUserInteract?.()

      if (prefersReducedMotion) {
        activeIndexRef.current = normalized
        rotationDegRef.current = -normalized * ANGLE_STEP
        onActiveIndexChange(normalized)
        return
      }

      const targetBase = -normalized * ANGLE_STEP
      const delta = shortestAngleDelta(rotationDegRef.current, targetBase)
      targetDegRef.current = rotationDegRef.current + delta
      resumeAtRef.current = performance.now() + MANUAL_PAUSE_MS
    },
    [onActiveIndexChange, onUserInteract, prefersReducedMotion],
  )

  const next = useCallback(() => {
    goToIndex(activeIndexRef.current + 1)
  }, [goToIndex])

  const prev = useCallback(() => {
    goToIndex(activeIndexRef.current - 1)
  }, [goToIndex])

  useImperativeHandle(carouselRef, () => ({ goToIndex, next, prev }), [
    goToIndex,
    next,
    prev,
  ])

  // Single smooth requestAnimationFrame loop for auto-rotation and manual easing
  useEffect(() => {
    if (prefersReducedMotion) return

    let frameId = 0
    let lastTime = performance.now()

    applyTransforms(rotationDegRef.current)

    const tick = (now: number) => {
      const dt = Math.min((now - lastTime) / 1000, 0.05)
      lastTime = now

      if (draggingRef.current) {
        applyTransforms(rotationDegRef.current)
      } else if (targetDegRef.current !== null) {
        const remaining = targetDegRef.current - rotationDegRef.current
        if (Math.abs(remaining) < 0.08) {
          rotationDegRef.current = targetDegRef.current
          targetDegRef.current = null
        } else {
          const easeFactor = 1 - Math.exp(-8.5 * dt)
          rotationDegRef.current += remaining * easeFactor
        }
        applyTransforms(rotationDegRef.current)
      } else if (
        !hoveredRef.current &&
        !focusedRef.current &&
        now >= resumeAtRef.current
      ) {
        rotationDegRef.current -= AUTO_SPEED_DEG_PER_SEC * dt
        applyTransforms(rotationDegRef.current)
      }

      frameId = window.requestAnimationFrame(tick)
    }

    frameId = window.requestAnimationFrame(tick)
    return () => window.cancelAnimationFrame(frameId)
  }, [applyTransforms, prefersReducedMotion])

  function handlePointerDown(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0 && event.pointerType === 'mouse') return
    draggingRef.current = true
    didDragRef.current = false
    dragStartXRef.current = event.clientX
    dragStartAngleRef.current = rotationDegRef.current
    targetDegRef.current = null
    resumeAtRef.current = performance.now() + MANUAL_PAUSE_MS
  }

  function handlePointerMove(event: PointerEvent<HTMLDivElement>) {
    if (!draggingRef.current) return
    const dx = event.clientX - dragStartXRef.current
    if (Math.abs(dx) > DRAG_THRESHOLD_PX) {
      didDragRef.current = true
      if (!event.currentTarget.hasPointerCapture(event.pointerId)) {
        event.currentTarget.setPointerCapture(event.pointerId)
      }
      onUserInteract?.()
    }

    if (!prefersReducedMotion && didDragRef.current) {
      rotationDegRef.current = dragStartAngleRef.current + dx * 0.28
      applyTransforms(rotationDegRef.current)
    }
  }

  function finishDrag(event: PointerEvent<HTMLDivElement>) {
    if (!draggingRef.current) return
    const dx = event.clientX - dragStartXRef.current
    const wasDrag = didDragRef.current
    draggingRef.current = false

    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId)
    }

    if (prefersReducedMotion) {
      if (wasDrag && Math.abs(dx) > 36) {
        goToIndex(activeIndexRef.current + (dx < 0 ? 1 : -1))
      }
      didDragRef.current = false
      return
    }

    if (wasDrag) {
      const snappedIndex = Math.round(-rotationDegRef.current / ANGLE_STEP)
      targetDegRef.current = -snappedIndex * ANGLE_STEP
      resumeAtRef.current = performance.now() + MANUAL_PAUSE_MS
    }
    window.setTimeout(() => {
      didDragRef.current = false
    }, 0)
  }

  function handleKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    if (event.key === 'ArrowRight') {
      event.preventDefault()
      next()
    } else if (event.key === 'ArrowLeft') {
      event.preventDefault()
      prev()
    } else if (event.key === 'Home') {
      event.preventDefault()
      goToIndex(0)
    } else if (event.key === 'End') {
      event.preventDefault()
      goToIndex(CARD_COUNT - 1)
    }
  }

  // Calm static interactive mode for prefers-reduced-motion
  if (prefersReducedMotion) {
    const activeFeature = features[activeIndex] ?? features[0]
    const Icon = activeFeature.icon
    return (
      <div
        role="region"
        aria-roledescription="carousel"
        aria-label="Fitur unggulan MyDuid"
        tabIndex={0}
        onKeyDown={handleKeyDown}
        onPointerDown={handlePointerDown}
        onPointerMove={handlePointerMove}
        onPointerUp={finishDrag}
        onPointerCancel={finishDrag}
        className="relative flex w-full flex-col items-center justify-center py-4 select-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
      >
        <div
          className="relative overflow-hidden rounded-[22px] border border-line/80 bg-muted shadow-[var(--shadow-card)]"
          style={{ width: dims.cardWidth, height: dims.cardHeight }}
        >
          <div className="absolute inset-0 bg-gradient-to-b from-card via-muted to-muted" />
          <div className="relative z-10 h-full w-full pb-20">
            <WelcomeFeatureArt id={activeFeature.id} />
          </div>
          <div className="pointer-events-none absolute inset-x-0 bottom-0 z-20 bg-gradient-to-t from-black/82 via-black/48 to-transparent px-4 pt-12 pb-4 text-left text-white">
            <div className="mb-1 flex items-center gap-1.5 text-[10px] font-semibold tracking-wider text-white/80 uppercase">
              <Icon size={12} strokeWidth={2} aria-hidden />
              <span>{activeFeature.pillar}</span>
            </div>
            <p className="text-base leading-tight font-bold">
              {activeFeature.title}
            </p>
          </div>
        </div>
      </div>
    )
  }

  return (
    <div
      role="region"
      aria-roledescription="carousel"
      aria-label="Fitur unggulan MyDuid"
      tabIndex={0}
      onKeyDown={handleKeyDown}
      onPointerEnter={(e) => {
        if (e.pointerType === 'mouse') hoveredRef.current = true
      }}
      onPointerLeave={(e) => {
        if (e.pointerType === 'mouse') hoveredRef.current = false
      }}
      onFocus={() => {
        focusedRef.current = true
      }}
      onBlur={() => {
        focusedRef.current = false
      }}
      onPointerDown={handlePointerDown}
      onPointerMove={handlePointerMove}
      onPointerUp={finishDrag}
      onPointerCancel={finishDrag}
      className={cn(
        'welcome-carousel-stage relative flex w-full cursor-grab items-center justify-center overflow-hidden py-5 select-none active:cursor-grabbing sm:py-7',
        'touch-pan-y focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-2 focus-visible:ring-offset-page',
      )}
      style={{
        height: dims.cardHeight + 68,
        perspective: `${dims.perspective}px`,
      }}
    >
      {/* Subtle floor shadow grounding the 3D cylinder */}
      <div
        aria-hidden
        className="pointer-events-none absolute bottom-3 left-1/2 h-8 w-[min(640px,82vw)] -translate-x-1/2 rounded-full opacity-35 blur-2xl dark:opacity-50"
        style={{
          background:
            'radial-gradient(ellipse at center, color-mix(in srgb, var(--brand-900) 28%, transparent) 0%, transparent 72%)',
        }}
      />

      {/* 3D Cylinder Ring */}
      <div
        ref={ringRef}
        className="welcome-carousel-ring relative"
        style={{
          width: dims.cardWidth,
          height: dims.cardHeight,
          transformStyle: 'preserve-3d',
        }}
      >
        {features.map((feature, index) => {
          const Icon = feature.icon
          const isFront = index === activeIndex

          return (
            <button
              key={feature.id}
              ref={(el) => {
                cardRefs.current[index] = el
              }}
              type="button"
              aria-label={`${feature.title}: ${feature.cardLabel}`}
              aria-pressed={isFront}
              onClick={() => {
                if (didDragRef.current) return
                goToIndex(index)
              }}
              className={cn(
                'welcome-carousel-card absolute inset-0 rounded-[22px] text-left',
                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              )}
              style={{
                width: dims.cardWidth,
                height: dims.cardHeight,
                transformStyle: 'preserve-3d',
                backfaceVisibility: 'visible',
                WebkitBackfaceVisibility: 'visible',
              }}
            >
              {/* Front face: feature artwork and caption */}
              <div
                className={cn(
                  'absolute inset-0 overflow-hidden rounded-[22px] border bg-muted',
                  isFront
                    ? 'border-brand-300/70 shadow-[0_20px_48px_color-mix(in_srgb,var(--brand-900)_20%,transparent)] dark:border-brand-400/50 dark:shadow-[0_22px_54px_rgb(0_0_0_/_0.5)]'
                    : 'border-line/70 shadow-[0_14px_34px_rgb(0_0_0_/_0.12)] dark:shadow-[0_16px_38px_rgb(0_0_0_/_0.38)]',
                )}
                style={{
                  backfaceVisibility: 'hidden',
                  WebkitBackfaceVisibility: 'hidden',
                  filter: 'brightness(var(--card-brightness, 1))',
                  opacity: 'var(--card-opacity, 1)',
                }}
              >
                <div
                  aria-hidden
                  className="pointer-events-none absolute inset-0 bg-gradient-to-b from-card via-muted/95 to-muted"
                />
                <div
                  aria-hidden
                  className="pointer-events-none absolute inset-x-0 top-0 h-28 opacity-55"
                  style={{
                    background:
                      'radial-gradient(ellipse at 50% -10%, color-mix(in srgb, var(--brand-400) 20%, transparent) 0%, transparent 72%)',
                  }}
                />

                <div className="pointer-events-none relative z-10 h-full w-full pb-20">
                  <WelcomeFeatureArt id={feature.id} />
                </div>

                <div
                  aria-hidden
                  className="welcome-card-scrim pointer-events-none absolute inset-x-0 bottom-0 z-20 h-32"
                />

                <div className="pointer-events-none absolute inset-x-0 bottom-0 z-30 px-4 pb-4 text-white">
                  <div className="mb-1 flex items-center gap-1.5 text-[10px] font-semibold tracking-wider text-white/80 uppercase">
                    <Icon size={12} strokeWidth={2} aria-hidden />
                    <span>{feature.pillar}</span>
                  </div>
                  <p className="text-[15px] leading-tight font-bold tracking-tight sm:text-base">
                    {feature.title}
                  </p>
                  <p className="mt-0.5 text-[11px] text-white/80">
                    {feature.cardLabel}
                  </p>
                </div>
              </div>

              {/* Back face: a quiet, theme-aware reverse surface, not an empty hole */}
              <div
                aria-hidden
                className="pointer-events-none absolute inset-0 overflow-hidden rounded-[22px] border border-line/70 bg-card shadow-[0_14px_34px_rgb(0_0_0_/_0.12)] dark:shadow-[0_16px_38px_rgb(0_0_0_/_0.38)]"
                style={{
                  transform: 'rotateY(180deg)',
                  backfaceVisibility: 'hidden',
                  WebkitBackfaceVisibility: 'hidden',
                  filter: 'brightness(var(--card-brightness, 1))',
                  opacity: 'var(--card-opacity, 1)',
                }}
              >
                <div className="absolute inset-0 bg-gradient-to-br from-muted via-card to-muted" />
                <div className="absolute inset-3 rounded-[15px] border border-line/45" />
                <div
                  aria-hidden
                  className="absolute inset-0 opacity-45"
                  style={{
                    background:
                      'radial-gradient(ellipse at 50% 35%, color-mix(in srgb, var(--brand-400) 12%, transparent), transparent 68%)',
                  }}
                />
              </div>
            </button>
          )
        })}
      </div>
    </div>
  )
}
