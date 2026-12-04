import { IAI_AVATAR_SRC, IAI_NAME } from '@/features/assistant/constants'
import { cn } from '@/lib/cn'

type AssistantAvatarSize = 'sm' | 'md' | 'lg' | 'xl'

const sizeClass: Record<AssistantAvatarSize, string> = {
  sm: 'size-8',
  md: 'size-10',
  lg: 'size-12',
  xl: 'size-24 sm:size-28',
}

type AssistantAvatarProps = {
  size?: AssistantAvatarSize
  showStatus?: boolean
  className?: string
  alt?: string
}

export function AssistantAvatar({
  size = 'md',
  showStatus = false,
  className,
  alt = `Avatar ${IAI_NAME}`,
}: AssistantAvatarProps) {
  return (
    <span
      className={cn(
        'relative inline-flex shrink-0',
        sizeClass[size],
        className,
      )}
    >
      {showStatus ? (
        <span
          aria-hidden="true"
          className="iai-avatar-wave pointer-events-none absolute inset-0 rounded-full bg-income-400/35 ring-2 ring-income-400/45"
        />
      ) : null}
      <span
        className={cn(
          'relative inline-flex size-full overflow-hidden rounded-full bg-brand-500/10 ring-1 ring-brand-200/60 dark:ring-brand-700/40',
          showStatus &&
            'ring-income-400/50 shadow-[0_0_12px_color-mix(in_srgb,var(--income-400)_32%,transparent)] dark:ring-income-400/40',
        )}
      >
        <img
          src={IAI_AVATAR_SRC}
          alt={alt}
          className="size-full object-cover"
          width={size === 'xl' ? 112 : size === 'lg' ? 48 : size === 'md' ? 40 : 32}
          height={size === 'xl' ? 112 : size === 'lg' ? 48 : size === 'md' ? 40 : 32}
          decoding="async"
        />
      </span>
      {showStatus ? (
        <span
          aria-hidden="true"
          className="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full bg-income-400 ring-2 ring-card"
        />
      ) : null}
    </span>
  )
}
