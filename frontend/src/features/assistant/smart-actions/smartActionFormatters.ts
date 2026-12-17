const MONTH_NAMES_ID = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
]

export function formatMonthYearId(year: unknown, month: unknown): string {
  const y = typeof year === 'number' ? year : Number(year)
  const m = typeof month === 'number' ? month : Number(month)
  if (!Number.isInteger(y) || !Number.isInteger(m) || m < 1 || m > 12) {
    return '-'
  }
  return `${MONTH_NAMES_ID[m - 1]} ${y}`
}

export function formatDateId(iso: unknown): string {
  if (typeof iso !== 'string' || iso.trim() === '') return '-'
  try {
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(new Date(`${iso}T00:00:00+07:00`))
  } catch {
    return iso
  }
}

export function readNumber(value: unknown): number | null {
  if (typeof value === 'number' && Number.isFinite(value)) return value
  if (typeof value === 'string' && value.trim() !== '') {
    const parsed = Number(value)
    return Number.isFinite(parsed) ? parsed : null
  }
  return null
}

export function readString(value: unknown): string | null {
  return typeof value === 'string' && value.trim() !== '' ? value.trim() : null
}

export const MONTH_OPTIONS = MONTH_NAMES_ID.map((label, index) => ({
  value: index + 1,
  label,
}))
