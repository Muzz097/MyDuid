/**
 * Single source for i-AI visual identity.
 * Replace `IAI_AVATAR_SRC` when the final mascot asset is provided.
 */
export const IAI_AVATAR_SRC = '/maskot.png'

export const IAI_NAME = 'i-AI'
export const IAI_TAGLINE = 'Asisten keuangan pribadi MyDuid'
export const IAI_STATUS_READY = 'Siap membantu memahami keuanganmu'
export const IAI_STATUS_OFFLINE = 'Balasan belum terhubung'

export type SuggestedQuestionCategory =
  | 'analisis'
  | 'kondisi'
  | 'perencanaan'
  | 'simulasi'

export type SuggestedQuestion = {
  id: string
  category: SuggestedQuestionCategory
  categoryLabel: string
  question: string
}

export const SUGGESTED_QUESTIONS: SuggestedQuestion[] = [
  {
    id: 'analisis-1',
    category: 'analisis',
    categoryLabel: 'Analisis',
    question: 'Apa pengeluaran terbesarku bulan ini?',
  },
  {
    id: 'kondisi-1',
    category: 'kondisi',
    categoryLabel: 'Kondisi keuangan',
    question: 'Bagaimana kondisi keuanganku saat ini?',
  },
  {
    id: 'perencanaan-1',
    category: 'perencanaan',
    categoryLabel: 'Perencanaan',
    question: 'Bantu aku merencanakan tabungan.',
  },
  {
    id: 'simulasi-1',
    category: 'simulasi',
    categoryLabel: 'Simulasi',
    question: 'Apakah aku mampu membeli barang seharga Rp450.000?',
  },
]
