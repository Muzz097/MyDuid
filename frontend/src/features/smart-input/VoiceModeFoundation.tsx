import {
  AlertCircle,
  Check,
  CheckCircle2,
  Loader2,
  MessageSquareQuote,
  Mic,
  RotateCcw,
  Sparkles,
  Square,
  X,
} from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { useToast } from '@/components/ui/Toast'
import { useSmartInput } from '@/features/smart-input/SmartInputContext'
import type {
  SmartInputDraft,
  SmartInputStage,
  VoiceProcessingStep,
} from '@/features/smart-input/types'
import { useLiveTranscript } from '@/features/smart-input/useLiveTranscript'
import {
  useVoiceRecorder,
  type VoiceRecorderResult,
} from '@/features/smart-input/useVoiceRecorder'
import {
  parseVoiceTranscript,
  transcribeVoiceAudio,
} from '@/features/smart-input/voiceApi'
import { VoiceConfirmationView } from '@/features/smart-input/VoiceConfirmationView'
import { VoiceDraftForm } from '@/features/smart-input/VoiceDraftForm'
import {
  isDraftValid,
  mapParsedDraftToSmartInputDraft,
} from '@/features/smart-input/voiceDraftMapper'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'
import { useStore } from '@/lib/store'

type VoiceModeFoundationProps = {
  isActive: boolean
  onFallbackManual: () => void
  onCancelPanel: () => void
}

const STAGE_LABEL: Record<SmartInputStage, string> = {
  idle: 'Siap merekam',
  permission_needed: 'Izin mikrofon diperlukan',
  capturing: 'Merekam',
  processing: 'Mentranskripsi suara',
  parsing: 'Memahami transaksi',
  draft_ready: 'Siap diperiksa',
  needs_review: 'Perlu diperiksa',
  confirming: 'Siap disimpan',
  possible_duplicate: 'Periksa kemungkinan duplikat',
  save_pending: 'Menyimpan transaksi',
  save_success: 'Transaksi tersimpan',
  error: 'Gagal memproses',
  cancelled: 'Dibatalkan',
}

const PROCESSING_STEPS: Array<{ id: VoiceProcessingStep; label: string }> = [
  { id: 'uploading', label: 'Mengunggah audio' },
  { id: 'understanding', label: 'Memahami ucapan' },
  { id: 'preparing', label: 'Menyiapkan transkrip' },
]

