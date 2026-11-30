import { api } from '@/lib/api'
import type {
  VoiceParseDraftResponse,
  VoiceParseResult,
  VoiceTranscriptionResult,
} from '@/features/smart-input/types'

type VoiceTranscribeApiResponse = {
  message: string
  data: {
    transcript: string
    language: string | null
    duration_seconds: number | null
    model: string | null
  }
}

type VoiceParseApiResponse = {
  message: string
  data: {
    draft: VoiceParseDraftResponse
    model: string
  }
}

function extensionForMimeType(mimeType: string): string {
  const base = mimeType.split(';')[0]?.trim().toLowerCase() ?? ''
  if (base.includes('webm')) return 'webm'
  if (base.includes('ogg')) return 'ogg'
  if (base.includes('mp4') || base.includes('m4a')) return 'm4a'
  if (base.includes('mpeg') || base.includes('mp3')) return 'mp3'
  if (base.includes('wav')) return 'wav'
  if (base.includes('flac')) return 'flac'
  return 'webm'
}

export async function transcribeVoiceAudio(
  blob: Blob,
  mimeType: string,
  signal?: AbortSignal,
): Promise<VoiceTranscriptionResult> {
  const resolvedMime = mimeType || blob.type || 'audio/webm'
  const ext = extensionForMimeType(resolvedMime)
  const file = new File([blob], `voice-recording.${ext}`, {
    type: resolvedMime.split(';')[0] || 'audio/webm',
  })

  const formData = new FormData()
  formData.append('audio', file)

  const response = await api<VoiceTranscribeApiResponse>(
    '/smart-input/voice/transcribe',
    {
      method: 'POST',
      body: formData,
      signal,
    },
  )

  return {
    transcript: response.data.transcript,
    language: response.data.language,
    durationSeconds: response.data.duration_seconds,
    model: response.data.model,
  }
}

export async function parseVoiceTranscript(
  transcript: string,
  signal?: AbortSignal,
): Promise<VoiceParseResult> {
  const response = await api<VoiceParseApiResponse>(
    '/smart-input/voice/parse',
    {
      method: 'POST',
      body: JSON.stringify({ transcript }),
      signal,
    },
  )

  return {
    draft: response.data.draft,
    model: response.data.model,
  }
}
