import type {
  InsightBreakdownItem,
  InsightMetric,
  InsightPeriod,
  InsightSource,
  InsightTransactionReference,
  PurchaseSimulationAssessment,
  PurchaseSimulationBudgetItem,
  PurchaseSimulationPayload,
  PurchaseSimulationRiskIndicator,
  PurchaseSimulationWalletImpact,
  SpendingTrendsMonthlyPoint,
  SpendingTrendsSeries,
  SpendingTrendsWeekdayPoint,
  StructuredInsight,
} from '@/features/assistant/apiTypes'

const INSIGHT_TYPES = new Set<StructuredInsight['type']>([
  'financial_summary',
  'category_breakdown',
  'wallet_activity',
  'largest_expense',
  'recent_transactions',
  'spending_trends',
  'purchase_simulation',
  'combined',
])

const SIMULATION_ASSESSMENTS = new Set<PurchaseSimulationAssessment>([
  'within_budget',
  'budget_warning',
  'over_budget',
  'insufficient_balance',
  'insufficient_data',
])

const SOURCE_INSIGHT_TYPES = new Set(
  [...INSIGHT_TYPES].filter((type) => type !== 'combined'),
)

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

function optionalBoolean(value: unknown): boolean | null {
  return typeof value === 'boolean' ? value : null
}

function parseSimulationAssessment(
  value: unknown,
): PurchaseSimulationAssessment {
  if (
    typeof value === 'string' &&
    SIMULATION_ASSESSMENTS.has(value as PurchaseSimulationAssessment)
  ) {
    return value as PurchaseSimulationAssessment
  }

  return 'insufficient_data'
}

function parseSimulationWallet(
  value: unknown,
): PurchaseSimulationWalletImpact | null {
  if (!isRecord(value)) return null

  return {
    name: optionalString(value.name),
    before: optionalNumber(value.before),
    after_estimate: optionalNumber(value.after_estimate),
    covers_purchase: optionalBoolean(value.covers_purchase),
  }
}

function parseSimulationBudgets(
  value: unknown,
): PurchaseSimulationBudgetItem[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (!isRecord(item)) return []

    return [
      {
        scope: optionalString(item.scope),
        category: optionalString(item.category),
        wallet: optionalString(item.wallet),
        limit_amount: optionalNumber(item.limit_amount),
        spent_before: optionalNumber(item.spent_before),
        remaining_before: optionalNumber(item.remaining_before),
        percent_before: optionalNumber(item.percent_before),
        status_before: optionalString(item.status_before),
        spent_after_estimate: optionalNumber(item.spent_after_estimate),
        remaining_after_estimate: optionalNumber(item.remaining_after_estimate),
        percent_after_estimate: optionalNumber(item.percent_after_estimate),
        status_after_estimate: optionalString(item.status_after_estimate),
        will_exceed: optionalBoolean(item.will_exceed),
      },
    ]
  })
}

function parseSimulationRisks(
  value: unknown,
): PurchaseSimulationRiskIndicator[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (!isRecord(item)) return []

    const key = optionalString(item.key)
    const level = optionalString(item.level)
    const message = optionalString(item.message)
    if (!key || !level || !message) return []

    return [{ key, level, message }]
  })
}

