import { useCallback, useEffect, useRef, type PointerEvent, type ReactNode } from 'react'
import { cn } from '@/lib/cn'

type AuthCard3DProps = {
  children: ReactNode
  className?: string
}

const MAX_TILT_DEG = 4.2

export function AuthCard3D({ children, className }: AuthCard3DProps) {
  const cardRef = useRef<HTMLDivElement>(null)
  const frameRef = useRef<number | null>(null)

  const canTilt = useCallback((pointerType?: string) => {
    if (typeof window === 'undefined') return false
    if (pointerType && pointerType !== 'mouse') return false
    if (!window.matchMedia('(min-width: 1024px)').matches) return false
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false
    return true
  }, [])

  useEffect(() => {
    return () => {
      if (frameRef.current !== null) {
        window.cancelAnimationFrame(frameRef.current)
      }
    }
  }, [])

  const applyPointerVars = useCallback(
    (clientX: number, clientY: number, pressed: boolean) => {
      const el = cardRef.current
      if (!el) return

      const rect = el.getBoundingClientRect()
      if (rect.width === 0 || rect.height === 0) return

      const relX = Math.min(Math.max((clientX - rect.left) / rect.width, 0), 1)
      const relY = Math.min(Math.max((clientY - rect.top) / rect.height, 0), 1)

      // Tilt away/press toward cursor position for a tactile surface feel
      const tiltY = (relX - 0.5) * (MAX_TILT_DEG * 2)
      const tiltX = (0.5 - relY) * (MAX_TILT_DEG * 2)

      const pxX = `${(relX * 100).toFixed(2)}%`
      const pxY = `${(relY * 100).toFixed(2)}%`

      el.dataset.tilting = 'true'
      el.style.setProperty('--auth-tilt-x', `${tiltX.toFixed(2)}deg`)
      el.style.setProperty('--auth-tilt-y', `${tiltY.toFixed(2)}deg`)
      el.style.setProperty('--auth-scale', pressed ? '0.992' : '1.003')
      el.style.setProperty('--auth-spotlight-x', pxX)
      el.style.setProperty('--auth-spotlight-y', pxY)
      el.style.setProperty('--auth-spotlight-opacity', '1')
      el.style.setProperty('--auth-press-x', pxX)
      el.style.setProperty('--auth-press-y', pxY)
      el.style.setProperty('--auth-press-opacity', pressed ? '1' : '0.45')
    },
    [],
  )

  const handlePointerMove = useCallback(
    (event: PointerEvent<HTMLDivElement>) => {
      if (!canTilt(event.pointerType)) return
      const { clientX, clientY, buttons } = event
      if (frameRef.current !== null) {
        window.cancelAnimationFrame(frameRef.current)
      }
      frameRef.current = window.requestAnimationFrame(() => {
        frameRef.current = null
        applyPointerVars(clientX, clientY, buttons > 0)
      })
    },
    [applyPointerVars, canTilt],
  )

  const handlePointerDown = useCallback(
    (event: PointerEvent<HTMLDivElement>) => {
      if (!canTilt(event.pointerType)) return
      applyPointerVars(event.clientX, event.clientY, true)
    },
    [applyPointerVars, canTilt],
  )

  const handlePointerUp = useCallback(
    (event: PointerEvent<HTMLDivElement>) => {
      if (!canTilt(event.pointerType)) return
      applyPointerVars(event.clientX, event.clientY, false)
    },
    [applyPointerVars, canTilt],
  )

  const handlePointerLeave = useCallback(() => {
    if (frameRef.current !== null) {
      window.cancelAnimationFrame(frameRef.current)
      frameRef.current = null
    }
    const el = cardRef.current
    if (!el) return
    delete el.dataset.tilting
    el.style.setProperty('--auth-tilt-x', '0deg')
    el.style.setProperty('--auth-tilt-y', '0deg')
    el.style.setProperty('--auth-scale', '1')
    el.style.setProperty('--auth-spotlight-opacity', '0')
    el.style.setProperty('--auth-press-opacity', '0')
  }, [])

  return (
    <div
      ref={cardRef}
      onPointerMove={handlePointerMove}
      onPointerDown={handlePointerDown}
      onPointerUp={handlePointerUp}
      onPointerLeave={handlePointerLeave}
      className={cn(
        'auth-card-3d relative overflow-hidden rounded-[calc(var(--radius-card)+4px)] border border-line bg-card shadow-[var(--shadow-card)]',
        className,
      )}
    >
      {/* Subtle local surface press & soft white cursor spotlight (desktop only) */}
      <div
        aria-hidden="true"
        className="auth-press-dent pointer-events-none absolute inset-0 z-30 rounded-[inherit]"
      />
      <div
        aria-hidden="true"
        className="auth-spotlight pointer-events-none absolute inset-0 z-30 rounded-[inherit]"
      />
      {children}
    </div>
  )
}
