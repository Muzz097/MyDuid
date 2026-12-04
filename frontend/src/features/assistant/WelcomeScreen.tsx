import { AssistantAvatar } from '@/features/assistant/AssistantAvatar'
import {
  IAI_NAME,
  IAI_TAGLINE,
  SUGGESTED_QUESTIONS,
} from '@/features/assistant/constants'
import { SuggestedQuestionCard } from '@/features/assistant/SuggestedQuestionCard'
import { cn } from '@/lib/cn'

type WelcomeScreenProps = {
  userName?: string | null
  onSelectQuestion: (question: string) => void
  className?: string
}

export function WelcomeScreen({
  userName,
  onSelectQuestion,
  className,
}: WelcomeScreenProps) {
  const firstName = userName?.trim().split(/\s+/)[0] || 'Kawan'

  return (
    <div
      className={cn(
        'mx-auto flex w-full max-w-xl flex-col items-center px-1 py-6 sm:py-10',
        className,
      )}
    >
      <AssistantAvatar size="xl" className="mb-5 shadow-sm" />

      <div className="mb-8 max-w-md text-center">
        <p className="text-sm font-medium text-brand-600 dark:text-brand-400">
          {IAI_NAME}
        </p>
        <h2 className="mt-1 text-2xl font-bold tracking-tight text-ink sm:text-[1.75rem]">
          Halo, {firstName}
        </h2>
        <p className="mt-2 text-sm leading-relaxed text-ink-soft sm:text-[15px]">
          Saya {IAI_NAME}, {IAI_TAGLINE.toLowerCase()}. Tanyakan soal
          pengeluaran, kondisi keuangan, rencana tabungan, atau simulasi
          pembelian — dalam bahasa yang sederhana.
        </p>
        <p className="mt-2 text-xs leading-relaxed text-ink-soft/90">
          Belum ada analisis otomatis dari data akunmu di tahap ini. Pilih
          pertanyaan di bawah untuk mulai menyusun pesan.
        </p>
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
              onSelect={onSelectQuestion}
            />
          ))}
        </div>
      </div>
    </div>
  )
}
