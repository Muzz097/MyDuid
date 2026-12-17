import {
  AlertCircle,
  Mic,
  Paperclip,
  RotateCcw,
  SendHorizontal,
  Square,
  Trash2,
  X,
} from 'lucide-react'
import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type KeyboardEvent,
  type Ref,
} from 'react'
import { IconButton } from '@/components/ui/IconButton'
import { useLiveTranscript } from '@/features/smart-input/useLiveTranscript'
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
  const [isRecording, setIsRecording] = useState(false)
  const [voiceError, setVoiceError] = useState<string | null>(null)
  const [hasVoiceDraft, setHasVoiceDraft] = useState(false)
  const baseTextRef = useRef('')

  const transcript = useLiveTranscript(isRecording && !disabled)

  const combinedLiveText = [
    baseTextRef.current,
    transcript.finalText,
    transcript.interimText,
  ]
    .filter((part) => part.trim().length > 0)
    .join(' ')

  const displayValue = isRecording ? combinedLiveText : value
  const canSend = !isRecording && value.trim().length > 0 && !disabled

  useEffect(() => {
    if (!transcript.error) return
    setVoiceError(transcript.error)
    setIsRecording(false)
  }, [transcript.error])

  useEffect(() => {
    if (disabled && isRecording) {
      setIsRecording(false)
      transcript.reset()
    }
  }, [disabled, isRecording, transcript])

  const startRecording = useCallback(
    (clearExisting: boolean) => {
      if (disabled) return
      setVoiceError(null)

      if (!transcript.supported) {
        setVoiceError(
          'Browser ini belum mendukung dikte suara langsung. Silakan gunakan Chrome atau Edge versi terbaru.',
        )
        return
      }

      baseTextRef.current = clearExisting ? '' : value.trim()
      if (clearExisting) {
        onChange('')
      }
      setHasVoiceDraft(false)
      setIsRecording(true)
      transcript.start()
    },
    [disabled, onChange, transcript, value],
  )

  const stopRecording = useCallback(async () => {
    if (!isRecording) return
    const finalSpoken = await transcript.stop()
    setIsRecording(false)
    const nextValue = [baseTextRef.current, finalSpoken]
      .filter((part) => part.trim().length > 0)
      .join(' ')
    onChange(nextValue)
    setHasVoiceDraft(finalSpoken.trim().length > 0)
  }, [isRecording, onChange, transcript])

  const cancelRecording = useCallback(() => {
    transcript.reset()
    setIsRecording(false)
    setVoiceError(null)
    onChange(baseTextRef.current)
    setHasVoiceDraft(false)
  }, [onChange, transcript])

  const clearTranscript = useCallback(() => {
    transcript.reset()
    setVoiceError(null)
    baseTextRef.current = ''
    onChange('')
    setHasVoiceDraft(false)
  }, [onChange, transcript])

  function handleKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key !== 'Enter') return
    if (event.shiftKey) return
    event.preventDefault()
    if (canSend) {
      setHasVoiceDraft(false)
      onSend()
    }
  }

  function handleSendClick() {
    if (!canSend) return
    setHasVoiceDraft(false)
    onSend()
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

      {voiceError ? (
        <div
          className="mb-2 flex items-start justify-between gap-2 rounded-[var(--radius-control)] border border-danger-300 bg-danger-50 px-3 py-2 text-xs text-danger-700 dark:border-danger-700 dark:bg-danger-950/30 dark:text-danger-300"
          role="alert"
        >
          <span className="flex items-start gap-1.5">
            <AlertCircle size={14} className="mt-0.5 shrink-0" aria-hidden />
            <span>{voiceError}</span>
          </span>
          <button
            type="button"
            onClick={() => setVoiceError(null)}
            aria-label="Tutup pesan mikrofon"
            className="shrink-0 rounded p-0.5 hover:bg-danger-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 dark:hover:bg-danger-900/40"
          >
            <X size={13} aria-hidden />
          </button>
        </div>
      ) : null}

      {isRecording ? (
        <div
          className="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-[var(--radius-control)] border border-brand-500/25 bg-brand-500/10 px-3 py-2 text-xs dark:border-brand-400/30 dark:bg-brand-500/15"
          role="status"
          aria-live="polite"
        >
          <div className="flex items-center gap-2 text-brand-700 dark:text-brand-300">
            <span
              className="size-2.5 rounded-full bg-brand-500 motion-safe:animate-pulse"
              aria-hidden
            />
            <span className="font-medium">Mendengarkan suara Anda…</span>
          </div>
          <div className="flex items-center gap-1.5">
            <button
              type="button"
              onClick={cancelRecording}
              className="inline-flex min-h-9 items-center gap-1 rounded-[var(--radius-control)] px-2.5 py-1 text-xs font-medium text-ink-soft transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
            >
              <X size={13} aria-hidden />
              Batal
            </button>
            <button
              type="button"
              onClick={() => void stopRecording()}
              className="inline-flex min-h-9 items-center gap-1 rounded-[var(--radius-control)] bg-brand-500 px-3 py-1 text-xs font-medium text-white transition hover:bg-brand-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
            >
              <Square size={11} fill="currentColor" aria-hidden />
              Selesai
            </button>
          </div>
        </div>
      ) : hasVoiceDraft && value.trim().length > 0 ? (
        <div className="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-[var(--radius-control)] border border-line bg-muted/50 px-3 py-1.5 text-xs text-ink-soft">
          <span>Transkrip siap diedit atau langsung dikirim.</span>
          <div className="flex items-center gap-1.5">
            <button
              type="button"
              onClick={() => startRecording(true)}
              disabled={disabled}
              className="inline-flex min-h-8 items-center gap-1 rounded px-2 py-1 font-medium text-brand-600 transition hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 disabled:opacity-50 dark:text-brand-300"
            >
              <RotateCcw size={12} aria-hidden />
              Rekam ulang
            </button>
            <button
              type="button"
              onClick={clearTranscript}
              disabled={disabled}
              className="inline-flex min-h-8 items-center gap-1 rounded px-2 py-1 font-medium text-danger-600 transition hover:bg-danger-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 disabled:opacity-50 dark:text-danger-400 dark:hover:bg-danger-950/30"
            >
              <Trash2 size={12} aria-hidden />
              Hapus
            </button>
          </div>
        </div>
      ) : null}

      <div
        className={cn(
          'flex items-end gap-1.5 rounded-[var(--radius-card)] border border-line bg-page px-2 py-2 shadow-xs transition-colors',
          isRecording && 'border-brand-400 ring-1 ring-brand-300/60',
        )}
      >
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
          maxLength={4000}
          value={displayValue}
          readOnly={isRecording}
          disabled={disabled}
          onChange={(event) => {
            if (!isRecording) {
              onChange(event.target.value)
            }
          }}
          onKeyDown={handleKeyDown}
          placeholder={
            isRecording
              ? 'Silakan berbicara dalam Bahasa Indonesia…'
              : 'Tulis pertanyaan keuanganmu…'
          }
          className={cn(
            'max-h-36 min-h-11 flex-1 resize-none bg-transparent px-1.5 py-2.5 text-sm leading-5 text-ink outline-none',
            'placeholder:text-ink-soft/70',
            'disabled:cursor-not-allowed disabled:opacity-60',
          )}
        />

        <IconButton
          label={isRecording ? 'Hentikan rekaman suara' : 'Rekam suara'}
          icon={
            isRecording ? (
              <Square size={16} fill="currentColor" aria-hidden />
            ) : (
              <Mic size={18} strokeWidth={1.75} aria-hidden />
            )
          }
          size="md"
          disabled={disabled}
          onClick={() => {
            if (isRecording) {
              void stopRecording()
            } else {
              startRecording(false)
            }
          }}
          className={cn(
            'shrink-0',
            isRecording &&
              'bg-brand-500 text-white hover:bg-brand-600 hover:text-white',
          )}
        />

        <IconButton
          label="Kirim pesan"
          icon={<SendHorizontal size={18} strokeWidth={1.75} aria-hidden />}
          size="md"
          disabled={!canSend}
          onClick={handleSendClick}
          className={cn(
            'shrink-0',
            canSend &&
              'bg-brand-500 text-white hover:bg-brand-600 hover:text-white',
          )}
        />
      </div>

      <p className="mt-2 px-1 text-[11px] leading-relaxed text-ink-soft">
        Enter untuk mengirim · Shift+Enter untuk baris baru · Gunakan mikrofon
        untuk dikte suara.
      </p>
    </div>
  )
}
