import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { ApiError } from '@/lib/api'
import {
  createConversation as createConversationRequest,
  deleteConversation as deleteConversationRequest,
  getConversation,
  listConversations,
  renameConversation as renameConversationRequest,
  sendConversationMessage,
  setConversationPinned,
} from '@/features/assistant/conversationApi'
import type {
  ConversationDetailResponse,
  ConversationResource,
  MessageResource,
} from '@/features/assistant/apiTypes'
import { groupConversations } from '@/features/assistant/groupConversations'
import type { ChatMessage, Conversation } from '@/features/assistant/types'

type MessagePagination = {
  currentPage: number
  lastPage: number
  hasMore: boolean
}

type ConversationListStatus = {
  revision: number
  error: string | null
}

const EMPTY_CONVERSATIONS: Conversation[] = []

function mapConversation(resource: ConversationResource): Conversation {
  return {
    id: String(resource.id),
    title: resource.title,
    updatedAt: resource.updated_at,
    preview: resource.preview ?? 'Belum ada pesan',
    messages: [],
    pinned: resource.pinned,
    messageCount: resource.message_count,
  }
}

function mapMessage(resource: MessageResource): ChatMessage {
  return {
    id: String(resource.id),
    role: resource.role,
    content: resource.content,
    createdAt: resource.created_at,
  }
}

function mapDetail(response: ConversationDetailResponse): Conversation {
  return {
    ...mapConversation(response.data),
    messages: response.data.messages.map(mapMessage),
  }
}

function errorMessage(error: unknown): string {
  if (!(error instanceof ApiError)) {
    return 'Terjadi kendala. Silakan coba lagi.'
  }

  if (error.status === 0) return error.message
  if (error.status === 401) return 'Sesi berakhir. Silakan masuk kembali.'
  if (error.status === 403) return 'Anda tidak memiliki akses ke percakapan ini.'
  if (error.status === 404) return 'Percakapan tidak ditemukan atau sudah dihapus.'
  if (error.status === 422) {
    const validationMessage = Object.values(error.errors ?? {})
      .flat()
      .find((message) => message.trim().length > 0)
    return validationMessage ?? 'Data percakapan tidak valid.'
  }
  if (error.status === 429) return 'Terlalu banyak permintaan. Coba lagi sebentar.'
  return 'Layanan percakapan sedang bermasalah. Silakan coba lagi.'
}

function mergeConversations(
  current: Conversation[],
  incoming: Conversation[],
): Conversation[] {
  const byId = new Map(current.map((conversation) => [conversation.id, conversation]))
  for (const conversation of incoming) {
    byId.set(conversation.id, {
      ...byId.get(conversation.id),
      ...conversation,
      messages: byId.get(conversation.id)?.messages ?? conversation.messages,
    })
  }
  return [...byId.values()].sort(
    (a, b) => new Date(b.updatedAt).getTime() - new Date(a.updatedAt).getTime(),
  )
}

function updateConversation(
  current: Conversation[],
  next: Conversation,
): Conversation[] {
  return [next, ...current.filter((conversation) => conversation.id !== next.id)]
}

