import { MessageCircle } from 'lucide-react'
import { Button } from '@/components/ui/Button'
import { cn } from '@/lib/cn'

type ChatEmptyStateProps = {
  title?: string
  description?: string
  actionLabel?: string
  onAction?: () => void
  className?: string
}

export function ChatEmptyState({
  title = 'Belum ada pesan',
  description = 'Mulai percakapan baru atau pilih pertanyaan saran untuk menyusun pesan ke i-AI.',
  actionLabel = 'Percakapan baru',
  onAction,
  className,
}: ChatEmptyStateProps) {
  return (
    <div
      className={cn(
        'flex min-h-48 flex-col items-center justify-center px-6 py-10 text-center',
        className,
      )}
    >
      <span className="mb-4 inline-flex size-12 items-center justify-center rounded-full bg-muted text-ink-soft">
        <MessageCircle size={22} strokeWidth={1.75} aria-hidden />
      </span>
      <h2 className="text-base font-semibold text-ink">{title}</h2>
      <p className="mt-1 max-w-sm text-sm leading-6 text-ink-soft">{description}</p>
      {onAction ? (
        <Button className="mt-5" variant="secondary" onClick={onAction}>
          {actionLabel}
        </Button>
      ) : null}
    </div>
  )
}
