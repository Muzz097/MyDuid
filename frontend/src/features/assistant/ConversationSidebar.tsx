import {
  CheckSquare,
  MoreHorizontal,
  Pin,
  Pencil,
  Plus,
  Search,
  Square,
  Trash2,
  X,
} from 'lucide-react'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/ConfirmDialog'
import { IconButton } from '@/components/ui/IconButton'
import { useToast } from '@/components/ui/Toast'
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
  onBulkDelete?: (ids: string[]) => Promise<boolean>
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
  onBulkDelete,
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
  const toast = useToast()
  const [menuId, setMenuId] = useState<string | null>(null)
  const [renamingId, setRenamingId] = useState<string | null>(null)
  const [renameValue, setRenameValue] = useState('')
  const [selectionMode, setSelectionMode] = useState(false)
  const [selectedIds, setSelectedIds] = useState<Set<string>>(() => new Set())
  const [bulkConfirmOpen, setBulkConfirmOpen] = useState(false)
  const [bulkDeleting, setBulkDeleting] = useState(false)
  const menuRef = useRef<HTMLDivElement | null>(null)

  const allVisibleIds = useMemo(
    () => groups.flatMap((g) => g.conversations.map((c) => c.id)),
    [groups],
  )

  const validSelectedIds = useMemo(() => {
    const visibleSet = new Set(allVisibleIds)
    return Array.from(selectedIds).filter((id) => visibleSet.has(id))
  }, [allVisibleIds, selectedIds])

  const allSelected =
    allVisibleIds.length > 0 && validSelectedIds.length === allVisibleIds.length

  function toggleSelection(id: string) {
    setSelectedIds((prev) => {
      const next = new Set(prev)
      if (next.has(id)) {
        next.delete(id)
      } else {
        next.add(id)
      }
      return next
    })
  }

  function enterSelectionMode(initialId?: string) {
    setMenuId(null)
    setRenamingId(null)
    setSelectionMode(true)
    setSelectedIds(initialId ? new Set([initialId]) : new Set())
  }

  function exitSelectionMode() {
    if (bulkDeleting) return
    setSelectionMode(false)
    setSelectedIds(new Set())
    setBulkConfirmOpen(false)
  }

  function toggleSelectAll() {
    if (allSelected) {
      setSelectedIds(new Set())
    } else {
      setSelectedIds(new Set(allVisibleIds))
    }
  }

  async function handleBulkDeleteConfirm() {
    if (!onBulkDelete || validSelectedIds.length === 0 || bulkDeleting) return
    setBulkDeleting(true)
    try {
      const count = validSelectedIds.length
      const ok = await onBulkDelete(validSelectedIds)
      if (ok) {
        toast.show({
          type: 'success',
          message: `${count} percakapan berhasil dihapus`,
        })
        setSelectionMode(false)
        setSelectedIds(new Set())
        setBulkConfirmOpen(false)
      } else {
        toast.show({
          type: 'error',
          message: 'Gagal menghapus percakapan terpilih.',
        })
      }
    } finally {
      setBulkDeleting(false)
    }
  }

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

        {selectionMode ? (
          <div className="flex flex-col gap-2 rounded-[var(--radius-control)] border border-brand-500/25 bg-brand-500/10 p-2.5 dark:border-brand-400/30 dark:bg-brand-500/15">
            <div className="flex items-center justify-between gap-2 text-xs">
              <span className="font-semibold text-ink tabular-nums">
                {validSelectedIds.length} dipilih
              </span>
              <div className="flex items-center gap-1.5">
                <button
                  type="button"
                  onClick={toggleSelectAll}
                  disabled={bulkDeleting || allVisibleIds.length === 0}
                  className="rounded px-2 py-1 font-medium text-brand-600 transition hover:bg-brand-100/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 disabled:opacity-50 dark:text-brand-300 dark:hover:bg-brand-900/40"
                >
                  {allSelected ? 'Batal pilih' : 'Pilih semua'}
                </button>
                <button
                  type="button"
                  onClick={exitSelectionMode}
                  disabled={bulkDeleting}
                  aria-label="Keluar dari mode seleksi"
                  className="inline-flex size-7 items-center justify-center rounded text-ink-soft transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 disabled:opacity-50"
                >
                  <X size={14} aria-hidden />
                </button>
              </div>
            </div>
            <Button
              type="button"
              variant="primary"
              size="sm"
              fullWidth
              loading={bulkDeleting}
              disabled={validSelectedIds.length === 0 || bulkDeleting}
              onClick={() => setBulkConfirmOpen(true)}
              className="bg-danger-500 hover:bg-danger-700"
              leftIcon={<Trash2 size={14} aria-hidden />}
            >
              Hapus ({validSelectedIds.length})
            </Button>
          </div>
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
                              onClick={() =>
                                selectionMode
                                  ? toggleSelection(conversation.id)
                                  : onSelect(conversation.id)
                              }
                              aria-pressed={
                                selectionMode
                                  ? selectedIds.has(conversation.id)
                                  : undefined
                              }
                              className={cn(
                                'flex min-h-11 min-w-0 flex-1 items-center gap-2 px-2.5 py-2 text-left',
                                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset',
                              )}
                            >
                              {selectionMode ? (
                                <span
                                  className={cn(
                                    'inline-flex shrink-0 items-center justify-center transition-transform duration-150 motion-reduce:transition-none',
                                    selectedIds.has(conversation.id)
                                      ? 'scale-105 text-brand-600 dark:text-brand-400'
                                      : 'text-ink-soft',
                                  )}
                                  aria-hidden
                                >
                                  {selectedIds.has(conversation.id) ? (
                                    <CheckSquare size={17} strokeWidth={2} />
                                  ) : (
                                    <Square size={17} strokeWidth={1.75} />
                                  )}
                                </span>
                              ) : null}
                              <span
                                className={cn(
                                  'flex min-w-0 flex-1 items-center gap-1.5 text-sm font-medium',
                                  isActive && !selectionMode
                                    ? 'text-brand-700 dark:text-brand-300'
                                    : 'text-ink',
                                )}
                              >
                                {conversation.pinned ? (
                                  <Pin
                                    size={12}
                                    className="shrink-0 text-brand-600 dark:text-brand-400"
                                    aria-label="Disematkan"
                                  />
                                ) : null}
                                <span className="truncate">
                                  {conversation.title}
                                </span>
                              </span>
                            </button>

                            {!selectionMode ? (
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
                                  {onBulkDelete ? (
                                    <button
                                      type="button"
                                      role="menuitem"
                                      disabled={
                                        busyConversationId === conversation.id
                                      }
                                      className="flex min-h-11 w-full items-center gap-2 px-3 text-sm text-ink transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset disabled:opacity-50"
                                      onClick={() =>
                                        enterSelectionMode(conversation.id)
                                      }
                                    >
                                      <CheckSquare
                                        size={15}
                                        strokeWidth={1.75}
                                        aria-hidden
                                      />
                                      Pilih beberapa
                                    </button>
                                  ) : null}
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
                            ) : null}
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
      <ConfirmDialog
        open={bulkConfirmOpen}
        title={`Hapus ${validSelectedIds.length} percakapan?`}
        description="Seluruh pesan di dalam percakapan yang dipilih akan dihapus permanen dan tidak dapat dikembalikan."
        confirmLabel={`Hapus (${validSelectedIds.length})`}
        cancelLabel="Batal"
        variant="danger"
        onClose={() => {
          if (!bulkDeleting) setBulkConfirmOpen(false)
        }}
        onConfirm={handleBulkDeleteConfirm}
      />
    </aside>
  )
}
