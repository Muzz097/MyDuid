import { useEffect, useRef } from 'react'
import { ChatMessageBubble } from '@/features/assistant/ChatMessageBubble'
import { TypingIndicator } from '@/features/assistant/TypingIndicator'
import type { ChatMessage } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ChatMessageListProps = {
  messages: ChatMessage[]
  showTyping?: boolean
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
  showTyping = false,
  className,
}: ChatMessageListProps) {
  const endRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  }, [messages, showTyping])

  return (
    <div
      className={cn('flex flex-col gap-3', className)}
      role="log"
      aria-live="polite"
      aria-relevant="additions"
      aria-label="Daftar pesan percakapan"
    >
      {messages.map((message, index) => (
        <ChatMessageBubble
          key={message.id}
          message={message}
          showAvatar={shouldShowAvatar(messages, index)}
        />
      ))}

      {showTyping ? <TypingIndicator /> : null}
      <div ref={endRef} />
    </div>
  )
}
