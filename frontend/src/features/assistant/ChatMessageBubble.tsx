import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import type { ChatMessage } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ChatMessageBubbleProps = {
  message: ChatMessage
  showAvatar?: boolean
  className?: string
}

function formatTime(iso: string): string {
  try {
    return new Intl.DateTimeFormat('id-ID', {
      timeZone: 'Asia/Jakarta',
      hour: '2-digit',
      minute: '2-digit',
    }).format(new Date(iso))
  } catch {
    return ''
  }
}

export function ChatMessageBubble({
  message,
  showAvatar = false,
  className,
}: ChatMessageBubbleProps) {
  if (message.role === 'system') {
    return (
      <div
        className={cn('flex justify-center px-2', className)}
        role="status"
      >
        <p className="max-w-md rounded-full border border-line bg-muted/70 px-3.5 py-1.5 text-center text-[12px] leading-relaxed text-ink-soft">
          {message.content}
          {message.isDemo ? (
            <span className="ml-1 font-semibold text-ink-soft/80">· DEMO</span>
          ) : null}
        </p>
      </div>
    )
  }

  const isUser = message.role === 'user'

  return (
    <div
      className={cn(
        'flex gap-2',
        isUser ? 'justify-end' : 'justify-start',
        className,
      )}
    >
      {!isUser && showAvatar ? (
        <div className="mt-1 shrink-0 self-end">
          <AssistantAvatar size="sm" />
        </div>
      ) : !isUser ? (
        <div className="w-8 shrink-0" aria-hidden />
      ) : null}

      <div
        className={cn(
          'flex max-w-[min(100%,28rem)] flex-col gap-1',
          isUser ? 'items-end' : 'items-start',
        )}
      >
        {message.isDemo ? (
          <span className="px-1 text-[10px] font-semibold tracking-wide text-ink-soft uppercase">
            Data contoh
          </span>
        ) : null}

        <div
          className={cn(
            'rounded-2xl px-3.5 py-2.5 text-sm leading-relaxed shadow-xs',
            isUser
              ? 'rounded-br-md bg-brand-500 text-white'
              : 'rounded-bl-md border border-line bg-card text-ink',
          )}
        >
          {/* Slot for future financial analysis / insight / draft cards */}
          <p className="whitespace-pre-wrap break-words">{message.content}</p>
        </div>

        <time
          dateTime={message.createdAt}
          className="px-1 text-[11px] text-ink-soft tabular-nums"
        >
          {formatTime(message.createdAt)}
        </time>
      </div>
    </div>
  )
}
