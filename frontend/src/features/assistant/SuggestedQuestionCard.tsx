import {
  Compass,
  PiggyBank,
  Sparkles,
  Wallet,
  type LucideIcon,
} from 'lucide-react'
import type {
  SuggestedQuestion,
  SuggestedQuestionCategory,
} from '@/features/assistant/constants'
import { cn } from '@/lib/cn'

const categoryIcon: Record<SuggestedQuestionCategory, LucideIcon> = {
  umum: Sparkles,
  pengelolaan: Wallet,
  tabungan: PiggyBank,
  perencanaan: Compass,
}

type SuggestedQuestionCardProps = {
  question: SuggestedQuestion
  onSelect: (question: string) => void
  disabled?: boolean
  className?: string
}

export function SuggestedQuestionCard({
  question,
  onSelect,
  disabled = false,
  className,
}: SuggestedQuestionCardProps) {
  const Icon = categoryIcon[question.category]

  return (
    <button
      type="button"
      disabled={disabled}
      onClick={() => onSelect(question.question)}
      className={cn(
        'group flex min-h-14 w-full flex-col gap-1.5 rounded-[var(--radius-card)] border border-line bg-card px-4 py-3.5 text-left transition duration-150',
        'hover:border-brand-300 hover:bg-brand-50/60 dark:hover:border-brand-700 dark:hover:bg-brand-500/10',
        'active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
        'disabled:pointer-events-none disabled:opacity-60',
        'motion-reduce:transition-none motion-reduce:active:scale-100',
        className,
      )}
    >
      <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-brand-600 uppercase dark:text-brand-400">
        <Icon size={13} strokeWidth={1.75} aria-hidden />
        {question.categoryLabel}
      </span>
      <span className="text-sm leading-snug font-medium text-ink group-hover:text-ink">
        {question.question}
      </span>
    </button>
  )
}
