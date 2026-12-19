import { Navigate, Outlet } from 'react-router-dom'
import { MyDuidLoader } from '@/components/ui/MyDuidLoader'
import { useAuth } from '@/lib/auth'

export function GuestRoute() {
  const { user, loading } = useAuth()

  if (loading) {
    return (
      <MyDuidLoader
        variant="full"
        delayMs={300}
        message="Menyiapkan MyDuid..."
      />
    )
  }

  if (user) return <Navigate to="/" replace />

  return <Outlet />
}
