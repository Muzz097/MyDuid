import {
  AlertCircle,
  Camera,
  CheckCircle2,
  FileText,
  ImageUp,
  Info,
  Loader2,
} from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { useToast } from '@/components/ui/Toast'
import { useSmartInput } from '@/features/smart-input/SmartInputContext'
import type {
  SmartInputDraft,
  SmartInputStage,
  VoiceLineItemSuggestion,
} from '@/features/smart-input/types'
import {
  isDraftValid,
  mapParsedDraftToSmartInputDraft,
} from '@/features/smart-input/voiceDraftMapper'
import { parseReceiptImage } from '@/features/smart-input/receiptApi'
import { InAppReceiptCamera } from '@/features/smart-input/InAppReceiptCamera'
import { VoiceConfirmationView } from '@/features/smart-input/VoiceConfirmationView'
import { VoiceDraftForm } from '@/features/smart-input/VoiceDraftForm'
import { ApiError } from '@/lib/api'
import { formatRupiah } from '@/lib/money'
import { useStore } from '@/lib/store'

type ReceiptModeFoundationProps = {
  stage: SmartInputStage
  isActive: boolean
  onFallbackManual: () => void
}

const STAGE_LABEL: Record<SmartInputStage, string> = {
  idle: 'Siap memindai',
  permission_needed: 'Izin kamera diperlukan',
  capturing: 'Mengambil gambar',
  processing: 'Membaca struk dan menyusun draft',
  parsing: 'Menyusun draft',
  draft_ready: 'Draft siap diperiksa',
  needs_review: 'Perlu diperiksa',
  confirming: 'Siap disimpan',
  possible_duplicate: 'Periksa kemungkinan duplikat',
  save_pending: 'Menyimpan transaksi',
  save_success: 'Transaksi tersimpan',
  error: 'Gagal memproses',
  cancelled: 'Dibatalkan',
}

function summaryForDraft(draft: SmartInputDraft): string {
  return [
    draft.notes.trim() || 'Merchant belum terbaca',
    draft.amount > 0 ? formatRupiah(draft.amount) : 'Nominal belum terbaca',
    draft.date || 'Tanggal belum terbaca',
  ].join(' • ')
}

