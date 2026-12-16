import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import {
  IAI_NAME,
  IAI_TAGLINE,
  SUGGESTED_QUESTIONS,
} from '@/features/assistant/constants'
import { ProactiveInsightsSection } from '@/features/assistant/ProactiveInsightsSection'
import { SuggestedQuestionCard } from '@/features/assistant/SuggestedQuestionCard'
import type { ProactiveInsightsState } from '@/features/assistant/useProactiveInsights'
import { cn } from '@/lib/cn'

type WelcomeScreenProps = {
  userName?: string | null
  insightsState: ProactiveInsightsState
  onSelectQuestion: (question: string) => void
  disabled?: boolean
  className?: string
}

export function WelcomeScreen({
  userName,
  insightsState,
  onSelectQuestion,
  disabled = false,
  className,
}: WelcomeScreenProps) {
  const firstName = userName?.trim().split(/\s+/)[0] || 'Kawan'

  return (
    <div
      className={cn(
        'mx-auto flex w-full max-w-2xl flex-col items-center px-1 py-6 sm:py-8',
        className,
      )}
    >
      <AssistantAvatar size="xl" className="mb-4 shadow-sm" />

      <div className="mb-7 max-w-md text-center">
        <p className="text-sm font-medium text-brand-600 dark:text-brand-400">
          {IAI_NAME}
        </p>
        <h2 className="mt-1 text-2xl font-bold tracking-tight text-ink sm:text-[1.75rem]">
          Halo, {firstName}
        </h2>
        <p className="mt-2 text-sm leading-relaxed text-ink-soft sm:text-[15px]">
          Saya {IAI_NAME}, {IAI_TAGLINE.toLowerCase()}. Tanyakan kondisi
          keuanganmu, tips mengatur anggaran, atau cara mulai menabung — dalam
          bahasa yang sederhana.
        </p>
      </div>

      <div className="mb-7 w-full">
        <ProactiveInsightsSection
          state={insightsState}
          onAskAi={onSelectQuestion}
          askingDisabled={disabled}
        />
      </div>

      <div className="w-full">
        <h3 className="mb-3 text-xs font-semibold tracking-wider text-ink-soft uppercase">
          Coba tanyakan
        </h3>
        <div className="grid gap-2.5 sm:grid-cols-2">
          {SUGGESTED_QUESTIONS.map((item) => (
            <SuggestedQuestionCard
              key={item.id}
              question={item}
              disabled={disabled}
              onSelect={onSelectQuestion}
            />
          ))}
        </div>
      </div>
    </div>
  )
}
