import { useCallback, useEffect, useRef, useState } from 'react'

const PREFERRED_MIME_TYPES = [
  'audio/webm;codecs=opus',
  'audio/webm',
  'audio/ogg;codecs=opus',
  'audio/ogg',
  'audio/mp4;codecs=mp4a.40.2',
  'audio/mp4',
  'audio/mpeg',
  'audio/wav',
] as const

export type VoiceRecorderErrorKind =
  | 'permission_denied'
  | 'no_microphone'
  | 'unsupported'
  | 'recording_failed'

export type VoiceRecorderResult = {
  blob: Blob
  mimeType: string
  durationSeconds: number
}

export type VoiceRecorderError = {
  kind: VoiceRecorderErrorKind
  message: string
}

export function selectSupportedAudioMimeType(): string | null {
  if (typeof window === 'undefined' || typeof MediaRecorder === 'undefined') {
    return null
  }
  if (typeof MediaRecorder.isTypeSupported !== 'function') {
    return ''
  }
  for (const candidate of PREFERRED_MIME_TYPES) {
    if (MediaRecorder.isTypeSupported(candidate)) {
      return candidate
    }
  }
  return null
}

function mapMicrophoneError(err: unknown): VoiceRecorderError {
  if (err instanceof DOMException) {
    if (
      err.name === 'NotAllowedError' ||
      err.name === 'PermissionDeniedError' ||
      err.name === 'SecurityError'
    ) {
      return {
        kind: 'permission_denied',
        message:
          'Izin mikrofon ditolak. Aktifkan izin mikrofon pada pengaturan browser Anda atau gunakan Catat Manual.',
      }
    }
    if (
      err.name === 'NotFoundError' ||
      err.name === 'DevicesNotFoundError' ||
      err.name === 'OverconstrainedError'
    ) {
      return {
        kind: 'no_microphone',
        message:
          'Mikrofon tidak ditemukan di perangkat ini. Anda tetap dapat menggunakan Catat Manual.',
      }
    }
    if (err.name === 'NotReadableError' || err.name === 'TrackStartError') {
      return {
        kind: 'recording_failed',
        message:
          'Mikrofon sedang digunakan aplikasi lain atau tidak dapat diakses saat ini.',
      }
    }
    if (err.name === 'NotSupportedError') {
      return {
        kind: 'unsupported',
        message:
          'Browser atau perangkat ini belum mendukung format perekaman audio.',
      }
    }
  }

  return {
    kind: 'recording_failed',
    message:
      'Gagal memulai perekaman suara. Silakan periksa mikrofon Anda dan coba lagi.',
  }
}

