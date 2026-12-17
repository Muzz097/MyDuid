export type ConversationResource = {
  id: number
  title: string
  pinned: boolean
  pinned_at: string | null
  preview: string | null
  message_count: number
  created_at: string
  updated_at: string
}

export type MessageResource = {
  id: number
  conversation_id: number
  role: 'user' | 'assistant' | 'system' | 'tool'
  content: string
  metadata: Record<string, unknown> | null
  created_at: string
  updated_at: string
}

/**
 * Kontrak insight finansial terstruktur (Task 4C). Seluruh angka dan referensi
 * transaksi berasal dari financial tool backend, bukan dari teks model.
 * Tersedia pada `assistant_message.metadata.insight` bila ada tool yang
 * berhasil dijalankan dan dirender sebagai kartu insight pada pesan asisten.
 */
export type InsightPeriod = {
  key: string | null
  label: string | null
  from: string
  to: string
}

export type InsightMetric = {
  key: string
  label: string
  amount: number
  currency: 'IDR'
  unit: 'currency'
  trend_percent: number | null
  source_tool: string
  /** Bulan terkait (YYYY-MM), dipakai metrik tertinggi/terendah tren. */
  month?: string | null
}

export type SpendingTrendsMonthlyPoint = {
  month: string
  income: number
  expense: number
  is_partial: boolean
  source_tool: string
}

export type SpendingTrendsWeekdayPoint = {
  iso_weekday: number
  key: string
  total: number
  count: number
  average_per_occurrence: number
  source_tool: string
}

/**
 * Deret waktu dari get_spending_trends. Pada insight utama, `series` adalah
 * array (satu entri per sumber tren). Setiap InsightSource tren juga membawa
 * objek series sendiri.
 */
export type SpendingTrendsSeries = {
  source_tool: string
  period: InsightPeriod | null
  monthly: SpendingTrendsMonthlyPoint[]
  weekday_pattern: SpendingTrendsWeekdayPoint[]
  month_over_month_change_percent: number | null
  partial_months: string[]
}

export type InsightBreakdownItem = {
  kind: 'category' | 'wallet'
  label: string
  amount: number
  count?: number | null
  share_percent?: number | null
  income?: number | null
  expense?: number | null
  transfer_in?: number | null
  transfer_out?: number | null
  source_tool: string
}

export type InsightTransactionReference = {
  type: 'transaction'
  direction: 'income' | 'expense' | null
  date: string
  amount: number
  notes: string | null
  category: string | null
  wallet: string | null
  source_tool: string
}

export type PurchaseSimulationAssessment =
  | 'within_budget'
  | 'budget_warning'
  | 'over_budget'
  | 'insufficient_balance'
  | 'insufficient_data'

export type PurchaseSimulationWalletImpact = {
  name: string | null
  before: number | null
  after_estimate: number | null
  covers_purchase: boolean | null
}

export type PurchaseSimulationBudgetItem = {
  scope: string | null
  category: string | null
  wallet: string | null
  limit_amount: number | null
  spent_before: number | null
  remaining_before: number | null
  percent_before: number | null
  status_before: string | null
  spent_after_estimate: number | null
  remaining_after_estimate: number | null
  percent_after_estimate: number | null
  status_after_estimate: string | null
  will_exceed: boolean | null
}

export type PurchaseSimulationRiskIndicator = {
  key: string
  level: string
  message: string
}

export type PurchaseSimulationPayload = {
  simulation: true
  assessment: PurchaseSimulationAssessment
  summary: string
  input: {
    amount: number | null
    description: string | null
    purchase_date: string | null
    purchase_month: string | null
    category: string | null
    wallet: string | null
  }
  balance_impact: {
    total_before: number | null
    total_after_estimate: number | null
    total_covers_purchase: boolean | null
    wallet: PurchaseSimulationWalletImpact | null
  }
  budget_impact: {
    has_data: boolean
    reason: string | null
    will_exceed: boolean | null
    budgets: PurchaseSimulationBudgetItem[]
  }
  risk_indicators: PurchaseSimulationRiskIndicator[]
  data_quality: {
    missing: string[]
    assumptions: string[]
    limitations: string[]
  }
}

