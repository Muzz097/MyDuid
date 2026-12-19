import { ArrowRight } from 'lucide-react'
import { useCallback, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { ThemeSwitcher } from '@/components/layout/ThemeSwitcher'
import {
  WelcomeCarousel3D,
  type WelcomeCarouselHandle,
} from '@/features/welcome/WelcomeCarousel3D'
import {
  INITIAL_MASCOT_COPY,
  WELCOME_FEATURES,
} from '@/features/welcome/welcomeFeatures'
import { WelcomeMascot } from '@/features/welcome/WelcomeMascot'
import { WelcomeSpotlight } from '@/features/welcome/WelcomeSpotlight'
import { cn } from '@/lib/cn'
import { markWelcomeSeen } from '@/lib/welcome'

export function WelcomePage() {
  const navigate = useNavigate()
  const carouselRef = useRef<WelcomeCarouselHandle | null>(null)
  const [activeIndex, setActiveIndex] = useState(0)
  const [hasInteracted, setHasInteracted] = useState(false)
  const [leaving, setLeaving] = useState(false)

  const activeFeature = WELCOME_FEATURES[activeIndex] ?? WELCOME_FEATURES[0]
  const mascotMessage = hasInteracted
    ? activeFeature.mascotTip
    : INITIAL_MASCOT_COPY

  const handleUserInteract = useCallback(() => {
    setHasInteracted(true)
  }, [])

  const handleSelectFeature = useCallback((index: number) => {
    carouselRef.current?.goToIndex(index)
  }, [])

  const handlePrev = useCallback(() => {
    carouselRef.current?.prev()
  }, [])

  const handleNext = useCallback(() => {
    carouselRef.current?.next()
  }, [])

  const completeAndNavigate = useCallback(
    (destination: '/masuk' | '/daftar') => {
      if (leaving) return
      setLeaving(true)
      markWelcomeSeen()
      navigate(destination, { replace: true })
    },
    [leaving, navigate],
  )

  return (
    <div className="relative flex min-h-dvh w-full flex-col overflow-x-hidden bg-page text-ink">
      {/* Restrained ambient warmth tied to active theme tokens */}
      <div
        aria-hidden
        className="welcome-ambient-glow pointer-events-none fixed inset-0 z-0"
      />

      {/* Minimal Top Bar */}
      <header className="relative z-30 mx-auto flex w-full max-w-6xl items-center justify-between px-4 pt-4 sm:px-6 sm:pt-5 lg:px-8">
        <div className="flex items-center gap-2.5">
          <span className="inline-flex size-9 items-center justify-center rounded-[12px] bg-brand-500 text-base font-extrabold text-white shadow-sm shadow-brand-500/20">
            M
          </span>
          <span className="text-lg font-bold tracking-tight text-ink">
            MyDuid
          </span>
        </div>

        <div className="flex items-center gap-2">
          <button
            type="button"
            disabled={leaving}
            onClick={() => completeAndNavigate('/masuk')}
            className={cn(
              'inline-flex min-h-11 items-center rounded-[var(--radius-control)] px-3.5 text-sm font-medium text-ink-soft',
              'transition duration-150 hover:bg-muted/80 hover:text-ink active:scale-[0.98]',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              'disabled:pointer-events-none disabled:opacity-50',
            )}
          >
            Lewati
          </button>
          <ThemeSwitcher />
        </div>
      </header>

      {/* Main Experience */}
      <main className="relative z-10 mx-auto flex w-full max-w-6xl flex-1 flex-col items-center justify-between gap-4 pt-4 pb-8 sm:gap-5 sm:pt-6 sm:pb-10 lg:gap-4 lg:pt-4 lg:pb-8">
        {/* A. Welcome Header */}
        <div className="welcome-header-enter mx-auto max-w-2xl px-4 text-center">
          <p className="text-xs font-semibold tracking-[0.14em] text-brand-600 uppercase dark:text-brand-400">
            Your Money, Understood.
          </p>
          <h1 className="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl lg:text-[2.75rem] lg:leading-[1.12]">
            Welcome to MyDuid!
          </h1>
          <p className="mx-auto mt-2.5 max-w-xl text-sm leading-relaxed text-ink-soft sm:text-base">
            Kenali cara baru untuk mencatat, memahami, dan mengelola uangmu.
          </p>
        </div>

        {/* B. Central 3D Cylinder Carousel */}
        <div className="w-full">
          <WelcomeCarousel3D
            carouselRef={carouselRef}
            features={WELCOME_FEATURES}
            activeIndex={activeIndex}
            onActiveIndexChange={setActiveIndex}
            onUserInteract={handleUserInteract}
          />
        </div>

        {/* C. Dynamic Feature Spotlight */}
        <WelcomeSpotlight
          features={WELCOME_FEATURES}
          activeIndex={activeIndex}
          onSelect={handleSelectFeature}
          onPrev={handlePrev}
          onNext={handleNext}
        />

        {/* D. Mascot Companion & E. Primary CTA */}
        <div className="mx-auto mt-2 flex w-full max-w-4xl flex-col-reverse items-center justify-between gap-6 px-4 sm:px-6 lg:mt-1 lg:flex-row lg:gap-8">
          <WelcomeMascot message={mascotMessage} />

          <div className="flex w-full max-w-xs flex-col items-center gap-2.5 lg:w-auto lg:max-w-none lg:items-end">
            <button
              type="button"
              disabled={leaving}
              onClick={() => completeAndNavigate('/masuk')}
              className={cn(
                'group inline-flex min-h-12 w-full items-center justify-center gap-2.5 rounded-[var(--radius-control)] bg-brand-500 px-7 text-[15px] font-semibold text-white lg:w-auto',
                'shadow-[0_10px_26px_color-mix(in_srgb,var(--brand-500)_28%,transparent)]',
                'transition duration-200 hover:bg-brand-600 hover:shadow-[0_14px_30px_color-mix(in_srgb,var(--brand-500)_34%,transparent)]',
                'active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-2 focus-visible:ring-offset-page',
                'disabled:pointer-events-none disabled:opacity-70',
              )}
            >
              <span>{leaving ? 'Membuka...' : 'Mulai Perjalanan'}</span>
              <ArrowRight
                size={18}
                strokeWidth={2}
                className="transition-transform duration-200 group-hover:translate-x-1"
                aria-hidden
              />
            </button>

            <p className="text-xs text-ink-soft">
              Sudah punya akun?{' '}
              <button
                type="button"
                disabled={leaving}
                onClick={() => completeAndNavigate('/masuk')}
                className="font-semibold text-brand-600 underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 dark:text-brand-400"
              >
                Masuk
              </button>
            </p>
          </div>
        </div>
      </main>
    </div>
  )
}
