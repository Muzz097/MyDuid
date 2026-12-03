import { useCallback, useEffect, useRef, useState } from 'react'

type SpeechRecognitionAlternativeLike = {
  transcript: string
  confidence: number
}

type SpeechRecognitionResultLike = {
  isFinal: boolean
  length: number
  [index: number]: SpeechRecognitionAlternativeLike
}

type SpeechRecognitionResultListLike = {
  length: number
  [index: number]: SpeechRecognitionResultLike
}

type SpeechRecognitionEventLike = Event & {
  resultIndex: number
  results: SpeechRecognitionResultListLike
}

type SpeechRecognitionErrorEventLike = Event & {
  error: string
  message?: string
}

type SpeechRecognitionInstance = EventTarget & {
  lang: string
  interimResults: boolean
  continuous: boolean
  onresult: ((event: SpeechRecognitionEventLike) => void) | null
  onerror: ((event: SpeechRecognitionErrorEventLike) => void) | null
  onend: (() => void) | null
  start: () => void
  stop: () => void
  abort: () => void
}

type SpeechRecognitionConstructor = new () => SpeechRecognitionInstance

declare global {
  interface Window {
    SpeechRecognition?: SpeechRecognitionConstructor
    webkitSpeechRecognition?: SpeechRecognitionConstructor
  }
}

function getSpeechRecognitionConstructor(): SpeechRecognitionConstructor | null {
  if (typeof window === 'undefined') return null
  return window.SpeechRecognition ?? window.webkitSpeechRecognition ?? null
}

function mapSpeechError(errorCode: string): string {
  switch (errorCode) {
    case 'not-allowed':
    case 'service-not-allowed':
      return 'Pengenalan suara langsung tidak diizinkan oleh browser.'
    case 'audio-capture':
      return 'Mikrofon tidak dapat dipakai bersamaan untuk transkrip langsung.'
    case 'network':
      return 'Layanan transkrip langsung browser tidak dapat dijangkau.'
    default:
      return 'Transkrip langsung terhenti sementara.'
  }
}

