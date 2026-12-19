import { useEffect, useState } from 'react'
import { BrowserRouter, Route, Routes, useLocation } from 'react-router-dom'
import { GuestRoute } from '@/components/auth/GuestRoute'
import { ProtectedRoute } from '@/components/auth/ProtectedRoute'
import { AppShell } from '@/components/layout/AppShell'
import { SplashScreen } from '@/components/layout/SplashScreen'
import { MyDuidLoader } from '@/components/ui/MyDuidLoader'
import { hasSeenSplash } from '@/lib/splash'
import { useAuth } from '@/lib/auth'
import { AssistantPage } from '@/pages/AssistantPage'
import { AuthPage } from '@/pages/AuthPage'
import { DashboardPage } from '@/pages/DashboardPage'
import { MorePage } from '@/pages/MorePage'
import { WelcomePage } from '@/pages/WelcomePage'
import { TransactionsPage } from '@/pages/TransactionsPage'
import { BudgetsPage } from '@/pages/BudgetsPage'
import { CalendarPage } from '@/pages/CalendarPage'
import { CategoriesPage } from '@/pages/CategoriesPage'
import { ReportsPage } from '@/pages/ReportsPage'
import { WalletsPage } from '@/pages/WalletsPage'
import { WrappedPlayer } from '@/features/wrapped/WrappedPlayer'


const AUTH_TRANSITION_KEY = 'myduid.auth_transition'

function AuthTransitionOverlay() {
  const { pathname } = useLocation()
  const [visible, setVisible] = useState(false)

  useEffect(() => {
    setVisible(false)
    let shouldShow = false
    try {
      shouldShow = window.sessionStorage.getItem(AUTH_TRANSITION_KEY) === 'true'
      if (shouldShow) window.sessionStorage.removeItem(AUTH_TRANSITION_KEY)
    } catch {
      // Continue navigation normally when session storage is unavailable.
    }

    if (!shouldShow) return

    setVisible(true)
    const timer = window.setTimeout(() => setVisible(false), 850)
    return () => window.clearTimeout(timer)
  }, [pathname])

  if (!visible) return null

  return (
    <MyDuidLoader
      variant="full"
      size="xl"
      message="Menyiapkan ruang keuanganmu..."
      className="z-[70]"
    />
  )
}

export default function App() {
  const { loading: authLoading } = useAuth()
  const [showSplash, setShowSplash] = useState(() => !hasSeenSplash())

  return (
    <>
      {showSplash && (
        <SplashScreen
          isLoading={authLoading}
          onFinish={() => setShowSplash(false)}
        />
      )}
      <BrowserRouter>
        <Routes>
          <Route element={<GuestRoute />}>
            <Route path="/welcome" element={<WelcomePage />} />
            <Route element={<AuthPage />}>
              <Route path="/masuk" element={null} />
              <Route path="/daftar" element={null} />
            </Route>
          </Route>

          <Route element={<ProtectedRoute />}>
            <Route path="/laporan/wrapped/:month" element={<WrappedPlayer />} />
            <Route element={<AppShell />}>
              <Route path="/" element={<DashboardPage />} />
              <Route path="/transaksi" element={<TransactionsPage />} />
              <Route path="/kalender" element={<CalendarPage />} />
              <Route path="/laporan" element={<ReportsPage />} />
              <Route path="/dompet" element={<WalletsPage />} />
              <Route path="/anggaran" element={<BudgetsPage />} />
              <Route path="/kategori" element={<CategoriesPage />} />
              <Route path="/asisten" element={<AssistantPage />} />
              <Route path="/lainnya" element={<MorePage />} />
            </Route>
          </Route>
        </Routes>
      </BrowserRouter>
    </>
  )
}
