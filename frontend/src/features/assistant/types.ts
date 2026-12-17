import type {
  SmartActionToolDraft,
  StructuredInsight,
} from '@/features/assistant/apiTypes'

export type ChatRole = 'user' | 'assistant' | 'system' | 'tool'

export type ChatMessageStatus = 'sending' | 'sent' | 'failed'

export type ChatMessage = {
  id: string
  role: ChatRole
  content: string
  createdAt: string
  clientMessageId?: string
  status?: ChatMessageStatus
  errorMessage?: string
  persisted?: boolean
  insight?: StructuredInsight
  smartActions?: SmartActionToolDraft[]
}

export type Conversation = {
  id: string
  title: string
  updatedAt: string
  preview: string
  messages: ChatMessage[]
  pinned: boolean
  messageCount: number
}

export type ConversationGroupKey = 'today' | 'yesterday' | 'last7Days' | 'older'

export type ConversationGroup = {
  key: ConversationGroupKey
  label: string
  conversations: Conversation[]
}
