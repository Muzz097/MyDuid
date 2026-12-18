import { ArrowLeft, ArrowRight, ShieldCheck, Sparkles } from 'lucide-react'
import { Button } from '@/components/ui/Button'
import { cn } from '@/lib/cn'

export type AuthMode = 'login' | 'register'

type AuthWelcomePanelProps = {
  mode: AuthMode
  onSwitchMode: (target: AuthMode) => void
  disabled?: boolean
}

export function AuthWelcomePanel({
  mode,
  onSwitchMode,
  disabled = false,
}: AuthWelcomePanelProps) {
  const isLogin = mode === 'login'

  return (
    <div
      className={cn(
        'relative flex h-full w-full flex-col justify-between overflow-hidden p-8 text-white xl:p-10',
        'bg-gradient-to-br from-brand-500 via-brand-600 to-brand-800',
      )}
    >
      {/* Subtle tonal depth circles using token-based opacity */}
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -top-20 -right-20 size-64 rounded-full bg-white/10 blur-2xl"
      />
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -bottom-24 -left-16 size-72 rounded-full bg-brand-900/35 blur-2xl"
      />

      {/* Brand header */}
      <div className="relative z-10 flex items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="inline-flex size-10 items-center justify-center rounded-[var(--radius-control)] border border-white/25 bg-white/15 text-lg font-bold tracking-tight text-white backdrop-blur-xs">
            M
          </span>
          <div>
            <p className="text-base font-bold tracking-tight text-white">MyDuid</p>
            <p className="text-xs font-medium text-white/80">
              Your Money, Understood.
            </p>
          </div>
        </div>

        <span className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-[11px] font-medium text-white/90">
          <ShieldCheck size={13} aria-hidden />
          <span>Data Terisolasi</span>
        </span>
      </div>

      {/* Mascot & contextual welcome */}
      <div className="relative z-10 my-auto flex flex-col items-center py-6 text-center">
        <div className="relative mb-5 flex items-center justify-center">
          <div
            aria-hidden="true"
            className="absolute size-36 rounded-full bg-white/15 blur-xl"
          />
          <img
            src="/maskot.png"
            alt="Maskot dompet MyDuid"
            className="relative size-36 object-contain drop-shadow-md transition-transform duration-300 hover:-translate-y-1 motion-reduce:hover:translate-y-0"
          />
        </div>

        <div className="max-w-xs space-y-2.5">
          <h2 className="text-2xl font-bold tracking-tight text-white">
            {isLogin ? 'Baru di MyDuid?' : 'Sudah Punya Akun?'}
          </h2>
          <p className="text-sm leading-relaxed text-white/85">
            {isLogin
              ? 'Catat pemasukan, pantau anggaran, dan pahami arus kasmu dalam satu tempat yang hangat dan rapi.'
              : 'Masuk kembali untuk melihat ringkasan saldo dompet, anggaran bulan ini, dan catatan transaksimu.'}
          </p>
        </div>

        <div className="mt-6">
          <Button
            type="button"
            variant="outline"
            size="lg"
            disabled={disabled}
            onClick={() => onSwitchMode(isLogin ? 'register' : 'login')}
            leftIcon={!isLogin ? <ArrowLeft size={16} aria-hidden /> : undefined}
            rightIcon={isLogin ? <ArrowRight size={16} aria-hidden /> : undefined}
            className="min-w-[196px] border-white/35 bg-white/15 text-white hover:border-white/50 hover:bg-white/25 focus-visible:ring-white focus-visible:ring-offset-brand-700"
          >
            {isLogin ? 'Daftar Sekarang' : 'Masuk ke Akun'}
          </Button>
        </div>
      </div>

      {/* Footer note */}
      <div className="relative z-10 flex items-center justify-center gap-2 text-xs text-white/75">
        <Sparkles size={13} aria-hidden />
        <span>Rupiah tercatat akurat, tanpa ribet.</span>
      </div>
    </div>
  )
}
