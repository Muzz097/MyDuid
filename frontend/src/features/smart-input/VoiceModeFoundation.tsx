import { CheckCircle2, Info, MessageSquareQuote, Mic } from 'lucide-react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import type { SmartInputStage } from '@/features/smart-input/types'

type VoiceModeFoundationProps = {
  stage: SmartInputStage
  onFallbackManual: () => void
}

const STAGE_LABEL: Record<SmartInputStage, string> = {
  idle: 'Siap merekam',
  permission_needed: 'Izin mikrofon diperlukan',
  capturing: 'Merekam suara',
  processing: 'Memproses transkrip',
  draft_ready: 'Draft siap diperiksa',
  needs_review: 'Perlu diperiksa',
  possible_duplicate: 'Periksa kemungkinan duplikat',
  save_pending: 'Menyimpan transaksi',
  save_success: 'Transaksi tersimpan',
  error: 'Gagal memproses',
  cancelled: 'Dibatalkan',
}

export function VoiceModeFoundation({
  stage,
  onFallbackManual,
}: VoiceModeFoundationProps) {
  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between gap-2">
        <Badge variant="neutral" dot>
          {STAGE_LABEL[stage]}
        </Badge>
        <span className="text-xs font-medium text-ink-soft">
          Tahap: Fondasi UI
        </span>
      </div>

      {/* Voice Capture Placeholder */}
      <div className="rounded-[var(--radius-card)] border border-dashed border-line bg-muted/40 p-5 text-center">
        <div className="mx-auto mb-3 flex size-14 items-center justify-center rounded-full bg-brand-500/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
          <Mic size={24} strokeWidth={1.75} aria-hidden />
        </div>
        <h3 className="text-sm font-semibold text-ink">
          Rekam Transaksi dengan Suara
        </h3>
        <p className="mt-1 text-xs leading-relaxed text-ink-soft">
          Sebutkan jenis transaksi, nominal, dan dompet yang digunakan. Mikrofon tidak aktif sebelum Anda memulai.
        </p>

        <div className="mt-4">
          <Button
            variant="outline"
            size="md"
            fullWidth
            disabled
            leftIcon={<Mic size={16} strokeWidth={1.75} aria-hidden />}
            aria-describedby="voice-input-status"
          >
            Mulai Rekam
          </Button>
        </div>

        <p
          id="voice-input-status"
          className="mt-3 inline-flex items-center justify-center gap-1.5 text-xs text-ink-soft"
        >
          <Info size={13} strokeWidth={1.75} aria-hidden />
          <span>Pengenalan suara otomatis akan hadir pada tahap berikutnya.</span>
        </p>
      </div>

      {/* Example Utterance */}
      <div className="rounded-[var(--radius-card)] border border-line bg-card p-4">
        <div className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-ink-soft">
          <MessageSquareQuote size={14} strokeWidth={1.75} aria-hidden />
          <span>Contoh Format Ucapan</span>
        </div>
        <p className="mt-2 rounded-[var(--radius-control)] bg-muted/60 px-3 py-2 text-xs italic text-ink">
          “Beli kopi Rp25.000 di Kopi Kenangan, pakai Jago.”
        </p>
        <p className="mt-2 flex items-start gap-2 text-xs text-ink-soft">
          <CheckCircle2 size={14} strokeWidth={1.75} className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400" aria-hidden />
          <span>Transkrip dan draft akan selalu ditampilkan untuk Anda periksa sebelum disimpan.</span>
        </p>
      </div>

      <div className="flex flex-col gap-2 pt-1">
        <Button variant="primary" size="md" fullWidth onClick={onFallbackManual}>
          Catat Manual Sekarang
        </Button>
      </div>
    </div>
  )
}
