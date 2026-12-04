import { api } from '@/lib/api'
import type { VoiceParseResult } from '@/features/smart-input/types'

type ReceiptParseApiResponse = {
  message: string
  data: VoiceParseResult
}

export async function optimizeReceiptImage(image: File): Promise<File> {
  if (typeof createImageBitmap === 'function') {
    try {
      const bitmap = await createImageBitmap(image, { imageOrientation: 'from-image' })
      try {
        const maxDimension = 2200
        const scale = Math.min(1, maxDimension / Math.max(bitmap.width, bitmap.height))
        const width = Math.max(1, Math.round(bitmap.width * scale))
        const height = Math.max(1, Math.round(bitmap.height * scale))
        const canvas = document.createElement('canvas')
        canvas.width = width
        canvas.height = height
        const context = canvas.getContext('2d')
        if (!context) return image
        context.fillStyle = '#ffffff'
        context.fillRect(0, 0, width, height)
        context.drawImage(bitmap, 0, 0, width, height)

        let quality = 0.88
        let blob: Blob | null = null
        for (let attempt = 0; attempt < 5; attempt += 1) {
          blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', quality),
          )
          if (!blob) break
          if (blob.size <= 1_800_000) break
          quality -= 0.1
        }
        if (!blob || blob.size === 0) return image
        return new File([blob], 'receipt-optimized.jpg', {
          type: 'image/jpeg',
          lastModified: Date.now(),
        })
      } finally {
        bitmap.close()
      }
    } catch {
      return image
    }
  }
  return image
}

export async function parseReceiptImage(
  image: File,
  signal?: AbortSignal,
): Promise<VoiceParseResult> {
  const optimizedImage = await optimizeReceiptImage(image)
  const formData = new FormData()
  formData.append('image', optimizedImage)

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
