import type { LucideIcon } from 'lucide-react'
import {
  Bot,
  Camera,
  Mic,
  PiggyBank,
  Target,
  TrendingUp,
  Wallet,
} from 'lucide-react'

export type WelcomeFeatureId =
  | 'smart-scan'
  | 'voice-input'
  | 'iai-assistant'
  | 'multi-wallet'
  | 'smart-budget'
  | 'financial-insights'
  | 'saving-goals'

export interface WelcomeFeature {
  id: WelcomeFeatureId
  indexLabel: string
  pillar: string
  title: string
  cardLabel: string
  description: string
  mascotTip: string
  icon: LucideIcon
}

export const INITIAL_MASCOT_COPY =
  'Yuk, kenalan dengan fitur-fitur pintar MyDuid!'

export const WELCOME_FEATURES: readonly WelcomeFeature[] = [
  {
    id: 'smart-scan',
    indexLabel: '01 / 07',
    pillar: 'Fast Input',
    title: 'Smart Scan',
    cardLabel: 'Scan Struk',
    description:
      'Foto struk belanja untuk diubah menjadi draft transaksi otomatis. Kamu tetap memeriksa dan mengonfirmasi sebelum disimpan.',
    mascotTip: 'Tinggal foto struk, draft langsung siap diperiksa.',
    icon: Camera,
  },
  {
    id: 'voice-input',
    indexLabel: '02 / 07',
    pillar: 'Fast Input',
    title: 'Voice Input',
    cardLabel: 'Catat Suara',
    description:
      'Rekam catatan transaksi dengan suaramu secara alami. Hasil transkripsi disusun menjadi draft rapi yang siap kamu cek.',
    mascotTip: 'Lagi sibuk? Ceritakan saja pengeluaranmu pakai suara.',
    icon: Mic,
  },
  {
    id: 'iai-assistant',
    indexLabel: '03 / 07',
    pillar: 'Smart Understanding',
    title: 'i-AI Assistant',
    cardLabel: 'Asisten Keuangan',
    description:
      'Tanyakan kondisi keuanganmu lewat percakapan. Jawaban i-AI selalu berbasis data akun yang terverifikasi, bukan tebakan.',
    mascotTip: 'Mau tahu pengeluaran terbesar bulan ini? Tanya i-AI!',
    icon: Bot,
  },
  {
    id: 'multi-wallet',
    indexLabel: '04 / 07',
    pillar: 'Financial Control',
    title: 'Multi Wallet',
    cardLabel: 'Banyak Dompet',
    description:
      'Pisahkan saldo kas, rekening bank, dan e-wallet dalam satu tempat. Transfer antar dompet tercatat rapi tanpa mengacaukan arus kas.',
    mascotTip: 'Semua sumber uangmu rapi dalam satu pandangan.',
    icon: Wallet,
  },
  {
    id: 'smart-budget',
    indexLabel: '05 / 07',
    pillar: 'Financial Planning',
    title: 'Smart Budget',
    cardLabel: 'Atur Anggaran',
    description:
      'Tetapkan batas pengeluaran bulanan per kategori dan pantau progresnya dengan indikator status yang tenang dan jelas.',
    mascotTip: 'Pantau anggaran sebelum lewat batas, tanpa stres.',
    icon: PiggyBank,
  },
  {
    id: 'financial-insights',
    indexLabel: '06 / 07',
    pillar: 'Smart Understanding',
    title: 'Financial Insights',
    cardLabel: 'Laporan & Pola',
    description:
      'Pahami pola pemasukan dan pengeluaran lewat grafik ringkas, perbandingan periode, dan ringkasan bulanan yang mudah dibaca.',
    mascotTip: 'Lihat ke mana uangmu pergi dengan lebih jernih.',
    icon: TrendingUp,
  },
  {
    id: 'saving-goals',
    indexLabel: '07 / 07',
    pillar: 'Financial Planning',
    title: 'Saving Goals',
    cardLabel: 'Target Tabungan',
    description:
      'Rencanakan target tabungan langsung di dompet tabunganmu lengkap dengan nominal tujuan, tenggat waktu, dan progres nyata.',
    mascotTip: 'Langkah kecil hari ini bikin target besarmu makin dekat.',
    icon: Target,
  },
] as const
