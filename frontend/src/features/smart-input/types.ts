import type { TransactionType } from '@/types'

export type SmartInputMode = 'receipt' | 'voice'

/**
 * Lifecycle stages aligned with Section 22.8 (Smart Input State Matrix)
 * so upcoming OCR and Voice stages can plug in without refactoring the shell.
 */
export type SmartInputStage =
  | 'idle'
  | 'permission_needed'
  | 'capturing'
  | 'processing'
  | 'parsing'
  | 'draft_ready'
  | 'needs_review'
  | 'confirming'
  | 'possible_duplicate'
  | 'save_pending'
  | 'save_success'
  | 'error'
  | 'cancelled'

export type VoiceProcessingStep = 'uploading' | 'understanding' | 'preparing'

export type VoiceTranscriptionResult = {
  transcript: string
  language: string | null
  durationSeconds: number | null
  model: string | null
}

export type VoiceBackendSource = 'explicit' | 'inferred' | 'missing'

export type VoiceFieldStatus = {
  source: VoiceBackendSource
  confidence: number
}

export type VoiceParsedFieldKey =
  | 'transaction_type'
  | 'merchant'
  | 'transaction_date'
  | 'amount'
  | 'tax'
  | 'category_id'
  | 'wallet_id'

export type VoiceLineItemSuggestion = {
  description: string
  amount: number
  confidence: number
}

export type VoiceParseDraftResponse = {
  transaction_type: TransactionType | null
  merchant: string | null
  transaction_date: string | null
  amount: number | null
  tax?: number | null
  line_items?: VoiceLineItemSuggestion[]
  category_id: number | null
  category_name: string | null
  wallet_id: number | null
  wallet_name: string | null
  wallet_suggestion: {
    id: number
    name: string
    confidence: number
    source: 'inferred'
  } | null
  field_status: Record<VoiceParsedFieldKey, VoiceFieldStatus>
  missing_fields: Array<
    | 'transaction_type'
    | 'amount'
    | 'transaction_date'
    | 'category_id'
    | 'wallet_id'
  >
  clarification_question: string | null
}

export type VoiceParseResult = {
  draft: VoiceParseDraftResponse
  model: string
}

export type SmartInputValueSource =
  | 'receipt'
  | 'voice'
  | 'ai_suggestion'
  | 'user'
  | 'missing'

export type SmartInputAllocation = {
  categoryId: number | null
  amount: number
  description: string
}

export type SmartInputDraft = {
  type: TransactionType | null
  amount: number
  date: string
  notes: string
  categoryId: number | null
  walletId: number | null
  allocations: SmartInputAllocation[]
  sources: {
    type: SmartInputValueSource
    amount: SmartInputValueSource
    date: SmartInputValueSource
    notes: SmartInputValueSource
    categoryId: SmartInputValueSource
    walletId: SmartInputValueSource
  }
  confidence: {
    type: number
    amount: number
    date: number
    notes: number
    categoryId: number
    walletId: number
  }
  walletSuggestion: {
    id: number
    name: string
    confidence: number
  } | null
  clarificationQuestion: string | null
}

export type SmartInputState = {
  open: boolean
  mode: SmartInputMode
  stage: SmartInputStage
  transcript: VoiceTranscriptionResult | null
  draft: SmartInputDraft | null
  errorMessage: string | null
}
