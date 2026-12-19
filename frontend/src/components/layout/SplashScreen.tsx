import { useEffect, useRef, useState } from 'react'
import { MyDuidLoader } from '@/components/ui/MyDuidLoader'
import { markSplashSeen } from '@/lib/splash'

interface SplashScreenProps {
  /** Keep the splash visible while the initial authentication check is running. */
  isLoading?: boolean
  /** Called after the splash has completed its exit. */
  onFinish?: () => void
}

export function SplashScreen({
  isLoading = false,
  onFinish,
}: SplashScreenProps) {
  const [isDismissed, setIsDismissed] = useState(false)
  const onFinishRef = useRef(onFinish)

  useEffect(() => {
    onFinishRef.current = onFinish
  }, [onFinish])

  useEffect(() => {
    if (isLoading || isDismissed) return

    const reducedMotion = window.matchMedia(
      '(prefers-reduced-motion: reduce)',
    ).matches
    const timer = window.setTimeout(() => {
      markSplashSeen()
      setIsDismissed(true)
      onFinishRef.current?.()
    }, reducedMotion ? 450 : 1550)

    return () => window.clearTimeout(timer)
  }, [isLoading, isDismissed])

  if (isDismissed) return null

  return (
    <MyDuidLoader
      variant="full"
      size="xl"
      message="Your Money, Understood."
      label="Memuat MyDuid..."
      className="z-[60]"
    />
  )
}
