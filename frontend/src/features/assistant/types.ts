export type ChatRole = 'user' | 'assistant' | 'system' | 'tool'

export type ChatMessage = {
  id: string
  role: ChatRole
  content: string
  createdAt: string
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
