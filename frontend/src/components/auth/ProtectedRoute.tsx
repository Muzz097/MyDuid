import { Navigate, Outlet } from 'react-router-dom'
import { MyDuidLoader } from '@/components/ui/MyDuidLoader'
import { useAuth } from '@/lib/auth'
import { hasSeenWelcome } from '@/lib/welcome'

export function ProtectedRoute() {
  const { user, loading } = useAuth()

  if (loading) {
    return (
      <MyDuidLoader
        variant="full"
        delayMs={300}
        message="Menyiapkan data keuangan Anda..."
      />
    )
  }

  if (!user) {
    return <Navigate to={hasSeenWelcome() ? '/masuk' : '/welcome'} replace />
  }

  return <Outlet />
}