function formatDuration(seconds: number): string {
  const mins = Math.floor(seconds / 60)
  const secs = seconds % 60
  return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`
}

export function VoiceModeFoundation({
  isActive,
  onFallbackManual,
  onCancelPanel,
}: VoiceModeFoundationProps) {
  const {
    state,
    setStage,
    setTranscript,
    setDraft,
    setErrorMessage,
  } = useSmartInput()
  const { wallets, categories, addTransaction } = useStore()
  const { show } = useToast()

  const {
    isRecording,
    durationSeconds,
    startRecording,
    stopRecording,
    cancelRecording,
  } = useVoiceRecorder(isActive)
  const liveTranscript = useLiveTranscript(isActive)

  const [processingStep, setProcessingStep] =
    useState<VoiceProcessingStep>('uploading')
  const [hasRetryableAudio, setHasRetryableAudio] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [fallbackLiveText, setFallbackLiveText] = useState('')

  const pendingAudioRef = useRef<VoiceRecorderResult | null>(null)
  const abortControllerRef = useRef<AbortController | null>(null)
  const stepTimerRef = useRef<number | null>(null)
  const savingGuardRef = useRef(false)
  const finishingGuardRef = useRef(false)
  const isActiveRef = useRef(isActive)
  const liveScrollRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    isActiveRef.current = isActive
  }, [isActive])

  const clearStepTimer = useCallback(() => {
    if (stepTimerRef.current !== null) {
      window.clearTimeout(stepTimerRef.current)
      stepTimerRef.current = null
    }
  }, [])

  const abortInFlightRequests = useCallback(() => {
    clearStepTimer()
    if (abortControllerRef.current) {
      abortControllerRef.current.abort()
      abortControllerRef.current = null
    }
  }, [clearStepTimer])

  const clearTransientAudio = useCallback(() => {
    pendingAudioRef.current = null
    setHasRetryableAudio(false)
  }, [])

  // Cleanup on panel close, mode switch, or unmount
  useEffect(() => {
    if (!isActive) {
      abortInFlightRequests()
      clearTransientAudio()
      savingGuardRef.current = false
      finishingGuardRef.current = false
      setSaveError(null)
      setFallbackLiveText('')
    }
  }, [isActive, abortInFlightRequests, clearTransientAudio])

  // Auto-scroll live transcript container to bottom
  useEffect(() => {
    const el = liveScrollRef.current
    if (!el) return
    el.scrollTop = el.scrollHeight
  }, [liveTranscript.finalText, liveTranscript.interimText])

  useEffect(() => {
    if (state.stage !== 'capturing' && !isRecording) return
    const combined = [
      liveTranscript.finalText,
      liveTranscript.interimText,
    ].filter(Boolean).join(' ').trim()
    if (combined) setFallbackLiveText(combined)
  }, [state.stage, isRecording, liveTranscript.finalText, liveTranscript.interimText])

  useEffect(() => {
    return () => {
      abortInFlightRequests()
      pendingAudioRef.current = null
    }
  }, [abortInFlightRequests])

  const runParse = useCallback(
    async (transcriptText: string) => {
      abortInFlightRequests()
      const controller = new AbortController()
      abortControllerRef.current = controller

      setErrorMessage(null)
      setSaveError(null)
      setStage('parsing')

      try {
        const parsed = await parseVoiceTranscript(
          transcriptText,
          controller.signal,
        )
        if (controller.signal.aborted) return

        const mapped = mapParsedDraftToSmartInputDraft(
          parsed.draft,
          wallets,
          categories,
        )
        setDraft(mapped)
        setStage(isDraftValid(mapped) ? 'draft_ready' : 'needs_review')
      } catch (err) {
        if (controller.signal.aborted) return
        const message =
          err instanceof ApiError
            ? err.errors?.transcript?.[0] ?? err.message
            : 'i-AI gagal memahami transkrip. Anda dapat mencoba lagi atau mencatat manual.'
        setErrorMessage(message)
        setStage('error')
      } finally {
        if (abortControllerRef.current === controller) {
          abortControllerRef.current = null
        }
      }
    },
    [
      abortInFlightRequests,
      categories,
      setDraft,
      setErrorMessage,
      setStage,
      wallets,
    ],
  )

  const runTranscriptionAndParse = useCallback(
    async (recording: VoiceRecorderResult) => {
      abortInFlightRequests()
      const controller = new AbortController()
      abortControllerRef.current = controller

      pendingAudioRef.current = recording
      setHasRetryableAudio(true)
      setErrorMessage(null)
      setSaveError(null)
      setTranscript(null)
      setDraft(null)
      setProcessingStep('uploading')
      setStage('processing')

      stepTimerRef.current = window.setTimeout(() => {
        setProcessingStep('understanding')
      }, 450)

      try {
        const result = await transcribeVoiceAudio(
          recording.blob,
          recording.mimeType,
          controller.signal,
        )

        if (controller.signal.aborted) return
        clearStepTimer()
        setProcessingStep('preparing')

        const reducedMotion =
          typeof window !== 'undefined' &&
          window.matchMedia('(prefers-reduced-motion: reduce)').matches

        if (!reducedMotion) {
          await new Promise((resolve) => window.setTimeout(resolve, 180))
        }

        if (controller.signal.aborted) return

        clearTransientAudio()
        if (!result.transcript.trim()) {
          setErrorMessage(
            'Tidak ada ucapan yang terdeteksi pada rekaman ini. Silakan rekam ulang dengan suara yang lebih jelas.',
          )
          setStage('error')
          return
        }

        setTranscript(result)
        await runParse(result.transcript)
      } catch (err) {
        if (controller.signal.aborted) return
        clearStepTimer()

        const message =
          err instanceof ApiError
            ? err.errors?.audio?.[0] ?? err.message
            : 'Gagal mengirim atau mentranskripsi audio. Periksa koneksi Anda dan coba lagi.'

        setErrorMessage(message)
        setStage('error')
      } finally {
        if (abortControllerRef.current === controller) {
          abortControllerRef.current = null
        }
      }
    },
    [
      abortInFlightRequests,
      clearStepTimer,
      clearTransientAudio,
      runParse,
      setDraft,
      setErrorMessage,
      setStage,
      setTranscript,
    ],
  )

  async function handleStartRecording() {
    clearTransientAudio()
    liveTranscript.reset()
    setFallbackLiveText('')
    setErrorMessage(null)
    setSaveError(null)
    setTranscript(null)
    setDraft(null)

    const error = await startRecording()
    if (error) {
      setErrorMessage(error.message)
      setStage(error.kind === 'permission_denied' ? 'permission_needed' : 'error')
      return
    }
    setStage('capturing')
    liveTranscript.start()
  }

  async function handleFinishRecording() {
    if (finishingGuardRef.current) return
    finishingGuardRef.current = true
    setStage('processing')

    try {
      const [result, liveText] = await Promise.all([
        stopRecording(),
        liveTranscript.stop(),
      ])
      if (!isActiveRef.current) return

      const stoppedLiveText = liveText.trim()
      const cachedLiveText = fallbackLiveText.trim()
      const hookFinalText = liveTranscript.finalText.trim()
      const finalLiveText =
        stoppedLiveText &&
        (!cachedLiveText || stoppedLiveText.length >= cachedLiveText.length)
          ? stoppedLiveText
          : cachedLiveText || stoppedLiveText || hookFinalText
      setFallbackLiveText(finalLiveText)

      if (finalLiveText) {
        clearTransientAudio()
        setTranscript({
          transcript: finalLiveText,
          language: 'id',
          durationSeconds: null,
          model: 'browser-speech',
        })
        await runParse(finalLiveText)
        return
      }
      if (!result) {
        setErrorMessage(
          'Rekaman suara kosong atau gagal disimpan. Silakan coba rekam ulang.',
        )
        setStage('error')
        return
      }
      await runTranscriptionAndParse(result)
    } finally {
      finishingGuardRef.current = false
    }
  }

  function handleCancelRecording() {
    cancelRecording()
    liveTranscript.reset()
    setFallbackLiveText('')
    abortInFlightRequests()
    clearTransientAudio()
    setErrorMessage(null)
    setSaveError(null)
    setTranscript(null)
    setDraft(null)
    setStage('idle')
  }

  function handleRetryUpload() {
    if (!pendingAudioRef.current) return
    void runTranscriptionAndParse(pendingAudioRef.current)
  }

  function handleRetryParse() {
    if (!state.transcript?.transcript) return
    void runParse(state.transcript.transcript)
  }

  function handleUseLiveFallback() {
    const text = fallbackLiveText.trim()
    if (!text) return
    clearTransientAudio()
    setTranscript({
      transcript: text,
      language: 'id',
      durationSeconds: null,
      model: 'browser-speech',
    })
    void runParse(text)
  }

  function handleRecordAgain() {
    abortInFlightRequests()
    liveTranscript.reset()
    setFallbackLiveText('')
    clearTransientAudio()
    savingGuardRef.current = false
    setErrorMessage(null)
    setSaveError(null)
    setTranscript(null)
    setDraft(null)
    setStage('idle')
  }

  function handleFullCancel() {
    handleCancelRecording()
    onCancelPanel()
  }

  function handleDraftUpdate(
    updater: (prev: SmartInputDraft) => SmartInputDraft,
  ) {
    if (!state.draft) return
    const next = updater(state.draft)
    setDraft(next)
    setStage(isDraftValid(next) ? 'draft_ready' : 'needs_review')
  }

  async function handleConfirmSave() {
    if (savingGuardRef.current || state.stage === 'save_pending') return
    const draft = state.draft
    if (!draft || !isDraftValid(draft) || !draft.type || !draft.categoryId || !draft.walletId) {
      return
    }

    savingGuardRef.current = true
    setSaveError(null)
    setStage('save_pending')

    try {
      await addTransaction({
        walletId: draft.walletId,
        categoryId: draft.categoryId,
        type: draft.type,
        amount: draft.amount,
        date: draft.date,
        notes: draft.notes.trim() || undefined,
      })

      const selectedCategory = categories.find((c) => c.id === draft.categoryId)
      const selectedWallet = wallets.find((w) => w.id === draft.walletId)

      setStage('save_success')
      show({
        message: 'Transaksi berhasil disimpan',
        description: `${selectedCategory?.name ?? (draft.type === 'income' ? 'Pemasukan' : 'Pengeluaran')} • ${formatRupiah(draft.amount)}${selectedWallet ? ` (${selectedWallet.name})` : ''}`,
        type: 'success',
      })
    } catch (err) {
      const msg =
        err instanceof Error ? err.message : 'Transaksi gagal disimpan.'
      setSaveError(msg)
      setStage('confirming')
    } finally {
      savingGuardRef.current = false
    }
  }

  const stage = state.stage
  const isCapturing = stage === 'capturing' || isRecording
  const isProcessing = stage === 'processing'
  const isParsing = stage === 'parsing'
  const isDraftEditing =
    (stage === 'draft_ready' || stage === 'needs_review') &&
    state.draft !== null &&
    state.transcript !== null
  const isConfirming =
    (stage === 'confirming' || stage === 'save_pending') &&
    state.draft !== null
  const isSaved = stage === 'save_success' && state.draft !== null
  const isErrorOrPermission =
    stage === 'error' || stage === 'permission_needed'

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between gap-2">
        <Badge
          variant={
            isCapturing || isParsing
              ? 'brand'
              : stage === 'draft_ready' || stage === 'confirming' || isSaved
                ? 'income'
                : stage === 'permission_needed' || stage === 'needs_review'
                  ? 'warn'
                  : stage === 'error'
                    ? 'danger'
                    : 'neutral'
          }
          dot
        >
          {STAGE_LABEL[stage]}
        </Badge>
        {isCapturing && (
          <span
            className="font-mono text-sm font-semibold tabular-nums text-ink"
            aria-live="polite"
          >
            {formatDuration(durationSeconds)}
          </span>
        )}
      </div>

      {/* 1. Idle State */}
      {!isCapturing &&
        !isProcessing &&
        !isParsing &&
        !isDraftEditing &&
        !isConfirming &&
        !isSaved &&
        !isErrorOrPermission && (
          <>
            <div className="rounded-[var(--radius-card)] border border-line bg-muted/40 p-5 text-center">
              <div className="mx-auto mb-3 flex size-16 items-center justify-center rounded-full bg-brand-500/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
                <Mic size={28} strokeWidth={1.75} aria-hidden />
              </div>
              <h3 className="text-sm font-semibold text-ink">
                Rekam Transaksi dengan Suara
              </h3>
              <p className="mt-1 text-xs leading-relaxed text-ink-soft">
                Sebutkan jenis transaksi, nominal, dan dompet yang digunakan. Mikrofon hanya aktif setelah Anda menekan Mulai Rekam.
              </p>

              <div className="mt-4">
                <Button
                  variant="primary"
                  size="lg"
                  fullWidth
                  onClick={() => void handleStartRecording()}
                  leftIcon={<Mic size={18} strokeWidth={2} aria-hidden />}
                >
                  Mulai Rekam
                </Button>
              </div>
            </div>

            <div className="rounded-[var(--radius-card)] border border-line bg-card p-4">
              <div className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                <MessageSquareQuote size={14} strokeWidth={1.75} aria-hidden />
                <span>Contoh Format Ucapan</span>
              </div>
              <p className="mt-2 rounded-[var(--radius-control)] bg-muted/60 px-3 py-2 text-xs italic text-ink">
                “Beli kopi Rp25.000 di Kopi Kenangan, pakai Jago.”
              </p>
              <p className="mt-2 flex items-start gap-2 text-xs text-ink-soft">
                <CheckCircle2
                  size={14}
                  strokeWidth={1.75}
                  className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400"
                  aria-hidden
                />
                <span>
                  i-AI menyusun draft dari ucapan Anda. Transaksi hanya tersimpan setelah Anda periksa dan konfirmasi.
                </span>
              </p>
              {liveTranscript.supported && (
                <p className="mt-2 text-[11px] text-ink-soft">
                  Teks langsung diproses oleh layanan pengenalan suara browser Anda.
                </p>
              )}
            </div>

            <div className="flex flex-col gap-2 pt-1">
              <Button
                variant="outline"
                size="md"
                fullWidth
                onClick={onFallbackManual}
              >
                Catat Manual Sekarang
              </Button>
            </div>
          </>
        )}

      {/* 2. Recording State */}
      {isCapturing && (
        <div
          className="rounded-[var(--radius-card)] border border-brand-300/70 bg-brand-500/5 p-5 text-center"
          role="status"
          aria-live="polite"
        >
          <div className="relative mx-auto mb-4 flex size-20 items-center justify-center">
            <span
              aria-hidden
              className="absolute inset-0 rounded-full bg-brand-500/20 motion-safe:animate-ping motion-reduce:hidden"
            />
            <span
              aria-hidden
              className="absolute inset-1.5 rounded-full border-2 border-brand-400/50 motion-safe:animate-pulse motion-reduce:animate-none"
            />
            <div className="relative flex size-14 items-center justify-center rounded-full bg-brand-500 text-white shadow-sm">
              <Mic size={24} strokeWidth={2} aria-hidden />
            </div>
          </div>

          <p className="text-sm font-bold text-ink">Merekam suara...</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-brand-600 dark:text-brand-400">
            {formatDuration(durationSeconds)}
          </p>
          <p className="mt-1 text-xs text-ink-soft">
            Bicaralah dengan jelas, lalu tekan Selesai saat Anda siap.
          </p>

          {/* Live Transcript Display */}
          <div className="mt-4 text-left">
            {liveTranscript.supported ? (
              <>
                <div
                  ref={liveScrollRef}
                  className="max-h-28 min-h-[3.5rem] overflow-y-auto rounded-[var(--radius-control)] border border-line bg-card/90 px-3.5 py-2.5 text-sm leading-relaxed"
                >
                  <label htmlFor="voice-live-edit" className="sr-only">
                    Edit teks transkrip langsung sebelum diproses
                  </label>
                  <textarea
                    id="voice-live-edit"
                    rows={3}
                    value={fallbackLiveText}
                    onChange={(event) => setFallbackLiveText(event.target.value)}
                    placeholder={
                      liveTranscript.error
                        ? `${liveTranscript.error} Rekaman tetap berjalan.`
                        : 'Teks ucapan langsung akan tampil di sini...'
                    }
                    className="min-h-16 w-full resize-none bg-transparent text-sm leading-relaxed text-ink outline-none"
                  />
                </div>
                <p className="mt-1.5 text-center text-[11px] text-ink-soft">
                  Teks langsung diproses oleh layanan pengenalan suara browser Anda.
                </p>
              </>
            ) : (
              <p
                role="status"
                aria-live="polite"
                className="rounded-[var(--radius-control)] border border-line bg-card/80 px-3 py-2 text-center text-xs text-ink-soft"
              >
                Transkrip langsung tidak tersedia di browser ini. Rekaman tetap berjalan.
              </p>
            )}
          </div>

          <div className="mt-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            <Button
              variant="primary"
              size="md"
              fullWidth
              onClick={() => void handleFinishRecording()}
              leftIcon={<Square size={15} strokeWidth={2} aria-hidden />}
            >
              Selesai
            </Button>
            <Button
              variant="outline"
              size="md"
              fullWidth
              onClick={handleCancelRecording}
              leftIcon={<X size={16} strokeWidth={2} aria-hidden />}
            >
              Batal
            </Button>
          </div>
        </div>
      )}

      {/* 3. Transcribing State */}
      {isProcessing && (
        <div
          className="rounded-[var(--radius-card)] border border-line bg-card p-5"
          role="status"
          aria-live="polite"
        >
          <p className="text-sm font-semibold text-ink">
            i-AI sedang memproses rekaman Anda
          </p>
          <p className="mt-1 text-xs text-ink-soft">
            Audio dikirim sementara untuk transkripsi dan tidak disimpan permanen.
          </p>

          <ol className="mt-4 space-y-2.5">
            {PROCESSING_STEPS.map((step, index) => {
              const currentIndex = PROCESSING_STEPS.findIndex(
                (s) => s.id === processingStep,
              )
              const isDone = index < currentIndex
              const isCurrent = index === currentIndex

              return (
                <li
                  key={step.id}
                  className={cn(
                    'flex items-center gap-3 rounded-[var(--radius-control)] border px-3 py-2.5 text-xs font-medium',
                    isCurrent
                      ? 'border-brand-300 bg-brand-500/5 text-ink'
                      : isDone
                        ? 'border-line bg-muted/40 text-ink'
                        : 'border-line/60 bg-card text-ink-soft',
                  )}
                >
                  {isDone ? (
                    <span className="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-income-500/15 text-income-600 dark:text-income-400">
                      <Check size={13} strokeWidth={2.5} aria-hidden />
                    </span>
                  ) : isCurrent ? (
                    <span className="inline-flex size-5 shrink-0 items-center justify-center text-brand-600 dark:text-brand-400">
                      <Loader2
                        size={16}
                        strokeWidth={2}
                        className="motion-safe:animate-spin motion-reduce:animate-none"
                        aria-hidden
                      />
                    </span>
                  ) : (
                    <span
                      className="inline-flex size-5 shrink-0 items-center justify-center rounded-full border border-line text-[10px] text-ink-soft"
                      aria-hidden
                    >
                      {index + 1}
                    </span>
                  )}
                  <span>{step.label}</span>
                </li>
              )
            })}
          </ol>

          <div className="mt-4">
            <Button
              variant="outline"
              size="md"
              fullWidth
              onClick={handleCancelRecording}
            >
              Batalkan
            </Button>
          </div>
        </div>
      )}

      {/* 4. Parsing Transcript State */}
      {isParsing && (
        <div
          className="space-y-4 rounded-[var(--radius-card)] border border-line bg-card p-5"
          role="status"
          aria-live="polite"
        >
          {state.transcript && (
            <div className="rounded-[var(--radius-control)] border border-line bg-muted/40 p-3">
              <p className="text-[11px] font-bold uppercase tracking-wide text-ink-soft">
                Transkrip Terdengar
              </p>
              <p className="mt-1 text-xs text-ink">
                “{state.transcript.transcript}”
              </p>
            </div>
          )}

          <div className="flex items-center gap-3">
            <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-500/10 text-brand-600 dark:text-brand-400">
              <Sparkles
                size={18}
                strokeWidth={2}
                className="motion-safe:animate-pulse motion-reduce:animate-none"
                aria-hidden
              />
            </span>
            <div>
              <p className="text-sm font-semibold text-ink">
                i-AI sedang menyusun draft transaksi...
              </p>
              <p className="text-xs text-ink-soft">
                Mencocokkan nominal, tanggal, kategori, dan dompet Anda.
              </p>
            </div>
          </div>

          <Button
            variant="outline"
            size="md"
            fullWidth
            onClick={handleCancelRecording}
          >
            Batalkan
          </Button>
        </div>
      )}

      {/* 5. Interactive Draft Form */}
      {isDraftEditing && state.draft && state.transcript && (
        <VoiceDraftForm
          transcript={state.transcript.transcript}
          draft={state.draft}
          wallets={wallets}
          categories={categories}
          onChangeDraft={handleDraftUpdate}
          onContinueConfirm={() => {
            setSaveError(null)
            setStage('confirming')
          }}
          onRecordAgain={handleRecordAgain}
          onCancel={handleFullCancel}
        />
      )}

      {/* 6. Pre-Save Confirmation Summary */}
      {isConfirming && state.draft && (
        <VoiceConfirmationView
          draft={state.draft}
          wallets={wallets}
          categories={categories}
          isSaving={stage === 'save_pending'}
          saveError={saveError}
          onConfirmSave={() => void handleConfirmSave()}
          onEditDraft={() => {
            setSaveError(null)
            setStage(
              state.draft && isDraftValid(state.draft)
                ? 'draft_ready'
                : 'needs_review',
            )
          }}
          onRecordAgain={handleRecordAgain}
          onCancel={handleFullCancel}
        />
      )}

      {/* 7. Save Success */}
      {isSaved && state.draft && (
        <div
          className="space-y-4 rounded-[var(--radius-card)] border border-income-500/40 bg-income-500/5 p-5 text-center"
          role="status"
          aria-live="polite"
        >
          <div className="mx-auto flex size-14 items-center justify-center rounded-full bg-income-500/15 text-income-600 dark:text-income-400">
            <CheckCircle2 size={28} strokeWidth={2} aria-hidden />
          </div>
          <div className="space-y-1">
            <h3 className="text-base font-bold text-ink">
              Transaksi berhasil disimpan
            </h3>
            <p className="text-xs text-ink-soft">
              {formatRupiah(state.draft.amount)} telah dicatat ke dompet Anda.
            </p>
          </div>
          <div className="grid grid-cols-1 gap-2 pt-1 sm:grid-cols-2">
            <Button
              type="button"
              variant="primary"
              size="md"
              fullWidth
              onClick={handleRecordAgain}
              leftIcon={<Mic size={16} strokeWidth={1.85} aria-hidden />}
            >
              Catat Lagi
            </Button>
            <Button
              type="button"
              variant="outline"
              size="md"
              fullWidth
              onClick={handleFullCancel}
            >
              Selesai
            </Button>
          </div>
        </div>
      )}

      {/* 8. Permission Needed / Error State */}
      {isErrorOrPermission && (
        <div className="space-y-4">
          {state.transcript && (
            <div className="rounded-[var(--radius-card)] border border-line bg-muted/40 p-3.5">
              <p className="text-[11px] font-bold uppercase tracking-wide text-ink-soft">
                Transkrip Terakhir
              </p>
              <p className="mt-1 text-xs text-ink">
                “{state.transcript.transcript}”
              </p>
            </div>
          )}

          <div
            role="alert"
            className={cn(
              'rounded-[var(--radius-card)] border p-4',
              stage === 'permission_needed'
                ? 'border-warn-500/40 bg-warn-100/50 dark:bg-warn-500/10'
                : 'border-danger-500/40 bg-danger-100/50 dark:bg-danger-500/10',
            )}
          >
            <div className="flex items-start gap-3">
              <AlertCircle
                size={18}
                strokeWidth={2}
                className={cn(
                  'mt-0.5 shrink-0',
                  stage === 'permission_needed'
                    ? 'text-warn-700 dark:text-warn-500'
                    : 'text-danger-700 dark:text-danger-500',
                )}
                aria-hidden
              />
              <div className="min-w-0 space-y-1">
                <p className="text-sm font-semibold text-ink">
                  {stage === 'permission_needed'
                    ? 'Akses Mikrofon Dibutuhkan'
                    : 'Proses Suara Gagal'}
                </p>
                <p className="text-xs leading-relaxed text-ink-soft">
                  {state.errorMessage ??
                    'Terjadi kendala saat memproses suara Anda.'}
                </p>
              </div>
            </div>
          </div>

          {!state.transcript && fallbackLiveText.trim().length > 0 && (
            <div className="space-y-2.5 rounded-[var(--radius-card)] border border-line bg-card p-4">
              <label
                htmlFor="voice-live-fallback-input"
                className="block text-xs font-bold uppercase tracking-wide text-ink-soft"
              >
                Teks Langsung Tersimpan (Periksa sebelum diproses)
              </label>
              <textarea
                id="voice-live-fallback-input"
                rows={3}
                value={fallbackLiveText}
                onChange={(e) => setFallbackLiveText(e.target.value)}
                className="w-full rounded-[var(--radius-control)] border border-line bg-muted/40 px-3 py-2 text-sm text-ink outline-none focus:ring-2 focus:ring-brand-400"
              />
              <Button
                type="button"
                variant="secondary"
                size="md"
                fullWidth
                disabled={!fallbackLiveText.trim()}
                onClick={handleUseLiveFallback}
              >
                Gunakan teks langsung
              </Button>
            </div>
          )}

          <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            {hasRetryableAudio ? (
              <Button
                variant="primary"
                size="md"
                fullWidth
                onClick={handleRetryUpload}
                leftIcon={<RotateCcw size={16} strokeWidth={1.85} aria-hidden />}
              >
                Coba Lagi
              </Button>
            ) : state.transcript?.transcript ? (
              <Button
                variant="primary"
                size="md"
                fullWidth
                onClick={handleRetryParse}
                leftIcon={<RotateCcw size={16} strokeWidth={1.85} aria-hidden />}
              >
                Coba Pahami Lagi
              </Button>
            ) : (
              <Button
                variant="primary"
                size="md"
                fullWidth
                onClick={() => void handleStartRecording()}
                leftIcon={<Mic size={16} strokeWidth={1.85} aria-hidden />}
              >
                Coba Rekam Lagi
              </Button>
            )}
            <Button
              variant="outline"
              size="md"
              fullWidth
              onClick={
                hasRetryableAudio || state.transcript
                  ? handleRecordAgain
                  : handleFullCancel
              }
            >
              {hasRetryableAudio || state.transcript
                ? 'Rekam Ulang'
                : 'Batalkan'}
            </Button>
          </div>

          <Button
            variant="ghost"
            size="md"
            fullWidth
            onClick={onFallbackManual}
          >
            Catat Manual Sekarang
          </Button>
        </div>
      )}
    </div>
  )
}
