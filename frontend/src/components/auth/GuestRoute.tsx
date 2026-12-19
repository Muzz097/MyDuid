import { useEffect, useState } from 'react'
import { Navigate, Outlet } from 'react-router-dom'
import { MyDuidLoader } from '@/components/ui/MyDuidLoader'
import { useAuth } from '@/lib/auth'

export function GuestRoute() {
  const { user, loading } = useAuth()
  const [transitionReady, setTransitionReady] = useState(false)

  useEffect(() => {
    if (!user) {
      setTransitionReady(false)
      return
    }

    const timer = window.setTimeout(() => setTransitionReady(true), 650)
    return () => window.clearTimeout(timer)
  }, [user])

  if (loading || (user && !transitionReady)) {
    return (
      <MyDuidLoader
        variant="full"
        delayMs={loading ? 300 : 0}
        message={loading ? 'Menyiapkan MyDuid...' : 'Menyiapkan ruang keuanganmu...'}
      />
    )
  }

  if (user) return <Navigate to="/" replace />

  return <Outlet />
}
