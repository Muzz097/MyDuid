import { useNavigate } from 'react-router-dom'
import { Sheet } from '@/components/ui/Sheet'
import { AssistantHeader } from '@/features/assistant/AssistantHeader'
import { ChatComposer } from '@/features/assistant/ChatComposer'
import { ChatEmptyState } from '@/features/assistant/ChatEmptyState'
import { ChatMessageList } from '@/features/assistant/ChatMessageList'
import { ConversationSidebar } from '@/features/assistant/ConversationSidebar'
import { WelcomeScreen } from '@/features/assistant/WelcomeScreen'
import { useAssistantChat } from '@/features/assistant/useAssistantChat'
import { useAuth } from '@/lib/auth'

export function AssistantPage() {
  const navigate = useNavigate()
  const { user } = useAuth()
  const chat = useAssistantChat()

  const showWelcome =
    !chat.activeConversation || chat.activeConversation.messages.length === 0

  return (
    <div className="flex h-full min-h-0 w-full overflow-hidden bg-page">
      {/* Desktop conversation sidebar */}
      <div className="hidden w-[17.5rem] shrink-0 xl:w-[19rem] lg:block">
        <ConversationSidebar
          groups={chat.conversationGroups}
          activeId={chat.activeId}
          searchQuery={chat.searchQuery}
          onSearchChange={chat.setSearchQuery}
          onSelect={chat.selectConversation}
          onNewConversation={chat.startNewConversation}
          onRename={chat.renameConversation}
          onDelete={chat.deleteConversation}
        />
      </div>

      {/* Main chat column */}
      <section className="flex min-w-0 flex-1 flex-col">
        <AssistantHeader
          onBack={() => navigate('/')}
          onOpenSidebar={() => chat.setSidebarOpen(true)}
          onOpenMenu={() => chat.setSidebarOpen(true)}
        />

        <div className="min-h-0 flex-1 overflow-y-auto px-3 sm:px-5">
          {showWelcome ? (
            <WelcomeScreen
              userName={user?.name}
              onSelectQuestion={chat.applySuggestedQuestion}
            />
          ) : chat.activeConversation ? (
            <div className="mx-auto w-full max-w-3xl py-4">
              {chat.activeConversation.isDemo ? (
                <p className="mb-4 rounded-[var(--radius-control)] border border-dashed border-line bg-muted/50 px-3 py-2 text-center text-xs text-ink-soft">
                  Percakapan CONTOH untuk uji tampilan. Bukan data keuangan akun
                  Anda.
                </p>
              ) : null}
              <ChatMessageList messages={chat.activeConversation.messages} />
            </div>
          ) : (
            <ChatEmptyState onAction={chat.startNewConversation} />
          )}
        </div>

        <ChatComposer
          value={chat.draft}
          onChange={chat.setDraft}
          onSend={chat.sendDraft}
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
          <ConversationSidebar
            groups={chat.conversationGroups}
            activeId={chat.activeId}
            searchQuery={chat.searchQuery}
            onSearchChange={chat.setSearchQuery}
            onSelect={chat.selectConversation}
            onNewConversation={chat.startNewConversation}
            onRename={chat.renameConversation}
            onDelete={chat.deleteConversation}
            className="border-r-0"
          />
        </div>
      </Sheet>
    </div>
  )
}
