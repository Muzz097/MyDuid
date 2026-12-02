import {
  AlertCircle,
  ArrowDownLeft,
  ArrowUpRight,
  Check,
  Mic,
  Pencil,
  ReceiptText,
  RotateCcw,
  Sparkles,
  Wallet as WalletIconLucide,
} from 'lucide-react'
import { useEffect, useId, useMemo, useRef } from 'react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Input } from '@/components/ui/Input'
import { MoneyInput } from '@/components/ui/MoneyInput'
import { CategoryPickerField } from '@/features/transactions/CategoryPickerField'
import {
  SplitAllocationEditor,
  type SplitSuggestion,
} from '@/features/transactions/SplitAllocationEditor'
import type {
  SmartInputDraft,
  SmartInputValueSource,
} from '@/features/smart-input/types'
import {
  isDraftValid,
  validateSmartInputDraft,
} from '@/features/smart-input/voiceDraftMapper'
import { cn } from '@/lib/cn'
import { todayJakarta } from '@/lib/date'
import { formatRupiah } from '@/lib/money'
import type { Category, TransactionType, Wallet } from '@/types'

type VoiceDraftFormProps = {
  transcript: string
  inputSummaryLabel?: string
  retryLabel?: string
  draft: SmartInputDraft
  wallets: Wallet[]
  categories: Category[]
  onChangeDraft: (updater: (prev: SmartInputDraft) => SmartInputDraft) => void
  onContinueConfirm: () => void
  onRecordAgain: () => void
  onCancel: () => void
  enableSplit?: boolean
  itemSuggestions?: SplitSuggestion[]
  taxAmount?: number | null
}

function FieldSourceBadge({
  source,
  confidence,
  requiredMissing = false,
}: {
  source: SmartInputValueSource
  confidence: number
  requiredMissing?: boolean
}) {
  if (requiredMissing || source === 'missing' || (source !== 'user' && confidence < 0.75)) {
    return (
      <Badge variant="warn" size="sm">
        <AlertCircle size={11} strokeWidth={2} aria-hidden />
        <span>Perlu Diperiksa</span>
      </Badge>
    )
  }
  if (source === 'ai_suggestion') {
    return (
      <Badge variant="brand" size="sm">
        <Sparkles size={11} strokeWidth={2} aria-hidden />
        <span>Saran i-AI</span>
      </Badge>
    )
  }
  if (source === 'receipt') {
    return (
      <Badge variant="info" size="sm">
        <ReceiptText size={11} strokeWidth={2} aria-hidden />
        <span>Dari Struk</span>
      </Badge>
    )
  }
  if (source === 'voice') {
    return (
      <Badge variant="info" size="sm">
        <Mic size={11} strokeWidth={2} aria-hidden />
        <span>Dari Ucapan</span>
      </Badge>
    )
  }
  return (
    <Badge variant="neutral" size="sm">
      <Pencil size={11} strokeWidth={2} aria-hidden />
      <span>Diedit</span>
    </Badge>
  )
}