export type InsightSource = {
  tool: string
  insight_type: string
  period: InsightPeriod | null
  record_count: number | null
  has_data: boolean
  metrics: InsightMetric[]
  breakdown: InsightBreakdownItem[]
  references: InsightTransactionReference[]
  /** Hanya ada pada sumber spending_trends. */
  series?: SpendingTrendsSeries
  /** Hanya ada pada sumber purchase_simulation. */
  simulation?: PurchaseSimulationPayload
}

export type StructuredInsight = {
  version: 1
  type:
    | 'financial_summary'
    | 'category_breakdown'
    | 'wallet_activity'
    | 'largest_expense'
    | 'recent_transactions'
    | 'spending_trends'
    | 'purchase_simulation'
    | 'combined'
  facts_origin: 'backend_financial_tools'
  period: InsightPeriod | null
  source_tools: string[]
  record_count: number | null
  has_data: boolean
  metrics: InsightMetric[]
  breakdown: InsightBreakdownItem[]
  references: InsightTransactionReference[]
  sources: InsightSource[]
  interpretation: string
  /** Array deret waktu; satu entri per sumber get_spending_trends. */
  series?: SpendingTrendsSeries[]
  /** Hasil simulasi pembelian terpisah dari transaksi aktual. */
  simulation?: PurchaseSimulationPayload
}

