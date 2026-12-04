import {
  MoreHorizontal,
  Pin,
  Pencil,
  Plus,
  Search,
  Trash2,
} from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { Button } from '@/components/ui/Button'
import { IconButton } from '@/components/ui/IconButton'
import type { ConversationGroup } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type ConversationSidebarProps = {
  groups: ConversationGroup[]
  activeId: string | null
  searchQuery: string
  onSearchChange: (value: string) => void
  onSelect: (id: string) => void
  onNewConversation: () => void
  onRename: (id: string, title: string) => Promise<boolean>
  onDelete: (id: string) => void
  onTogglePin: (id: string, pinned: boolean) => void
  loading: boolean
  loadingMore: boolean
  listError: string | null
  hasMore: boolean
  busyConversationId: string | null
  onLoadMore: () => void
  className?: string
}

export function ConversationSidebar({
  groups,
  activeId,
  searchQuery,
  onSearchChange,
  onSelect,
  onNewConversation,
  onRename,
  onDelete,
  onTogglePin,
  loading,
  loadingMore,
  listError,
  hasMore,
  busyConversationId,
  onLoadMore,
  className,
}: ConversationSidebarProps) {
  const searchId = useId()
  const [menuId, setMenuId] = useState<string | null>(null)
  const [renamingId, setRenamingId] = useState<string | null>(null)
  const [renameValue, setRenameValue] = useState('')
  const menuRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    if (!menuId) return

    function handlePointerDown(event: MouseEvent) {
      if (!menuRef.current?.contains(event.target as Node)) {
        setMenuId(null)
      }
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') setMenuId(null)
    }

    document.addEventListener('mousedown', handlePointerDown)
    document.addEventListener('keydown', handleKeyDown)
    return () => {
      document.removeEventListener('mousedown', handlePointerDown)
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [menuId])

  function beginRename(id: string, currentTitle: string) {
    setMenuId(null)
    setRenamingId(id)
    setRenameValue(currentTitle)
  }

  async function commitRename() {
    if (!renamingId) return
    if (await onRename(renamingId, renameValue)) {
      setRenamingId(null)
      setRenameValue('')
    }
  }

  const hasConversations = groups.some((g) => g.conversations.length > 0)
  const isSearching = searchQuery.trim().length > 0

  return (
    <aside
      className={cn(
        'flex h-full w-full flex-col border-r border-line bg-card',
        className,
      )}
      aria-label="Riwayat percakapan i-AI"
    >
      <div className="flex flex-col gap-3 border-b border-line p-3">
        <Button
          variant="primary"
          fullWidth
          onClick={onNewConversation}
          leftIcon={<Plus size={16} strokeWidth={2} aria-hidden />}
        >
          Percakapan baru
        </Button>

        <div className="relative">
          <label htmlFor={searchId} className="sr-only">
            Cari percakapan
          </label>
          <Search
            size={16}
            strokeWidth={1.75}
            className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-soft"
            aria-hidden
          />
          <input
            id={searchId}
            type="search"
            value={searchQuery}
            onChange={(event) => onSearchChange(event.target.value)}
            placeholder="Cari percakapan…"
            className={cn(
              'min-h-11 w-full rounded-[var(--radius-control)] border border-line bg-page py-2 pr-3 pl-9 text-sm text-ink outline-none',
              'placeholder:text-ink-soft/70 focus:ring-2 focus:ring-brand-400',
            )}
          />
        </div>
        {loading && isSearching ? (
          <p className="px-1 text-xs text-ink-soft" role="status">
            Mencari percakapan…
          </p>
        ) : null}
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto px-2 py-3">
        {listError ? (
          <p className="px-2 py-6 text-center text-sm text-danger-700 dark:text-danger-300" role="alert">
            {listError}
          </p>
        ) : loading && !hasConversations ? (
          <p className="px-2 py-6 text-center text-sm text-ink-soft" role="status">
            Memuat percakapan…
          </p>
        ) : !hasConversations ? (
          <p className="px-2 py-6 text-center text-sm text-ink-soft">
            {isSearching
              ? 'Tidak ada percakapan yang cocok.'
              : 'Belum ada riwayat. Mulai percakapan baru.'}
          </p>
        ) : (
          <div className="flex flex-col gap-4">
            {groups.map((group) => (
              <section key={group.key} aria-labelledby={`iai-group-${group.key}`}>
                <h2
                  id={`iai-group-${group.key}`}
                  className="px-2 pb-1.5 text-[11px] font-bold tracking-wider text-ink-soft/80 uppercase"
                >
                  {group.label}
                </h2>
                <ul className="flex flex-col gap-0.5">
                  {group.conversations.map((conversation) => {
                    const isActive = conversation.id === activeId
                    const isRenaming = renamingId === conversation.id

                    return (
                      <li key={conversation.id} className="relative">
                        {isRenaming ? (
                          <form
                            className="flex flex-col gap-2 rounded-[var(--radius-control)] border border-brand-300 bg-brand-50/40 p-2 dark:border-brand-700 dark:bg-brand-500/10"
                            onSubmit={(event) => {
                              event.preventDefault()
                              commitRename()
                            }}
                          >
                            <label
                              htmlFor={`rename-${conversation.id}`}
                              className="sr-only"
                            >
                              Ubah judul percakapan
                            </label>
                            <input
                              id={`rename-${conversation.id}`}
                              value={renameValue}
                              autoFocus
                              onChange={(event) =>
                                setRenameValue(event.target.value)
                              }
                              className="min-h-10 rounded-[var(--radius-control)] border border-line bg-card px-2.5 text-sm text-ink outline-none focus:ring-2 focus:ring-brand-400"
                            />
                            <div className="flex gap-1.5">
                              <Button type="submit" size="sm" className="flex-1">
                                Simpan
                              </Button>
                              <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                className="flex-1"
                                onClick={() => setRenamingId(null)}
                              >
                                Batal
                              </Button>
                            </div>
                          </form>
                        ) : (
                          <div
                            className={cn(
                              'group flex items-stretch rounded-[var(--radius-control)] transition duration-150',
                              isActive
                                ? 'bg-brand-500/10 dark:bg-brand-500/15'
                                : 'hover:bg-muted/70',
                            )}
                          >
                            <button
                              type="button"
                              onClick={() => onSelect(conversation.id)}
                              className={cn(
                                'min-h-14 min-w-0 flex-1 px-2.5 py-2 text-left',
                                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset',
                              )}
                            >
                              <span
                                className={cn(
                                  'block truncate text-sm font-medium',
                                  isActive
                                    ? 'text-brand-700 dark:text-brand-300'
                                    : 'text-ink',
                                )}
                              >
                                {conversation.title}
                              </span>
                              <span className="mt-0.5 block truncate text-xs text-ink-soft">
                                {conversation.pinned ? (
                                  <Pin
                                    size={12}
                                    className="mr-1 inline text-brand-600 dark:text-brand-400"
                                    aria-label="Disematkan"
                                  />
                                ) : null}
                                {conversation.preview}
                              </span>
                            </button>

                            <div className="relative flex items-center pr-1">
                              <IconButton
                                label={`Menu tindakan: ${conversation.title}`}
                                size="sm"
                                icon={
                                  <MoreHorizontal
                                    size={16}
                                    strokeWidth={1.75}
                                    aria-hidden
                                  />
                                }
                                onClick={() =>
                                  setMenuId((current) =>
                                    current === conversation.id
                                      ? null
                                      : conversation.id,
                                  )
                                }
                                className={cn(
                                  'opacity-100 lg:opacity-0 lg:group-hover:opacity-100 lg:group-focus-within:opacity-100',
                                  menuId === conversation.id && 'opacity-100',
                                )}
                              />

                              {menuId === conversation.id ? (
                                <div
                                  ref={menuRef}
                                  role="menu"
                                  className="absolute top-full right-0 z-20 mt-1 w-44 overflow-hidden rounded-[var(--radius-control)] border border-line bg-card py-1 shadow-lg"
                                >
                                  <button
                                    type="button"
                                    role="menuitem"
                                    disabled={busyConversationId === conversation.id}
                                    className="flex min-h-11 w-full items-center gap-2 px-3 text-sm text-ink transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset disabled:opacity-50"
                                    onClick={() => {
                                      setMenuId(null)
                                      onTogglePin(conversation.id, !conversation.pinned)
                                    }}
                                  >
                                    <Pin
                                      size={15}
                                      strokeWidth={1.75}
                                      aria-hidden
                                    />
                                    {conversation.pinned ? 'Lepas sematan' : 'Sematkan'}
                                  </button>
                                  <button
                                    type="button"
                                    role="menuitem"
                                    disabled={busyConversationId === conversation.id}
                                    className="flex min-h-11 w-full items-center gap-2 px-3 text-sm text-ink transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset disabled:opacity-50"
                                    onClick={() =>
                                      beginRename(
                                        conversation.id,
                                        conversation.title,
                                      )
                                    }
                                  >
                                    <Pencil
                                      size={15}
                                      strokeWidth={1.75}
                                      aria-hidden
                                    />
                                    Ubah nama
                                  </button>
                                  <button
                                    type="button"
                                    role="menuitem"
                                    disabled={busyConversationId === conversation.id}
                                    className="flex min-h-11 w-full items-center gap-2 px-3 text-sm text-danger-500 transition hover:bg-danger-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset"
                                    onClick={() => {
                                      setMenuId(null)
                                      onDelete(conversation.id)
                                    }}
                                  >
                                    <Trash2
                                      size={15}
                                      strokeWidth={1.75}
                                      aria-hidden
                                    />
                                    Hapus
                                  </button>
                                </div>
                              ) : null}
                            </div>
                          </div>
                        )}
                      </li>
                    )
                  })}
                </ul>
              </section>
            ))}
          </div>
        )}
        {hasMore && !listError ? (
          <div className="px-2 pt-3">
            <Button
              variant="secondary"
              size="sm"
              fullWidth
              loading={loadingMore}
              disabled={loadingMore || loading}
              onClick={onLoadMore}
            >
              Muat percakapan lainnya
            </Button>
          </div>
        ) : null}
      </div>
    </aside>
  )
}
