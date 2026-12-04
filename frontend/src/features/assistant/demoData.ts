import type { Conversation } from '@/features/assistant/types'

/**
 * DEMO / CONTOH — seeded only to exercise conversation list grouping and bubble layout.
 * Not connected to user financial data or any backend.
 */
export const DEMO_CONVERSATIONS: Conversation[] = [
  {
    id: 'demo-today-1',
    title: 'Ringkasan pengeluaran minggu ini',
    preview: 'CONTOH: Apa ringkasan pengeluaranku minggu ini?',
    updatedAt: new Date().toISOString(),
    isDemo: true,
    messages: [
      {
        id: 'demo-msg-1',
        role: 'user',
        content: 'Apa ringkasan pengeluaranku minggu ini?',
        createdAt: new Date().toISOString(),
        isDemo: true,
      },
      {
        id: 'demo-msg-2',
        role: 'assistant',
        content:
          'Ini contoh tampilan balasan i-AI. Analisis keuangan sungguhan belum tersedia pada tahap ini.',
        createdAt: new Date().toISOString(),
        isDemo: true,
      },
    ],
  },
  {
    id: 'demo-yesterday-1',
    title: 'Rencana anggaran makan',
    preview: 'CONTOH: Bantu buat anggaran makan bulanan.',
    updatedAt: new Date(Date.now() - 24 * 60 * 60 * 1000).toISOString(),
    isDemo: true,
    messages: [
      {
        id: 'demo-msg-3',
        role: 'user',
        content: 'Bantu buat anggaran makan bulanan.',
        createdAt: new Date(Date.now() - 24 * 60 * 60 * 1000).toISOString(),
        isDemo: true,
      },
    ],
  },
  {
    id: 'demo-week-1',
    title: 'Simulasi beli gadget',
    preview: 'CONTOH: Apakah aku mampu membeli gadget Rp3.000.000?',
    updatedAt: new Date(Date.now() - 3 * 24 * 60 * 60 * 1000).toISOString(),
    isDemo: true,
    messages: [
      {
        id: 'demo-msg-4',
        role: 'user',
        content: 'Apakah aku mampu membeli gadget Rp3.000.000?',
        createdAt: new Date(Date.now() - 3 * 24 * 60 * 60 * 1000).toISOString(),
        isDemo: true,
      },
    ],
  },
]
