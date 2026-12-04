import type {
  Conversation,
  ConversationGroup,
  ConversationGroupKey,
} from '@/features/assistant/types'

function startOfDayJakarta(date: Date): Date {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)

  const year = Number(parts.find((p) => p.type === 'year')?.value)
  const month = Number(parts.find((p) => p.type === 'month')?.value)
  const day = Number(parts.find((p) => p.type === 'day')?.value)

  return new Date(Date.UTC(year, month - 1, day))
}

function daysBetweenJakarta(a: Date, b: Date): number {
  const ms = startOfDayJakarta(a).getTime() - startOfDayJakarta(b).getTime()
  return Math.round(ms / (24 * 60 * 60 * 1000))
}

function groupKeyFor(updatedAt: string, now = new Date()): ConversationGroupKey {
  const diff = daysBetweenJakarta(now, new Date(updatedAt))
  if (diff <= 0) return 'today'
  if (diff === 1) return 'yesterday'
  if (diff <= 7) return 'last7Days'
  return 'older'
}

const GROUP_META: Record<ConversationGroupKey, string> = {
  today: 'Hari ini',
  yesterday: 'Kemarin',
  last7Days: '7 hari terakhir',
  older: 'Lebih lama',
}

const GROUP_ORDER: ConversationGroupKey[] = [
  'today',
  'yesterday',
  'last7Days',
  'older',
]

export function groupConversations(
  conversations: Conversation[],
  now = new Date(),
): ConversationGroup[] {
  const buckets = new Map<ConversationGroupKey, Conversation[]>()

  const sorted = [...conversations].sort(
    (a, b) => new Date(b.updatedAt).getTime() - new Date(a.updatedAt).getTime(),
  )

  for (const conversation of sorted) {
    const key = groupKeyFor(conversation.updatedAt, now)
    const list = buckets.get(key) ?? []
    list.push(conversation)
    buckets.set(key, list)
  }

  return GROUP_ORDER.flatMap((key) => {
    const items = buckets.get(key)
    if (!items?.length) return []
    return [{ key, label: GROUP_META[key], conversations: items }]
  })
}
