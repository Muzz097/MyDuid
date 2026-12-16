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

export type AiChatErrorData = {
  user_message?: MessageResource
}