export function VoiceDraftForm({
  transcript,
  inputSummaryLabel = 'Transkrip Ucapan Anda',
  retryLabel = 'Rekam Ulang',
  draft,
  wallets,
  categories,
  onChangeDraft,
  onContinueConfirm,
  onRecordAgain,
  onCancel,
  enableSplit = false,
  itemSuggestions = [],
  taxAmount = null,
}: VoiceDraftFormProps) {
  const dateInputId = useId()
  const typeGroupRef = useRef<HTMLDivElement>(null)
  const amountInputRef = useRef<HTMLInputElement>(null)
  const dateInputRef = useRef<HTMLInputElement>(null)
  const walletSectionRef = useRef<HTMLDivElement>(null)

  const activeWallets = useMemo(
    () => wallets.filter((w) => w.isActive !== false),
    [wallets],
  )

  const errors = useMemo(() => validateSmartInputDraft(draft), [draft])
  const canContinue = isDraftValid(draft)

  // Focus the first field that needs review on initial mount
  useEffect(() => {
    if (draft.type === null) {
      typeGroupRef.current?.focus()
      return
    }
    if (draft.amount <= 0) {
      amountInputRef.current?.focus()
      return
    }
    if (!draft.date) {
      dateInputRef.current?.focus()
      return
    }
    if (draft.walletId === null) {
      walletSectionRef.current?.focus()
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  function handleTypeChange(nextType: TransactionType) {
    onChangeDraft((prev) => {
      const validCat = categories.some(
        (c) =>
          c.id === prev.categoryId &&
          c.type === nextType &&
          c.isActive !== false,
      )
      return {
        ...prev,
        type: nextType,
        categoryId: validCat ? prev.categoryId : null,
        sources: {
          ...prev.sources,
          type: 'user',
          categoryId: validCat ? prev.sources.categoryId : 'missing',
        },
        confidence: {
          ...prev.confidence,
          type: 1,
          categoryId: validCat ? prev.confidence.categoryId : 0,
        },
      }
    })
  }

  function handleSelectWallet(walletId: number) {
    onChangeDraft((prev) => ({
      ...prev,
      walletId,
      sources: { ...prev.sources, walletId: 'user' },
      confidence: { ...prev.confidence, walletId: 1 },
    }))
  }

  return (
    <div className="space-y-4">
      {/* Original Transcript */}
      <div className="rounded-[var(--radius-card)] border border-line bg-muted/40 p-3.5">
        <p className="text-[11px] font-bold uppercase tracking-wide text-ink-soft">
          {inputSummaryLabel}
        </p>
        <p className="mt-1 text-xs leading-relaxed text-ink">
          “{transcript}”
        </p>
        {taxAmount !== null && taxAmount > 0 && (
          <p className="mt-2 text-xs text-ink-soft">
            Pajak terbaca dari struk: <span className="font-semibold tabular-nums text-ink">{formatRupiah(taxAmount)}</span>
          </p>
        )}
      </div>

      {/* Missing / Clarification Prompt */}
      {!canContinue && (
        <div
          role="status"
          className="flex items-start gap-2.5 rounded-[var(--radius-control)] border border-warn-500/40 bg-warn-100/50 px-3.5 py-2.5 dark:bg-warn-500/10"
        >
          <AlertCircle
            size={16}
            strokeWidth={2}
            className="mt-0.5 shrink-0 text-warn-700 dark:text-warn-500"
            aria-hidden
          />
          <p className="text-xs leading-relaxed text-ink">
            {draft.walletId === null
              ? 'Transaksi ini menggunakan dompet yang mana? Silakan pilih dompet dan lengkapi bidang yang ditandai.'
              : draft.clarificationQuestion ??
                'Beberapa informasi masih perlu diperiksa atau dilengkapi sebelum disimpan.'}
          </p>
        </div>
      )}

      {/* 1. Jenis Transaksi */}
      <div
        ref={typeGroupRef}
        tabIndex={-1}
        className="space-y-1.5 outline-none"
      >
        <div className="flex items-center justify-between gap-2">
          <span className="text-sm font-medium text-ink">Jenis Transaksi</span>
          <FieldSourceBadge
            source={draft.sources.type}
            confidence={draft.confidence.type}
            requiredMissing={draft.type === null}
          />
        </div>
        <div
          role="group"
          aria-label="Jenis transaksi"
          className="grid grid-cols-2 gap-1.5 rounded-[var(--radius-control)] border border-line bg-muted/60 p-1"
        >
          <button
            type="button"
            aria-pressed={draft.type === 'expense'}
            onClick={() => handleTypeChange('expense')}
            className={cn(
              'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[calc(var(--radius-control)-4px)] px-3 text-sm font-semibold transition duration-150 motion-reduce:transition-none',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              draft.type === 'expense'
                ? 'bg-expense-500 text-white shadow-xs'
                : 'text-ink-soft hover:text-ink',
            )}
          >
            <ArrowUpRight size={16} strokeWidth={2} aria-hidden />
            <span>Pengeluaran</span>
          </button>
          <button
            type="button"
            aria-pressed={draft.type === 'income'}
            onClick={() => handleTypeChange('income')}
            className={cn(
              'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[calc(var(--radius-control)-4px)] px-3 text-sm font-semibold transition duration-150 motion-reduce:transition-none',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
              draft.type === 'income'
                ? 'bg-income-500 text-white shadow-xs'
                : 'text-ink-soft hover:text-ink',
            )}
          >
            <ArrowDownLeft size={16} strokeWidth={2} aria-hidden />
            <span>Pemasukan</span>
          </button>
        </div>
        {errors.type && (
          <p className="text-xs text-danger-500">{errors.type}</p>
        )}
      </div>

      {/* 2. Nominal Rupiah */}
      <div className="space-y-1.5">
        <div className="flex items-center justify-between gap-2">
          <span className="text-sm font-medium text-ink">Nominal</span>
          <FieldSourceBadge
            source={draft.sources.amount}
            confidence={draft.confidence.amount}
            requiredMissing={draft.amount <= 0}
          />
        </div>
        <MoneyInput
          ref={amountInputRef}
          aria-label="Nominal transaksi"
          placeholder="0"
          value={draft.amount}
          error={errors.amount}
          onChange={(nextAmount) =>
            onChangeDraft((prev) => ({
              ...prev,
              amount: nextAmount,
              sources: { ...prev.sources, amount: 'user' },
              confidence: { ...prev.confidence, amount: 1 },
            }))
          }
        />
      </div>

      {/* 3. Merchant / Deskripsi */}
      <div className="space-y-1.5">
        <div className="flex items-center justify-between gap-2">
          <span className="text-sm font-medium text-ink">
            Merchant / Deskripsi
          </span>
          <FieldSourceBadge
            source={draft.sources.notes}
            confidence={draft.confidence.notes}
          />
        </div>
        <Input
          aria-label="Merchant atau deskripsi"
          placeholder="Contoh: Kopi Kenangan"
          maxLength={255}
          value={draft.notes}
          onChange={(e) =>
            onChangeDraft((prev) => ({
              ...prev,
              notes: e.target.value,
              sources: { ...prev.sources, notes: 'user' },
              confidence: { ...prev.confidence, notes: 1 },
            }))
          }
        />
      </div>

      {/* 4. Tanggal Transaksi */}
      <div className="space-y-1.5">
        <div className="flex items-center justify-between gap-2">
          <label htmlFor={dateInputId} className="text-sm font-medium text-ink">
            Tanggal Transaksi
          </label>
          <FieldSourceBadge
            source={draft.sources.date}
            confidence={draft.confidence.date}
            requiredMissing={!draft.date}
          />
        </div>
        <div className="flex items-center gap-2">
          <input
            ref={dateInputRef}
            id={dateInputId}
            type="date"
            value={draft.date}
            aria-invalid={errors.date ? true : undefined}
            onChange={(e) =>
              onChangeDraft((prev) => ({
                ...prev,
                date: e.target.value,
                sources: { ...prev.sources, date: 'user' },
                confidence: { ...prev.confidence, date: 1 },
              }))
            }
            className={cn(
              'min-h-11 min-w-0 flex-1 rounded-[var(--radius-control)] border border-line bg-card px-3 text-sm text-ink outline-none transition-shadow',
              'focus:ring-2 focus:ring-brand-400',
              errors.date && 'border-danger-500 focus:ring-danger-500',
            )}
          />
          {!draft.date && (
            <Button
              type="button"
              variant="outline"
              size="md"
              onClick={() =>
                onChangeDraft((prev) => ({
                  ...prev,
                  date: todayJakarta(),
                  sources: { ...prev.sources, date: 'user' },
                  confidence: { ...prev.confidence, date: 1 },
                }))
              }
            >
              Hari Ini
            </Button>
          )}
        </div>
        {errors.date && (
          <p className="text-xs text-danger-500">{errors.date}</p>
        )}
      </div>

      {/* 5. Kategori */}
      <div className="space-y-1.5">
        <div className="flex items-center justify-between gap-2">
          <span className="text-sm font-medium text-ink">Kategori</span>
          <FieldSourceBadge
            source={draft.sources.categoryId}
            confidence={draft.confidence.categoryId}
            requiredMissing={draft.categoryId === null && draft.allocations.length === 0}
          />
        </div>
        {draft.type ? (
          <CategoryPickerField
            label={draft.allocations.length > 0 ? 'Kategori utama (opsional)' : ''}
            type={draft.type}
            categories={categories}
            value={draft.categoryId}
            error={draft.allocations.length === 0 ? errors.categoryId : undefined}
            onChange={(nextCategoryId) =>
              onChangeDraft((prev) => ({
                ...prev,
                categoryId: nextCategoryId,
                sources: { ...prev.sources, categoryId: 'user' },
                confidence: { ...prev.confidence, categoryId: 1 },
              }))
            }
          />
        ) : (
          <p className="rounded-[var(--radius-control)] border border-dashed border-line bg-muted/30 px-3 py-3 text-xs text-ink-soft">
            Pilih jenis transaksi terlebih dahulu untuk memilih kategori.
          </p>
        )}
      </div>

      {/* 5b. Split allocation (optional) */}
      {enableSplit && (
        <div className="space-y-1.5">
          <SplitAllocationEditor
            total={draft.amount}
            type={draft.type ?? 'expense'}
            categories={categories}
            allocations={draft.allocations}
            suggestions={itemSuggestions}
            onChange={(allocations) =>
              onChangeDraft((prev) => ({
                ...prev,
                allocations,
                categoryId:
                  allocations.length > 0
                    ? (allocations[0].categoryId ?? prev.categoryId)
                    : prev.categoryId,
              }))
            }
          />
          {errors.allocations && (
            <p className="text-xs text-danger-500">{errors.allocations}</p>
          )}
        </div>
      )}

      {/* 6. Dompet */}
      <div
        ref={walletSectionRef}
        tabIndex={-1}
        className="space-y-2 outline-none"
      >
        <div className="flex items-center justify-between gap-2">
          <span className="text-sm font-medium text-ink">Dompet</span>
          <FieldSourceBadge
            source={draft.sources.walletId}
            confidence={draft.confidence.walletId}
            requiredMissing={draft.walletId === null}
          />
        </div>

        {draft.walletId === null && (
          <div className="rounded-[var(--radius-control)] border border-warn-500/40 bg-warn-100/40 p-3 dark:bg-warn-500/10">
            <p className="text-xs font-semibold text-ink">
              Transaksi ini menggunakan dompet yang mana?
            </p>
            {draft.walletSuggestion && (
              <div className="mt-2">
                <button
                  type="button"
                  onClick={() => handleSelectWallet(draft.walletSuggestion!.id)}
                  className="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-brand-300 bg-card px-3 py-1 text-xs font-semibold text-brand-700 transition hover:bg-brand-500/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 dark:text-brand-300"
                >
                  <Sparkles size={12} strokeWidth={2} aria-hidden />
                  <span>Saran i-AI: Pakai {draft.walletSuggestion.name}</span>
                </button>
              </div>
            )}
          </div>
        )}

        {activeWallets.length === 0 ? (
          <p className="rounded-[var(--radius-control)] border border-dashed border-line bg-muted/30 px-3 py-3 text-xs text-ink-soft">
            Belum ada dompet aktif. Tambahkan dompet terlebih dahulu sebelum menyimpan transaksi.
          </p>
        ) : (
          <div
            role="radiogroup"
            aria-label="Pilih dompet"
            className="grid grid-cols-1 gap-2 sm:grid-cols-2"
          >
            {activeWallets.map((wallet) => {
              const selected = draft.walletId === wallet.id
              return (
                <button
                  key={wallet.id}
                  type="button"
                  role="radio"
                  aria-checked={selected}
                  onClick={() => handleSelectWallet(wallet.id)}
                  className={cn(
                    'flex min-h-12 items-center justify-between gap-2 rounded-[var(--radius-control)] border px-3 py-2 text-left transition duration-150 motion-reduce:transition-none',
                    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
                    selected
                      ? 'border-brand-500 bg-brand-500/10 text-ink'
                      : 'border-line bg-card text-ink hover:bg-muted/50',
                  )}
                >
                  <div className="flex min-w-0 items-center gap-2">
                    <WalletIconLucide
                      size={16}
                      strokeWidth={1.85}
                      className={cn(
                        'shrink-0',
                        selected
                          ? 'text-brand-600 dark:text-brand-400'
                          : 'text-ink-soft',
                      )}
                      aria-hidden
                    />
                    <div className="min-w-0">
                      <p className="truncate text-xs font-semibold text-ink">
                        {wallet.name}
                      </p>
                      <p className="truncate text-[11px] tabular-nums text-ink-soft">
                        {formatRupiah(wallet.balance)}
                      </p>
                    </div>
                  </div>
                  {selected && (
                    <Check
                      size={16}
                      strokeWidth={2.5}
                      className="shrink-0 text-brand-600 dark:text-brand-400"
                      aria-hidden
                    />
                  )}
                </button>
              )
            })}
          </div>
        )}
      </div>

      {/* Actions */}
      <div className="space-y-2 border-t border-line pt-4">
        <Button
          type="button"
          variant="primary"
          size="lg"
          fullWidth
          disabled={!canContinue}
          onClick={onContinueConfirm}
        >
          Periksa Ringkasan & Konfirmasi
        </Button>
        <div className="grid grid-cols-2 gap-2">
          <Button
            type="button"
            variant="outline"
            size="md"
            fullWidth
            onClick={onRecordAgain}
            leftIcon={<RotateCcw size={15} strokeWidth={1.85} aria-hidden />}
          >
            {retryLabel}
          </Button>
          <Button
            type="button"
            variant="ghost"
            size="md"
            fullWidth
            onClick={onCancel}
          >
            Batalkan
          </Button>
        </div>
      </div>
    </div>
  )
}
