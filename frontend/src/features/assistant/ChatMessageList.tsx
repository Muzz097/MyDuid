import { ArrowDown } from 'lucide-react'
import {
  useCallback,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
  type RefObject,
} from 'react'
import { Button } from '@/components/ui/Button'
import { ChatMessageBubble } from '@/features/assistant/ChatMessageBubble'
import { TypingIndicator } from '@/features/assistant/TypingIndicator'
import type { ChatMessage } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ChatMessageListProps = {
  messages: ChatMessage[]
  isTyping?: boolean
  hasOlderMessages?: boolean
  loadingOlderMessages?: boolean
  onLoadOlderMessages?: () => void
  onRetryMessage?: (messageId: string) => void
  retryingDisabled?: boolean
  conversationId: string
  scrollContainerRef: RefObject<HTMLDivElement | null>
  className?: string
}

const NEAR_BOTTOM_THRESHOLD_PX = 96

function prefersReducedMotion(): boolean {
  return (
    typeof window !== 'undefined' &&
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true
  )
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
  isTyping = false,
  hasOlderMessages = false,
  loadingOlderMessages = false,
  onLoadOlderMessages,
  onRetryMessage,
  retryingDisabled = false,
  conversationId,
  scrollContainerRef,
  className,
}: ChatMessageListProps) {
  const lastMessageId = messages.at(-1)?.id ?? null
  const lastMessageRole = messages.at(-1)?.role ?? null
  const pendingScrollRestore = useRef<{
    scrollHeight: number
    scrollTop: number
    messageCount: number
  } | null>(null)
  const previousConversationId = useRef(conversationId)
  const previousLastMessageId = useRef(lastMessageId)
  const previousIsTyping = useRef(isTyping)
  const previousLoadingOlderMessages = useRef(loadingOlderMessages)
  const hasMounted = useRef(false)
  const isNearBottomRef = useRef(true)
  const [showJumpToLatest, setShowJumpToLatest] = useState(false)

  const scrollToLatest = useCallback(
    (smooth = true) => {
      const container = scrollContainerRef.current
      if (!container) return
      const behavior: ScrollBehavior =
        smooth && !prefersReducedMotion() ? 'smooth' : 'auto'
      container.scrollTo({ top: container.scrollHeight, behavior })
      isNearBottomRef.current = true
      setShowJumpToLatest(false)
    },
    [scrollContainerRef],
  )

  useEffect(() => {
    const container = scrollContainerRef.current
    if (!container) return

    function handleScroll() {
      if (!container) return
      const distanceFromBottom =
        container.scrollHeight - container.scrollTop - container.clientHeight
      const nearBottom = distanceFromBottom <= NEAR_BOTTOM_THRESHOLD_PX
      isNearBottomRef.current = nearBottom
      setShowJumpToLatest(!nearBottom)
    }

    container.addEventListener('scroll', handleScroll, { passive: true })
    return () => container.removeEventListener('scroll', handleScroll)
  }, [scrollContainerRef])

  useLayoutEffect(() => {
    const container = scrollContainerRef.current
    if (!container) return

    if (!hasMounted.current || previousConversationId.current !== conversationId) {
      pendingScrollRestore.current = null
      container.scrollTop = container.scrollHeight
      isNearBottomRef.current = true
      setShowJumpToLatest(false)
      previousConversationId.current = conversationId
      previousLastMessageId.current = lastMessageId
      previousIsTyping.current = isTyping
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

    const messageAdded = lastMessageId !== previousLastMessageId.current
    const typingStarted = isTyping && !previousIsTyping.current
    if (
      (messageAdded || typingStarted) &&
      !restoredScroll &&
      !loadingOlderMessages &&
      !pendingScrollRestore.current
    ) {
      const shouldAutoScroll =
        isNearBottomRef.current ||
        (messageAdded && lastMessageRole === 'user') ||
        typingStarted

      if (shouldAutoScroll) {
        const behavior: ScrollBehavior = prefersReducedMotion()
          ? 'auto'
          : 'smooth'
        container.scrollTo({ top: container.scrollHeight, behavior })
        isNearBottomRef.current = true
        setShowJumpToLatest(false)
      }
    }

    previousConversationId.current = conversationId
    previousLastMessageId.current = lastMessageId
    previousIsTyping.current = isTyping
    previousLoadingOlderMessages.current = loadingOlderMessages
  }, [
    conversationId,
    isTyping,
    lastMessageId,
    lastMessageRole,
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
      className={cn('relative flex flex-col gap-3', className)}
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
          onRetry={onRetryMessage}
          retryDisabled={retryingDisabled}
        />
      ))}

      {isTyping ? (
        <TypingIndicator showAvatar={lastMessageRole !== 'assistant'} />
      ) : null}

      {showJumpToLatest ? (
        <div className="sticky bottom-3 z-10 flex justify-center pt-1">
          <button
            type="button"
            onClick={() => scrollToLatest(true)}
            className="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-line bg-card/95 px-3.5 py-2 text-xs font-medium text-ink shadow-md backdrop-blur-md transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
          >
            <ArrowDown size={14} strokeWidth={2} aria-hidden />
            Kembali ke pesan terbaru
          </button>
        </div>
      ) : null}
    </div>
  )
}
