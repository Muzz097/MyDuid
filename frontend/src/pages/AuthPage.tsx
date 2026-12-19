import { AlertCircle, CheckCircle2 } from 'lucide-react'
import {
  useEffect,
  useMemo,
  useState,
  type CSSProperties,
  type FormEvent,
} from 'react'
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { AuthCard3D } from '@/components/auth/AuthCard3D'
import {
  AuthWelcomePanel,
  type AuthMode,
} from '@/components/auth/AuthWelcomePanel'
import { GoogleAuthButton } from '@/components/auth/GoogleAuthButton'
import { PasswordField } from '@/components/auth/PasswordField'
import { PasswordStrengthMeter } from '@/components/auth/PasswordStrengthMeter'
import { ThemeSwitcher } from '@/components/layout/ThemeSwitcher'
import { Button } from '@/components/ui/Button'
import { Input } from '@/components/ui/Input'
import { ApiError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import { cn } from '@/lib/cn'

const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

const OAUTH_ERROR_MESSAGES: Record<string, string> = {
  unconfigured: 'Masuk dengan Google belum dikonfigurasi pada server.',
  cancelled: 'Proses masuk dengan Google dibatalkan.',
  invalid_state:
    'Sesi otorisasi Google tidak valid atau kedaluwarsa. Silakan coba lagi.',
  unverified_email: 'Akun Google Anda belum memiliki email terverifikasi.',
  failed: 'Gagal masuk dengan Google. Silakan coba lagi.',
}

function staggerStyle(index: number): CSSProperties {
  return { '--stagger-index': index } as CSSProperties
}

function markAuthTransition(): void {
  try {
    window.sessionStorage.setItem('myduid.auth_transition', 'true')
  } catch {
    // The dashboard remains accessible if session storage is unavailable.
  }
}

export function AuthPage({ initialMode }: { initialMode?: AuthMode }) {
  const { login, register } = useAuth()
  const location = useLocation()
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()

  const mode: AuthMode = useMemo(() => {
    if (location.pathname === '/daftar') return 'register'
    if (location.pathname === '/masuk') return 'login'
    return initialMode ?? 'login'
  }, [initialMode, location.pathname])

  const isRegister = mode === 'register'

  // Shared & preserved form state across Login <-> Daftar switches
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [loginPassword, setLoginPassword] = useState('')
  const [remember, setRemember] = useState(true)
  const [registerPassword, setRegisterPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')

  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({})
  const [generalError, setGeneralError] = useState<string | null>(null)
  const [successMessage, setSuccessMessage] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [oauthRedirecting, setOauthRedirecting] = useState(false)

  const isBusy = submitting || oauthRedirecting || successMessage !== null

  useEffect(() => {
    const oauthError = searchParams.get('oauth_error')
    if (!oauthError) return

    setGeneralError(
      OAUTH_ERROR_MESSAGES[oauthError] ?? OAUTH_ERROR_MESSAGES.failed,
    )
    const next = new URLSearchParams(searchParams)
    next.delete('oauth_error')
    setSearchParams(next, { replace: true })
  }, [searchParams, setSearchParams])

  function handleSwitchMode(target: AuthMode) {
    if (isBusy || target === mode) return
    setFieldErrors({})
    setGeneralError(null)
    navigate(target === 'register' ? '/daftar' : '/masuk')
  }

  function clearFieldError(field: string) {
    if (!fieldErrors[field]) return
    setFieldErrors((prev) => {
      const next = { ...prev }
      delete next[field]
      return next
    })
  }

  function validateLogin(): Record<string, string[]> {
    const errors: Record<string, string[]> = {}
    const trimmedEmail = email.trim()
    if (!trimmedEmail) {
      errors.email = ['Email wajib diisi.']
    } else if (!EMAIL_REGEX.test(trimmedEmail)) {
      errors.email = ['Format email tidak valid.']
    }
    if (!loginPassword) {
      errors.password = ['Kata sandi wajib diisi.']
    }
    return errors
  }

  function validateRegister(): Record<string, string[]> {
    const errors: Record<string, string[]> = {}
    const trimmedName = name.trim()
    const trimmedEmail = email.trim()

    if (!trimmedName) {
      errors.name = ['Nama lengkap wajib diisi.']
    } else if (trimmedName.length > 100) {
      errors.name = ['Nama lengkap maksimal 100 karakter.']
    }

    if (!trimmedEmail) {
      errors.email = ['Email wajib diisi.']
    } else if (!EMAIL_REGEX.test(trimmedEmail)) {
      errors.email = ['Format email tidak valid.']
    }

    if (!registerPassword) {
      errors.password = ['Kata sandi wajib diisi.']
    } else if (registerPassword.length < 8) {
      errors.password = ['Kata sandi minimal 8 karakter.']
    }

    if (!passwordConfirmation) {
      errors.password_confirmation = ['Konfirmasi kata sandi wajib diisi.']
    } else if (passwordConfirmation !== registerPassword) {
      errors.password_confirmation = ['Konfirmasi kata sandi tidak cocok.']
    }

    return errors
  }

  async function handleLoginSubmit(e: FormEvent) {
    e.preventDefault()
    if (isBusy) return

    setGeneralError(null)
    const clientErrors = validateLogin()
    if (Object.keys(clientErrors).length > 0) {
      setFieldErrors(clientErrors)
      return
    }

    setFieldErrors({})
    setSubmitting(true)
    try {
      await login(email.trim(), loginPassword, remember)
      setSuccessMessage('Berhasil masuk! Mengalihkan ke beranda...')
      markAuthTransition()
      navigate('/', { replace: true })
    } catch (err) {
      if (err instanceof ApiError) {
        if (err.errors) setFieldErrors(err.errors)
        setGeneralError(err.message)
      } else {
        setGeneralError('Terjadi kesalahan. Silakan coba lagi.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  async function handleRegisterSubmit(e: FormEvent) {
    e.preventDefault()
    if (isBusy) return

    setGeneralError(null)
    const clientErrors = validateRegister()
    if (Object.keys(clientErrors).length > 0) {
      setFieldErrors(clientErrors)
      return
    }

    setFieldErrors({})
    setSubmitting(true)
    try {
      await register(
        name.trim(),
        email.trim(),
        registerPassword,
        passwordConfirmation,
      )
      setSuccessMessage('Akun berhasil dibuat! Mengalihkan ke beranda...')
      markAuthTransition()
      navigate('/', { replace: true })
    } catch (err) {
      if (err instanceof ApiError) {
        if (err.errors) setFieldErrors(err.errors)
        setGeneralError(err.message)
      } else {
        setGeneralError('Terjadi kesalahan. Silakan coba lagi.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  function renderFormContent(variant: 'desktop' | 'mobile') {
    const isDesktop = variant === 'desktop'
    const showGeneralAlert =
      generalError &&
      !fieldErrors.name &&
      !fieldErrors.email &&
      !fieldErrors.password &&
      !fieldErrors.password_confirmation

    return (
      <div
        key={`${variant}-${mode}`}
        className={cn(
          'flex flex-col justify-center',
          !isDesktop && 'motion-safe:animate-page-enter',
        )}
      >
        <div
          style={isDesktop ? staggerStyle(0) : undefined}
          className={cn(
            'mb-6 space-y-1',
            isDesktop && 'motion-safe:auth-field-stagger',
          )}
        >
          <h1 className="text-2xl font-bold tracking-tight text-ink">
            {isRegister ? 'Buat Akun Baru' : 'Selamat Datang Kembali'}
          </h1>
          <p className="text-sm text-ink-soft">
            {isRegister
              ? 'Mulai kelola keuangan pribadimu dengan lebih tenang.'
              : 'Masuk untuk melanjutkan catatan keuanganmu di MyDuid.'}
          </p>
        </div>

        {successMessage ? (
          <div
            role="status"
            className="mb-4 flex items-center gap-2.5 rounded-[var(--radius-control)] border border-income-500/30 bg-income-50 px-3.5 py-3 text-sm font-medium text-income-700 dark:bg-income-700/20 dark:text-income-400"
          >
            <CheckCircle2 size={18} className="shrink-0" aria-hidden />
            <span>{successMessage}</span>
          </div>
        ) : null}

        {showGeneralAlert ? (
          <div
            role="alert"
            className="mb-4 flex items-start gap-2.5 rounded-[var(--radius-control)] border border-danger-500/30 bg-danger-100/70 px-3.5 py-3 text-sm text-danger-700 dark:bg-danger-700/20 dark:text-danger-100"
          >
            <AlertCircle size={18} className="mt-0.5 shrink-0" aria-hidden />
            <span>{generalError}</span>
          </div>
        ) : null}

        {!isRegister ? (
          <form
            className="flex flex-col gap-4"
            onSubmit={handleLoginSubmit}
            noValidate
          >
            <div
              style={isDesktop ? staggerStyle(1) : undefined}
              className={cn(isDesktop && 'motion-safe:auth-field-stagger')}
            >
              <Input
                label="Email"
                type="email"
                autoComplete="email"
                placeholder="nama@email.com"
                value={email}
                onChange={(e) => {
                  setEmail(e.target.value)
                  clearFieldError('email')
                }}
                error={fieldErrors.email?.[0]}
                disabled={isBusy}
                required
              />
            </div>

            <div
              style={isDesktop ? staggerStyle(2) : undefined}
              className={cn(isDesktop && 'motion-safe:auth-field-stagger')}
            >
              <PasswordField
                label="Kata sandi"
                autoComplete="current-password"
                placeholder="Masukkan kata sandi"
                value={loginPassword}
                onChange={(e) => {
                  setLoginPassword(e.target.value)
                  clearFieldError('password')
                }}
                error={fieldErrors.password?.[0]}
                disabled={isBusy}
                required
              />
            </div>

            <div
              style={isDesktop ? staggerStyle(3) : undefined}
              className={cn(
                'flex items-center justify-between gap-2',
                isDesktop && 'motion-safe:auth-field-stagger',
              )}
            >
              <label className="inline-flex min-h-11 cursor-pointer items-center gap-2.5 text-sm text-ink-soft select-none">
                <input
                  type="checkbox"
                  checked={remember}
                  onChange={(e) => setRemember(e.target.checked)}
                  disabled={isBusy}
                  className="size-4 rounded border-line accent-brand-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
                />
                <span>Ingat sesi saya</span>
              </label>
            </div>

            <div
              style={isDesktop ? staggerStyle(4) : undefined}
              className={cn(
                'space-y-3 pt-1',
                isDesktop && 'motion-safe:auth-field-stagger',
              )}
            >
              <Button
                type="submit"
                variant="primary"
                size="lg"
                fullWidth
                loading={submitting}
                disabled={isBusy}
              >
                Masuk
              </Button>

              <div className="relative flex items-center py-1">
                <div className="grow border-t border-line" />
                <span className="mx-3 shrink-0 text-xs font-medium text-ink-soft">
                  atau
                </span>
                <div className="grow border-t border-line" />
              </div>

              <GoogleAuthButton
                mode="login"
                loading={oauthRedirecting}
                disabled={isBusy}
                onRedirectStart={() => setOauthRedirecting(true)}
              />
            </div>
          </form>
        ) : (
          <form
            className="flex flex-col gap-3.5"
            onSubmit={handleRegisterSubmit}
            noValidate
          >
            <div
              style={isDesktop ? staggerStyle(1) : undefined}
              className={cn(isDesktop && 'motion-safe:auth-field-stagger')}
            >
              <Input
                label="Nama lengkap"
                type="text"
                autoComplete="name"
                placeholder="Contoh: Rani Wijaya"
                value={name}
                onChange={(e) => {
                  setName(e.target.value)
                  clearFieldError('name')
                }}
                error={fieldErrors.name?.[0]}
                disabled={isBusy}
                required
              />
            </div>

            <div
              style={isDesktop ? staggerStyle(2) : undefined}
              className={cn(isDesktop && 'motion-safe:auth-field-stagger')}
            >
              <Input
                label="Email"
                type="email"
                autoComplete="email"
                placeholder="nama@email.com"
                value={email}
                onChange={(e) => {
                  setEmail(e.target.value)
                  clearFieldError('email')
                }}
                error={fieldErrors.email?.[0]}
                disabled={isBusy}
                required
              />
            </div>

            <div
              style={isDesktop ? staggerStyle(3) : undefined}
              className={cn(
                'space-y-2',
                isDesktop && 'motion-safe:auth-field-stagger',
              )}
            >
              <PasswordField
                label="Kata sandi"
                autoComplete="new-password"
                placeholder="Minimal 8 karakter"
                value={registerPassword}
                onChange={(e) => {
                  setRegisterPassword(e.target.value)
                  clearFieldError('password')
                }}
                error={fieldErrors.password?.[0]}
                disabled={isBusy}
                required
              />
              <PasswordStrengthMeter password={registerPassword} />
            </div>

            <div
              style={isDesktop ? staggerStyle(4) : undefined}
              className={cn(isDesktop && 'motion-safe:auth-field-stagger')}
            >
              <PasswordField
                label="Konfirmasi kata sandi"
                autoComplete="new-password"
                placeholder="Ulangi kata sandi"
                value={passwordConfirmation}
                onChange={(e) => {
                  setPasswordConfirmation(e.target.value)
                  clearFieldError('password_confirmation')
                }}
                error={fieldErrors.password_confirmation?.[0]}
                disabled={isBusy}
                required
              />
            </div>

            <div
              style={isDesktop ? staggerStyle(5) : undefined}
              className={cn(
                'space-y-3 pt-1',
                isDesktop && 'motion-safe:auth-field-stagger',
              )}
            >
              <Button
                type="submit"
                variant="primary"
                size="lg"
                fullWidth
                loading={submitting}
                disabled={isBusy}
              >
                Daftar
              </Button>

              <div className="relative flex items-center py-0.5">
                <div className="grow border-t border-line" />
                <span className="mx-3 shrink-0 text-xs font-medium text-ink-soft">
                  atau
                </span>
                <div className="grow border-t border-line" />
              </div>

              <GoogleAuthButton
                mode="register"
                loading={oauthRedirecting}
                disabled={isBusy}
                onRedirectStart={() => setOauthRedirecting(true)}
              />
            </div>
          </form>
        )}
      </div>
    )
  }

  return (
    <div className="relative flex min-h-dvh w-full flex-col items-center justify-center overflow-x-hidden bg-page px-4 py-6 sm:px-6 lg:py-10">
      {/* Top-right theme switcher */}
      <div className="fixed top-4 right-4 z-40">
        <ThemeSwitcher />
      </div>

      {/* Desktop Dual-Slider Interactive 3D Card */}
      <div className="hidden w-full max-w-[960px] lg:block">
        <AuthCard3D>
          <div className="relative h-[660px] w-full overflow-hidden">
            {/* Sliding Form Panel (50% width) */}
            <div
              className={cn(
                'auth-panel-glide absolute top-0 left-0 z-10 flex h-full w-1/2 flex-col justify-center overflow-y-auto bg-card p-8 xl:p-10',
                isRegister ? 'translate-x-full' : 'translate-x-0',
              )}
            >
              {renderFormContent('desktop')}
            </div>

            {/* Sliding Welcome Panel (50% width) */}
            <div
              className={cn(
                'auth-panel-glide absolute top-0 left-0 z-20 h-full w-1/2',
                isRegister ? 'translate-x-0' : 'translate-x-full',
              )}
            >
              <AuthWelcomePanel
                mode={mode}
                onSwitchMode={handleSwitchMode}
                disabled={isBusy}
              />
            </div>
          </div>
        </AuthCard3D>
      </div>

      {/* Mobile & Tablet Single-Card Layout */}
      <div className="w-full max-w-md space-y-5 lg:hidden">
        <div className="flex flex-col items-center gap-2.5 pt-6 text-center">
          <div className="flex items-center gap-3">
            <img
              src="/maskot.png"
              alt="Maskot dompet MyDuid"
              className="size-14 object-contain"
            />
            <div className="text-left">
              <div className="flex items-center gap-2">
                <span className="inline-flex size-7 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white">
                  M
                </span>
                <span className="text-xl font-bold tracking-tight text-ink">
                  MyDuid
                </span>
              </div>
              <p className="mt-0.5 text-xs font-medium text-ink-soft">
                Your Money, Understood.
              </p>
            </div>
          </div>
        </div>

        {/* Mode Tabs */}
        <div
          role="tablist"
          aria-label="Mode autentikasi"
          className="grid grid-cols-2 gap-1 rounded-[var(--radius-card)] border border-line bg-muted p-1"
        >
          <button
            type="button"
            role="tab"
            aria-selected={!isRegister}
            disabled={isBusy}
            onClick={() => handleSwitchMode('login')}
            className={cn(
              'min-h-11 rounded-[var(--radius-control)] text-sm font-semibold transition-all duration-200',
              !isRegister
                ? 'bg-card text-ink shadow-xs'
                : 'text-ink-soft hover:text-ink',
            )}
          >
            Masuk
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={isRegister}
            disabled={isBusy}
            onClick={() => handleSwitchMode('register')}
            className={cn(
              'min-h-11 rounded-[var(--radius-control)] text-sm font-semibold transition-all duration-200',
              isRegister
                ? 'bg-card text-ink shadow-xs'
                : 'text-ink-soft hover:text-ink',
            )}
          >
            Daftar
          </button>
        </div>

        <div className="rounded-[var(--radius-card)] border border-line bg-card p-5 shadow-[var(--shadow-card)] sm:p-6">
          {renderFormContent('mobile')}
        </div>
      </div>
    </div>
  )
}
