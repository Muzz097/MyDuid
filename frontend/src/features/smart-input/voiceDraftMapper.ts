import type {
  SmartInputDraft,
  SmartInputValueSource,
  VoiceBackendSource,
  VoiceParseDraftResponse,
} from '@/features/smart-input/types'
import type { Category, Wallet } from '@/types'

function mapSource(
  source: VoiceBackendSource,
  explicitSource: SmartInputValueSource,
): SmartInputValueSource {
  if (source === 'explicit') return explicitSource
  if (source === 'inferred') return 'ai_suggestion'
  return 'missing'
}

export function mapParsedDraftToSmartInputDraft(
  parsed: VoiceParseDraftResponse,
  wallets: Wallet[],
  categories: Category[],
  explicitSource: SmartInputValueSource = 'voice',
): SmartInputDraft {
  const activeWallets = wallets.filter((w) => w.isActive !== false)
  const activeCategories = categories.filter((c) => c.isActive !== false)

  const resolvedType =
    parsed.transaction_type === 'income' || parsed.transaction_type === 'expense'
      ? parsed.transaction_type
      : null

  const validCategory =
    parsed.category_id !== null && resolvedType !== null
      ? activeCategories.find(
          (c) => c.id === parsed.category_id && c.type === resolvedType,
        ) ?? null
      : null

  const validWallet =
    parsed.wallet_id !== null
      ? activeWallets.find((w) => w.id === parsed.wallet_id) ?? null
      : null

  const validWalletSuggestion =
    validWallet === null && parsed.wallet_suggestion !== null
      ? activeWallets.find((w) => w.id === parsed.wallet_suggestion?.id) ?? null
      : null

  const amount =
    typeof parsed.amount === 'number' &&
    Number.isInteger(parsed.amount) &&
    parsed.amount > 0
      ? parsed.amount
      : 0

  return {
    type: resolvedType,
    amount,
    date: parsed.transaction_date ?? '',
    notes: parsed.merchant ?? '',
    categoryId: validCategory?.id ?? null,
    walletId: validWallet?.id ?? null,
    allocations: [],
    sources: {
      type: resolvedType
        ? mapSource(parsed.field_status.transaction_type.source, explicitSource)
        : 'missing',
      amount:
        amount > 0 ? mapSource(parsed.field_status.amount.source, explicitSource) : 'missing',
      date: parsed.transaction_date
        ? mapSource(parsed.field_status.transaction_date.source, explicitSource)
        : 'missing',
      notes: parsed.merchant
        ? mapSource(parsed.field_status.merchant.source, explicitSource)
        : 'missing',
      categoryId: validCategory
        ? mapSource(parsed.field_status.category_id.source, explicitSource)
        : 'missing',
      walletId: validWallet
        ? mapSource(parsed.field_status.wallet_id.source, explicitSource)
        : 'missing',
    },
    confidence: {
      type: parsed.field_status.transaction_type.confidence,
      amount: parsed.field_status.amount.confidence,
      date: parsed.field_status.transaction_date.confidence,
      notes: parsed.field_status.merchant.confidence,
      categoryId: validCategory
        ? parsed.field_status.category_id.confidence
        : 0,
      walletId: validWallet ? parsed.field_status.wallet_id.confidence : 0,
    },
    walletSuggestion:
      validWalletSuggestion && parsed.wallet_suggestion
        ? {
            id: validWalletSuggestion.id,
            name: validWalletSuggestion.name,
            confidence: parsed.wallet_suggestion.confidence,
          }
        : null,
    clarificationQuestion: parsed.clarification_question,
  }
}

export type DraftFieldErrors = {
  type?: string
  amount?: string
  date?: string
  categoryId?: string
  walletId?: string
  allocations?: string
}

export function splitAllocationTotal(draft: SmartInputDraft): number {
  return draft.allocations.reduce((sum, allocation) => sum + allocation.amount, 0)
}

export function isSplitDraftValid(draft: SmartInputDraft): boolean {
  if (draft.allocations.length === 0) return true
  if (draft.allocations.length < 2) return false
  if (draft.allocations.some((allocation) => allocation.categoryId === null)) {
    return false
  }
  if (draft.allocations.some((allocation) => !Number.isInteger(allocation.amount) || allocation.amount <= 0)) {
    return false
  }
  return splitAllocationTotal(draft) === draft.amount
}

export function validateSmartInputDraft(
  draft: SmartInputDraft,
): DraftFieldErrors {
  const errors: DraftFieldErrors = {}
  if (draft.type !== 'income' && draft.type !== 'expense') {
    errors.type = 'Pilih jenis transaksi (Pengeluaran atau Pemasukan).'
  }
  if (!Number.isInteger(draft.amount) || draft.amount <= 0) {
    errors.amount = 'Masukkan nominal Rupiah lebih dari Rp0.'
  }
  if (!/^\d{4}-\d{2}-\d{2}$/.test(draft.date)) {
    errors.date = 'Pilih tanggal transaksi.'
  }
  if (draft.allocations.length > 0) {
    if (draft.allocations.length < 2) {
      errors.allocations = 'Split transaksi memerlukan minimal dua kategori.'
    } else if (draft.allocations.some((allocation) => allocation.categoryId === null)) {
      errors.allocations = 'Lengkapi kategori pada setiap alokasi.'
    } else if (
      draft.allocations.some(
        (allocation) => !Number.isInteger(allocation.amount) || allocation.amount <= 0,
      )
    ) {
      errors.allocations = 'Nominal setiap alokasi harus lebih dari Rp0.'
    } else if (splitAllocationTotal(draft) !== draft.amount) {
      errors.allocations = 'Total alokasi harus sama dengan nominal transaksi.'
    }
  }
  if (draft.categoryId === null && draft.allocations.length === 0) {
    errors.categoryId = 'Pilih kategori transaksi.'
  }
  if (draft.walletId === null) {
    errors.walletId = 'Transaksi ini menggunakan dompet yang mana?'
  }
  return errors
}

export function isDraftValid(draft: SmartInputDraft): boolean {
  return Object.keys(validateSmartInputDraft(draft)).length === 0
}
