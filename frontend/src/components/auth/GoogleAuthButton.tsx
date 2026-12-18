import { Button } from '@/components/ui/Button'
import type { AuthMode } from '@/components/auth/AuthWelcomePanel'

const API_BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8000'

function GoogleIcon() {
  return (
    <svg viewBox="0 0 24 24" className="size-4.5" aria-hidden="true">
      <path
        fill="#4285F4"
        d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47a5.54 5.54 0 0 1-2.4 3.63v3.02h3.88c2.27-2.09 3.54-5.17 3.54-8.89Z"
      />
      <path
        fill="#34A853"
        d="M12 24c3.24 0 5.95-1.07 7.94-2.91l-3.88-3.02c-1.07.72-2.45 1.15-4.06 1.15-3.12 0-5.77-2.11-6.72-4.96H1.27v3.12A11.99 11.99 0 0 0 12 24Z"
      />
      <path
        fill="#FBBC05"
        d="M5.28 14.26A7.2 7.2 0 0 1 4.9 12c0-.79.14-1.55.38-2.26V6.62H1.27A11.99 11.99 0 0 0 0 12c0 1.94.46 3.77 1.27 5.38l4.01-3.12Z"
      />
      <path
        fill="#EA4335"
        d="M12 4.78c1.76 0 3.34.61 4.59 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A11.99 11.99 0 0 0 1.27 6.62l4.01 3.12c.95-2.85 3.6-4.96 6.72-4.96Z"
      />
    </svg>
  )
}

type GoogleAuthButtonProps = {
  mode: AuthMode
  disabled?: boolean
  loading?: boolean
  onRedirectStart?: () => void
}

export function GoogleAuthButton({
  mode,
  disabled = false,
  loading = false,
  onRedirectStart,
}: GoogleAuthButtonProps) {
  function handleClick() {
    if (disabled || loading) return
    onRedirectStart?.()
    window.location.assign(`${API_BASE}/auth/google/redirect?mode=${mode}`)
  }

  return (
    <Button
      type="button"
      variant="outline"
      size="lg"
      fullWidth
      loading={loading}
      disabled={disabled}
      leftIcon={<GoogleIcon />}
      onClick={handleClick}
    >
      {mode === 'login' ? 'Masuk dengan Google' : 'Daftar dengan Google'}
    </Button>
  )
}
