import { Mic, Paperclip, SendHorizontal } from 'lucide-react'
import type { KeyboardEvent, Ref } from 'react'
import { IconButton } from '@/components/ui/IconButton'
import { cn } from '@/lib/cn'

type ChatComposerProps = {
  value: string
  onChange: (value: string) => void
  onSend: () => void
  disabled?: boolean
  notice?: string | null
  textareaRef?: Ref<HTMLTextAreaElement>
  className?: string
}

export function ChatComposer({
  value,
  onChange,
  onSend,
  disabled = false,
  notice,
  textareaRef,
  className,
}: ChatComposerProps) {
  const canSend = value.trim().length > 0 && !disabled

  function handleKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key !== 'Enter') return
    if (event.shiftKey) return
    event.preventDefault()
    if (canSend) onSend()
  }

  return (
    <div
      className={cn(
        'border-t border-line bg-card/95 px-3 pt-3 backdrop-blur-md',
        'pb-[calc(0.75rem+env(safe-area-inset-bottom))]',
        className,
      )}
    >
      {notice ? (
        <p
          className="mb-2 rounded-[var(--radius-control)] border border-line bg-muted/60 px-3 py-2 text-xs leading-relaxed text-ink-soft"
          role="status"
        >
          {notice}
        </p>
      ) : null}

      <div className="flex items-end gap-1.5 rounded-[var(--radius-card)] border border-line bg-page px-2 py-2 shadow-xs">
        <IconButton
          label="Lampirkan berkas (segera hadir)"
          icon={<Paperclip size={18} strokeWidth={1.75} aria-hidden />}
          size="md"
          disabled
          className="shrink-0"
        />

        <label className="sr-only" htmlFor="iai-composer-input">
          Tulis pesan untuk i-AI
        </label>
        <textarea
          ref={textareaRef}
          id="iai-composer-input"
          rows={1}
          maxLength={10000}
          value={value}
          disabled={disabled}
          onChange={(event) => onChange(event.target.value)}
          onKeyDown={handleKeyDown}
          placeholder="Tulis pertanyaan keuanganmu…"
          className={cn(
            'max-h-36 min-h-11 flex-1 resize-none bg-transparent px-1.5 py-2.5 text-sm leading-5 text-ink outline-none',
            'placeholder:text-ink-soft/70',
            'disabled:cursor-not-allowed disabled:opacity-60',
          )}
        />

        <IconButton
          label="Rekam suara (segera hadir)"
          icon={<Mic size={18} strokeWidth={1.75} aria-hidden />}
          size="md"
          disabled
          className="shrink-0"
        />

        <IconButton
          label="Kirim pesan"
          icon={<SendHorizontal size={18} strokeWidth={1.75} aria-hidden />}
          size="md"
          disabled={!canSend}
          onClick={onSend}
          className={cn(
            'shrink-0',
            canSend &&
              'bg-brand-500 text-white hover:bg-brand-600 hover:text-white',
          )}
        />
      </div>

      <p className="mt-2 px-1 text-[11px] leading-relaxed text-ink-soft">
        Enter untuk mengirim · Shift+Enter untuk baris baru. Lampiran dan suara
        masih elemen antarmuka.
      </p>
    </div>
  )
}
