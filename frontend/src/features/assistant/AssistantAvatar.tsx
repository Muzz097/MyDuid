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
  className?: string
  alt?: string
}

export function AssistantAvatar({
  size = 'md',
  className,
  alt = `Avatar ${IAI_NAME}`,
}: AssistantAvatarProps) {
  return (
    <span
      className={cn(
        'relative inline-flex shrink-0 overflow-hidden rounded-full bg-brand-500/10 ring-1 ring-brand-200/60 dark:ring-brand-700/40',
        sizeClass[size],
        className,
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
  )
}
