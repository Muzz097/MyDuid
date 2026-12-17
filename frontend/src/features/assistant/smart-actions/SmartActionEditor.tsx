import { useId, useState, type FormEvent } from 'react'
import { AlertCircle } from 'lucide-react'
import { Button } from '@/components/ui/Button'
import { Input } from '@/components/ui/Input'
import { MoneyInput } from '@/components/ui/MoneyInput'
import { Sheet } from '@/components/ui/Sheet'
import type { SmartActionDraftResource } from '@/features/assistant/apiTypes'
import { updateSmartActionDraft } from '@/features/assistant/smartActionApi'
import {
  MONTH_OPTIONS,
  readNumber,
  readString,
} from '@/features/assistant/smart-actions/smartActionFormatters'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/cn'
import { formatRupiah } from '@/lib/money'
import { useStore } from '@/lib/store'
import { todayJakarta } from '@/lib/date'

type SmartActionEditorProps = {
  open: boolean
  draft: SmartActionDraftResource
  onClose: () => void
  onUpdated: (updated: SmartActionDraftResource) => void
  onConflict?: (draft: SmartActionDraftResource | null, message: string) => void
}

const SELECT_CLASS =
  'min-h-12 w-full rounded-[var(--radius-control)] border border-line bg-card px-3.5 py-2.5 text-sm text-ink outline-none transition-shadow focus-visible:ring-2 focus-visible:ring-brand-400'

function editorTitle(draft: SmartActionDraftResource): string {
  switch (draft.action_type) {
    case 'create_transaction':
      return 'Ubah Draft Transaksi'
    case 'create_budget':
      return 'Ubah Draft Anggaran'
    case 'update_budget':
      return 'Ubah Batas Anggaran'
    case 'create_wallet_goal':
      return 'Ubah Draft Goal Tabungan'
    case 'update_wallet_goal':
      return 'Ubah Target Goal Tabungan'
  }
}

export function SmartActionEditor({
  open,
  draft,
  onClose,
  onUpdated,
  onConflict,
}: SmartActionEditorProps) {
  return (
    <Sheet open={open} onClose={onClose} title={editorTitle(draft)}>
      {open ? (
        <SmartActionEditorForm
          key={`${draft.id}-${draft.updated_at ?? 'init'}`}
          draft={draft}
          onClose={onClose}
          onUpdated={onUpdated}
          onConflict={onConflict}
        />
      ) : null}
    </Sheet>
  )
}

