import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react'
import { api, ApiError } from '@/lib/api'
import { useAuth } from '@/lib/auth'
import type {
  Category,
  Transaction,
  TransactionType,
  Wallet,
  WalletCardTheme,
  WalletGroup,
  WalletIconType,
} from '@/types'

type DataEnvelope<T> = { data: T }

type ApiWallet = {
  id: number
  name: string
  type: Wallet['type']
  group: WalletGroup
  card_theme?: WalletCardTheme
  icon_type?: WalletIconType
  icon_key: string
  has_card_image?: boolean
  balance: number
  is_active?: boolean
}

type ApiCategory = {
  id: number
  name: string
  type: TransactionType
  icon_key: string
  is_active?: boolean
}

type ApiTransactionAllocation = {
  id?: number
  category_id: number
  amount: number
  description?: string | null
  category?: { id: number; name: string; icon_key: string } | null
}

type ApiTransaction = {
  id: number
  wallet_id: number
  category_id: number
  type: TransactionType
  amount: number
  transaction_date: string
  notes: string | null
  is_split?: boolean
  allocations?: ApiTransactionAllocation[]
}

export type NewTransactionInput = Omit<Transaction, 'id'>

interface Store {
  wallets: Wallet[]
  categories: Category[]
  transactions: Transaction[]
  loading: boolean
  error: string | null
  version: number
  refresh: () => Promise<void>
  addTransaction: (tx: NewTransactionInput) => Promise<Transaction>
  removeTransaction: (id: number) => Promise<void>
  restoreTransaction: (tx: Transaction) => Promise<void>
}

const Ctx = createContext<Store | null>(null)

function mapWallet(w: ApiWallet): Wallet {
  return {
    id: w.id,
    name: w.name,
    type: w.type,
    group: w.group,
    cardTheme: w.card_theme ?? 'default',
    iconType: w.icon_type ?? 'preset',
    iconKey: w.icon_key,
    hasCardImage: w.has_card_image ?? false,
    balance: w.balance,
    isActive: w.is_active,
  }
}

function mapCategory(c: ApiCategory): Category {
  return {
    id: c.id,
    name: c.name,
    type: c.type,
    iconKey: c.icon_key,
    isActive: c.is_active,
  }
}

function mapTransaction(t: ApiTransaction): Transaction {
  return {
    id: t.id,
    walletId: t.wallet_id,
    categoryId: t.category_id,
    type: t.type,
    amount: t.amount,
    date: t.transaction_date,
    notes: t.notes ?? undefined,
    isSplit: t.is_split ?? false,
    allocations: t.allocations?.map((allocation) => ({
      id: allocation.id,
      categoryId: allocation.category_id,
      amount: allocation.amount,
      description: allocation.description ?? null,
      category: allocation.category
        ? {
            id: allocation.category.id,
            name: allocation.category.name,
            iconKey: allocation.category.icon_key,
          }
        : null,
    })),
  }
}

function currentMonth(): string {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
  }).format(new Date())
}

export function StoreProvider({ children }: { children: ReactNode }) {
  const { user, loading: authLoading } = useAuth()
  const [wallets, setWallets] = useState<Wallet[]>([])
  const [categories, setCategories] = useState<Category[]>([])
  const [transactions, setTransactions] = useState<Transaction[]>([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [version, setVersion] = useState(0)

  const refresh = useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const month = currentMonth()
      const [walletsRes, categoriesRes, transactionsRes] = await Promise.all([
        api<DataEnvelope<ApiWallet[]>>('/wallets'),
        api<DataEnvelope<ApiCategory[]>>('/categories'),
        api<DataEnvelope<ApiTransaction[]>>(`/transactions?month=${month}`),
      ])
      setWallets(walletsRes.data.map(mapWallet))
      setCategories(categoriesRes.data.map(mapCategory))
      setTransactions(transactionsRes.data.map(mapTransaction))
      setVersion((v) => v + 1)
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : 'Gagal memuat data'
      setError(message)
      throw err
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (authLoading) return
    if (!user) {
      setWallets([])
      setCategories([])
      setTransactions([])
      setError(null)
      setLoading(false)
      return
    }
    void refresh().catch(() => {
      // error sudah di state
    })
  }, [user, authLoading, refresh])

  const addTransaction = useCallback(
    async (data: NewTransactionInput) => {
      const res = await api<DataEnvelope<ApiTransaction>>('/transactions', {
        method: 'POST',
        body: JSON.stringify({
          wallet_id: data.walletId,
          category_id: data.categoryId,
          type: data.type,
          amount: data.amount,
          transaction_date: data.date,
          notes: data.notes ?? null,
          allocations:
            data.allocations && data.allocations.length > 0
              ? data.allocations.map((allocation) => ({
                  category_id: allocation.categoryId,
                  amount: allocation.amount,
                  description: allocation.description ?? null,
                }))
              : undefined,
        }),
      })
      const tx = mapTransaction(res.data)
      await refresh()
      return tx
    },
    [refresh],
  )

  const removeTransaction = useCallback(
    async (id: number) => {
      await api(`/transactions/${id}`, { method: 'DELETE' })
      await refresh()
    },
    [refresh],
  )

  const restoreTransaction = useCallback(
    async (tx: Transaction) => {
      await api(`/transactions/${tx.id}/restore`, { method: 'POST' })
      await refresh()
    },
    [refresh],
  )

  const value = useMemo<Store>(
    () => ({
      wallets,
      categories,
      transactions,
      loading,
      error,
      version,
      refresh,
      addTransaction,
      removeTransaction,
      restoreTransaction,
    }),
    [
      wallets,
      categories,
      transactions,
      loading,
      error,
      version,
      refresh,
      addTransaction,
      removeTransaction,
      restoreTransaction,
    ],
  )

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>
}

export function useStore(): Store {
  const v = useContext(Ctx)
  if (!v) throw new Error('useStore harus di dalam StoreProvider')
  return v
}
