import { useCallback, useMemo, useRef, useState } from 'react'
import { DEMO_CONVERSATIONS } from '@/features/assistant/demoData'
import { groupConversations } from '@/features/assistant/groupConversations'
import type { ChatMessage, Conversation } from '@/features/assistant/types'

function createId(prefix: string): string {
  return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
}

function titleFromText(text: string): string {
  const cleaned = text.trim().replace(/\s+/g, ' ')
  if (cleaned.length <= 42) return cleaned
  return `${cleaned.slice(0, 42).trim()}…`
}

export function useAssistantChat() {
  const [conversations, setConversations] = useState<Conversation[]>(DEMO_CONVERSATIONS)
  const [activeId, setActiveId] = useState<string | null>(null)
  const [draft, setDraft] = useState('')
  const [searchQuery, setSearchQuery] = useState('')
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [composerNotice, setComposerNotice] = useState<string | null>(null)
  const composerRef = useRef<HTMLTextAreaElement | null>(null)

  const activeConversation = useMemo(
    () => conversations.find((c) => c.id === activeId) ?? null,
    [conversations, activeId],
  )

  const filteredConversations = useMemo(() => {
    const q = searchQuery.trim().toLowerCase()
    if (!q) return conversations
    return conversations.filter(
      (c) =>
        c.title.toLowerCase().includes(q) ||
        c.preview.toLowerCase().includes(q),
    )
  }, [conversations, searchQuery])

  const conversationGroups = useMemo(
    () => groupConversations(filteredConversations),
    [filteredConversations],
  )

  const focusComposer = useCallback(() => {
    requestAnimationFrame(() => {
      composerRef.current?.focus()
    })
  }, [])

  const startNewConversation = useCallback(() => {
    setActiveId(null)
    setDraft('')
    setComposerNotice(null)
    setSidebarOpen(false)
    focusComposer()
  }, [focusComposer])

  const selectConversation = useCallback((id: string) => {
    setActiveId(id)
    setComposerNotice(null)
    setSidebarOpen(false)
  }, [])

  const deleteConversation = useCallback((id: string) => {
    setConversations((prev) => prev.filter((c) => c.id !== id))
    setActiveId((current) => (current === id ? null : current))
  }, [])

  const renameConversation = useCallback((id: string, title: string) => {
    const nextTitle = title.trim()
    if (!nextTitle) return
    setConversations((prev) =>
      prev.map((c) => (c.id === id ? { ...c, title: nextTitle } : c)),
    )
  }, [])

  const applySuggestedQuestion = useCallback(
    (question: string) => {
      setDraft(question)
      setComposerNotice(null)
      focusComposer()
    },
    [focusComposer],
  )

  const sendDraft = useCallback(() => {
    const text = draft.trim()
    if (!text) return

    const now = new Date().toISOString()
    const userMessage: ChatMessage = {
      id: createId('msg'),
      role: 'user',
      content: text,
      createdAt: now,
    }

    const systemNotice: ChatMessage = {
      id: createId('sys'),
      role: 'system',
      content:
        'Pesan ini belum dikirim ke server. Balasan i-AI akan tersedia setelah fitur terhubung.',
      createdAt: now,
    }

    setConversations((prev) => {
      if (activeId) {
        return prev.map((c) => {
          if (c.id !== activeId) return c
          return {
            ...c,
            title: c.messages.length === 0 ? titleFromText(text) : c.title,
            preview: text,
            updatedAt: now,
            messages: [...c.messages, userMessage, systemNotice],
          }
        })
      }

      const conversation: Conversation = {
        id: createId('conv'),
        title: titleFromText(text),
        preview: text,
        updatedAt: now,
        messages: [userMessage, systemNotice],
      }
      setActiveId(conversation.id)
      return [conversation, ...prev]
    })

    setDraft('')
    setComposerNotice('Pesan disimpan secara lokal untuk pratinjau UI. Belum ada pemrosesan AI.')
    focusComposer()
  }, [activeId, draft, focusComposer])

  return {
    conversations,
    conversationGroups,
    activeConversation,
    activeId,
    draft,
    setDraft,
    searchQuery,
    setSearchQuery,
    sidebarOpen,
    setSidebarOpen,
    composerNotice,
    composerRef,
    startNewConversation,
    selectConversation,
    deleteConversation,
    renameConversation,
    applySuggestedQuestion,
    sendDraft,
    focusComposer,
  }
}

export type AssistantChatController = ReturnType<typeof useAssistantChat>
