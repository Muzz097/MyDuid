import { useLayoutEffect, useRef, type RefObject } from 'react'
import { Button } from '@/components/ui/Button'
import { ChatMessageBubble } from '@/features/assistant/ChatMessageBubble'
import type { ChatMessage } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ChatMessageListProps = {
  messages: ChatMessage[]
  hasOlderMessages?: boolean
  loadingOlderMessages?: boolean
  onLoadOlderMessages?: () => void
  conversationId: string
  scrollContainerRef: RefObject<HTMLDivElement | null>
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
  conversationId,
  scrollContainerRef,
  className,
}: ChatMessageListProps) {
  const lastMessageId = messages.at(-1)?.id ?? null
  const pendingScrollRestore = useRef<{
    scrollHeight: number
    scrollTop: number
    messageCount: number
  } | null>(null)
  const previousConversationId = useRef(conversationId)
  const previousLastMessageId = useRef(lastMessageId)
  const previousLoadingOlderMessages = useRef(loadingOlderMessages)
  const hasMounted = useRef(false)

  useLayoutEffect(() => {
    const container = scrollContainerRef.current
    if (!container) return

    if (!hasMounted.current || previousConversationId.current !== conversationId) {
      pendingScrollRestore.current = null
      container.scrollTop = container.scrollHeight
      previousConversationId.current = conversationId
      previousLastMessageId.current = lastMessageId
      previousLoadingOlderMessages.current = loadingOlderMessages
      hasMounted.current = true
      return
    }

    const pending = pendingScrollRestore.current
    let restoredScroll = false
    if (pending && messages.length > pending.messageCount) {
      container.scrollTop =
        pending.scrollTop + container.scrollHeight - pending.scrollHeight
      pendingScrollRestore.current = null
      restoredScroll = true
    } else if (
      pending &&
      previousLoadingOlderMessages.current &&
      !loadingOlderMessages
    ) {
      pendingScrollRestore.current = null
    }

    if (lastMessageId !== previousLastMessageId.current) {
      if (
        !restoredScroll &&
        !loadingOlderMessages &&
        !pendingScrollRestore.current
      ) {
        container.scrollTo({ top: container.scrollHeight, behavior: 'smooth' })
      }
    }

    previousConversationId.current = conversationId
    previousLastMessageId.current = lastMessageId
    previousLoadingOlderMessages.current = loadingOlderMessages
  }, [
    conversationId,
    lastMessageId,
    loadingOlderMessages,
    messages.length,
    scrollContainerRef,
  ])

  function loadOlderMessages() {
    const container = scrollContainerRef.current
    if (container) {
      pendingScrollRestore.current = {
        scrollHeight: container.scrollHeight,
        scrollTop: container.scrollTop,
        messageCount: messages.length,
      }
    }
    onLoadOlderMessages?.()
  }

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
            onClick={loadOlderMessages}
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

    </div>
  )
}
