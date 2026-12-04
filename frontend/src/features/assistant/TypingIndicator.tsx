import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import { IAI_NAME } from '@/features/assistant/constants'
import { cn } from '@/lib/cn'

type TypingIndicatorProps = {
  showAvatar?: boolean
  className?: string
}

export function TypingIndicator({
  showAvatar = true,
  className,
}: TypingIndicatorProps) {
  return (
    <div
      className={cn('flex items-end gap-2', className)}
      role="status"
      aria-live="polite"
      aria-label={`${IAI_NAME} sedang mengetik`}
    >
      {showAvatar ? <AssistantAvatar size="sm" /> : null}
      <div className="inline-flex min-h-10 items-center gap-1.5 rounded-2xl rounded-bl-md border border-line bg-card px-3.5 py-2.5 shadow-xs">
        <span className="sr-only">{IAI_NAME} sedang mengetik</span>
        {[0, 1, 2].map((index) => (
          <span
            key={index}
            className={cn(
              'size-1.5 rounded-full bg-ink-soft/70',
              'motion-safe:animate-pulse',
            )}
            style={{ animationDelay: `${index * 160}ms` }}
            aria-hidden
          />
        ))}
      </div>
    </div>
  )
}
