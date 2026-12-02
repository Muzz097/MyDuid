import { Camera, Mic, Sparkles } from 'lucide-react'
import type { KeyboardEvent } from 'react'
import { Sheet } from '@/components/ui/Sheet'
import { ReceiptModeFoundation } from '@/features/smart-input/ReceiptModeFoundation'
import { useSmartInput } from '@/features/smart-input/SmartInputContext'
import type { SmartInputMode } from '@/features/smart-input/types'
import { VoiceModeFoundation } from '@/features/smart-input/VoiceModeFoundation'
import { useAddTransaction } from '@/features/transactions/AddTransactionContext'
import { cn } from '@/lib/cn'

const MODE_META: Record<
  SmartInputMode,
  { title: string; subtitle: string; tabLabel: string }
> = {
  receipt: {
    title: 'Pindai Struk',
    subtitle: 'i-AI membantu membaca detail struk menjadi draft transaksi.',
    tabLabel: 'Struk',
  },
  voice: {
    title: 'Catat dengan Suara',
    subtitle: 'i-AI membantu mengubah ucapan Anda menjadi draft transaksi.',
    tabLabel: 'Suara',
  },
}

export function SmartInputPanel() {
  const { state, closeSmartInput, setMode } = useSmartInput()
  const { openAddTransaction } = useAddTransaction()
  const meta = MODE_META[state.mode]

  function handleFallbackManual() {
    closeSmartInput()
    openAddTransaction('expense')
  }

  function handleTabKeyDown(event: KeyboardEvent<HTMLButtonElement>) {
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
      event.preventDefault()
      setMode(state.mode === 'receipt' ? 'voice' : 'receipt')
    }
  }

  return (
    <Sheet
      open={state.open}
      onClose={closeSmartInput}
      variant="drawer"
      title={meta.title}
    >
      <div className="space-y-5">
        {/* i-AI Identity Context */}
        <div className="flex items-start gap-2.5 rounded-[var(--radius-control)] border border-line bg-muted/40 px-3.5 py-2.5">
          <span className="mt-0.5 inline-flex shrink-0 items-center gap-1 rounded-full bg-brand-500/10 px-2 py-0.5 text-[11px] font-semibold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">
            <Sparkles size={11} strokeWidth={2} aria-hidden />
            <span>i-AI</span>
          </span>
          <p className="text-xs leading-relaxed text-ink-soft">
            {meta.subtitle}
          </p>
        </div>

        {/* In-panel Mode Switcher (no stacked dialogs) */}
        <div
          role="tablist"
          aria-label="Pilih mode Input Pintar"
          className="grid grid-cols-2 gap-1.5 rounded-[var(--radius-control)] border border-line bg-muted/60 p-1"
        >
          <button
            type="button"
            role="tab"
            id="smart-input-tab-receipt"
            aria-selected={state.mode === 'receipt'}
            aria-controls="smart-input-tabpanel-receipt"
            onClick={() => setMode('receipt')}
            onKeyDown={handleTabKeyDown}
            className={cn(
              'inline-flex min-h-11 items-center justify-center gap-2 rounded-[calc(var(--radius-control)-4px)] px-3 text-sm font-semibold transition duration-150 motion-reduce:transition-none',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              state.mode === 'receipt'
                ? 'bg-card text-ink shadow-xs'
                : 'text-ink-soft hover:text-ink',
            )}
          >
            <Camera size={16} strokeWidth={1.85} aria-hidden />
            <span>{MODE_META.receipt.tabLabel}</span>
          </button>

          <button
            type="button"
            role="tab"
            id="smart-input-tab-voice"
            aria-selected={state.mode === 'voice'}
            aria-controls="smart-input-tabpanel-voice"
            onClick={() => setMode('voice')}
            onKeyDown={handleTabKeyDown}
            className={cn(
              'inline-flex min-h-11 items-center justify-center gap-2 rounded-[calc(var(--radius-control)-4px)] px-3 text-sm font-semibold transition duration-150 motion-reduce:transition-none',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              state.mode === 'voice'
                ? 'bg-card text-ink shadow-xs'
                : 'text-ink-soft hover:text-ink',
            )}
          >
            <Mic size={16} strokeWidth={1.85} aria-hidden />
            <span>{MODE_META.voice.tabLabel}</span>
          </button>
        </div>

        {/* Mode Content */}
        {state.mode === 'receipt' ? (
          <div
            role="tabpanel"
            id="smart-input-tabpanel-receipt"
            aria-labelledby="smart-input-tab-receipt"
          >
            {state.open && (
              <ReceiptModeFoundation
                stage={state.stage}
                isActive={state.open && state.mode === 'receipt'}
                onFallbackManual={handleFallbackManual}
              />
            )}
          </div>
        ) : (
          <div
            role="tabpanel"
            id="smart-input-tabpanel-voice"
            aria-labelledby="smart-input-tab-voice"
          >
            <VoiceModeFoundation
              isActive={state.open && state.mode === 'voice'}
              onFallbackManual={handleFallbackManual}
              onCancelPanel={closeSmartInput}
            />
          </div>
        )}
      </div>
    </Sheet>
  )
}
