import { AlertCircle, CheckCircle2, Pencil, RotateCcw } from 'lucide-react'
import { Button } from '@/components/ui/Button'
import type { SmartInputDraft } from '@/features/smart-input/types'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'
import type { Category, Wallet } from '@/types'

type VoiceConfirmationViewProps = {
  draft: SmartInputDraft
  wallets: Wallet[]
  categories: Category[]
  isSaving: boolean
  saveError: string | null
  onConfirmSave: () => void
  onEditDraft: () => void
  onRecordAgain: () => void
  retryLabel?: string
  onCancel: () => void
}

function formatReadableDate(iso: string): string {
  const date = new Date(`${iso}T12:00:00+07:00`)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleDateString('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

export function VoiceConfirmationView({
  draft,
  wallets,
  categories,
  isSaving,
  saveError,
  onConfirmSave,
  onEditDraft,
  onRecordAgain,
  retryLabel = 'Rekam Ulang',
  onCancel,
}: VoiceConfirmationViewProps) {
  const selectedCategory = categories.find((c) => c.id === draft.categoryId)
  const selectedWallet = wallets.find((w) => w.id === draft.walletId)
  const isIncome = draft.type === 'income'

  return (
    <div className="space-y-4">
      <div className="rounded-[var(--radius-card)] border border-line bg-card p-4">
        <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-ink-soft">
          <CheckCircle2
            size={15}
            strokeWidth={2}
            className="text-brand-600 dark:text-brand-400"
            aria-hidden
          />
          <span>Ringkasan Transaksi</span>
        </div>

        <div className="mt-3 border-b border-line pb-3">
          <p className="text-xs text-ink-soft">
            {isIncome ? 'Pemasukan' : 'Pengeluaran'}
          </p>
          <p
            className={cn(
              'mt-0.5 text-2xl font-bold tabular-nums',
              isIncome
                ? 'text-income-600 dark:text-income-400'
                : 'text-expense-600 dark:text-expense-400',
            )}
          >
            {formatRupiah(draft.amount)}
          </p>
        </div>

        <dl className="mt-3 space-y-2.5 text-xs">
          <div className="flex items-start justify-between gap-4">
            <dt className="text-ink-soft">Merchant / Deskripsi</dt>
            <dd className="text-right font-medium text-ink">
              {draft.notes.trim() || '—'}
            </dd>
          </div>
          <div className="flex items-start justify-between gap-4">
            <dt className="text-ink-soft">Tanggal</dt>
            <dd className="text-right font-medium text-ink">
              {formatReadableDate(draft.date)}
            </dd>
          </div>
          <div className="flex items-start justify-between gap-4">
            <dt className="text-ink-soft">Kategori</dt>
            <dd className="text-right font-medium text-ink">
              {draft.allocations.length > 0
                ? `Dibagi ke ${draft.allocations.length} kategori`
                : selectedCategory?.name ?? '—'}
            </dd>
          </div>
          <div className="flex items-start justify-between gap-4">
            <dt className="text-ink-soft">Dompet</dt>
            <dd className="text-right font-medium text-ink">
              {selectedWallet?.name ?? '—'}
            </dd>
          </div>
        </dl>

        {draft.allocations.length > 0 && (
          <div className="mt-3 space-y-2 rounded-[var(--radius-control)] border border-line/70 bg-muted/25 p-3">
            <p className="text-xs font-semibold text-ink">Rincian alokasi</p>
            <ul className="space-y-1.5">
              {draft.allocations.map((allocation, index) => {
                const category = categories.find(
                  (item) => item.id === allocation.categoryId,
                )
                return (
                  <li
                    key={index}
                    className="flex items-start justify-between gap-3 text-xs"
                  >
                    <span className="min-w-0">
                      <span className="font-medium text-ink">
                        {category?.name ?? 'Kategori belum dipilih'}
                      </span>
                      {allocation.description.trim() && (
                        <span className="block text-ink-soft">
                          {allocation.description.trim()}
                        </span>
                      )}
                    </span>
                    <span className="shrink-0 font-semibold tabular-nums text-ink">
                      {formatRupiah(allocation.amount)}
                    </span>
                  </li>
                )
              })}
            </ul>
          </div>
        )}
      </div>

      {saveError && (
        <div
          role="alert"
          className="flex items-start gap-2.5 rounded-[var(--radius-control)] border border-danger-500/40 bg-danger-100/50 p-3.5 dark:bg-danger-500/10"
        >
          <AlertCircle
            size={17}
            strokeWidth={2}
            className="mt-0.5 shrink-0 text-danger-700 dark:text-danger-500"
            aria-hidden
          />
          <div className="space-y-0.5">
            <p className="text-xs font-semibold text-ink">
              Transaksi gagal disimpan
            </p>
            <p className="text-xs text-ink-soft">{saveError}</p>
          </div>
        </div>
      )}

      <div className="space-y-2 pt-1">
        <Button
          type="button"
          variant="primary"
          size="lg"
          fullWidth
          loading={isSaving}
          disabled={isSaving}
          onClick={onConfirmSave}
        >
          Konfirmasi &amp; Simpan
        </Button>

        <div className="grid grid-cols-2 gap-2">
          <Button
            type="button"
            variant="outline"
            size="md"
            fullWidth
            disabled={isSaving}
            onClick={onEditDraft}
            leftIcon={<Pencil size={15} strokeWidth={1.85} aria-hidden />}
          >
            Edit Draft
          </Button>
          <Button
            type="button"
            variant="outline"
            size="md"
            fullWidth
            disabled={isSaving}
            onClick={onRecordAgain}
            leftIcon={<RotateCcw size={15} strokeWidth={1.85} aria-hidden />}
          >
            {retryLabel}
          </Button>
        </div>

        <Button
          type="button"
          variant="ghost"
          size="md"
          fullWidth
          disabled={isSaving}
          onClick={onCancel}
        >
          Batalkan
        </Button>
      </div>
    </div>
  )
}
