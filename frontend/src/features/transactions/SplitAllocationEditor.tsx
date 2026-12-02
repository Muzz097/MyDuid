import {
  AlertTriangle,
  CheckCircle2,
  Plus,
  Sparkles,
  Split,
  Trash2,
} from 'lucide-react'
import { useId } from 'react'
import { Button } from '@/components/ui/Button'
import { MoneyInput } from '@/components/ui/MoneyInput'
import { CategoryPickerField } from '@/features/transactions/CategoryPickerField'
import type { SmartInputAllocation } from '@/features/smart-input/types'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'
import type { Category, TransactionType } from '@/types'

export type SplitSuggestion = {
  description: string
  amount: number
  confidence: number
}

type SplitAllocationEditorProps = {
  total: number
  type: TransactionType
  categories: Category[]
  allocations: SmartInputAllocation[]
  onChange: (allocations: SmartInputAllocation[]) => void
  disabled?: boolean
  suggestions?: SplitSuggestion[]
  className?: string
}

export function createEmptyAllocation(): SmartInputAllocation {
  return { categoryId: null, amount: 0, description: '' }
}

export function allocationsFromSuggestions(
  suggestions: SplitSuggestion[],
): SmartInputAllocation[] {
  return suggestions.map((suggestion) => ({
    categoryId: null,
    amount: suggestion.amount,
    description: suggestion.description,
  }))
}

