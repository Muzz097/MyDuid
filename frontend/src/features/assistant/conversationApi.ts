import { api } from '@/lib/api'
import type {
  AiChatRequest,
  AiChatResponse,
  ConversationDetailResponse,
  ConversationResource,
  MessageResource,
  PaginatedResponse,
  ResourceResponse,
} from '@/features/assistant/apiTypes'

const CONVERSATIONS_PATH = '/ai/conversations'
export const CONVERSATION_PAGE_SIZE = 20
export const MESSAGE_PAGE_SIZE = 50

export function listConversations(search: string, page = 1) {
  const params = new URLSearchParams({
    per_page: String(CONVERSATION_PAGE_SIZE),
    page: String(page),
  })
  if (search.trim()) params.set('search', search.trim())

  return api<PaginatedResponse<ConversationResource>>(
    `${CONVERSATIONS_PATH}?${params.toString()}`,
  )
}

export function createConversation(message?: string) {
  const payload =
    message && message.trim().length > 0 ? { message: message.trim() } : {}

  return api<ResourceResponse<ConversationResource>>(CONVERSATIONS_PATH, {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export function getConversation(id: string, page = 1) {
  const params = new URLSearchParams({
    per_page: String(MESSAGE_PAGE_SIZE),
    page: String(page),
  })

  return api<ConversationDetailResponse>(
    `${CONVERSATIONS_PATH}/${encodeURIComponent(id)}?${params.toString()}`,
  )
}

export function sendConversationMessage(id: string, content: string) {
  return api<ResourceResponse<MessageResource>>(
    `${CONVERSATIONS_PATH}/${encodeURIComponent(id)}/messages`,
    {
      method: 'POST',
      body: JSON.stringify({ content }),
    },
  )
}

export function sendChatMessage(
  id: string,
  content: string,
  clientMessageId?: string,
) {
  const payload: AiChatRequest = {
    content,
    ...(clientMessageId ? { client_message_id: clientMessageId } : {}),
  }

  return api<AiChatResponse>(
    `${CONVERSATIONS_PATH}/${encodeURIComponent(id)}/chat`,
    {
      method: 'POST',
      body: JSON.stringify(payload),
    },
  )
}

export function renameConversation(id: string, title: string) {
  return api<ResourceResponse<ConversationResource>>(
    `${CONVERSATIONS_PATH}/${encodeURIComponent(id)}`,
    {
      method: 'PATCH',
      body: JSON.stringify({ title }),
    },
  )
}

export function setConversationPinned(id: string, pinned: boolean) {
  return api<ResourceResponse<ConversationResource>>(
    `${CONVERSATIONS_PATH}/${encodeURIComponent(id)}/pin`,
    {
      method: 'POST',
      body: JSON.stringify({ pinned }),
    },
  )
}

export function deleteConversation(id: string) {
  return api<void>(`${CONVERSATIONS_PATH}/${encodeURIComponent(id)}`, {
    method: 'DELETE',
  })
}

export function bulkDeleteConversations(ids: string[]) {
  return api<{ data: { deleted_count: number } }>(
    `${CONVERSATIONS_PATH}/bulk-delete`,
    {
      method: 'POST',
      body: JSON.stringify({ ids: ids.map((id) => Number(id)) }),
    },
  )
}
