import { AlertTriangle, CheckCircle2, ShieldAlert, ShieldCheck } from 'lucide-react'
import { cn } from '@/lib/cn'

type StrengthLevel = {
  score: 0 | 1 | 2 | 3 | 4
  label: string
  hint: string
}

function evaluatePasswordStrength(password: string): StrengthLevel {
  if (!password) {
    return {
      score: 0,
      label: 'Belum diisi',
      hint: 'Minimal 8 karakter dengan kombinasi huruf dan angka.',
    }
  }

  let points = 0
  if (password.length >= 8) points += 1
  if (password.length >= 12) points += 1
  if (/[a-z]/.test(password) && /[A-Z]/.test(password)) points += 1
  if (/\d/.test(password)) points += 1
  if (/[^A-Za-z0-9]/.test(password)) points += 1

  if (password.length < 8 || points <= 1) {
    return {
      score: 1,
      label: 'Lemah',
      hint: 'Gunakan minimal 8 karakter agar lebih aman.',
    }
  }
  if (points === 2) {
    return {
      score: 2,
      label: 'Cukup',
      hint: 'Tambahkan huruf besar atau angka untuk memperkuat.',
    }
  }
  if (points === 3 || points === 4) {
    return {
      score: 3,
      label: 'Kuat',
      hint: 'Kombinasi kata sandi sudah baik.',
    }
  }
  return {
    score: 4,
    label: 'Sangat kuat',
    hint: 'Kombinasi panjang, huruf, angka, dan simbol optimal.',
  }
}

export function PasswordStrengthMeter({ password }: { password: string }) {
  if (!password) return null

  const { score, label, hint } = evaluatePasswordStrength(password)

  const barColor =
    score <= 1
      ? 'bg-danger-500'
      : score === 2
        ? 'bg-warn-500'
        : 'bg-income-500'

  const textColor =
    score <= 1
      ? 'text-danger-500'
      : score === 2
        ? 'text-warn-500'
        : 'text-income-600 dark:text-income-400'

  const Icon =
    score <= 1
      ? ShieldAlert
      : score === 2
        ? AlertTriangle
        : score === 3
          ? CheckCircle2
          : ShieldCheck

  return (
    <div className="space-y-1.5" aria-live="polite">
      <div className="grid grid-cols-4 gap-1.5" aria-hidden="true">
        {[1, 2, 3, 4].map((segment) => (
          <span
            key={segment}
            className={cn(
              'h-1.5 rounded-full transition-colors duration-200',
              score >= segment ? barColor : 'bg-muted',
            )}
          />
        ))}
      </div>
      <div className="flex items-center justify-between gap-2 text-xs">
        <span className={cn('inline-flex items-center gap-1 font-semibold', textColor)}>
          <Icon size={13} aria-hidden />
          <span>Kekuatan: {label}</span>
        </span>
        <span className="text-right text-ink-soft">{hint}</span>
      </div>
    </div>
  )
}
