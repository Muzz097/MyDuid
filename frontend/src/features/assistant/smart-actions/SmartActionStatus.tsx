import { AlertCircle, CheckCircle2, Clock, XCircle } from 'lucide-react'
import type { SmartActionStatus as DraftStatus } from '@/features/assistant/apiTypes'
import { cn } from '@/lib/cn'

type SmartActionStatusProps = {
  status: DraftStatus
  className?: string
}

const STATUS_META: Record<
  DraftStatus,
  {
    label: string
    icon: typeof Clock
    tone: string
  }
> = {
  pending: {
    label: 'Menunggu konfirmasi',
    icon: Clock,
    tone: 'border-warning-300/80 bg-warning-50 text-warning-700 dark:border-warning-700/60 dark:bg-warning-950/30 dark:text-warning-300',
  },
  confirmed: {
    label: 'Tersimpan',
    icon: CheckCircle2,
    tone: 'border-income-300/80 bg-income-50 text-income-700 dark:border-income-700/60 dark:bg-income-950/30 dark:text-income-300',
  },
  cancelled: {
    label: 'Dibatalkan',
    icon: XCircle,
    tone: 'border-line bg-muted text-ink-soft',
  },
  expired: {
    label: 'Kedaluwarsa',
    icon: AlertCircle,
    tone: 'border-danger-300/80 bg-danger-50 text-danger-700 dark:border-danger-700/60 dark:bg-danger-950/30 dark:text-danger-300',
  },
}

export function SmartActionStatus({
  status,
  className,
}: SmartActionStatusProps) {
  const meta = STATUS_META[status]
  const Icon = meta.icon

  return (
    <span
      className={cn(
        'inline-flex shrink-0 items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-medium transition-colors duration-200',
        meta.tone,
        className,
      )}
    >
      <Icon size={12} strokeWidth={2} aria-hidden />
      <span>{meta.label}</span>
    </span>
  )
}
