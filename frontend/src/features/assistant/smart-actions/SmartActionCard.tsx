import { useCallback, useEffect, useState } from 'react'
import {
  AlertCircle,
  Check,
  Pencil,
  RotateCcw,
  Sparkles,
  X,
} from 'lucide-react'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/ConfirmDialog'
import { useToast } from '@/components/ui/Toast'
import type {
  SmartActionConfirmedBudget,
  SmartActionConfirmedTransaction,
  SmartActionConfirmedWalletGoal,
  SmartActionDraftResource,
  SmartActionToolDraft,
  SmartActionType,
} from '@/features/assistant/apiTypes'
import {
  cancelSmartActionDraft,
  confirmSmartActionDraft,
  getSmartActionDraft,
} from '@/features/assistant/smartActionApi'
import { BudgetDraftCard } from '@/features/assistant/smart-actions/BudgetDraftCard'
import { SmartActionEditor } from '@/features/assistant/smart-actions/SmartActionEditor'
import { SmartActionStatus } from '@/features/assistant/smart-actions/SmartActionStatus'
import { TransactionDraftCard } from '@/features/assistant/smart-actions/TransactionDraftCard'
import { WalletGoalDraftCard } from '@/features/assistant/smart-actions/WalletGoalDraftCard'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/cn'
import { useStore } from '@/lib/store'

type SmartActionCardProps = {
  initialDraft: SmartActionToolDraft
  className?: string
}

const ACTION_TITLES: Record<SmartActionType, string> = {
  create_transaction: 'Draft Transaksi',
  create_budget: 'Draft Anggaran Baru',
  update_budget: 'Draft Ubah Anggaran',
  create_wallet_goal: 'Draft Goal Tabungan',
  update_wallet_goal: 'Draft Ubah Goal Tabungan',
}

const CONFIRM_DESCRIPTIONS: Record<SmartActionType, string> = {
  create_transaction:
    'Transaksi ini akan dicatat dan saldo dompet terkait akan diperbarui sesuai data draft.',
  create_budget:
    'Anggaran baru ini akan disimpan ke daftar anggaran Anda pada periode yang tertera.',
  update_budget:
    'Batas anggaran akan diperbarui sesuai nominal baru pada draft.',
  create_wallet_goal:
    'Goal tabungan baru akan dibuat pada dompet Tabungan terkait dengan saldo awal saat ini.',
  update_wallet_goal:
    'Perubahan nama, target, atau tenggat goal tabungan akan disimpan.',
}

