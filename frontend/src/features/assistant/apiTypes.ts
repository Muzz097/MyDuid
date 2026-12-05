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