export function useLiveTranscript(active: boolean) {
  const [supported] = useState<boolean>(
    () => getSpeechRecognitionConstructor() !== null,
  )
  const [finalText, setFinalText] = useState('')
  const [interimText, setInterimText] = useState('')
  const [error, setError] = useState<string | null>(null)

  const recognitionRef = useRef<SpeechRecognitionInstance | null>(null)
  const shouldContinueRef = useRef(false)
  const finalTextRef = useRef('')
  const restartTimerRef = useRef<number | null>(null)
  const stopResolveRef = useRef<((text: string) => void) | null>(null)
  const stopTimerRef = useRef<number | null>(null)

  const clearRestartTimer = useCallback(() => {
    if (restartTimerRef.current !== null) {
      window.clearTimeout(restartTimerRef.current)
      restartTimerRef.current = null
    }
  }, [])

  const clearStopTimer = useCallback(() => {
    if (stopTimerRef.current !== null) {
      window.clearTimeout(stopTimerRef.current)
      stopTimerRef.current = null
    }
  }, [])

  const detachAndAbort = useCallback(() => {
    clearRestartTimer()
    clearStopTimer()
    const recognition = recognitionRef.current
    recognitionRef.current = null
    if (recognition) {
      recognition.onresult = null
      recognition.onerror = null
      recognition.onend = null
      try {
        recognition.abort()
      } catch {
        // Ignore abort errors during cleanup
      }
    }
    if (stopResolveRef.current) {
      stopResolveRef.current(finalTextRef.current.trim())
      stopResolveRef.current = null
    }
  }, [clearRestartTimer, clearStopTimer])

  const reset = useCallback(() => {
    shouldContinueRef.current = false
    detachAndAbort()
    finalTextRef.current = ''
    setFinalText('')
    setInterimText('')
    setError(null)
  }, [detachAndAbort])

  const stop = useCallback((): Promise<string> => {
    shouldContinueRef.current = false
    clearRestartTimer()
    const recognition = recognitionRef.current
    setInterimText('')
    if (!recognition) {
      return Promise.resolve(finalTextRef.current.trim())
    }

    return new Promise((resolve) => {
      stopResolveRef.current = resolve
      clearStopTimer()
      stopTimerRef.current = window.setTimeout(() => {
        stopResolveRef.current = null
        stopTimerRef.current = null
        try {
          recognition.abort()
        } catch {
          // Ignore abort errors while resolving the final transcript
        }
        recognitionRef.current = null
        resolve(finalTextRef.current.trim())
      }, 1200)

      try {
        recognition.stop()
      } catch {
        try {
          recognition.abort()
        } catch {
          // Ignore stop/abort errors
        }
        stopResolveRef.current = null
        clearStopTimer()
        recognitionRef.current = null
        resolve(finalTextRef.current.trim())
      }
    })
  }, [clearRestartTimer, clearStopTimer])

  const startSession = useCallback(() => {
    const Recognition = getSpeechRecognitionConstructor()
    if (!Recognition) return

    detachAndAbort()

    try {
      const recognition = new Recognition()
      recognition.lang = 'id-ID'
      recognition.interimResults = true
      recognition.continuous = true

      recognition.onresult = (event: SpeechRecognitionEventLike) => {
        let interim = ''
        let appendedFinal = ''

        for (let i = event.resultIndex; i < event.results.length; i += 1) {
          const result = event.results[i]
          const transcript = result?.[0]?.transcript?.trim() ?? ''
          if (!transcript) continue

          if (result.isFinal) {
            appendedFinal = appendedFinal
              ? `${appendedFinal} ${transcript}`
              : transcript
          } else {
            interim = interim ? `${interim} ${transcript}` : transcript
          }
        }

        if (appendedFinal) {
          finalTextRef.current = finalTextRef.current
            ? `${finalTextRef.current} ${appendedFinal}`
            : appendedFinal
          setFinalText(finalTextRef.current)
        }
        setInterimText(interim)
      }

      recognition.onerror = (event: SpeechRecognitionErrorEventLike) => {
        // Ignore benign no-speech / aborted events so auto-restart can continue
        if (event.error === 'no-speech' || event.error === 'aborted') {
          return
        }

        // Fatal permission/capture errors stop auto-restart without blocking MediaRecorder
        if (
          event.error === 'not-allowed' ||
          event.error === 'service-not-allowed' ||
          event.error === 'audio-capture'
        ) {
          shouldContinueRef.current = false
        }

        setError(mapSpeechError(event.error))
      }

      recognition.onend = () => {
        if (recognitionRef.current !== recognition) return
        recognitionRef.current = null
        setInterimText('')

        if (stopResolveRef.current) {
          clearStopTimer()
          stopResolveRef.current(finalTextRef.current.trim())
          stopResolveRef.current = null
        }

        if (shouldContinueRef.current) {
          clearRestartTimer()
          restartTimerRef.current = window.setTimeout(() => {
            if (shouldContinueRef.current) {
              startSession()
            }
          }, 150)
        }
      }

      recognitionRef.current = recognition
      recognition.start()
    } catch {
      // Never block MediaRecorder if SpeechRecognition fails to start
      shouldContinueRef.current = false
      recognitionRef.current = null
      setError('Transkrip langsung tidak dapat dimulai di browser ini.')
    }
  }, [clearRestartTimer, clearStopTimer, detachAndAbort])

  const start = useCallback(() => {
    if (!supported) return
    finalTextRef.current = ''
    setFinalText('')
    setInterimText('')
    setError(null)
    shouldContinueRef.current = true
    startSession()
  }, [startSession, supported])

  // Cleanup when panel closes or switches away from voice mode
  useEffect(() => {
    if (!active) {
      shouldContinueRef.current = false
      detachAndAbort()
      finalTextRef.current = ''
      setFinalText('')
      setInterimText('')
      setError(null)
    }
  }, [active, detachAndAbort])

  // Guaranteed cleanup on unmount
  useEffect(() => {
    return () => {
      shouldContinueRef.current = false
      clearRestartTimer()
      clearStopTimer()
      const recognition = recognitionRef.current
      recognitionRef.current = null
      if (recognition) {
        recognition.onresult = null
        recognition.onerror = null
        recognition.onend = null
        try {
          recognition.abort()
        } catch {
          // Ignore unmount abort errors
        }
      }
    }
  }, [clearRestartTimer, clearStopTimer])

  return {
    supported,
    interimText,
    finalText,
    start,
    stop,
    reset,
    error,
  }
}