export function SmartActionCard({
  initialDraft,
  className,
}: SmartActionCardProps) {
  const toast = useToast()
  const { refresh: refreshFinance } = useStore()

  const [liveDraft, setLiveDraft] = useState<SmartActionDraftResource | null>(
    null,
  )
  const [confirmedTx, setConfirmedTx] =
    useState<SmartActionConfirmedTransaction | null>(null)
  const [confirmedBudget, setConfirmedBudget] =
    useState<SmartActionConfirmedBudget | null>(null)
  const [confirmedGoal, setConfirmedGoal] =
    useState<SmartActionConfirmedWalletGoal | null>(null)

  const [syncing, setSyncing] = useState(true)
  const [syncError, setSyncError] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)
  const [busyAction, setBusyAction] = useState<'confirm' | 'cancel' | null>(
    null,
  )
  const [editorOpen, setEditorOpen] = useState(false)
  const [confirmOpen, setConfirmOpen] = useState(false)

  const fetchAuthoritativeDraft = useCallback(async () => {
    setSyncing(true)
    setSyncError(null)
    try {
      const response = await getSmartActionDraft(initialDraft.id)
      setLiveDraft(response.data)
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) {
        setSyncError('Draft tidak ditemukan atau sudah tidak tersedia.')
      } else {
        setSyncError('Gagal menyinkronkan status draft terbaru.')
      }
    } finally {
      setSyncing(false)
    }
  }, [initialDraft.id])

  useEffect(() => {
    let active = true
    async function load() {
      setSyncing(true)
      setSyncError(null)
      try {
        const response = await getSmartActionDraft(initialDraft.id)
        if (active) {
          setLiveDraft(response.data)
        }
      } catch (error) {
        if (active) {
          if (error instanceof ApiError && error.status === 404) {
            setSyncError('Draft tidak ditemukan atau sudah tidak tersedia.')
          } else {
            setSyncError('Gagal menyinkronkan status draft terbaru.')
          }
        }
      } finally {
        if (active) setSyncing(false)
      }
    }
    void load()
    return () => {
      active = false
    }
  }, [initialDraft.id])

  const activeDraft = liveDraft ?? initialDraft
  const status = activeDraft.status
  const isPending = status === 'pending'
  const isBusy = busyAction !== null

  function handleConflict(
    conflictDraft: SmartActionDraftResource | null,
    message: string,
  ) {
    if (conflictDraft) {
      setLiveDraft(conflictDraft)
    } else {
      void fetchAuthoritativeDraft()
    }
    setActionError(message)
  }

  async function handleConfirm() {
    if (isBusy || !isPending) return
    setBusyAction('confirm')
    setActionError(null)
    try {
      const response = await confirmSmartActionDraft(activeDraft.id)
      setLiveDraft(response.data.draft)
      if (response.data.transaction) {
        setConfirmedTx(response.data.transaction)
      }
      if (response.data.budget) {
        setConfirmedBudget(response.data.budget)
      }
      if (response.data.wallet_goal) {
        setConfirmedGoal(response.data.wallet_goal)
      }
      setConfirmOpen(false)
      void refreshFinance().catch(() => undefined)
      toast.show({
        type: 'success',
        message: 'Tindakan berhasil disimpan',
      })
    } catch (error) {
      setConfirmOpen(false)
      if (error instanceof ApiError) {
        if (error.status === 409) {
          const conflictDraft =
            error.data &&
            typeof error.data === 'object' &&
            'draft' in error.data
              ? ((error.data as { draft?: SmartActionDraftResource }).draft ??
                null)
              : null
          handleConflict(conflictDraft, error.message)
          return
        }
        if (error.status === 422 && error.errors) {
          const first = Object.values(error.errors)
            .flat()
            .find((msg) => msg.trim().length > 0)
          setActionError(first ?? error.message)
          return
        }
        setActionError(error.message)
      } else {
        setActionError('Gagal mengonfirmasi draft. Silakan coba lagi.')
      }
    } finally {
      setBusyAction(null)
    }
  }

  async function handleCancel() {
    if (isBusy || !isPending) return
    setBusyAction('cancel')
    setActionError(null)
    try {
      const response = await cancelSmartActionDraft(activeDraft.id)
      setLiveDraft(response.data)
      toast.show({
        type: 'info',
        message: 'Draft dibatalkan',
      })
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        const conflictDraft =
          error.data &&
          typeof error.data === 'object' &&
          'draft' in error.data
            ? ((error.data as { draft?: SmartActionDraftResource }).draft ??
              null)
            : null
        handleConflict(conflictDraft, error.message)
        return
      }
      setActionError(
        error instanceof ApiError
          ? error.message
          : 'Gagal membatalkan draft. Silakan coba lagi.',
      )
    } finally {
      setBusyAction(null)
    }
  }

  return (
    <article
      aria-label={ACTION_TITLES[activeDraft.action_type]}
      className={cn(
        'w-full max-w-[30rem] rounded-2xl border border-line bg-card p-4 shadow-xs transition-[border-color,box-shadow] duration-200 hover:border-brand-300/70 hover:shadow-sm motion-safe:animate-fade-up',
        status === 'confirmed' &&
          'border-income-300/80 dark:border-income-800/60',
        status === 'cancelled' && 'opacity-85',
        className,
      )}
    >
      {/* Header */}
      <header className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-1.5 text-xs font-semibold text-ink">
          <Sparkles
            size={14}
            className="shrink-0 text-brand-500"
            aria-hidden
          />
          <span>{ACTION_TITLES[activeDraft.action_type]}</span>
        </div>
        <SmartActionStatus status={status} />
      </header>

      {/* Body per action type */}
      {activeDraft.action_type === 'create_transaction' ? (
        <TransactionDraftCard
          draft={activeDraft}
          confirmedTransaction={confirmedTx}
        />
      ) : activeDraft.action_type === 'create_budget' ||
        activeDraft.action_type === 'update_budget' ? (
        <BudgetDraftCard
          draft={activeDraft}
          confirmedBudget={confirmedBudget}
        />
      ) : (
        <WalletGoalDraftCard
          draft={activeDraft}
          confirmedGoal={confirmedGoal}
        />
      )}

      {/* Lifecycle hints */}
      {isPending ? (
        <p className="mt-3 text-[11px] leading-relaxed text-ink-soft">
          Belum ada perubahan yang disimpan sebelum Anda menekan Konfirmasi.
        </p>
      ) : null}

      {status === 'expired' ? (
        <p className="mt-3 text-[11px] leading-relaxed text-danger-600 dark:text-danger-400">
          Draft ini sudah melewati batas waktu dan tidak dapat dikonfirmasi.
          Silakan minta i-AI menyiapkan draft baru.
        </p>
      ) : null}

      {/* Sync / Action errors */}
      {syncError ? (
        <div
          className="mt-3 flex items-center justify-between gap-2 rounded-lg border border-warning-300/80 bg-warning-50 px-2.5 py-2 text-xs text-warning-700 dark:border-warning-700/60 dark:bg-warning-950/30 dark:text-warning-300"
          role="status"
        >
          <span className="truncate">{syncError}</span>
          <button
            type="button"
            onClick={() => void fetchAuthoritativeDraft()}
            disabled={syncing}
            className="inline-flex shrink-0 items-center gap-1 font-medium underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400"
          >
            <RotateCcw size={12} aria-hidden />
            Muat ulang
          </button>
        </div>
      ) : null}

      {actionError ? (
        <div
          className="mt-3 flex items-start gap-2 rounded-lg border border-danger-300 bg-danger-50 px-2.5 py-2 text-xs text-danger-700 dark:border-danger-700 dark:bg-danger-950/30 dark:text-danger-300"
          role="alert"
        >
          <AlertCircle size={14} className="mt-0.5 shrink-0" aria-hidden />
          <span>{actionError}</span>
        </div>
      ) : null}

      {/* Pending Action Bar */}
      {isPending ? (
        <div className="mt-3.5 flex flex-wrap items-center justify-end gap-2 border-t border-line/70 pt-3">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            disabled={isBusy}
            loading={busyAction === 'cancel'}
            onClick={() => void handleCancel()}
            className="min-h-11 px-3 text-ink-soft hover:text-danger-600"
          >
            <X size={14} aria-hidden />
            Batalkan
          </Button>
          <Button
            type="button"
            variant="secondary"
            size="sm"
            disabled={isBusy || !liveDraft}
            onClick={() => {
              setActionError(null)
              setEditorOpen(true)
            }}
            className="min-h-11 px-3.5"
          >
            <Pencil size={14} aria-hidden />
            Ubah
          </Button>
          <Button
            type="button"
            variant="primary"
            size="sm"
            disabled={isBusy || syncing}
            loading={busyAction === 'confirm'}
            onClick={() => {
              setActionError(null)
              setConfirmOpen(true)
            }}
            className="min-h-11 px-4"
          >
            <Check size={14} aria-hidden />
            Konfirmasi
          </Button>
        </div>
      ) : null}

      {/* Editor Sheet */}
      {liveDraft ? (
        <SmartActionEditor
          open={editorOpen}
          draft={liveDraft}
          onClose={() => setEditorOpen(false)}
          onUpdated={(updated) => {
            setLiveDraft(updated)
            toast.show({
              type: 'success',
              message: 'Draft diperbarui',
            })
          }}
          onConflict={handleConflict}
        />
      ) : null}

      {/* Brief Confirmation Dialog */}
      <ConfirmDialog
        open={confirmOpen}
        title={`Konfirmasi ${ACTION_TITLES[activeDraft.action_type]}?`}
        description={CONFIRM_DESCRIPTIONS[activeDraft.action_type]}
        confirmLabel="Ya, Simpan"
        cancelLabel="Periksa Lagi"
        onClose={() => {
          if (!isBusy) setConfirmOpen(false)
        }}
        onConfirm={handleConfirm}
      />
    </article>
  )
}
