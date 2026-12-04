import { api } from '@/lib/api'
import type {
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

export function createConversation(message: string) {
  return api<ResourceResponse<ConversationResource>>(CONVERSATIONS_PATH, {
    method: 'POST',
    body: JSON.stringify({ message }),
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
