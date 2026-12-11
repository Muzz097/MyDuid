import type {
  InsightBreakdownItem,
  InsightMetric,
  InsightPeriod,
  InsightSource,
  InsightTransactionReference,
  StructuredInsight,
} from '@/features/assistant/apiTypes'

const INSIGHT_TYPES = new Set<StructuredInsight['type']>([
  'financial_summary',
  'category_breakdown',
  'wallet_activity',
  'largest_expense',
  'recent_transactions',
  'combined',
])

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function stringArray(value: unknown): string[] {
  return Array.isArray(value)
    ? value.filter((item): item is string => typeof item === 'string')
    : []
}

function optionalNumber(value: unknown): number | null {
  return typeof value === 'number' && Number.isFinite(value) ? value : null
}

function optionalString(value: unknown): string | null {
  return typeof value === 'string' && value.length > 0 ? value : null
}

function parsePeriod(value: unknown): InsightPeriod | null {
  if (!isRecord(value)) return null

  const from = optionalString(value.from)
  const to = optionalString(value.to)
  if (!from || !to) return null

  return {
    key: optionalString(value.key),
    label: optionalString(value.label),
    from,
    to,
  }
}

function parseMetrics(value: unknown): InsightMetric[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (!isRecord(item)) return []

    const amount = optionalNumber(item.amount)
    const label = optionalString(item.label)
    const key = optionalString(item.key)
    const sourceTool = optionalString(item.source_tool)
    if (
      amount === null ||
      !label ||
      !key ||
      !sourceTool ||
      item.currency !== 'IDR' ||
      item.unit !== 'currency'
    ) {
      return []
    }

    return [
      {
        key,
        label,
        amount,
        currency: 'IDR',
        unit: 'currency',
        trend_percent: optionalNumber(item.trend_percent),
        source_tool: sourceTool,
      },
    ]
  })
}

function parseBreakdown(value: unknown): InsightBreakdownItem[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (
      !isRecord(item) ||
      (item.kind !== 'category' && item.kind !== 'wallet') ||
      typeof item.label !== 'string' ||
      typeof item.amount !== 'number' ||
      !Number.isFinite(item.amount) ||
      typeof item.source_tool !== 'string'
    ) {
      return []
    }

    return [
      {
        kind: item.kind,
        label: item.label,
        amount: item.amount,
        count: optionalNumber(item.count),
        share_percent: optionalNumber(item.share_percent),
        income: optionalNumber(item.income),
        expense: optionalNumber(item.expense),
        transfer_in: optionalNumber(item.transfer_in),
        transfer_out: optionalNumber(item.transfer_out),
        source_tool: item.source_tool,
      },
    ]
  })
}

function parseReferences(value: unknown): InsightTransactionReference[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (
      !isRecord(item) ||
      item.type !== 'transaction' ||
      typeof item.date !== 'string' ||
      typeof item.amount !== 'number' ||
      !Number.isFinite(item.amount) ||
      typeof item.source_tool !== 'string'
    ) {
      return []
    }

    const direction =
      item.direction === 'income' || item.direction === 'expense'
        ? item.direction
        : null

    return [
      {
        type: 'transaction',
        direction,
        date: item.date,
        amount: item.amount,
        notes: optionalString(item.notes),
        category: optionalString(item.category),
        wallet: optionalString(item.wallet),
        source_tool: item.source_tool,
      },
    ]
  })
}

function parseSources(value: unknown): InsightSource[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (
      !isRecord(item) ||
      typeof item.tool !== 'string' ||
      typeof item.insight_type !== 'string' ||
      item.insight_type === 'combined' ||
      !INSIGHT_TYPES.has(item.insight_type as StructuredInsight['type']) ||
      typeof item.has_data !== 'boolean'
    ) {
      return []
    }

    const recordCount = optionalNumber(item.record_count)

    return [
      {
        tool: item.tool,
        insight_type: item.insight_type,
        period: parsePeriod(item.period),
        record_count:
          recordCount !== null && Number.isInteger(recordCount) && recordCount >= 0
            ? recordCount
            : null,
        has_data: item.has_data,
        metrics: parseMetrics(item.metrics),
        breakdown: parseBreakdown(item.breakdown),
        references: parseReferences(item.references),
      },
    ]
  })
}

export function parseStructuredInsight(
  value: unknown,
): StructuredInsight | null {
  if (
    !isRecord(value) ||
    value.version !== 1 ||
    typeof value.type !== 'string' ||
    !INSIGHT_TYPES.has(value.type as StructuredInsight['type']) ||
    typeof value.has_data !== 'boolean'
  ) {
    return null
  }

  const recordCount = optionalNumber(value.record_count)

  return {
    version: 1,
    type: value.type as StructuredInsight['type'],
    facts_origin: 'backend_financial_tools',
    period: parsePeriod(value.period),
    source_tools: stringArray(value.source_tools),
    record_count:
      recordCount !== null && Number.isInteger(recordCount) && recordCount >= 0
        ? recordCount
        : null,
    has_data: value.has_data,
    metrics: parseMetrics(value.metrics),
    breakdown: parseBreakdown(value.breakdown),
    references: parseReferences(value.references),
    sources: parseSources(value.sources),
    interpretation:
      typeof value.interpretation === 'string' ? value.interpretation : '',
  }
}
