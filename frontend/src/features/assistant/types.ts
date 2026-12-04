export type ChatRole = 'user' | 'assistant' | 'system'

export type ChatMessage = {
  id: string
  role: ChatRole
  content: string
  createdAt: string
  /** Explicit demo/example content for layout testing — never treat as live finance data. */
  isDemo?: boolean
}

export type Conversation = {
  id: string
  title: string
  updatedAt: string
  preview: string
  messages: ChatMessage[]
  /** Seeded for UI layout only; not persisted or backend-backed. */
  isDemo?: boolean
}

export type ConversationGroupKey = 'today' | 'yesterday' | 'last7Days' | 'older'

export type ConversationGroup = {
  key: ConversationGroupKey
  label: string
  conversations: Conversation[]
}
