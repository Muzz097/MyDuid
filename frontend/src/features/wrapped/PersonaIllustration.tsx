import { useState } from 'react'
import { Image as ImageIcon } from 'lucide-react'
import { cn } from '@/lib/cn'
import { PERSONA_TITLES } from './copy'
import type { WrappedPersonaCode } from './types'

/**
 * Konfigurasi lokasi aset ilustrasi untuk 7 julukan Wrapped.
 * Letakkan file gambar (PNG/WebP/SVG) di `frontend/public/assets/wrapped/`
 * sesuai nama file di bawah ini agar otomatis tampil menggantikan placeholder.
 */
export const PERSONA_ASSET_PATHS: Record<WrappedPersonaCode, string> = {
  calm_saver: '/assets/wrapped/persona-calm_saver.png',
  budget_keeper: '/assets/wrapped/persona-budget_keeper.png',
  recovery_month: '/assets/wrapped/persona-recovery_month.png',
  moment_hunter: '/assets/wrapped/persona-moment_hunter.png',
  weekend_king: '/assets/wrapped/persona-weekend_king.png',
  routine: '/assets/wrapped/persona-routine.png',
  explorer: '/assets/wrapped/persona-explorer.png',
}

type PersonaIllustrationProps = {
  code: WrappedPersonaCode
  className?: string
}

export function PersonaIllustration({
  code,
  className,
}: PersonaIllustrationProps) {
  const [failed, setFailed] = useState(false)
  const src = PERSONA_ASSET_PATHS[code]
  const title = PERSONA_TITLES[code]

  return (
    <div
      className={cn(
        'relative flex aspect-[4/3] w-full max-w-[240px] items-center justify-center overflow-hidden rounded-[var(--radius-card)] border border-line/80 bg-card/60 backdrop-blur-sm',
        className,
      )}
    >
      {!failed ? (
        <img
          src={src}
          alt={`Ilustrasi ${title}`}
          onError={() => setFailed(true)}
          className="size-full object-contain p-2"
        />
      ) : (
        <div
          aria-hidden="true"
          className="flex flex-col items-center justify-center gap-2 px-4 text-center text-ink-soft/75"
        >
          <div className="flex size-10 items-center justify-center rounded-full border border-dashed border-line bg-muted/60">
            <ImageIcon className="size-4" aria-hidden="true" />
          </div>
          <span className="text-[11px] font-medium tracking-wide">
            {title}
          </span>
        </div>
      )}
    </div>
  )
}
