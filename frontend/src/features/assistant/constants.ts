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
  | 'umum'
  | 'pengelolaan'
  | 'tabungan'
  | 'perencanaan'

export type SuggestedQuestion = {
  id: string
  category: SuggestedQuestionCategory
  categoryLabel: string
  question: string
}

export const SUGGESTED_QUESTIONS: SuggestedQuestion[] = [
  {
    id: 'umum-1',
    category: 'umum',
    categoryLabel: 'Mulai',
    question: 'Halo i-AI, apa yang bisa kamu bantu?',
  },
  {
    id: 'pengelolaan-1',
    category: 'pengelolaan',
    categoryLabel: 'Pengelolaan',
    question: 'Bagaimana cara mengatur keuangan pribadi?',
  },
  {
    id: 'tabungan-1',
    category: 'tabungan',
    categoryLabel: 'Tabungan',
    question: 'Apa tips sederhana untuk mulai menabung?',
  },
  {
    id: 'perencanaan-1',
    category: 'perencanaan',
    categoryLabel: 'Perencanaan',
    question: 'Bantu aku membuat rencana keuangan sederhana.',
  },
]
