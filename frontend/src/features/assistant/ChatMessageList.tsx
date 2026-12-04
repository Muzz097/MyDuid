import { useEffect, useRef } from 'react'
import { Button } from '@/components/ui/Button'
import { ChatMessageBubble } from '@/features/assistant/ChatMessageBubble'
import type { ChatMessage } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ChatMessageListProps = {
  messages: ChatMessage[]
  hasOlderMessages?: boolean
  loadingOlderMessages?: boolean
  onLoadOlderMessages?: () => void
  className?: string
}

function shouldShowAvatar(
  messages: ChatMessage[],
  index: number,
): boolean {
  const current = messages[index]
  if (current.role !== 'assistant') return false
  if (index === 0) return true
  const previous = messages[index - 1]
  return previous.role !== 'assistant'
}

export function ChatMessageList({
  messages,
  hasOlderMessages = false,
  loadingOlderMessages = false,
  onLoadOlderMessages,
  className,
}: ChatMessageListProps) {
  const endRef = useRef<HTMLDivElement | null>(null)
  const lastMessageId = messages.at(-1)?.id ?? null
  const previousLastMessageId = useRef<string | null>(null)

  useEffect(() => {
    if (
      lastMessageId !== null &&
      lastMessageId !== previousLastMessageId.current
    ) {
      endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
    }
    previousLastMessageId.current = lastMessageId
  }, [lastMessageId])

  return (
    <div
      className={cn('flex flex-col gap-3', className)}
      role="log"
      aria-live="polite"
      aria-relevant="additions"
      aria-label="Daftar pesan percakapan"
    >
      {hasOlderMessages && onLoadOlderMessages ? (
        <div className="flex justify-center">
          <Button
            variant="secondary"
            size="sm"
            loading={loadingOlderMessages}
            disabled={loadingOlderMessages}
            onClick={onLoadOlderMessages}
          >
            Muat pesan yang lebih lama
          </Button>
        </div>
      ) : null}

      {messages.map((message, index) => (
        <ChatMessageBubble
          key={message.id}
          message={message}
          showAvatar={shouldShowAvatar(messages, index)}
        />
      ))}

      <div ref={endRef} />
    </div>
  )
}
