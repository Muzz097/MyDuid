import { api } from '@/lib/api'
import type { VoiceParseResult } from '@/features/smart-input/types'

type ReceiptParseApiResponse = {
  message: string
  data: VoiceParseResult
}

export async function parseReceiptImage(
  image: File,
  signal?: AbortSignal,
): Promise<VoiceParseResult> {
  const formData = new FormData()
  formData.append('image', image)

  const response = await api<ReceiptParseApiResponse>(
    '/smart-input/receipt/parse',
    {
      method: 'POST',
      body: formData,
      signal,
    },
  )

  return {
    draft: response.data.draft,
    model: response.data.model,
  }
}
