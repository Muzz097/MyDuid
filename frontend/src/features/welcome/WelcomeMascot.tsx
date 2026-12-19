import { cn } from '@/lib/cn'

interface WelcomeMascotProps {
  message: string
  className?: string
}

export function WelcomeMascot({ message, className }: WelcomeMascotProps) {
  return (
    <div
      className={cn(
        'flex items-center gap-3 sm:gap-3.5',
        className,
      )}
    >
      <div className="welcome-mascot-float relative shrink-0">
        <img
          src="/maskot.png"
          alt="Maskot MyDuid"
          width={68}
          height={68}
          className="size-15 object-contain drop-shadow-sm sm:size-17"
          draggable={false}
        />
      </div>

      <div className="relative max-w-[260px] rounded-[18px] rounded-bl-[6px] border border-line bg-card px-3.5 py-2.5 text-left shadow-[var(--shadow-card)] sm:max-w-[290px]">
        <p
          key={message}
          className="welcome-bubble-enter text-xs leading-relaxed font-medium text-ink sm:text-[13px]"
        >
          {message}
        </p>
      </div>
    </div>
  )
}
