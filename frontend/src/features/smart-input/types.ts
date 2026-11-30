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
  | 'draft_ready'
  | 'needs_review'
  | 'possible_duplicate'
  | 'save_pending'
  | 'save_success'
  | 'error'
  | 'cancelled'

export type SmartInputValueSource =
  | 'receipt'
  | 'voice'
  | 'ai_suggestion'
  | 'user'

export type SmartInputDraft = {
  type: TransactionType
  amount: number | null
  date: string | null
  notes: string
  categoryId: number | null
  walletId: number | null
  sources?: Partial<
    Record<
      'type' | 'amount' | 'date' | 'notes' | 'categoryId' | 'walletId',
      SmartInputValueSource
    >
  >
  needsReviewFields?: Array<
    'type' | 'amount' | 'date' | 'notes' | 'categoryId' | 'walletId'
  >
}

export type SmartInputState = {
  open: boolean
  mode: SmartInputMode
  stage: SmartInputStage
  draft: SmartInputDraft | null
  errorMessage: string | null
}
