import { AlertCircle, RotateCcw } from 'lucide-react'
import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import { AssistantMarkdown } from '@/features/assistant/AssistantMarkdown'
import { InsightRenderer } from '@/features/assistant/InsightRenderer'
import { SmartActionCard } from '@/features/assistant/smart-actions/SmartActionCard'
import type { ChatMessage } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ChatMessageBubbleProps = {
  message: ChatMessage
  showAvatar?: boolean
  onRetry?: (messageId: string) => void
  retryDisabled?: boolean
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
  onRetry,
  retryDisabled = false,
  className,
}: ChatMessageBubbleProps) {
  if (message.role === 'system' || message.role === 'tool') {
    return (
      <div
        className={cn('flex justify-center px-2', className)}
        role="status"
      >
        <p className="max-w-md rounded-full border border-line bg-muted/70 px-3.5 py-1.5 text-center text-[12px] leading-relaxed text-ink-soft">
          {message.content}
        </p>
      </div>
    )
  }

  const isUser = message.role === 'user'
  const isSending = isUser && message.status === 'sending'
  const isFailed = isUser && message.status === 'failed'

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
          'flex min-w-0 flex-col gap-1',
          isUser
            ? 'max-w-[min(100%,28rem)] items-end'
            : 'w-full max-w-[min(100%,44rem)] items-start',
        )}
      >
        <div
          className={cn(
            'max-w-[28rem] rounded-2xl px-3.5 py-2.5 text-sm leading-relaxed shadow-xs',
            isUser
              ? 'rounded-br-md bg-brand-500 text-white'
              : 'rounded-bl-md border border-line bg-card text-ink',
            isSending && 'opacity-85',
            isFailed && 'ring-1 ring-danger-400/70',
          )}
        >
          {isUser ? (
            <p className="whitespace-pre-wrap break-words">{message.content}</p>
          ) : (
            <AssistantMarkdown content={message.content} />
          )}
        </div>

        {!isUser && message.insight ? (
          <div className="w-full">
            <InsightRenderer insight={message.insight} />
          </div>
        ) : null}

        {!isUser && message.smartActions && message.smartActions.length > 0 ? (
          <div className="mt-1 flex w-full flex-col gap-2.5">
            {message.smartActions.map((draft) => (
              <SmartActionCard key={draft.id} initialDraft={draft} />
            ))}
          </div>
        ) : null}

        <div className="flex items-center gap-2 px-1 text-[11px] text-ink-soft">
          <time dateTime={message.createdAt} className="tabular-nums">
            {formatTime(message.createdAt)}
          </time>
          {isSending ? <span>· Mengirim…</span> : null}
        </div>

        {isFailed ? (
          <div
            className="flex flex-wrap items-center justify-end gap-2 rounded-[var(--radius-control)] border border-danger-300 bg-danger-50 px-2.5 py-1.5 text-xs text-danger-700 dark:border-danger-700 dark:bg-danger-950/30 dark:text-danger-300"
            role="alert"
          >
            <span className="inline-flex items-center gap-1.5">
              <AlertCircle size={14} strokeWidth={1.75} aria-hidden />
              <span>
                {message.errorMessage ?? 'Pesan gagal diproses.'}
              </span>
            </span>
            {onRetry ? (
              <button
                type="button"
                disabled={retryDisabled}
                onClick={() => onRetry(message.id)}
                className="inline-flex min-h-8 items-center gap-1 rounded-[var(--radius-control)] bg-card px-2.5 py-1 text-xs font-medium text-ink shadow-xs transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 disabled:pointer-events-none disabled:opacity-50"
              >
                <RotateCcw size={12} strokeWidth={2} aria-hidden />
                Coba lagi
              </button>
            ) : null}
          </div>
        ) : null}
      </div>
    </div>
  )
}
