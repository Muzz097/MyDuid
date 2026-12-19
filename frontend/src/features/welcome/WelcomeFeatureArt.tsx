import {
  ArrowRightLeft,
  Bot,
  Camera,
  Check,
  Mic,
  PiggyBank,
  Receipt,
  Sparkles,
  Target,
  TrendingUp,
  Wallet,
} from 'lucide-react'
import type { WelcomeFeatureId } from '@/features/welcome/welcomeFeatures'

interface WelcomeFeatureArtProps {
  id: WelcomeFeatureId
}

/**
 * Bespoke, token-driven miniature UI vignettes representing each MyDuid capability.
 * Avoids generic stock imagery and hardcoded colors so every card adapts cleanly
 * to all four themes and light/dark appearance modes.
 */
export function WelcomeFeatureArt({ id }: WelcomeFeatureArtProps) {
  switch (id) {
    case 'smart-scan':
      return (
        <div className="relative flex h-full w-full flex-col items-center justify-start px-5 pt-6">
          <div className="relative w-full max-w-[164px] rounded-[16px] border border-line/80 bg-card/95 p-3.5 shadow-sm">
            {/* Corner scan guides */}
            <span className="absolute -top-1 -left-1 size-3 rounded-tl-md border-t-2 border-l-2 border-brand-500" />
            <span className="absolute -top-1 -right-1 size-3 rounded-tr-md border-t-2 border-r-2 border-brand-500" />
            <span className="absolute -bottom-1 -left-1 size-3 rounded-bl-md border-b-2 border-l-2 border-brand-500" />
            <span className="absolute -bottom-1 -right-1 size-3 rounded-br-md border-b-2 border-r-2 border-brand-500" />

            <div className="mb-2.5 flex items-center justify-between">
              <div className="flex items-center gap-1.5 text-[10px] font-semibold text-ink-soft">
                <Receipt size={12} strokeWidth={1.75} className="text-brand-500" aria-hidden />
                <span>Struk Belanja</span>
              </div>
              <Camera size={11} strokeWidth={1.75} className="text-ink-soft/70" aria-hidden />
            </div>

            <div className="space-y-1.5 border-y border-dashed border-line py-2">
              <div className="flex items-center justify-between text-[10px]">
                <span className="text-ink-soft">Kopi Susu</span>
                <span className="tabular font-semibold text-ink">24.000</span>
              </div>
              <div className="flex items-center justify-between text-[10px]">
                <span className="text-ink-soft">Roti Bakar</span>
                <span className="tabular font-semibold text-ink">18.000</span>
              </div>
            </div>

            <div className="mt-2 flex items-center justify-between">
              <span className="text-[10px] font-medium text-ink-soft">Total</span>
              <span className="tabular text-xs font-bold text-expense-500">Rp42.000</span>
            </div>

            {/* Subtle scan line */}
            <div
              aria-hidden
              className="pointer-events-none absolute inset-x-2 top-[48%] h-[1.5px] rounded-full bg-brand-500/75"
            />
          </div>

          <div className="mt-3 inline-flex items-center gap-1.5 rounded-full border border-income-500/25 bg-income-50/90 px-2.5 py-1 text-[10px] font-semibold text-income-700 dark:bg-income-700/25 dark:text-income-400">
            <Check size={11} strokeWidth={2.5} aria-hidden />
            <span>Draft siap dicek</span>
          </div>
        </div>
      )

    case 'voice-input':
      return (
        <div className="relative flex h-full w-full flex-col items-center justify-start px-5 pt-7">
          <div className="flex size-12 items-center justify-center rounded-full bg-brand-500 text-white shadow-md shadow-brand-500/25">
            <Mic size={20} strokeWidth={1.85} aria-hidden />
          </div>

          {/* Calm waveform */}
          <div className="mt-3.5 flex items-center gap-1" aria-hidden>
            {[10, 18, 28, 20, 32, 16, 24, 14, 22, 12].map((height, idx) => (
              <span
                key={idx}
                className="w-1 rounded-full bg-brand-500/70"
                style={{ height: `${height}px`, opacity: idx % 2 === 0 ? 0.9 : 0.45 }}
              />
            ))}
          </div>

          <div className="mt-3.5 w-full max-w-[172px] rounded-[14px] border border-line/80 bg-card/95 px-3 py-2.5 text-center shadow-sm">
            <p className="text-[10px] leading-relaxed font-medium text-ink">
              &ldquo;Makan siang 35 ribu pakai e-wallet&rdquo;
            </p>
            <div className="mt-2 flex items-center justify-center gap-1.5">
              <span className="rounded-md bg-expense-50 px-1.5 py-0.5 text-[9px] font-semibold text-expense-600 dark:bg-expense-600/20 dark:text-expense-400">
                Rp35.000
              </span>
              <span className="rounded-md bg-muted px-1.5 py-0.5 text-[9px] font-semibold text-ink-soft">
                E-wallet
              </span>
            </div>
          </div>
        </div>
      )

    case 'iai-assistant':
      return (
        <div className="relative flex h-full w-full flex-col justify-start gap-2.5 px-4 pt-6">
          <div className="ml-auto max-w-[82%] rounded-2xl rounded-tr-sm bg-brand-500 px-3 py-2 text-[10px] leading-snug font-medium text-white shadow-sm">
            Pengeluaran makan bulan ini berapa?
          </div>

          <div className="flex items-start gap-2">
            <div className="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-500/12 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
              <Bot size={13} strokeWidth={2} aria-hidden />
            </div>
            <div className="rounded-2xl rounded-tl-sm border border-line/80 bg-card/95 p-2.5 shadow-sm">
              <p className="text-[10px] leading-snug text-ink-soft">
                Total tercatat{' '}
                <strong className="tabular font-bold text-ink">Rp845.000</strong>{' '}
                dari 18 transaksi.
              </p>
              <div className="mt-2 flex items-center gap-1 text-[9px] font-semibold text-brand-600 dark:text-brand-400">
                <Sparkles size={10} strokeWidth={2} aria-hidden />
                <span>Berbasis data akunmu</span>
              </div>
            </div>
          </div>
        </div>
      )

    case 'multi-wallet':
      return (
        <div className="relative flex h-full w-full flex-col items-center justify-start gap-2 px-5 pt-6">
          <div className="w-full rounded-[14px] border border-line/80 bg-card/95 px-3 py-2.5 shadow-sm">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="flex size-6 items-center justify-center rounded-lg bg-brand-500/12 text-brand-600 dark:text-brand-400">
                  <Wallet size={12} strokeWidth={1.85} aria-hidden />
                </span>
                <div>
                  <p className="text-[10px] font-semibold text-ink">Rekening Utama</p>
                  <p className="text-[9px] text-ink-soft">Bank</p>
                </div>
              </div>
              <span className="tabular text-[11px] font-bold text-ink">Rp4,2 jt</span>
            </div>
          </div>

          <div className="flex items-center gap-1 text-[9px] font-semibold text-ink-soft/80">
            <ArrowRightLeft size={11} strokeWidth={2} className="text-brand-500" aria-hidden />
            <span>Transfer rapi</span>
          </div>

          <div className="w-full rounded-[14px] border border-line/80 bg-muted/90 px-3 py-2.5 shadow-xs">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="flex size-6 items-center justify-center rounded-lg bg-income-50 text-income-600 dark:bg-income-700/25 dark:text-income-400">
                  <Wallet size={12} strokeWidth={1.85} aria-hidden />
                </span>
                <div>
                  <p className="text-[10px] font-semibold text-ink">E-Wallet Harian</p>
                  <p className="text-[9px] text-ink-soft">Kas aktif</p>
                </div>
              </div>
              <span className="tabular text-[11px] font-bold text-ink">Rp650 rb</span>
            </div>
          </div>
        </div>
      )

    case 'smart-budget':
      return (
        <div className="relative flex h-full w-full flex-col justify-start gap-2.5 px-5 pt-6">
          <div className="rounded-[16px] border border-line/80 bg-card/95 p-3.5 shadow-sm">
            <div className="mb-3 flex items-center justify-between">
              <div className="flex items-center gap-1.5 text-[10px] font-semibold text-ink">
                <PiggyBank size={13} strokeWidth={1.85} className="text-brand-500" aria-hidden />
                <span>Anggaran Bulan Ini</span>
              </div>
              <span className="tabular text-[10px] font-bold text-income-600 dark:text-income-400">
                Aman
              </span>
            </div>

            <div className="space-y-3">
              <div>
                <div className="mb-1 flex items-center justify-between text-[10px]">
                  <span className="font-medium text-ink-soft">Makan & Minum</span>
                  <span className="tabular font-semibold text-ink">62%</span>
                </div>
                <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                  <div className="h-full w-[62%] rounded-full bg-income-500" />
                </div>
              </div>

              <div>
                <div className="mb-1 flex items-center justify-between text-[10px]">
                  <span className="font-medium text-ink-soft">Transportasi</span>
                  <span className="tabular font-semibold text-warn-700 dark:text-warn-500">
                    86%
                  </span>
                </div>
                <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                  <div className="h-full w-[86%] rounded-full bg-warn-500" />
                </div>
              </div>
            </div>
          </div>
        </div>
      )

    case 'financial-insights':
      return (
        <div className="relative flex h-full w-full flex-col justify-start px-5 pt-6">
          <div className="rounded-[16px] border border-line/80 bg-card/95 p-3.5 shadow-sm">
            <div className="mb-2.5 flex items-center justify-between">
              <div className="flex items-center gap-1.5 text-[10px] font-semibold text-ink">
                <TrendingUp size={13} strokeWidth={1.85} className="text-income-500" aria-hidden />
                <span>Arus Kas</span>
              </div>
              <span className="text-[9px] font-medium text-ink-soft">6 Bulan</span>
            </div>

            <div className="flex h-20 items-end justify-between gap-2 px-1" aria-hidden>
              {[
                { inc: 62, exp: 42 },
                { inc: 74, exp: 48 },
                { inc: 58, exp: 52 },
                { inc: 86, exp: 44 },
                { inc: 92, exp: 50 },
              ].map((bar, idx) => (
                <div key={idx} className="flex h-full flex-1 items-end gap-0.5">
                  <span
                    className="w-full rounded-t-sm bg-income-500/85"
                    style={{ height: `${bar.inc}%` }}
                  />
                  <span
                    className="w-full rounded-t-sm bg-expense-400/85"
                    style={{ height: `${bar.exp}%` }}
                  />
                </div>
              ))}
            </div>

            <div className="mt-2.5 flex items-center justify-center gap-3 text-[9px] font-medium text-ink-soft">
              <span className="inline-flex items-center gap-1">
                <span className="size-1.5 rounded-full bg-income-500" />
                Masuk
              </span>
              <span className="inline-flex items-center gap-1">
                <span className="size-1.5 rounded-full bg-expense-400" />
                Keluar
              </span>
            </div>
          </div>
        </div>
      )

    case 'saving-goals':
      return (
        <div className="relative flex h-full w-full flex-col justify-start px-5 pt-6">
          <div className="rounded-[16px] border border-line/80 bg-card/95 p-3.5 shadow-sm">
            <div className="flex items-center gap-2">
              <span className="flex size-8 items-center justify-center rounded-xl bg-brand-500/12 text-brand-600 dark:text-brand-400">
                <Target size={16} strokeWidth={1.85} aria-hidden />
              </span>
              <div>
                <p className="text-[11px] font-bold text-ink">Dana Darurat</p>
                <p className="text-[9px] text-ink-soft">Target Des 2027</p>
              </div>
            </div>

            <div className="mt-4">
              <div className="mb-1.5 flex items-baseline justify-between">
                <span className="tabular text-xs font-bold text-ink">Rp7,4 jt</span>
                <span className="tabular text-[10px] font-semibold text-brand-600 dark:text-brand-400">
                  74%
                </span>
              </div>
              <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                <div className="h-full w-[74%] rounded-full bg-brand-500" />
              </div>
              <p className="mt-1.5 text-[9px] text-ink-soft">
                dari target <span className="tabular font-medium text-ink">Rp10 jt</span>
              </p>
            </div>
          </div>
        </div>
      )
  }
}