export type PaginationMeta = {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export type PaginatedResponse<T> = {
  data: T[]
  links: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
  meta: PaginationMeta
}

export type ConversationDetailResponse = {
  data: ConversationResource & {
    messages: MessageResource[]
  }
  meta: {
    messages: PaginationMeta & {
      has_more: boolean
    }
  }
}

export type ResourceResponse<T> = {
  data: T
}

export type AiChatRequest = {
  content: string
  client_message_id?: string
}

export type AiChatResponse = {
  data: {
    conversation: ConversationResource
    user_message: MessageResource
    assistant_message: MessageResource
  }
}

export type SmartActionType =
  | 'create_transaction'
  | 'create_budget'
  | 'update_budget'
  | 'create_wallet_goal'
  | 'update_wallet_goal'

export type SmartActionStatus = 'pending' | 'confirmed' | 'cancelled' | 'expired'

export type SmartActionToolDraft = {
  id: string
  action_type: SmartActionType
  status: SmartActionStatus
  expires_at: string | null
  payload: Record<string, unknown>
}

export type SmartActionCategorySummary = {
  id: number
  name: string
  icon_key: string
}

export type SmartActionWalletSummary = {
  id: number
  name: string
  group?: string | null
}

export type SmartActionBudgetSummary = {
  id: number
  year: number
  month: number
  limit_amount: number
}

export type SmartActionWalletGoalSummary = {
  id: number
  wallet_id: number
  name: string
  target_amount: number
  starting_amount: number
  deadline: string | null
}

export type SmartActionDraftResource = {
  id: string
  action_type: SmartActionType
  status: SmartActionStatus
  payload: Record<string, unknown>
  category: SmartActionCategorySummary | null
  wallet: SmartActionWalletSummary | null
  budget: SmartActionBudgetSummary | null
  wallet_goal: SmartActionWalletGoalSummary | null
  expires_at: string | null
  confirmed_at: string | null
  cancelled_at: string | null
  transaction_id: number | null
  budget_id: number | null
  wallet_goal_id: number | null
  created_at: string | null
  updated_at: string | null
}

export type SmartActionConfirmedTransaction = {
  id: number
  type: 'income' | 'expense'
  amount: number
  transaction_date: string
  notes: string | null
  wallet_id: number
  category_id: number
  wallet?: { id: number; name: string } | null
  category?: { id: number; name: string; icon_key: string } | null
}

export type SmartActionConfirmedBudget = {
  id: number
  category_id: number | null
  wallet_id: number | null
  year: number
  month: number
  limit_amount: number
  spent: number
  remaining: number
  percent: number
  status: 'healthy' | 'warning' | 'over'
  category?: { id: number; name: string; icon_key: string } | null
  wallet?: { id: number; name: string } | null
}

export type SmartActionConfirmedWalletGoal = {
  id: number
  wallet_id: number
  name: string
  target_amount: number
  starting_amount: number
  deadline: string | null
  balance: number
  percent: number
  remaining: number
  achieved: boolean
  wallet?: { id: number; name: string; group: string } | null
}

export type SmartActionConfirmResponse = {
  data: {
    draft: SmartActionDraftResource
    transaction?: SmartActionConfirmedTransaction
    budget?: SmartActionConfirmedBudget
    wallet_goal?: SmartActionConfirmedWalletGoal
  }
}

export type AiChatErrorData = {
  user_message?: MessageResource
}

/**
 * Kontrak Proactive Financial Insights (Task 4F-A / GET /api/insights).
 * Seluruh nilai moneter berupa integer Rupiah dan periode memakai zona waktu Asia/Jakarta.
 */
export type ProactiveInsightType =
  | 'spending_change'
  | 'positive_progress'
  | 'category_change'
  | 'budget_alert'
  | 'unusual_spending'

export type ProactiveInsightSeverity = 'warning' | 'attention' | 'positive'

export type ProactiveInsightPeriod = {
  key: string
  label: string
  from: string
  to: string
  timezone: string
  comparison?: {
    basis: string
    from: string
    to: string
  }
}

export type ProactiveInsightSource = {
  service: string
  record_count: number
}

export type ProactiveInsightMetric = {
  key: string
  label: string
  value: number
  unit: 'currency' | 'percent' | 'count'
  currency?: string
}

export type ProactivePeriodComparisonEvidence = {
  kind: 'period_comparison'
  current: {
    from: string
    to: string
    expense: number
    transaction_count: number
  }
  previous: {
    from: string
    to: string
    expense: number
    transaction_count: number
  }
  delta: number
  percent: number
}

export type ProactiveBudgetEvidence = {
  kind: 'budget'
  scope: 'category_wallet' | 'category' | 'wallet'
  category: string | null
  wallet: string | null
  month: string
  limit_amount: number
  spent: number
  remaining: number
  percent: number
  status: 'over' | 'warning'
}

export type ProactiveTransactionEvidence = {
  kind: 'transaction'
  transaction_date: string
  amount: number
  notes: string | null
  category: string
  historical_period: {
    from: string
    to: string
  }
  historical_transaction_count: number
  historical_median: number
  ratio_percent: number
}

export type ProactiveCategoryEvidence = {
  kind: 'category'
  category: string
  icon_key: string | null
  current: {
    amount: number
    transaction_count: number
  }
  previous: {
    amount: number
    transaction_count: number
  }
  delta_amount: number
  change_percent: number
  transaction_count_delta: number
}

export type ProactiveInsightEvidence =
  | ProactivePeriodComparisonEvidence
  | ProactiveBudgetEvidence
  | ProactiveTransactionEvidence
  | ProactiveCategoryEvidence

export type ProactiveInsightItem = {
  id: string
  type: ProactiveInsightType
  title: string
  description: string
  severity: ProactiveInsightSeverity
  priority: number
  period: ProactiveInsightPeriod
  calculation_basis: string
  source: ProactiveInsightSource
  supporting_metrics: ProactiveInsightMetric[]
  evidence: ProactiveInsightEvidence[]
}

export type ProactiveInsightsResponse = {
  generated_at: string
  timezone: string
  period: ProactiveInsightPeriod
  comparison: {
    basis: string
    from: string
    to: string
  }
  limit: number
  has_data: boolean
  insights: ProactiveInsightItem[]
}