export function useAssistantChat(userId: number | null) {
  const [conversationsState, setConversationsState] = useState<Conversation[]>([])
  const [conversationsRevision, setConversationsRevision] = useState(-1)
  const [activeIdState, setActiveIdState] = useState<string | null>(null)
  const [activeDetail, setActiveDetail] = useState<Conversation | null>(null)
  const [messagePagination, setMessagePagination] = useState<MessagePagination>({
    currentPage: 1,
    lastPage: 1,
    hasMore: false,
  })
  const [draft, setDraft] = useState('')
  const [searchQuery, setSearchQuery] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [searchRevision, setSearchRevision] = useState(0)
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [composerNotice, setComposerNotice] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)
  const [detailError, setDetailError] = useState<string | null>(null)
  const [listStatus, setListStatus] = useState<ConversationListStatus>({
    revision: -1,
    error: null,
  })
  const [listLoadingMore, setListLoadingMore] = useState(false)
  const [detailLoading, setDetailLoading] = useState(false)
  const [olderMessagesLoading, setOlderMessagesLoading] = useState(false)
  const [sending, setSending] = useState(false)
  const [busyConversationId, setBusyConversationId] = useState<string | null>(null)
  const [listPage, setListPage] = useState({
    revision: -1,
    currentPage: 1,
    lastPage: 1,
  })
  const composerRef = useRef<HTMLTextAreaElement | null>(null)
  const activeIdRef = useRef<string | null>(null)
  const listRequestRef = useRef(0)
  const detailRequestRef = useRef(0)
  const sendLockRef = useRef(false)

  const conversations =
    userId !== null && conversationsRevision === searchRevision
      ? conversationsState
      : EMPTY_CONVERSATIONS
  const activeId = activeIdState
  const activeConversation =
    activeDetail?.id === activeId ? activeDetail : null
  const listLoading =
    userId !== null && listStatus.revision !== searchRevision
  const listError =
    listStatus.revision === searchRevision ? listStatus.error : null

  useEffect(() => {
    if (searchQuery === debouncedSearch) return
    const timeout = window.setTimeout(() => {
      setDebouncedSearch(searchQuery)
      setSearchRevision((revision) => revision + 1)
    }, 300)
    return () => window.clearTimeout(timeout)
  }, [debouncedSearch, searchQuery])

  useEffect(() => {
    const requestId = ++listRequestRef.current
    if (userId === null) return

    void listConversations(debouncedSearch)
      .then((response) => {
        if (requestId !== listRequestRef.current) return
        setConversationsState(response.data.map(mapConversation))
        setConversationsRevision(searchRevision)
        setListPage({
          revision: searchRevision,
          currentPage: response.meta.current_page,
          lastPage: response.meta.last_page,
        })
        setListStatus({ revision: searchRevision, error: null })
      })
      .catch((error: unknown) => {
        if (requestId !== listRequestRef.current) return
        setConversationsState([])
        setConversationsRevision(searchRevision)
        setListPage({
          revision: searchRevision,
          currentPage: 1,
          lastPage: 1,
        })
        setListStatus({
          revision: searchRevision,
          error: errorMessage(error),
        })
      })

    return () => {
      if (requestId === listRequestRef.current) listRequestRef.current += 1
    }
  }, [userId, debouncedSearch, searchRevision])

  useEffect(
    () => () => {
      listRequestRef.current += 1
      detailRequestRef.current += 1
    },
    [],
  )

  const focusComposer = useCallback(() => {
    requestAnimationFrame(() => composerRef.current?.focus())
  }, [])

  const refreshConversations = useCallback(async () => {
    const requestId = ++listRequestRef.current
    const query = debouncedSearch
    try {
      const response = await listConversations(query)
      if (requestId !== listRequestRef.current || userId === null) return
      setConversationsState(response.data.map(mapConversation))
      setConversationsRevision(searchRevision)
      setListPage({
        revision: searchRevision,
        currentPage: response.meta.current_page,
        lastPage: response.meta.last_page,
      })
      setListStatus({ revision: searchRevision, error: null })
    } catch (error) {
      if (requestId === listRequestRef.current) {
        setListStatus({
          revision: searchRevision,
          error: errorMessage(error),
        })
      }
    }
  }, [debouncedSearch, searchRevision, userId])

  const loadMoreConversations = useCallback(async () => {
    if (
      userId === null ||
      listLoadingMore ||
      listLoading ||
      listPage.revision !== searchRevision ||
      listPage.currentPage >= listPage.lastPage
    ) {
      return
    }

    const requestId = ++listRequestRef.current
    setListLoadingMore(true)
    setListStatus((current) =>
      current.revision === searchRevision
        ? { ...current, error: null }
        : current,
    )
    try {
      const response = await listConversations(
        debouncedSearch,
        listPage.currentPage + 1,
      )
      if (requestId !== listRequestRef.current || userId === null) return
      setConversationsState((current) =>
        mergeConversations(current, response.data.map(mapConversation)),
      )
      setListPage({
        revision: searchRevision,
        currentPage: response.meta.current_page,
        lastPage: response.meta.last_page,
      })
      setListStatus({ revision: searchRevision, error: null })
    } catch (error) {
      if (requestId === listRequestRef.current) {
        setListStatus({
          revision: searchRevision,
          error: errorMessage(error),
        })
      }
    } finally {
      if (requestId === listRequestRef.current) setListLoadingMore(false)
    }
  }, [
    debouncedSearch,
    listLoading,
    listLoadingMore,
    searchRevision,
    listPage.currentPage,
    listPage.revision,
    listPage.lastPage,
    userId,
  ])

  const startNewConversation = useCallback(() => {
    detailRequestRef.current += 1
    activeIdRef.current = null
    setActiveIdState(null)
    setActiveDetail(null)
    setMessagePagination({ currentPage: 1, lastPage: 1, hasMore: false })
    setDraft('')
    setActionError(null)
    setDetailError(null)
    setComposerNotice(null)
    setSidebarOpen(false)
    setDetailLoading(false)
    focusComposer()
  }, [focusComposer])

  const selectConversation = useCallback(
    async (id: string) => {
      if (activeIdRef.current === id && activeDetail?.id === id) {
        setSidebarOpen(false)
        return
      }

      const requestId = ++detailRequestRef.current
      activeIdRef.current = id
      setActiveIdState(id)
      setActiveDetail(null)
      setDetailLoading(true)
      setDetailError(null)
      setActionError(null)
      setComposerNotice(null)
      setSidebarOpen(false)

      try {
        const response = await getConversation(id)
        if (
          requestId !== detailRequestRef.current ||
          activeIdRef.current !== id
        ) {
          return
        }
        const detail = mapDetail(response)
        setActiveDetail(detail)
        setMessagePagination({
          currentPage: response.meta.messages.current_page,
          lastPage: response.meta.messages.last_page,
          hasMore: response.meta.messages.has_more,
        })
        setConversationsState((current) =>
          updateConversation(current, {
            ...detail,
            messages: [],
          }),
        )
      } catch (error) {
        if (
          requestId === detailRequestRef.current &&
          activeIdRef.current === id
        ) {
          setDetailError(errorMessage(error))
        }
      } finally {
        if (
          requestId === detailRequestRef.current &&
          activeIdRef.current === id
        ) {
          setDetailLoading(false)
        }
      }
    },
    [activeDetail?.id],
  )

  const loadOlderMessages = useCallback(async () => {
    const id = activeIdRef.current
    if (!id || !messagePagination.hasMore || olderMessagesLoading) return

    const requestId = detailRequestRef.current
    const nextPage = messagePagination.currentPage + 1
    setOlderMessagesLoading(true)
    setActionError(null)
    try {
      const response = await getConversation(id, nextPage)
      if (
        requestId !== detailRequestRef.current ||
        activeIdRef.current !== id
      ) {
        return
      }
      const older = response.data.messages.map(mapMessage)
      setActiveDetail((current) => {
        if (!current || current.id !== id) return current
        const existingIds = new Set(current.messages.map((message) => message.id))
        return {
          ...current,
          messages: [
            ...older.filter((message) => !existingIds.has(message.id)),
            ...current.messages,
          ],
        }
      })
      setMessagePagination({
        currentPage: response.meta.messages.current_page,
        lastPage: response.meta.messages.last_page,
        hasMore: response.meta.messages.has_more,
      })
    } catch (error) {
      if (
        requestId === detailRequestRef.current &&
        activeIdRef.current === id
      ) {
        setActionError(errorMessage(error))
      }
    } finally {
      if (
        requestId === detailRequestRef.current &&
        activeIdRef.current === id
      ) {
        setOlderMessagesLoading(false)
      }
    }
  }, [
    messagePagination.currentPage,
    messagePagination.hasMore,
    olderMessagesLoading,
  ])

  const renameConversation = useCallback(
    async (id: string, title: string): Promise<boolean> => {
      const nextTitle = title.trim()
      if (!nextTitle || nextTitle.length > 120) {
        setActionError('Judul harus diisi dan maksimal 120 karakter.')
        return false
      }

      setBusyConversationId(id)
      setActionError(null)
      try {
        const response = await renameConversationRequest(id, nextTitle)
        const updated = mapConversation(response.data)
        setConversationsState((current) => updateConversation(current, updated))
        setActiveDetail((current) =>
          current?.id === id ? { ...current, ...updated } : current,
        )
        return true
      } catch (error) {
        setActionError(errorMessage(error))
        return false
      } finally {
        setBusyConversationId(null)
      }
    },
    [],
  )

  const togglePinned = useCallback(
    async (id: string, pinned: boolean): Promise<boolean> => {
      setBusyConversationId(id)
      setActionError(null)
      try {
        const response = await setConversationPinned(id, pinned)
        const updated = mapConversation(response.data)
        setConversationsState((current) => updateConversation(current, updated))
        setActiveDetail((current) =>
          current?.id === id ? { ...current, ...updated } : current,
        )
        return true
      } catch (error) {
        setActionError(errorMessage(error))
        return false
      } finally {
        setBusyConversationId(null)
      }
    },
    [],
  )

  const deleteConversation = useCallback(
    async (id: string): Promise<boolean> => {
      setBusyConversationId(id)
      setActionError(null)
      try {
        await deleteConversationRequest(id)
        setConversationsState((current) =>
          current.filter((conversation) => conversation.id !== id),
        )
        if (activeIdRef.current === id) {
          detailRequestRef.current += 1
          activeIdRef.current = null
          setActiveIdState(null)
          setActiveDetail(null)
          setDetailLoading(false)
          setMessagePagination({ currentPage: 1, lastPage: 1, hasMore: false })
          setComposerNotice(null)
        }
        return true
      } catch (error) {
        setActionError(errorMessage(error))
        return false
      } finally {
        setBusyConversationId(null)
      }
    },
    [],
  )

  const applySuggestedQuestion = useCallback(
    (question: string) => {
      setDraft(question)
      setActionError(null)
      setComposerNotice(null)
      focusComposer()
    },
    [focusComposer],
  )

  const sendDraft = useCallback(async () => {
    const text = draft.trim()
    if (!text || sendLockRef.current || userId === null) return
    if (text.length > 10000) {
      setActionError('Pesan maksimal 10000 karakter.')
      return
    }

    sendLockRef.current = true
    let shouldRefreshConversations = false
    setSending(true)
    setActionError(null)
    setComposerNotice(null)

    try {
      let id = activeIdRef.current
      if (id === null) {
        const createdResponse = await createConversationRequest(text)
        const created = mapConversation(createdResponse.data)
        id = created.id
        activeIdRef.current = id
        setActiveIdState(id)
        setConversationsState((current) => updateConversation(current, created))
        setDraft('')
        setComposerNotice('Pesan berhasil disimpan. i-AI belum terhubung.')
        setDetailLoading(true)
        setDetailError(null)

        const detailRequestId = ++detailRequestRef.current
        try {
          const detailResponse = await getConversation(id)
          if (
            detailRequestId === detailRequestRef.current &&
            activeIdRef.current === id
          ) {
            const detail = mapDetail(detailResponse)
            setActiveDetail(detail)
            setMessagePagination({
              currentPage: detailResponse.meta.messages.current_page,
              lastPage: detailResponse.meta.messages.last_page,
              hasMore: detailResponse.meta.messages.has_more,
            })
            setConversationsState((current) =>
              updateConversation(current, { ...detail, messages: [] }),
            )
          }
        } catch {
          if (
            detailRequestId === detailRequestRef.current &&
            activeIdRef.current === id
          ) {
            setDetailError(
              'Pesan sudah tersimpan, tetapi riwayat belum dapat dimuat. Coba muat ulang percakapan.',
            )
          }
        } finally {
          if (
            detailRequestId === detailRequestRef.current &&
            activeIdRef.current === id
          ) {
            setDetailLoading(false)
          }
        }
      } else {
        shouldRefreshConversations = true
        const response = await sendConversationMessage(id, text)
        const message = mapMessage(response.data)
        setActiveDetail((current) => {
          if (!current || current.id !== id) return current
          if (current.messages.some((item) => item.id === message.id)) return current
          return {
            ...current,
            title:
              current.messageCount === 0
                ? text.length > 60
                  ? `${text.slice(0, 59).trim()}…`
                  : text
                : current.title,
            preview: text,
            updatedAt: message.createdAt,
            messageCount: current.messageCount + 1,
            messages: [...current.messages, message],
          }
        })
        setConversationsState((current) => {
          const existing = current.find((conversation) => conversation.id === id)
          if (!existing) return current
          return updateConversation(current, {
            ...existing,
            title:
              existing.messageCount === 0
                ? text.length > 60
                  ? `${text.slice(0, 59).trim()}…`
                  : text
                : existing.title,
            preview: text,
            updatedAt: message.createdAt,
            messageCount: existing.messageCount + 1,
          })
        })
        setDraft('')
        setComposerNotice('Pesan berhasil disimpan. i-AI belum terhubung.')
      }

      setSidebarOpen(false)
      if (shouldRefreshConversations) void refreshConversations()
      focusComposer()
    } catch (error) {
      setActionError(errorMessage(error))
    } finally {
      sendLockRef.current = false
      setSending(false)
    }
  }, [draft, focusComposer, refreshConversations, userId])

  const conversationGroups = useMemo(
    () => groupConversations(conversations),
    [conversations],
  )
  const hasMoreConversations =
    listPage.revision === searchRevision &&
    listPage.currentPage < listPage.lastPage
  const composerDisabled =
    sending ||
    detailLoading ||
    userId === null ||
    (activeId !== null && activeConversation === null)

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
    actionError,
    listError,
    detailError,
    listLoading,
    listLoadingMore,
    detailLoading,
    olderMessagesLoading,
    sending,
    busyConversationId,
    hasMoreConversations,
    hasOlderMessages: messagePagination.hasMore,
    composerDisabled,
    startNewConversation,
    selectConversation,
    loadOlderMessages,
    loadMoreConversations,
    renameConversation,
    togglePinned,
    deleteConversation,
    applySuggestedQuestion,
    sendDraft,
    focusComposer,
    retryActiveConversation: activeId
      ? () => void selectConversation(activeId)
      : undefined,
  }
}

export type AssistantChatController = ReturnType<typeof useAssistantChat>