function parseSimulation(value: unknown): PurchaseSimulationPayload | null {
  if (!isRecord(value)) return null

  const input = isRecord(value.input) ? value.input : {}
  const balanceImpact = isRecord(value.balance_impact)
    ? value.balance_impact
    : {}
  const budgetImpact = isRecord(value.budget_impact) ? value.budget_impact : {}
  const dataQuality = isRecord(value.data_quality) ? value.data_quality : {}

  return {
    simulation: true,
    assessment: parseSimulationAssessment(value.assessment),
    summary: typeof value.summary === 'string' ? value.summary : '',
    input: {
      amount: optionalNumber(input.amount),
      description: optionalString(input.description),
      purchase_date: optionalString(input.purchase_date),
      purchase_month: optionalString(input.purchase_month),
      category: optionalString(input.category),
      wallet: optionalString(input.wallet),
    },
    balance_impact: {
      total_before: optionalNumber(balanceImpact.total_before),
      total_after_estimate: optionalNumber(balanceImpact.total_after_estimate),
      total_covers_purchase: optionalBoolean(
        balanceImpact.total_covers_purchase,
      ),
      wallet: parseSimulationWallet(balanceImpact.wallet),
    },
    budget_impact: {
      has_data: budgetImpact.has_data === true,
      reason: optionalString(budgetImpact.reason),
      will_exceed: optionalBoolean(budgetImpact.will_exceed),
      budgets: parseSimulationBudgets(budgetImpact.budgets),
    },
    risk_indicators: parseSimulationRisks(value.risk_indicators),
    data_quality: {
      missing: stringArray(dataQuality.missing).filter((s) => s.length > 0),
      assumptions: stringArray(dataQuality.assumptions).filter(
        (s) => s.length > 0,
      ),
      limitations: stringArray(dataQuality.limitations).filter(
        (s) => s.length > 0,
      ),
    },
  }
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
        month: optionalString(item.month),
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

function parseMonthlyPoints(value: unknown): SpendingTrendsMonthlyPoint[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (!isRecord(item)) return []

    const month = optionalString(item.month)
    const income = optionalNumber(item.income)
    const expense = optionalNumber(item.expense)
    const sourceTool = optionalString(item.source_tool)

    if (
      !month ||
      income === null ||
      expense === null ||
      !sourceTool ||
      !Number.isInteger(income) ||
      !Number.isInteger(expense)
    ) {
      return []
    }

    return [
      {
        month,
        income,
        expense,
        is_partial: item.is_partial === true,
        source_tool: sourceTool,
      },
    ]
  })
}

function parseWeekdayPoints(value: unknown): SpendingTrendsWeekdayPoint[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (!isRecord(item)) return []

    const isoWeekday = optionalNumber(item.iso_weekday)
    const key = optionalString(item.key)
    const total = optionalNumber(item.total)
    const count = optionalNumber(item.count)
    const average = optionalNumber(item.average_per_occurrence)
    const sourceTool = optionalString(item.source_tool)

    if (
      isoWeekday === null ||
      !Number.isInteger(isoWeekday) ||
      isoWeekday < 1 ||
      isoWeekday > 7 ||
      !key ||
      total === null ||
      !Number.isInteger(total) ||
      count === null ||
      !Number.isInteger(count) ||
      count < 0 ||
      average === null ||
      !Number.isInteger(average) ||
      average < 0 ||
      !sourceTool
    ) {
      return []
    }

    return [
      {
        iso_weekday: isoWeekday,
        key,
        total,
        count,
        average_per_occurrence: average,
        source_tool: sourceTool,
      },
    ]
  })
}

function parseSeries(value: unknown): SpendingTrendsSeries | null {
  if (!isRecord(value)) return null

  const sourceTool = optionalString(value.source_tool)
  if (!sourceTool) return null

  return {
    source_tool: sourceTool,
    period: parsePeriod(value.period),
    monthly: parseMonthlyPoints(value.monthly),
    weekday_pattern: parseWeekdayPoints(value.weekday_pattern),
    month_over_month_change_percent: optionalNumber(
      value.month_over_month_change_percent,
    ),
    partial_months: stringArray(value.partial_months).filter(
      (month) => month.length > 0,
    ),
  }
}

function parseSeriesList(value: unknown): SpendingTrendsSeries[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    const series = parseSeries(item)
    return series ? [series] : []
  })
}

function parseSources(value: unknown): InsightSource[] {
  if (!Array.isArray(value)) return []

  return value.flatMap((item) => {
    if (
      !isRecord(item) ||
      typeof item.tool !== 'string' ||
      typeof item.insight_type !== 'string' ||
      !SOURCE_INSIGHT_TYPES.has(
        item.insight_type as Exclude<StructuredInsight['type'], 'combined'>,
      ) ||
      typeof item.has_data !== 'boolean'
    ) {
      return []
    }

    const recordCount = optionalNumber(item.record_count)
    const series = parseSeries(item.series)
    const simulation = parseSimulation(item.simulation)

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
        ...(series ? { series } : {}),
        ...(simulation ? { simulation } : {}),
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
  const series = parseSeriesList(value.series)
  const simulation = parseSimulation(value.simulation)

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
    ...(series.length > 0 ? { series } : {}),
    ...(simulation ? { simulation } : {}),
  }
}