export function SplitAllocationEditor({
  total,
  type,
  categories,
  allocations,
  onChange,
  disabled = false,
  suggestions = [],
  className,
}: SplitAllocationEditorProps) {
  const hintId = useId()
  const allocated = allocations.reduce((sum, allocation) => sum + allocation.amount, 0)
  const difference = total - allocated
  const balanced = total > 0 && difference === 0 && allocations.length >= 2
  const hasInvalidRows = allocations.some(
    (allocation) =>
      allocation.categoryId === null ||
      !Number.isInteger(allocation.amount) ||
      allocation.amount <= 0,
  )

  function updateRow(index: number, patch: Partial<SmartInputAllocation>) {
    onChange(
      allocations.map((allocation, rowIndex) =>
        rowIndex === index ? { ...allocation, ...patch } : allocation,
      ),
    )
  }

  function addRow() {
    if (allocations.length >= 20) return
    onChange([...allocations, createEmptyAllocation()])
  }

  function removeRow(index: number) {
    onChange(allocations.filter((_, rowIndex) => rowIndex !== index))
  }

  function useSuggestions() {
    onChange(allocationsFromSuggestions(suggestions))
  }

  return (
    <section
      className={cn(
        'space-y-3 rounded-[var(--radius-card)] border border-line bg-card p-4',
        className,
      )}
      aria-labelledby={hintId}
    >
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-start gap-2.5">
          <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-500/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
            <Split size={18} strokeWidth={1.85} aria-hidden />
          </span>
          <div>
            <h3 id={hintId} className="text-sm font-semibold text-ink">
              Bagi ke beberapa kategori
            </h3>
            <p className="text-xs text-ink-soft">
              Opsional. Total alokasi harus sama dengan nominal transaksi. Arus kas tetap dihitung satu kali.
            </p>
          </div>
        </div>
      </div>

      <dl className="grid grid-cols-3 gap-2 rounded-[var(--radius-control)] border border-line bg-muted/35 p-3 text-center">
        <div>
          <dt className="text-[11px] font-medium uppercase tracking-wide text-ink-soft">
            Total
          </dt>
          <dd className="mt-0.5 text-sm font-semibold tabular-nums text-ink">
            {formatRupiah(total)}
          </dd>
        </div>
        <div>
          <dt className="text-[11px] font-medium uppercase tracking-wide text-ink-soft">
            Teralokasi
          </dt>
          <dd className="mt-0.5 text-sm font-semibold tabular-nums text-ink">
            {formatRupiah(allocated)}
          </dd>
        </div>
        <div>
          <dt className="text-[11px] font-medium uppercase tracking-wide text-ink-soft">
            {difference < 0 ? 'Kelebihan' : 'Sisa'}
          </dt>
          <dd
            className={cn(
              'mt-0.5 text-sm font-semibold tabular-nums',
              difference === 0
                ? 'text-income-600 dark:text-income-400'
                : 'text-warn-700 dark:text-warn-500',
            )}
          >
            {formatRupiah(Math.abs(difference))}
          </dd>
        </div>
      </dl>

      {suggestions.length > 0 && (
        <div className="rounded-[var(--radius-control)] border border-dashed border-line bg-muted/25 p-3">
          <div className="flex items-start justify-between gap-2">
            <p className="flex items-center gap-1.5 text-xs font-semibold text-ink">
              <Sparkles size={13} strokeWidth={2} aria-hidden />
              Usulan rincian item dari struk
            </p>
            <Button
              type="button"
              variant="ghost"
              size="md"
              disabled={disabled}
              onClick={useSuggestions}
            >
              Gunakan usulan
            </Button>
          </div>
          <ul className="mt-2 space-y-1 text-xs text-ink-soft">
            {suggestions.map((suggestion, index) => (
              <li key={`${suggestion.description}-${index}`} className="flex justify-between gap-3">
                <span className="min-w-0 truncate">{suggestion.description}</span>
                <span className="shrink-0 tabular-nums">{formatRupiah(suggestion.amount)}</span>
              </li>
            ))}
          </ul>
          <p className="mt-2 text-[11px] text-ink-soft">
            Hasil pembacaan item belum tentu benar. Periksa kategori dan nominal setiap baris.
          </p>
        </div>
      )}

      {allocations.length === 0 ? (
        <p className="rounded-[var(--radius-control)] border border-dashed border-line bg-muted/25 px-3 py-3 text-xs text-ink-soft">
          Belum ada rincian. Tambahkan minimal dua kategori untuk membagi transaksi.
        </p>
      ) : (
        <ul className="space-y-3">
          {allocations.map((allocation, index) => (
            <li
              key={index}
              className="space-y-2 rounded-[var(--radius-control)] border border-line/80 bg-muted/20 p-3"
            >
              <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-semibold text-ink-soft">
                  Alokasi {index + 1}
                </span>
                <button
                  type="button"
                  disabled={disabled}
                  onClick={() => removeRow(index)}
                  aria-label={`Hapus alokasi ${index + 1}`}
                  className="inline-flex size-9 items-center justify-center rounded-full text-danger-500 transition hover:bg-danger-100/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-danger-500 disabled:opacity-50 dark:hover:bg-danger-950/40"
                >
                  <Trash2 size={15} strokeWidth={1.9} aria-hidden />
                </button>
              </div>

              <CategoryPickerField
                label="Kategori"
                type={type}
                categories={categories}
                value={allocation.categoryId}
                disabled={disabled}
                onChange={(categoryId) => updateRow(index, { categoryId })}
              />

              <MoneyInput
                label="Nominal alokasi"
                value={allocation.amount}
                disabled={disabled}
                onChange={(amount) => updateRow(index, { amount })}
              />

              <div className="flex flex-col gap-1.5">
                <label
                  htmlFor={`${hintId}-description-${index}`}
                  className="text-sm font-medium text-ink"
                >
                  Deskripsi (opsional)
                </label>
                <input
                  id={`${hintId}-description-${index}`}
                  type="text"
                  maxLength={255}
                  value={allocation.description}
                  disabled={disabled}
                  placeholder="Contoh: Makanan"
                  onChange={(event) =>
                    updateRow(index, { description: event.target.value })
                  }
                  className="min-h-11 rounded-[var(--radius-control)] border border-line bg-card px-3 text-sm text-ink outline-none transition-shadow focus:ring-2 focus:ring-brand-400"
                />
              </div>
            </li>
          ))}
        </ul>
      )}

      <Button
        type="button"
        variant="outline"
        size="md"
        fullWidth
        disabled={disabled || allocations.length >= 20}
        onClick={addRow}
        leftIcon={<Plus size={15} strokeWidth={1.9} aria-hidden />}
      >
        Tambah alokasi
      </Button>

      {allocations.length > 0 && (
        <div
          role="status"
          aria-live="polite"
          className={cn(
            'flex items-start gap-2 rounded-[var(--radius-control)] border px-3 py-2.5 text-xs',
            balanced
              ? 'border-income-500/40 bg-income-50/60 text-income-700 dark:bg-income-950/30 dark:text-income-400'
              : 'border-warn-500/40 bg-warn-100/50 text-warn-700 dark:bg-warn-500/10 dark:text-warn-500',
          )}
        >
          {balanced ? (
            <CheckCircle2 size={15} strokeWidth={2} className="mt-0.5 shrink-0" aria-hidden />
          ) : (
            <AlertTriangle size={15} strokeWidth={2} className="mt-0.5 shrink-0" aria-hidden />
          )}
          <span>
            {balanced
              ? 'Alokasi sudah seimbang dengan nominal transaksi.'
              : hasInvalidRows
                ? 'Lengkapi kategori dan nominal setiap alokasi.'
                : difference > 0
                  ? `Masih ada ${formatRupiah(difference)} yang belum dialokasikan.`
                  : `Total alokasi melebihi nominal transaksi sebesar ${formatRupiah(Math.abs(difference))}.`}
          </span>
        </div>
      )}
    </section>
  )
}
