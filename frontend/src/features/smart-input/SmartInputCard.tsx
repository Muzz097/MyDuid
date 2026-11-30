import { Camera, Mic, Sparkles } from 'lucide-react'
import { Card } from '@/components/ui/Card'
import { useSmartInput } from '@/features/smart-input/SmartInputContext'
import { cn } from '@/lib/cn'

export type SmartInputCardProps = {
  className?: string
}

export function SmartInputCard({ className }: SmartInputCardProps) {
  const { openSmartInput } = useSmartInput()

  return (
    <Card
      className={cn(
        'border border-line bg-card p-4 sm:p-5 shadow-[var(--shadow-card)]',
        className,
      )}
    >
      <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between lg:gap-6">
        <div className="min-w-0 space-y-1">
          <div className="flex flex-wrap items-center gap-2">
            <span className="inline-flex items-center gap-1 rounded-full bg-brand-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">
              <Sparkles size={12} strokeWidth={2} aria-hidden />
              <span>i-AI</span>
            </span>
            <h2 className="text-sm font-bold text-ink sm:text-base">
              Catat transaksi lebih cepat
            </h2>
          </div>
          <p className="text-xs text-ink-soft sm:text-sm">
            Pindai struk atau ceritakan transaksi Anda.
          </p>
        </div>

        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:flex lg:shrink-0 lg:items-center">
          <button
            type="button"
            onClick={() => openSmartInput('receipt')}
            className={cn(
              'group inline-flex min-h-11 items-center justify-center gap-2.5 rounded-[var(--radius-control)] border border-line bg-muted/60 px-4 py-2.5 text-sm font-semibold text-ink',
              'transition duration-150 hover:border-brand-300 hover:bg-brand-500/10 hover:text-brand-700 dark:hover:text-brand-300',
              'active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-1 focus-visible:ring-offset-card',
            )}
          >
            <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 transition duration-150 group-hover:bg-brand-500/15 dark:bg-brand-500/20 dark:text-brand-300 motion-reduce:transition-none">
              <Camera size={16} strokeWidth={2} aria-hidden />
            </span>
            <span>Pindai Struk</span>
          </button>

          <button
            type="button"
            onClick={() => openSmartInput('voice')}
            className={cn(
              'group inline-flex min-h-11 items-center justify-center gap-2.5 rounded-[var(--radius-control)] border border-line bg-muted/60 px-4 py-2.5 text-sm font-semibold text-ink',
              'transition duration-150 hover:border-brand-300 hover:bg-brand-500/10 hover:text-brand-700 dark:hover:text-brand-300',
              'active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-1 focus-visible:ring-offset-card',
            )}
          >
            <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-500/10 text-brand-600 transition duration-150 group-hover:bg-brand-500/15 dark:bg-brand-500/20 dark:text-brand-300 motion-reduce:transition-none">
              <Mic size={16} strokeWidth={2} aria-hidden />
            </span>
            <span>Catat dengan Suara</span>
          </button>
        </div>
      </div>
    </Card>
  )
}
