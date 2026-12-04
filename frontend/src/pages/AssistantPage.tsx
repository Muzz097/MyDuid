import { useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/ConfirmDialog'
import { Sheet } from '@/components/ui/Sheet'
import { AssistantHeader } from '@/features/assistant/AssistantHeader'
import { ChatComposer } from '@/features/assistant/ChatComposer'
import { ChatEmptyState } from '@/features/assistant/ChatEmptyState'
import { ChatMessageList } from '@/features/assistant/ChatMessageList'
import { ConversationSidebar } from '@/features/assistant/ConversationSidebar'
import { WelcomeScreen } from '@/features/assistant/WelcomeScreen'
import { useAssistantChat } from '@/features/assistant/useAssistantChat'
import { useAuth, type AuthUser } from '@/lib/auth'

export function AssistantPage() {
  const { user } = useAuth()
  return <AssistantChatPage key={user?.id ?? 'guest'} user={user} />
}

function AssistantChatPage({ user }: { user: AuthUser | null }) {
  const navigate = useNavigate()
  const chat = useAssistantChat(user?.id ?? null)
  const messageScrollContainerRef = useRef<HTMLDivElement | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<{
    id: string
    title: string
  } | null>(null)

  const sidebar = (
    <ConversationSidebar
      groups={chat.conversationGroups}
      activeId={chat.activeId}
      searchQuery={chat.searchQuery}
      onSearchChange={chat.setSearchQuery}
      onSelect={(id) => void chat.selectConversation(id)}
      onNewConversation={chat.startNewConversation}
      onRename={chat.renameConversation}
      onDelete={(id) => {
        const conversation = chat.conversations.find((item) => item.id === id)
        if (conversation) setDeleteTarget({ id, title: conversation.title })
      }}
      onTogglePin={(id, pinned) => void chat.togglePinned(id, pinned)}
      loading={chat.listLoading}
      loadingMore={chat.listLoadingMore}
      listError={chat.listError}
      hasMore={chat.hasMoreConversations}
      busyConversationId={chat.busyConversationId}
      onLoadMore={() => void chat.loadMoreConversations()}
    />
  )

  async function confirmDelete() {
    if (!deleteTarget) return
    if (await chat.deleteConversation(deleteTarget.id)) setDeleteTarget(null)
  }

  return (
    <div className="flex h-full min-h-0 w-full overflow-hidden bg-page">
      {/* Desktop conversation sidebar */}
      <div className="hidden w-[17.5rem] shrink-0 xl:w-[19rem] lg:block">
        {sidebar}
      </div>

      {/* Main chat column */}
      <section className="flex min-w-0 flex-1 flex-col">
        <AssistantHeader
          onBack={() => navigate('/')}
          onOpenSidebar={() => chat.setSidebarOpen(true)}
          onOpenMenu={() => chat.setSidebarOpen(true)}
        />

        <div
          ref={messageScrollContainerRef}
          className="min-h-0 flex-1 overflow-y-auto px-3 sm:px-5"
        >
          {chat.actionError ? (
            <div
              className="mx-auto mt-3 flex max-w-3xl items-start justify-between gap-3 rounded-[var(--radius-control)] border border-danger-300 bg-danger-50 px-3 py-2 text-sm text-danger-700 dark:border-danger-700 dark:bg-danger-950/30 dark:text-danger-300"
              role="alert"
            >
              <p>{chat.actionError}</p>
            </div>
          ) : null}

          {!chat.activeId ? (
            <WelcomeScreen
              userName={user?.name}
              onSelectQuestion={chat.applySuggestedQuestion}
            />
          ) : chat.detailLoading ? (
            <div
              className="flex min-h-48 items-center justify-center text-sm text-ink-soft"
              role="status"
            >
              Memuat percakapan…
            </div>
          ) : chat.detailError ? (
            <div className="mx-auto flex min-h-48 max-w-md flex-col items-center justify-center gap-3 px-5 text-center">
              <p className="text-sm text-danger-700 dark:text-danger-300" role="alert">
                {chat.detailError}
              </p>
              {chat.retryActiveConversation ? (
                <Button
                  variant="secondary"
                  onClick={chat.retryActiveConversation}
                >
                  Muat ulang percakapan
                </Button>
              ) : null}
            </div>
          ) : chat.activeConversation?.messages.length ? (
            <div className="mx-auto w-full max-w-3xl py-4">
              <ChatMessageList
                conversationId={chat.activeId ?? ''}
                messages={chat.activeConversation.messages}
                hasOlderMessages={chat.hasOlderMessages}
                loadingOlderMessages={chat.olderMessagesLoading}
                onLoadOlderMessages={() => void chat.loadOlderMessages()}
                scrollContainerRef={messageScrollContainerRef}
              />
            </div>
          ) : chat.activeConversation ? (
            <ChatEmptyState
              title="Belum ada pesan"
              description="Percakapan ini belum memiliki pesan. Tulis pesan pertama di bawah."
              actionLabel="Tulis pesan"
              onAction={chat.focusComposer}
            />
          ) : (
            <div
              className="flex min-h-48 items-center justify-center text-sm text-ink-soft"
              role="status"
            >
              Memuat percakapan…
            </div>
          )}
        </div>

        <ChatComposer
          value={chat.draft}
          onChange={chat.setDraft}
          onSend={() => void chat.sendDraft()}
          disabled={chat.composerDisabled}
          notice={chat.composerNotice}
          textareaRef={chat.composerRef}
        />
      </section>

      {/* Mobile / tablet conversation drawer */}
      <Sheet
        open={chat.sidebarOpen}
        onClose={() => chat.setSidebarOpen(false)}
        title="Riwayat percakapan"
        variant="sheet"
        className="lg:hidden"
      >
        <div className="-mx-4 h-[min(70dvh,32rem)]">
          <div className="[&>aside]:border-r-0">{sidebar}</div>
        </div>
      </Sheet>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Hapus percakapan?"
        description={`Riwayat percakapan "${deleteTarget?.title ?? ''}" beserta pesannya akan dihapus. Data transaksi dan dompet tidak terpengaruh.`}
        confirmLabel="Hapus percakapan"
        variant="danger"
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
      />
    </div>
  )
}
