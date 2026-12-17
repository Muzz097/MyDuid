import { api } from '@/lib/api'
import type {
  ResourceResponse,
  SmartActionConfirmResponse,
  SmartActionDraftResource,
  SmartActionStatus,
  SmartActionToolDraft,
  SmartActionType,
} from '@/features/assistant/apiTypes'

const VALID_TYPES = new Set<SmartActionType>([
  'create_transaction',
  'create_budget',
  'update_budget',
  'create_wallet_goal',
  'update_wallet_goal',
])

const VALID_STATUSES = new Set<SmartActionStatus>([
  'pending',
  'confirmed',
  'cancelled',
  'expired',
])

export function parseSmartActions(raw: unknown): SmartActionToolDraft[] {
  if (!Array.isArray(raw)) return []

  const items: SmartActionToolDraft[] = []
  for (const entry of raw) {
    if (!entry || typeof entry !== 'object') continue
    const candidate = entry as Record<string, unknown>
    if (
      typeof candidate.id !== 'string' ||
      candidate.id.trim() === '' ||
      typeof candidate.action_type !== 'string' ||
      !VALID_TYPES.has(candidate.action_type as SmartActionType) ||
      typeof candidate.status !== 'string' ||
      !VALID_STATUSES.has(candidate.status as SmartActionStatus)
    ) {
      continue
    }

    items.push({
      id: candidate.id,
      action_type: candidate.action_type as SmartActionType,
      status: candidate.status as SmartActionStatus,
      expires_at:
        typeof candidate.expires_at === 'string' ? candidate.expires_at : null,
      payload:
        candidate.payload && typeof candidate.payload === 'object'
          ? (candidate.payload as Record<string, unknown>)
          : {},
    })
  }

  return items
}

export function getSmartActionDraft(publicId: string) {
  return api<ResourceResponse<SmartActionDraftResource>>(
    `/ai/smart-actions/${encodeURIComponent(publicId)}`,
  )
}

export function updateSmartActionDraft(
  publicId: string,
  payload: Record<string, unknown>,
) {
  return api<ResourceResponse<SmartActionDraftResource>>(
    `/ai/smart-actions/${encodeURIComponent(publicId)}`,
    {
      method: 'PATCH',
      body: JSON.stringify(payload),
    },
  )
}

export function confirmSmartActionDraft(publicId: string) {
  return api<SmartActionConfirmResponse>(
    `/ai/smart-actions/${encodeURIComponent(publicId)}/confirm`,
    {
      method: 'POST',
    },
  )
}

export function cancelSmartActionDraft(publicId: string) {
  return api<ResourceResponse<SmartActionDraftResource>>(
    `/ai/smart-actions/${encodeURIComponent(publicId)}/cancel`,
    {
      method: 'POST',
    },
  )
}