export function ReceiptModeFoundation({
  stage,
  isActive,
  onFallbackManual,
}: ReceiptModeFoundationProps) {
  const { state, setStage, setDraft, setErrorMessage } = useSmartInput()
  const { wallets, categories, addTransaction } = useStore()
  const { show } = useToast()
  const uploadInputRef = useRef<HTMLInputElement>(null)
  const abortControllerRef = useRef<AbortController | null>(null)
  const savingGuardRef = useRef(false)
  const [isCameraScannerOpen, setIsCameraScannerOpen] = useState(false)
  const [selectedImage, setSelectedImage] = useState<File | null>(null)
  const [previewUrl, setPreviewUrl] = useState<string | null>(null)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [processingStep, setProcessingStep] = useState(0)
  const [receiptTax, setReceiptTax] = useState<number | null>(null)
  const [lineItems, setLineItems] = useState<VoiceLineItemSuggestion[]>([])

  useEffect(() => {
    if (state.stage !== 'processing' && stage !== 'processing') return
    setProcessingStep(0)
    const timer = window.setInterval(() => {
      setProcessingStep((step) => Math.min(step + 1, 2))
    }, 1200)
    return () => window.clearInterval(timer)
  }, [stage, state.stage])

  useEffect(() => {
    return () => {
      if (previewUrl) URL.revokeObjectURL(previewUrl)
    }
  }, [previewUrl])

  const abortRequest = useCallback(() => {
    abortControllerRef.current?.abort()
    abortControllerRef.current = null
  }, [])

  const resetReceipt = useCallback(() => {
    abortRequest()
    savingGuardRef.current = false
    setSelectedImage(null)
    setPreviewUrl(null)
    setSaveError(null)
    setErrorMessage(null)
    setDraft(null)
    setStage('idle')
    setReceiptTax(null)
    setLineItems([])
    if (uploadInputRef.current) uploadInputRef.current.value = ''
  }, [abortRequest, setDraft, setErrorMessage, setStage])

  useEffect(() => () => abortRequest(), [abortRequest])

  useEffect(() => {
    if (!isActive) setIsCameraScannerOpen(false)
  }, [isActive])

  function handleSelectImage(file: File | undefined): boolean {
    if (!file) return false
    setErrorMessage(null)
    setSaveError(null)
    setDraft(null)
    setReceiptTax(null)
    setLineItems([])

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      setSelectedImage(null)
      setPreviewUrl(null)
      setErrorMessage('Format gambar yang didukung: JPG, PNG, dan WebP.')
      setStage('error')
      return false
    }
    if (file.size > 15 * 1024 * 1024) {
      setSelectedImage(null)
      setPreviewUrl(null)
      setErrorMessage('Ukuran gambar maksimal 15 MB.')
      setStage('error')
      return false
    }

    setSelectedImage(file)
    setPreviewUrl(URL.createObjectURL(file))
    setStage('idle')
    return true
  }

  async function handleReadReceipt(image: File | null = selectedImage) {
    if (!image) return
    abortRequest()
    const controller = new AbortController()
    abortControllerRef.current = controller
    setErrorMessage(null)
    setSaveError(null)
    setDraft(null)
    setReceiptTax(null)
    setLineItems([])
    setStage('processing')

    try {
      const result = await parseReceiptImage(image, controller.signal)
      if (controller.signal.aborted) return

      const mapped = mapParsedDraftToSmartInputDraft(
        result.draft,
        wallets,
        categories,
        'receipt',
      )

      setDraft(mapped)
      setReceiptTax(
        typeof result.draft.tax === 'number' && result.draft.tax > 0
          ? result.draft.tax
          : null,
      )
      setLineItems(result.draft.line_items ?? [])
      setStage(isDraftValid(mapped) ? 'draft_ready' : 'needs_review')
    } catch (error) {
      if (controller.signal.aborted) return
      setErrorMessage(
        error instanceof ApiError
          ? error.errors?.image?.[0] ?? error.message
          : 'Gagal membaca struk. Periksa koneksi Anda atau coba unggah gambar yang lebih jelas.',
      )
      setStage('error')
    } finally {
      if (abortControllerRef.current === controller) {
        abortControllerRef.current = null
      }
    }
  }

  function handleUseCameraPhoto(file: File) {
    setIsCameraScannerOpen(false)
    if (handleSelectImage(file)) void handleReadReceipt(file)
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
    const draft = state.draft
    const primaryCategoryId =
      draft?.allocations.length && draft.allocations[0]?.categoryId !== null
        ? draft.allocations[0].categoryId
        : draft?.categoryId
    if (
      savingGuardRef.current ||
      !draft ||
      !isDraftValid(draft) ||
      !draft.type ||
      primaryCategoryId === null ||
      primaryCategoryId === undefined ||
      !draft.walletId
    ) {
      return
    }

    savingGuardRef.current = true
    setSaveError(null)
    setStage('save_pending')

    try {
      await addTransaction({
        walletId: draft.walletId,
        categoryId: primaryCategoryId,
        type: draft.type,
        amount: draft.amount,
        date: draft.date,
        notes: draft.notes.trim() || undefined,
        allocations:
          draft.allocations.length > 0
            ? draft.allocations.map((allocation) => ({
                categoryId: allocation.categoryId as number,
                amount: allocation.amount,
                description: allocation.description.trim() || null,
              }))
            : undefined,
      })

      const selectedCategory = categories.find(
        (category) => category.id === primaryCategoryId,
      )
      const selectedWallet = wallets.find((wallet) => wallet.id === draft.walletId)
      setStage('save_success')
      show({
        message: 'Transaksi berhasil disimpan',
        description: `${selectedCategory?.name ?? 'Transaksi'} • ${formatRupiah(draft.amount)}${selectedWallet ? ` (${selectedWallet.name})` : ''}`,
        type: 'success',
      })
    } catch (error) {
      setSaveError(error instanceof Error ? error.message : 'Transaksi gagal disimpan.')
      setStage('confirming')
    } finally {
      savingGuardRef.current = false
    }
  }

  const currentStage = state.stage === 'idle' ? stage : state.stage
  const isEditingDraft =
    (currentStage === 'draft_ready' || currentStage === 'needs_review') &&
    state.draft !== null
  const isConfirming =
    (currentStage === 'confirming' || currentStage === 'save_pending') &&
    state.draft !== null

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between gap-2">
        <Badge
          variant={
            currentStage === 'processing'
              ? 'brand'
              : currentStage === 'draft_ready' || currentStage === 'confirming'
                ? 'income'
                : currentStage === 'needs_review'
                  ? 'warn'
                  : currentStage === 'error'
                    ? 'danger'
                    : 'neutral'
          }
          dot
        >
          {STAGE_LABEL[currentStage]}
        </Badge>
        <span className="text-xs font-medium text-ink-soft">Gemini</span>
      </div>

      {previewUrl && (
        <figure className="overflow-hidden rounded-[var(--radius-card)] border border-line bg-muted/40">
          <img
            src={previewUrl}
            alt="Pratinjau foto struk yang dipilih"
            className="max-h-64 w-full object-contain"
          />
          <figcaption className="border-t border-line px-3 py-2 text-xs text-ink-soft">
            Foto sementara untuk menyusun draft. Periksa hasil pembacaan sebelum menyimpan.
          </figcaption>
        </figure>
      )}

      {!isEditingDraft && !isConfirming && currentStage !== 'save_success' && (
        <>
          {currentStage === 'processing' ? (
            <div className="space-y-4 rounded-[var(--radius-card)] border border-line bg-card p-5" role="status" aria-live="polite">
              <div className="flex items-center gap-3">
                <Loader2 className="motion-safe:animate-spin motion-reduce:animate-none text-brand-600 dark:text-brand-400" size={20} aria-hidden />
                <div>
                  <p className="text-sm font-semibold text-ink">Gemini sedang membaca struk</p>
                  <p className="text-xs text-ink-soft">Menyusun draft dari merchant, tanggal, total, dan informasi yang terbaca.</p>
                </div>
              </div>
              <ol className="space-y-2">
                {['Mengunggah dan menyiapkan gambar', 'Membaca merchant, tanggal, dan total', 'Menyusun draft untuk diperiksa'].map(
                  (label, index) => {
                    const done = index < processingStep
                    const active = index === processingStep
                    return (
                      <li key={label} className="flex items-center gap-2.5 text-xs">
                        {done ? (
                          <CheckCircle2 size={16} className="shrink-0 text-income-600 dark:text-income-400" aria-hidden />
                        ) : active ? (
                          <Loader2 className="motion-safe:animate-spin motion-reduce:animate-none shrink-0 text-brand-600 dark:text-brand-400" size={16} aria-hidden />
                        ) : (
                          <span className="inline-flex size-4 shrink-0 items-center justify-center rounded-full border border-line text-[10px] text-ink-soft">
                            {index + 1}
                          </span>
                        )}
                        <span className={done || active ? 'text-ink' : 'text-ink-soft'}>{label}</span>
                      </li>
                    )
                  },
                )}
              </ol>
              <Button variant="outline" size="md" fullWidth onClick={resetReceipt}>
                Batalkan
              </Button>
            </div>
          ) : (
            <div className="rounded-[var(--radius-card)] border border-dashed border-line bg-muted/40 p-5 text-center">
              <div className="mx-auto mb-3 flex size-12 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
                <Camera size={24} strokeWidth={1.75} aria-hidden />
              </div>
              <h3 className="text-sm font-semibold text-ink">Pindai Struk dengan Gemini</h3>
              <p className="mt-1 text-xs leading-relaxed text-ink-soft">
                Pastikan nama toko, tanggal, dan total terlihat jelas. Hasilnya berupa draft yang perlu Anda periksa.
              </p>

              <input
                ref={uploadInputRef}
                className="sr-only"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                aria-label="Unggah gambar struk"
                onChange={(event) => {
                  handleSelectImage(event.currentTarget.files?.[0])
                }}
              />
              <div className="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                <Button
                  variant="outline"
                  size="md"
                  onClick={() => setIsCameraScannerOpen(true)}
                  leftIcon={<Camera size={16} aria-hidden />}
                >
                  Ambil Foto
                </Button>
                <Button
                  variant="outline"
                  size="md"
                  onClick={() => uploadInputRef.current?.click()}
                  leftIcon={<ImageUp size={16} aria-hidden />}
                >
                  Unggah Gambar
                </Button>
              </div>

              {selectedImage && (
                <Button
                  variant="primary"
                  size="md"
                  fullWidth
                  className="mt-3"
                  onClick={() => void handleReadReceipt()}
                  leftIcon={<FileText size={16} aria-hidden />}
                >
                  Baca Struk &amp; Susun Draft
                </Button>
              )}
              <p className="mt-3 inline-flex items-center justify-center gap-1.5 text-xs text-ink-soft">
                <Info size={13} aria-hidden />
                <span>Foto dikirim sementara ke Gemini untuk dibaca, tidak disimpan sebagai transaksi.</span>
              </p>
            </div>
          )}

          {currentStage === 'error' && state.errorMessage && (
            <div className="space-y-3 rounded-[var(--radius-control)] border border-danger-500/40 bg-danger-100/50 p-3.5 dark:bg-danger-500/10" role="alert">
              <p className="flex items-start gap-2 text-xs text-ink">
                <AlertCircle size={16} className="mt-0.5 shrink-0 text-danger-700 dark:text-danger-500" aria-hidden />
                <span>{state.errorMessage}</span>
              </p>
              {selectedImage && (
                <Button variant="outline" size="md" fullWidth onClick={() => void handleReadReceipt()}>
                  Coba Baca Lagi
                </Button>
              )}
            </div>
          )}

          <div className="rounded-[var(--radius-card)] border border-line bg-card p-4">
            <p className="text-xs font-semibold uppercase tracking-wide text-ink-soft">Cara kerja</p>
            <ul className="mt-2.5 space-y-2 text-xs text-ink-soft">
              <li className="flex items-start gap-2">
                <FileText size={14} className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400" aria-hidden />
                <span>Gemini membaca merchant, tanggal, dan total yang terlihat pada gambar.</span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2 size={14} className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400" aria-hidden />
                <span>Transaksi hanya dibuat setelah Anda memeriksa dan mengonfirmasi draft.</span>
              </li>
            </ul>
          </div>
          <Button variant="primary" size="md" fullWidth onClick={onFallbackManual}>
            Catat Manual Sekarang
          </Button>
        </>
      )}

      {isEditingDraft && state.draft && (
        <VoiceDraftForm
          transcript={summaryForDraft(state.draft)}
          inputSummaryLabel="Hasil Pembacaan Struk"
          retryLabel="Baca Ulang"
          draft={state.draft}
          wallets={wallets}
          categories={categories}
          enableSplit
          itemSuggestions={lineItems}
          taxAmount={receiptTax}
          onChangeDraft={handleDraftUpdate}
          onContinueConfirm={() => {
            setSaveError(null)
            setStage('confirming')
          }}
          onRecordAgain={() => void handleReadReceipt()}
          onCancel={resetReceipt}
        />
      )}

      {isConfirming && state.draft && (
        <VoiceConfirmationView
          draft={state.draft}
          wallets={wallets}
          categories={categories}
          isSaving={currentStage === 'save_pending'}
          saveError={saveError}
          onConfirmSave={() => void handleConfirmSave()}
          onEditDraft={() => setStage(isDraftValid(state.draft!) ? 'draft_ready' : 'needs_review')}
          onRecordAgain={() => void handleReadReceipt()}
          retryLabel="Baca Ulang"
          onCancel={resetReceipt}
        />
      )}

      {currentStage === 'save_success' && (
        <div className="space-y-4 rounded-[var(--radius-card)] border border-line bg-card p-5 text-center" role="status">
          <CheckCircle2 size={28} className="mx-auto text-income-600 dark:text-income-400" aria-hidden />
          <p className="text-sm font-semibold text-ink">Transaksi berhasil disimpan</p>
          <Button variant="primary" size="md" fullWidth onClick={resetReceipt}>
            Pindai Struk Lain
          </Button>
        </div>
      )}
      {isCameraScannerOpen && (
        <InAppReceiptCamera
          onClose={() => setIsCameraScannerOpen(false)}
          onUsePhoto={handleUseCameraPhoto}
          onUpload={() => {
            setIsCameraScannerOpen(false)
            uploadInputRef.current?.click()
          }}
        />
      )}
    </div>
  )
}