function SmartActionEditorForm({
  draft,
  onClose,
  onUpdated,
  onConflict,
}: Omit<SmartActionEditorProps, 'open'>) {
  const { wallets, categories } = useStore()
  const payload = draft.payload
  const formId = useId()

  // Transaction fields
  const [txType, setTxType] = useState<'income' | 'expense'>(
    readString(payload.type) === 'income' ? 'income' : 'expense',
  )
  const [txAmount, setTxAmount] = useState<number>(
    readNumber(payload.amount) ?? 0,
  )
  const [txDate, setTxDate] = useState<string>(
    readString(payload.transaction_date) ?? todayJakarta(),
  )
  const [txCategoryId, setTxCategoryId] = useState<string>(
    readNumber(payload.category_id) !== null
      ? String(readNumber(payload.category_id))
      : '',
  )
  const [txWalletId, setTxWalletId] = useState<string>(
    readNumber(payload.wallet_id) !== null
      ? String(readNumber(payload.wallet_id))
      : '',
  )
  const [txNotes, setTxNotes] = useState<string>(readString(payload.notes) ?? '')

  // Budget fields
  const [budgetCategoryId, setBudgetCategoryId] = useState<string>(
    readNumber(payload.category_id) !== null
      ? String(readNumber(payload.category_id))
      : '',
  )
  const [budgetWalletId, setBudgetWalletId] = useState<string>(
    readNumber(payload.wallet_id) !== null
      ? String(readNumber(payload.wallet_id))
      : '',
  )
  const [budgetYear, setBudgetYear] = useState<string>(
    String(readNumber(payload.year) ?? 2026),
  )
  const [budgetMonth, setBudgetMonth] = useState<string>(
    String(readNumber(payload.month) ?? 1),
  )
  const [budgetLimit, setBudgetLimit] = useState<number>(
    readNumber(payload.limit_amount) ?? 0,
  )

  // Wallet goal fields
  const [goalWalletId, setGoalWalletId] = useState<string>(
    readNumber(payload.wallet_id) !== null
      ? String(readNumber(payload.wallet_id))
      : '',
  )
  const [goalName, setGoalName] = useState<string>(
    readString(payload.name) ?? draft.wallet_goal?.name ?? '',
  )
  const [goalTarget, setGoalTarget] = useState<number>(
    readNumber(payload.target_amount) ?? draft.wallet_goal?.target_amount ?? 0,
  )
  const [goalDeadline, setGoalDeadline] = useState<string>(
    Object.prototype.hasOwnProperty.call(payload, 'deadline')
      ? (readString(payload.deadline) ?? '')
      : (draft.wallet_goal?.deadline ?? ''),
  )

  const [saving, setSaving] = useState(false)
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [generalError, setGeneralError] = useState<string | null>(null)

  const activeWallets = wallets.filter((w) => w.isActive !== false)
  const savingsWallets = wallets.filter(
    (w) => w.group === 'savings' && w.isActive !== false,
  )
  const txCategories = categories.filter(
    (c) => c.type === txType && c.isActive !== false,
  )
  const expenseCategories = categories.filter(
    (c) => c.type === 'expense' && c.isActive !== false,
  )

  function buildPayload(): Record<string, unknown> | null {
    const errors: Record<string, string> = {}

    if (draft.action_type === 'create_transaction') {
      if (txAmount < 1 || !Number.isInteger(txAmount)) {
        errors.amount = 'Nominal harus lebih dari Rp0.'
      }
      if (!txDate) {
        errors.transaction_date = 'Tanggal transaksi wajib diisi.'
      }
      if (!txCategoryId) {
        errors.category_id = 'Kategori wajib dipilih.'
      }
      if (!txWalletId) {
        errors.wallet_id = 'Dompet wajib dipilih.'
      }
      if (Object.keys(errors).length > 0) {
        setFieldErrors(errors)
        return null
      }

      return {
        type: txType,
        amount: Math.trunc(txAmount),
        transaction_date: txDate,
        category_id: Number(txCategoryId),
        wallet_id: Number(txWalletId),
        notes: txNotes.trim() !== '' ? txNotes.trim() : null,
      }
    }

    if (draft.action_type === 'create_budget') {
      const yearNum = Number(budgetYear)
      const monthNum = Number(budgetMonth)
      if (!budgetCategoryId && !budgetWalletId) {
        errors.category_id = 'Pilih minimal kategori atau dompet.'
      }
      if (!Number.isInteger(yearNum) || yearNum < 2000 || yearNum > 2100) {
        errors.year = 'Tahun harus antara 2000 dan 2100.'
      }
      if (!Number.isInteger(monthNum) || monthNum < 1 || monthNum > 12) {
        errors.month = 'Bulan harus antara 1 dan 12.'
      }
      if (budgetLimit < 1 || !Number.isInteger(budgetLimit)) {
        errors.limit_amount = 'Batas anggaran harus lebih dari Rp0.'
      }
      if (Object.keys(errors).length > 0) {
        setFieldErrors(errors)
        return null
      }

      return {
        category_id: budgetCategoryId ? Number(budgetCategoryId) : null,
        wallet_id: budgetWalletId ? Number(budgetWalletId) : null,
        year: yearNum,
        month: monthNum,
        limit_amount: Math.trunc(budgetLimit),
      }
    }

    if (draft.action_type === 'update_budget') {
      if (budgetLimit < 1 || !Number.isInteger(budgetLimit)) {
        setFieldErrors({ limit_amount: 'Batas anggaran harus lebih dari Rp0.' })
        return null
      }
      return {
        limit_amount: Math.trunc(budgetLimit),
      }
    }

    if (draft.action_type === 'create_wallet_goal') {
      if (!goalWalletId) {
        errors.wallet_id = 'Dompet Tabungan wajib dipilih.'
      }
      if (!goalName.trim()) {
        errors.name = 'Nama goal wajib diisi.'
      } else if (goalName.trim().length > 100) {
        errors.name = 'Nama goal maksimal 100 karakter.'
      }
      if (goalTarget < 1 || !Number.isInteger(goalTarget)) {
        errors.target_amount = 'Target tabungan harus lebih dari Rp0.'
      }
      if (Object.keys(errors).length > 0) {
        setFieldErrors(errors)
        return null
      }

      return {
        wallet_id: Number(goalWalletId),
        name: goalName.trim(),
        target_amount: Math.trunc(goalTarget),
        deadline: goalDeadline.trim() !== '' ? goalDeadline.trim() : null,
      }
    }

    // update_wallet_goal: only send allowed fields
    if (!goalName.trim()) {
      errors.name = 'Nama goal wajib diisi.'
    } else if (goalName.trim().length > 100) {
      errors.name = 'Nama goal maksimal 100 karakter.'
    }
    if (goalTarget < 1 || !Number.isInteger(goalTarget)) {
      errors.target_amount = 'Target tabungan harus lebih dari Rp0.'
    }
    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      return null
    }

    return {
      name: goalName.trim(),
      target_amount: Math.trunc(goalTarget),
      deadline: goalDeadline.trim() !== '' ? goalDeadline.trim() : null,
    }
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault()
    if (saving) return

    setFieldErrors({})
    setGeneralError(null)

    const body = buildPayload()
    if (!body) return

    setSaving(true)
    try {
      const response = await updateSmartActionDraft(draft.id, body)
      onUpdated(response.data)
      onClose()
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 409) {
          const conflictDraft =
            error.data &&
            typeof error.data === 'object' &&
            'draft' in error.data
              ? ((error.data as { draft?: SmartActionDraftResource }).draft ??
                null)
              : null
          onConflict?.(conflictDraft, error.message)
          onClose()
          return
        }

        if (error.errors) {
          const mapped: Record<string, string> = {}
          for (const [key, messages] of Object.entries(error.errors)) {
            if (Array.isArray(messages) && messages[0]) {
              mapped[key] = messages[0]
            }
          }
          setFieldErrors(mapped)
        }
        setGeneralError(error.message)
      } else {
        setGeneralError('Gagal memperbarui draft. Silakan coba lagi.')
      }
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
      {generalError ? (
        <div
          className="flex items-start gap-2 rounded-[var(--radius-control)] border border-danger-300 bg-danger-50 px-3 py-2.5 text-xs text-danger-700 dark:border-danger-700 dark:bg-danger-950/30 dark:text-danger-300"
          role="alert"
        >
          <AlertCircle size={15} className="mt-0.5 shrink-0" aria-hidden />
          <span>{generalError}</span>
        </div>
      ) : null}

      {draft.action_type === 'create_transaction' ? (
        <>
          <div className="grid grid-cols-2 gap-2">
            {(['expense', 'income'] as const).map((option) => (
              <button
                key={option}
                type="button"
                onClick={() => {
                  setTxType(option)
                  setTxCategoryId('')
                }}
                className={cn(
                  'min-h-11 rounded-[var(--radius-control)] border px-3 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400',
                  txType === option
                    ? option === 'income'
                      ? 'border-income-500 bg-income-50 text-income-700 dark:bg-income-950/40 dark:text-income-300'
                      : 'border-expense-500 bg-expense-50 text-expense-700 dark:bg-expense-950/40 dark:text-expense-300'
                    : 'border-line bg-card text-ink-soft hover:bg-muted',
                )}
              >
                {option === 'income' ? 'Pemasukan' : 'Pengeluaran'}
              </button>
            ))}
          </div>

          <MoneyInput
            label="Nominal"
            value={txAmount}
            onChange={setTxAmount}
            error={fieldErrors.amount}
          />

          <Input
            label="Tanggal"
            type="date"
            value={txDate}
            onChange={(e) => setTxDate(e.target.value)}
            error={fieldErrors.transaction_date}
          />

          <div className="flex flex-col gap-1.5">
            <label
              htmlFor={`${formId}-tx-cat`}
              className="text-sm font-medium text-ink"
            >
              Kategori
            </label>
            <select
              id={`${formId}-tx-cat`}
              value={txCategoryId}
              onChange={(e) => setTxCategoryId(e.target.value)}
              aria-invalid={fieldErrors.category_id ? true : undefined}
              className={cn(
                SELECT_CLASS,
                fieldErrors.category_id && 'border-danger-500',
              )}
            >
              <option value="">Pilih kategori</option>
              {txCategories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            {fieldErrors.category_id ? (
              <p className="text-xs text-danger-500">
                {fieldErrors.category_id}
              </p>
            ) : null}
          </div>

          <div className="flex flex-col gap-1.5">
            <label
              htmlFor={`${formId}-tx-wallet`}
              className="text-sm font-medium text-ink"
            >
              Dompet
            </label>
            <select
              id={`${formId}-tx-wallet`}
              value={txWalletId}
              onChange={(e) => setTxWalletId(e.target.value)}
              aria-invalid={fieldErrors.wallet_id ? true : undefined}
              className={cn(
                SELECT_CLASS,
                fieldErrors.wallet_id && 'border-danger-500',
              )}
            >
              <option value="">Pilih dompet</option>
              {activeWallets.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.name}
                </option>
              ))}
            </select>
            {fieldErrors.wallet_id ? (
              <p className="text-xs text-danger-500">{fieldErrors.wallet_id}</p>
            ) : null}
          </div>

          <Input
            label="Catatan (opsional)"
            value={txNotes}
            maxLength={500}
            onChange={(e) => setTxNotes(e.target.value)}
            error={fieldErrors.notes}
            placeholder="Tambahkan catatan transaksi"
          />
        </>
      ) : null}

      {draft.action_type === 'create_budget' ? (
        <>
          <div className="flex flex-col gap-1.5">
            <label
              htmlFor={`${formId}-b-cat`}
              className="text-sm font-medium text-ink"
            >
              Kategori Pengeluaran (opsional jika dompet dipilih)
            </label>
            <select
              id={`${formId}-b-cat`}
              value={budgetCategoryId}
              onChange={(e) => setBudgetCategoryId(e.target.value)}
              className={cn(
                SELECT_CLASS,
                fieldErrors.category_id && 'border-danger-500',
              )}
            >
              <option value="">Semua kategori</option>
              {expenseCategories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            {fieldErrors.category_id ? (
              <p className="text-xs text-danger-500">
                {fieldErrors.category_id}
              </p>
            ) : null}
          </div>

          <div className="flex flex-col gap-1.5">
            <label
              htmlFor={`${formId}-b-wallet`}
              className="text-sm font-medium text-ink"
            >
              Dompet (opsional jika kategori dipilih)
            </label>
            <select
              id={`${formId}-b-wallet`}
              value={budgetWalletId}
              onChange={(e) => setBudgetWalletId(e.target.value)}
              className={cn(
                SELECT_CLASS,
                fieldErrors.wallet_id && 'border-danger-500',
              )}
            >
              <option value="">Semua dompet</option>
              {activeWallets.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.name}
                </option>
              ))}
            </select>
            {fieldErrors.wallet_id ? (
              <p className="text-xs text-danger-500">{fieldErrors.wallet_id}</p>
            ) : null}
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div className="flex flex-col gap-1.5">
              <label
                htmlFor={`${formId}-b-month`}
                className="text-sm font-medium text-ink"
              >
                Bulan
              </label>
              <select
                id={`${formId}-b-month`}
                value={budgetMonth}
                onChange={(e) => setBudgetMonth(e.target.value)}
                className={cn(
                  SELECT_CLASS,
                  fieldErrors.month && 'border-danger-500',
                )}
              >
                {MONTH_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
              {fieldErrors.month ? (
                <p className="text-xs text-danger-500">{fieldErrors.month}</p>
              ) : null}
            </div>

            <Input
              label="Tahun"
              type="number"
              min={2000}
              max={2100}
              value={budgetYear}
              onChange={(e) => setBudgetYear(e.target.value)}
              error={fieldErrors.year}
            />
          </div>

          <MoneyInput
            label="Batas Anggaran"
            value={budgetLimit}
            onChange={setBudgetLimit}
            error={fieldErrors.limit_amount}
          />
        </>
      ) : null}

      {draft.action_type === 'update_budget' ? (
        <>
          {draft.budget ? (
            <div className="rounded-xl border border-line bg-muted/40 px-3 py-2.5 text-xs text-ink-soft">
              Batas saat ini:{' '}
              <strong className="font-semibold text-ink tabular-nums">
                {formatRupiah(draft.budget.limit_amount)}
              </strong>
            </div>
          ) : null}

          <MoneyInput
            label="Batas Anggaran Baru"
            value={budgetLimit}
            onChange={setBudgetLimit}
            error={fieldErrors.limit_amount}
          />
        </>
      ) : null}

      {draft.action_type === 'create_wallet_goal' ||
      draft.action_type === 'update_wallet_goal' ? (
        <>
          {draft.action_type === 'create_wallet_goal' ? (
            <div className="flex flex-col gap-1.5">
              <label
                htmlFor={`${formId}-g-wallet`}
                className="text-sm font-medium text-ink"
              >
                Dompet Tabungan
              </label>
              <select
                id={`${formId}-g-wallet`}
                value={goalWalletId}
                onChange={(e) => setGoalWalletId(e.target.value)}
                className={cn(
                  SELECT_CLASS,
                  fieldErrors.wallet_id && 'border-danger-500',
                )}
              >
                <option value="">Pilih dompet Tabungan</option>
                {savingsWallets.map((w) => (
                  <option key={w.id} value={w.id}>
                    {w.name}
                  </option>
                ))}
              </select>
              {fieldErrors.wallet_id ? (
                <p className="text-xs text-danger-500">
                  {fieldErrors.wallet_id}
                </p>
              ) : null}
            </div>
          ) : draft.wallet_goal ? (
            <div className="rounded-xl border border-line bg-muted/40 px-3 py-2.5 text-xs text-ink-soft">
              Goal saat ini:{' '}
              <strong className="font-semibold text-ink">
                {draft.wallet_goal.name}
              </strong>{' '}
              · Target{' '}
              <strong className="font-semibold text-ink tabular-nums">
                {formatRupiah(draft.wallet_goal.target_amount)}
              </strong>
            </div>
          ) : null}

          <Input
            label="Nama Goal"
            value={goalName}
            maxLength={100}
            onChange={(e) => setGoalName(e.target.value)}
            error={fieldErrors.name}
          />

          <MoneyInput
            label="Target Tabungan"
            value={goalTarget}
            onChange={setGoalTarget}
            error={fieldErrors.target_amount}
          />

          <Input
            label="Tenggat (opsional)"
            type="date"
            value={goalDeadline}
            onChange={(e) => setGoalDeadline(e.target.value)}
            error={fieldErrors.deadline}
          />
        </>
      ) : null}

      <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
        <Button
          type="button"
          variant="secondary"
          onClick={onClose}
          disabled={saving}
        >
          Batal
        </Button>
        <Button type="submit" variant="primary" loading={saving}>
          Simpan Perubahan
        </Button>
      </div>
    </form>
  )
}