export function useVoiceRecorder(active: boolean) {
  const [isRecording, setIsRecording] = useState(false)
  const [durationSeconds, setDurationSeconds] = useState(0)
  const [activeMimeType, setActiveMimeType] = useState<string | null>(null)

  const streamRef = useRef<MediaStream | null>(null)
  const recorderRef = useRef<MediaRecorder | null>(null)
  const chunksRef = useRef<Blob[]>([])
  const timerRef = useRef<number | null>(null)
  const startedAtRef = useRef<number>(0)
  const cancelledRef = useRef(false)
  const resolveStopRef = useRef<((result: VoiceRecorderResult | null) => void) | null>(
    null,
  )

  const clearTimer = useCallback(() => {
    if (timerRef.current !== null) {
      window.clearInterval(timerRef.current)
      timerRef.current = null
    }
  }, [])

  const stopAllTracks = useCallback(() => {
    const stream = streamRef.current
    if (stream) {
      for (const track of stream.getTracks()) {
        track.stop()
      }
      streamRef.current = null
    }
  }, [])

  const cancelRecording = useCallback(() => {
    cancelledRef.current = true
    clearTimer()
    const recorder = recorderRef.current
    recorderRef.current = null
    chunksRef.current = []
    if (recorder && recorder.state !== 'inactive') {
      try {
        recorder.stop()
      } catch {
        // Ignore stop errors during cleanup
      }
    }
    stopAllTracks()
    setIsRecording(false)
    setDurationSeconds(0)
    if (resolveStopRef.current) {
      resolveStopRef.current(null)
      resolveStopRef.current = null
    }
  }, [clearTimer, stopAllTracks])

  // Stop all tracks when panel closes or switches away from voice mode
  useEffect(() => {
    if (!active) {
      cancelRecording()
    }
  }, [active, cancelRecording])

  // Guaranteed cleanup on unmount
  useEffect(() => {
    return () => {
      cancelledRef.current = true
      if (timerRef.current !== null) {
        window.clearInterval(timerRef.current)
        timerRef.current = null
      }
      const recorder = recorderRef.current
      recorderRef.current = null
      if (recorder && recorder.state !== 'inactive') {
        try {
          recorder.stop()
        } catch {
          // Ignore stop errors on unmount
        }
      }
      const stream = streamRef.current
      if (stream) {
        for (const track of stream.getTracks()) {
          track.stop()
        }
        streamRef.current = null
      }
    }
  }, [])

  const startRecording = useCallback(async (): Promise<VoiceRecorderError | null> => {
    if (
      typeof window === 'undefined' ||
      !navigator.mediaDevices ||
      typeof navigator.mediaDevices.getUserMedia !== 'function' ||
      typeof MediaRecorder === 'undefined'
    ) {
      return {
        kind: 'unsupported',
        message:
          'Browser ini belum mendukung perekaman suara langsung. Anda dapat menggunakan Catat Manual.',
      }
    }

    const chosenMime = selectSupportedAudioMimeType()
    if (chosenMime === null) {
      return {
        kind: 'unsupported',
        message:
          'Tidak ditemukan format audio yang didukung browser ini untuk merekam suara.',
      }
    }

    // Clean up any previous stream before starting a new one
    cancelRecording()
    cancelledRef.current = false

    let stream: MediaStream
    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: true })
    } catch (err) {
      return mapMicrophoneError(err)
    }

    streamRef.current = stream

    let recorder: MediaRecorder
    try {
      recorder = chosenMime
        ? new MediaRecorder(stream, { mimeType: chosenMime })
        : new MediaRecorder(stream)
    } catch (err) {
      stopAllTracks()
      return mapMicrophoneError(err)
    }

    const resolvedMime = recorder.mimeType || chosenMime || 'audio/webm'
    setActiveMimeType(resolvedMime)
    recorderRef.current = recorder
    chunksRef.current = []

    recorder.ondataavailable = (event: BlobEvent) => {
      if (event.data && event.data.size > 0) {
        chunksRef.current.push(event.data)
      }
    }

    recorder.onerror = () => {
      clearTimer()
      stopAllTracks()
      setIsRecording(false)
      if (resolveStopRef.current) {
        resolveStopRef.current(null)
        resolveStopRef.current = null
      }
    }

    recorder.onstop = () => {
      clearTimer()
      stopAllTracks()
      setIsRecording(false)

      const wasCancelled = cancelledRef.current
      const chunks = chunksRef.current
      chunksRef.current = []
      recorderRef.current = null

      const elapsed = Math.max(
        1,
        Math.round((Date.now() - startedAtRef.current) / 1000),
      )

      if (wasCancelled || chunks.length === 0) {
        if (resolveStopRef.current) {
          resolveStopRef.current(null)
          resolveStopRef.current = null
        }
        return
      }

      const blob = new Blob(chunks, { type: resolvedMime })
      if (resolveStopRef.current) {
        resolveStopRef.current(
          blob.size > 0
            ? {
                blob,
                mimeType: resolvedMime,
                durationSeconds: elapsed,
              }
            : null,
        )
        resolveStopRef.current = null
      }
    }

    try {
      startedAtRef.current = Date.now()
      setDurationSeconds(0)
      setIsRecording(true)
      recorder.start(250)
      timerRef.current = window.setInterval(() => {
        setDurationSeconds(
          Math.floor((Date.now() - startedAtRef.current) / 1000),
        )
      }, 500)
      return null
    } catch (err) {
      clearTimer()
      stopAllTracks()
      setIsRecording(false)
      return mapMicrophoneError(err)
    }
  }, [cancelRecording, clearTimer, stopAllTracks])

  const stopRecording = useCallback((): Promise<VoiceRecorderResult | null> => {
    const recorder = recorderRef.current
    if (!recorder || recorder.state === 'inactive') {
      stopAllTracks()
      setIsRecording(false)
      return Promise.resolve(null)
    }

    return new Promise((resolve) => {
      resolveStopRef.current = resolve
      try {
        recorder.stop()
      } catch {
        clearTimer()
        stopAllTracks()
        setIsRecording(false)
        resolveStopRef.current = null
        resolve(null)
      }
    })
  }, [clearTimer, stopAllTracks])

  return {
    isRecording,
    durationSeconds,
    activeMimeType,
    startRecording,
    stopRecording,
    cancelRecording,
  }
}
