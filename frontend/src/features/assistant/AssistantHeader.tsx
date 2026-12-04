import {
  ArrowLeft,
  Loader2,
  MoreVertical,
  PanelLeft,
  Pencil,
  Pin,
  Trash2,
} from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { IconButton } from '@/components/ui/IconButton'
import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import { IAI_NAME, IAI_STATUS_OFFLINE } from '@/features/assistant/constants'
import type { Conversation } from '@/features/assistant/types'
import { cn } from '@/lib/cn'

type AssistantHeaderProps = {
  activeConversation?: Conversation | null
  busy?: boolean
  onBack?: () => void
  onOpenSidebar?: () => void
  onRequestRename?: () => void
  onTogglePin?: () => void
  onRequestDelete?: () => void
  className?: string
}

export function AssistantHeader({
  activeConversation = null,
  busy = false,
  onBack,
  onOpenSidebar,
  onRequestRename,
  onTogglePin,
  onRequestDelete,
  className,
}: AssistantHeaderProps) {
  const menuId = useId()
  const [menuOpen, setMenuOpen] = useState(false)
  const menuContainerRef = useRef<HTMLDivElement | null>(null)
  const hasActiveConversation = activeConversation !== null
  const isMenuOpen = menuOpen && hasActiveConversation

  useEffect(() => {
    if (!isMenuOpen) return

    function handlePointerDown(event: PointerEvent) {
      if (!menuContainerRef.current?.contains(event.target as Node)) {
        setMenuOpen(false)
      }
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setMenuOpen(false)
      }
    }

    document.addEventListener('pointerdown', handlePointerDown)
    document.addEventListener('keydown', handleKeyDown)
    return () => {
      document.removeEventListener('pointerdown', handlePointerDown)
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [isMenuOpen])

  return (
    <header
      className={cn(
        'relative z-20 flex min-h-14 shrink-0 items-center gap-2 border-b border-line bg-card/95 px-2 py-2 backdrop-blur-md sm:px-3',
        className,
      )}
    >
      {onBack ? (
        <IconButton
          label="Kembali"
          icon={<ArrowLeft size={20} strokeWidth={1.75} aria-hidden />}
          onClick={onBack}
          className="lg:hidden"
        />
      ) : null}

      {onOpenSidebar ? (
        <IconButton
          label="Buka riwayat percakapan"
          icon={<PanelLeft size={20} strokeWidth={1.75} aria-hidden />}
          onClick={onOpenSidebar}
          className="lg:hidden"
        />
      ) : null}

      <div className="flex min-w-0 flex-1 items-center gap-3 px-1">
        <AssistantAvatar size="md" showStatus />
        <div className="min-w-0 flex-1">
          <div className="flex items-center gap-1.5">
            <h1 className="truncate text-sm font-bold tracking-tight text-ink sm:text-base">
              {IAI_NAME}
            </h1>
            {activeConversation?.pinned ? (
              <Pin
                size={13}
                strokeWidth={2}
                className="shrink-0 text-brand-500"
                aria-label="Percakapan disematkan"
              />
            ) : null}
          </div>
          <p className="truncate text-xs text-ink-soft">
            {activeConversation ? activeConversation.title : IAI_STATUS_OFFLINE}
          </p>
        </div>
      </div>

      {hasActiveConversation ? (
        <div ref={menuContainerRef} className="relative shrink-0">
          <IconButton
            label="Menu percakapan"
            aria-expanded={isMenuOpen}
            aria-haspopup="menu"
            aria-controls={isMenuOpen ? menuId : undefined}
            disabled={busy}
            icon={
              busy ? (
                <Loader2
                  size={18}
                  strokeWidth={1.75}
                  className="animate-spin"
                  aria-hidden
                />
              ) : (
                <MoreVertical size={18} strokeWidth={1.75} aria-hidden />
              )
            }
            onClick={() => setMenuOpen((current) => !current)}
          />

          {isMenuOpen ? (
            <div
              id={menuId}
              role="menu"
              aria-label="Tindakan percakapan"
              className="absolute top-full right-0 z-30 mt-1.5 w-56 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-[var(--radius-control)] border border-line bg-card py-1 shadow-lg"
            >
              {onRequestRename ? (
                <button
                  type="button"
                  role="menuitem"
                  disabled={busy}
                  className="flex min-h-11 w-full items-center gap-2.5 px-3.5 text-left text-sm text-ink transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset disabled:pointer-events-none disabled:opacity-50"
                  onClick={() => {
                    setMenuOpen(false)
                    onRequestRename()
                  }}
                >
                  <Pencil size={15} strokeWidth={1.75} aria-hidden />
                  Ubah nama percakapan
                </button>
              ) : null}

              {onTogglePin ? (
                <button
                  type="button"
                  role="menuitem"
                  disabled={busy}
                  className="flex min-h-11 w-full items-center gap-2.5 px-3.5 text-left text-sm text-ink transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset disabled:pointer-events-none disabled:opacity-50"
                  onClick={() => {
                    setMenuOpen(false)
                    onTogglePin()
                  }}
                >
                  <Pin size={15} strokeWidth={1.75} aria-hidden />
                  {activeConversation.pinned
                    ? 'Lepas sematan'
                    : 'Sematkan percakapan'}
                </button>
              ) : null}

              {onRequestDelete ? (
                <button
                  type="button"
                  role="menuitem"
                  disabled={busy}
                  className="flex min-h-11 w-full items-center gap-2.5 px-3.5 text-left text-sm text-danger-500 transition hover:bg-danger-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-inset disabled:pointer-events-none disabled:opacity-50 dark:hover:bg-danger-700/20"
                  onClick={() => {
                    setMenuOpen(false)
                    onRequestDelete()
                  }}
                >
                  <Trash2 size={15} strokeWidth={1.75} aria-hidden />
                  Hapus percakapan
                </button>
              ) : null}
            </div>
          ) : null}
        </div>
      ) : null}
    </header>
  )
}
