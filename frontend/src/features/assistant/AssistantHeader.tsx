import { ArrowLeft, MoreVertical, PanelLeft } from 'lucide-react'
import { IconButton } from '@/components/ui/IconButton'
import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import {
  IAI_NAME,
  IAI_STATUS_OFFLINE,
  IAI_TAGLINE,
} from '@/features/assistant/constants'
import { cn } from '@/lib/cn'

type AssistantHeaderProps = {
  onBack?: () => void
  onOpenSidebar?: () => void
  onOpenMenu?: () => void
  className?: string
}

export function AssistantHeader({
  onBack,
  onOpenSidebar,
  onOpenMenu,
  className,
}: AssistantHeaderProps) {
  return (
    <header
      className={cn(
        'flex min-h-14 shrink-0 items-center gap-2 border-b border-line bg-card/95 px-2 py-2 backdrop-blur-md sm:px-3',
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

      <div className="flex min-w-0 flex-1 items-center gap-2.5 px-1">
        <AssistantAvatar size="md" />
        <div className="min-w-0">
          <div className="flex items-center gap-2">
            <h1 className="truncate text-sm font-bold text-ink sm:text-base">
              {IAI_NAME}
            </h1>
            <span className="hidden rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-ink-soft sm:inline">
              {IAI_TAGLINE}
            </span>
          </div>
          <p className="truncate text-xs text-ink-soft">{IAI_STATUS_OFFLINE}</p>
        </div>
      </div>

      {onOpenMenu ? (
        <IconButton
          label="Menu percakapan"
          icon={<MoreVertical size={18} strokeWidth={1.75} aria-hidden />}
          onClick={onOpenMenu}
        />
      ) : null}
    </header>
  )
}
