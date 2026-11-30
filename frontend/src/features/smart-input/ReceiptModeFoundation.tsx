import { Camera, CheckCircle2, FileText, ImageUp, Info } from 'lucide-react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import type { SmartInputStage } from '@/features/smart-input/types'

type ReceiptModeFoundationProps = {
  stage: SmartInputStage
  onFallbackManual: () => void
}

const STAGE_LABEL: Record<SmartInputStage, string> = {
  idle: 'Siap memindai',
  permission_needed: 'Izin kamera diperlukan',
  capturing: 'Mengambil gambar',
  processing: 'Membaca struk',
  parsing: 'Menyusun draft',
  draft_ready: 'Draft siap diperiksa',
  needs_review: 'Perlu diperiksa',
  confirming: 'Siap disimpan',
  possible_duplicate: 'Periksa kemungkinan duplikat',
  save_pending: 'Menyimpan transaksi',
  save_success: 'Transaksi tersimpan',
  error: 'Gagal memproses',
  cancelled: 'Dibatalkan',
}

export function ReceiptModeFoundation({
  stage,
  onFallbackManual,
}: ReceiptModeFoundationProps) {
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

      {/* Camera / Upload Frame Placeholder */}
      <div className="rounded-[var(--radius-card)] border border-dashed border-line bg-muted/40 p-5 text-center">
        <div className="mx-auto mb-3 flex size-12 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
          <Camera size={24} strokeWidth={1.75} aria-hidden />
        </div>
        <h3 className="text-sm font-semibold text-ink">
          Area Pemindaian Struk
        </h3>
        <p className="mt-1 text-xs leading-relaxed text-ink-soft">
          Pastikan nama toko, tanggal, dan total terlihat jelas sebelum diproses menjadi draft transaksi.
        </p>

        <div className="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
          <Button
            variant="outline"
            size="md"
            disabled
            leftIcon={<Camera size={16} strokeWidth={1.75} aria-hidden />}
            aria-describedby="receipt-ocr-status"
          >
            Ambil Foto
          </Button>
          <Button
            variant="outline"
            size="md"
            disabled
            leftIcon={<ImageUp size={16} strokeWidth={1.75} aria-hidden />}
            aria-describedby="receipt-ocr-status"
          >
            Unggah Gambar
          </Button>
        </div>

        <p
          id="receipt-ocr-status"
          className="mt-3 inline-flex items-center justify-center gap-1.5 text-xs text-ink-soft"
        >
          <Info size={13} strokeWidth={1.75} aria-hidden />
          <span>Pembacaan struk otomatis (OCR) akan hadir pada tahap berikutnya.</span>
        </p>
      </div>

      {/* Workflow Preview Steps */}
      <div className="rounded-[var(--radius-card)] border border-line bg-card p-4">
        <p className="text-xs font-semibold uppercase tracking-wide text-ink-soft">
          Alur i-AI untuk Struk
        </p>
        <ul className="mt-2.5 space-y-2 text-xs text-ink-soft">
          <li className="flex items-start gap-2">
            <FileText size={14} strokeWidth={1.75} className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400" aria-hidden />
            <span>Membaca merchant, tanggal, dan total dari foto struk.</span>
          </li>
          <li className="flex items-start gap-2">
            <CheckCircle2 size={14} strokeWidth={1.75} className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400" aria-hidden />
            <span>Menyusun draft untuk Anda periksa dan konfirmasi sebelum disimpan.</span>
          </li>
        </ul>
      </div>

      <div className="flex flex-col gap-2 pt-1">
        <Button variant="primary" size="md" fullWidth onClick={onFallbackManual}>
          Catat Manual Sekarang
        </Button>
      </div>
    </div>
  )
}
