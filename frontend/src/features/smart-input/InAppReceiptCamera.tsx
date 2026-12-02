import {
  AlertCircle,
  Camera,
  Check,
  Flashlight,
  ImageUp,
  Loader2,
  RefreshCw,
  RotateCcw,
  X,
} from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Button } from '@/components/ui/Button'

type InAppReceiptCameraProps = {
  onClose: () => void
  onUsePhoto: (file: File) => void
  onUpload: () => void
}

type CameraView = 'camera' | 'review'
type CameraConstraints = MediaStreamConstraints

function isCameraSelectionError(error: unknown): boolean {
  if (typeof error !== 'object' || error === null || !('name' in error)) {
    return false
  }

  return error.name === 'OverconstrainedError' || error.name === 'NotFoundError'
}

function cameraErrorMessage(error: unknown): string {
  if (error instanceof Error && error.message === 'camera-unsupported') {
    return 'Browser ini tidak mendukung kamera langsung. Anda dapat mengunggah foto dari perangkat.'
  }
  if (error instanceof Error && error.message === 'camera-not-found') {
    return 'Kamera tidak ditemukan. Hubungkan kamera atau unggah foto dari perangkat.'
  }
  if (typeof error !== 'object' || error === null || !('name' in error)) {
    return 'Kamera gagal dimulai. Coba lagi atau unggah foto dari perangkat.'
  }

  switch (error.name) {
    case 'NotAllowedError':
      return 'Izin kamera belum diberikan atau ditolak. Izinkan akses kamera di pengaturan browser, lalu coba lagi.'
    case 'NotFoundError':
      return 'Kamera tidak ditemukan. Hubungkan kamera atau unggah foto dari perangkat.'
    case 'NotReadableError':
    case 'TrackStartError':
      return 'Kamera sedang digunakan aplikasi lain. Tutup aplikasi tersebut, lalu coba lagi.'
    case 'SecurityError':
      return 'Kamera tidak dapat diakses. Pastikan aplikasi dibuka melalui koneksi yang aman (HTTPS).'
    case 'OverconstrainedError':
      return 'Kamera tidak dapat dikonfigurasi. Coba lagi atau unggah foto dari perangkat.'
    default:
      return 'Kamera gagal dimulai. Coba lagi atau unggah foto dari perangkat.'
  }
}

async function requestCameraStream(deviceId?: string): Promise<MediaStream> {
  if (
    !navigator.mediaDevices ||
    typeof navigator.mediaDevices.getUserMedia !== 'function'
  ) {
    throw new Error('camera-unsupported')
  }

  if (deviceId) {
    return navigator.mediaDevices.getUserMedia({
      video: { deviceId: { exact: deviceId } },
      audio: false,
    })
  }

  const preferredConstraints: CameraConstraints[] = [
    { video: { facingMode: { exact: 'environment' } }, audio: false },
    { video: { facingMode: { exact: 'user' } }, audio: false },
    { video: true, audio: false },
  ]

  for (const constraints of preferredConstraints) {
    try {
      return await navigator.mediaDevices.getUserMedia(constraints)
    } catch (error) {
      if (!isCameraSelectionError(error)) throw error
    }
  }

  throw new Error('camera-not-found')
}

function stopTracks(stream: MediaStream | null) {
  stream?.getTracks().forEach((track) => track.stop())
}

export function InAppReceiptCamera({
  onClose,
  onUsePhoto,
  onUpload,
}: InAppReceiptCameraProps) {
  const videoRef = useRef<HTMLVideoElement>(null)
  const streamRef = useRef<MediaStream | null>(null)
  const requestIdRef = useRef(0)
  const mountedRef = useRef(false)
  const [view, setView] = useState<CameraView>('camera')
  const [isStarting, setIsStarting] = useState(true)
  const [cameraError, setCameraError] = useState<string | null>(null)
  const [cameraNotice, setCameraNotice] = useState<string | null>(null)
  const [cameras, setCameras] = useState<MediaDeviceInfo[]>([])
  const [activeDeviceId, setActiveDeviceId] = useState('')
  const [torchAvailable, setTorchAvailable] = useState(false)
  const [torchEnabled, setTorchEnabled] = useState(false)
  const [capturedFile, setCapturedFile] = useState<File | null>(null)
  const [capturedPreview, setCapturedPreview] = useState<string | null>(null)
  const [isCapturing, setIsCapturing] = useState(false)

  const stopCamera = useCallback(() => {
    requestIdRef.current += 1
    stopTracks(streamRef.current)
    streamRef.current = null
    if (videoRef.current) videoRef.current.srcObject = null
    setIsStarting(false)
    setTorchAvailable(false)
    setTorchEnabled(false)
  }, [])

  const startCamera = useCallback(
    async (deviceId?: string) => {
      const requestId = requestIdRef.current + 1
      requestIdRef.current = requestId
      stopTracks(streamRef.current)
      streamRef.current = null
      if (videoRef.current) videoRef.current.srcObject = null
      setIsStarting(true)
      setCameraError(null)
      setCameraNotice(null)
      setTorchAvailable(false)
      setTorchEnabled(false)

      try {
        const stream = await requestCameraStream(deviceId)
        if (!mountedRef.current || requestId !== requestIdRef.current) {
          stopTracks(stream)
          return
        }

        streamRef.current = stream
        const videoTrack = stream.getVideoTracks()[0]
        setActiveDeviceId(videoTrack?.getSettings().deviceId ?? '')
        setTorchAvailable(
          (videoTrack?.getCapabilities() as
            | (MediaTrackCapabilities & { torch?: boolean })
            | undefined)?.torch === true,
        )

        if (!videoRef.current) {
          throw new Error('camera-preview-unavailable')
        }
        videoRef.current.srcObject = stream
        await videoRef.current.play()

        if (requestId !== requestIdRef.current) return
        setIsStarting(false)

        try {
          const devices = await navigator.mediaDevices.enumerateDevices()
          if (requestId === requestIdRef.current) {
            setCameras(devices.filter((device) => device.kind === 'videoinput'))
          }
        } catch {
          if (requestId === requestIdRef.current) {
            setCameraNotice('Daftar kamera tidak dapat dimuat. Kamera saat ini tetap dapat digunakan.')
          }
        }
      } catch (error) {
        if (requestId !== requestIdRef.current) return
        stopTracks(streamRef.current)
        streamRef.current = null
        if (videoRef.current) videoRef.current.srcObject = null
        setIsStarting(false)
        setCameraError(
          error instanceof Error && error.message === 'camera-preview-unavailable'
            ? 'Pratinjau kamera tidak dapat ditampilkan. Coba lagi atau unggah foto dari perangkat.'
            : cameraErrorMessage(error),
        )
      }
    },
    [],
  )

  useEffect(() => {
    mountedRef.current = true
    void startCamera()

    return () => {
      mountedRef.current = false
      requestIdRef.current += 1
      stopTracks(streamRef.current)
      streamRef.current = null
      if (videoRef.current) videoRef.current.srcObject = null
    }
  }, [startCamera])

  useEffect(() => {
    return () => {
      if (capturedPreview) URL.revokeObjectURL(capturedPreview)
    }
  }, [capturedPreview])

  useEffect(() => {
    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') onClose()
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [onClose])

  async function handleCapture() {
    const video = videoRef.current
    if (!video || video.videoWidth === 0 || video.videoHeight === 0) {
      setCameraNotice('Kamera belum siap. Tunggu pratinjau tampil, lalu coba lagi.')
      return
    }

    setIsCapturing(true)
    const requestId = requestIdRef.current
    const canvas = document.createElement('canvas')
    canvas.width = video.videoWidth
    canvas.height = video.videoHeight
    const context = canvas.getContext('2d')
    if (!context) {
      setIsCapturing(false)
      setCameraNotice('Foto tidak dapat disiapkan. Coba lagi atau unggah foto dari perangkat.')
      return
    }
    context.drawImage(video, 0, 0, canvas.width, canvas.height)

    try {
      const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.92),
      )
      if (requestId !== requestIdRef.current || !mountedRef.current) return
      if (!blob) {
        setCameraNotice('Foto tidak dapat dibuat. Coba lagi atau unggah foto dari perangkat.')
        return
      }

      const file = new File([blob], `struk-${Date.now()}.jpg`, {
        type: 'image/jpeg',
        lastModified: Date.now(),
      })
      setCapturedFile(file)
      setCapturedPreview(URL.createObjectURL(file))
      stopCamera()
      setView('review')
    } catch {
      if (requestId === requestIdRef.current) {
        setCameraNotice('Foto tidak dapat dibuat. Coba lagi atau unggah foto dari perangkat.')
      }
    } finally {
      setIsCapturing(false)
    }
  }

  async function handleToggleTorch() {
    const track = streamRef.current?.getVideoTracks()[0]
    if (!track || !torchAvailable) return

    const nextTorchState = !torchEnabled
    try {
      await track.applyConstraints({
        advanced: [
          { torch: nextTorchState } as MediaTrackConstraintSet & {
            torch: boolean
          },
        ],
      })
      setTorchEnabled(nextTorchState)
      setCameraNotice(null)
    } catch {
      setCameraNotice('Flash tidak dapat diubah pada kamera ini.')
    }
  }

  function handleSwitchCamera() {
    if (cameras.length < 2) return
    const currentIndex = cameras.findIndex(
      (camera) => camera.deviceId === activeDeviceId,
    )
    const nextCamera = cameras[(currentIndex + 1) % cameras.length]
    if (nextCamera) void startCamera(nextCamera.deviceId)
  }

  function handleRetake() {
    setCapturedFile(null)
    setCapturedPreview(null)
    setView('camera')
    void startCamera()
  }

  function handleClose() {
    stopCamera()
    onClose()
  }

  function handleUsePhoto() {
    if (!capturedFile) return
    stopCamera()
    onUsePhoto(capturedFile)
  }

  return (
    <div
      className="fixed inset-0 z-[70] flex flex-col bg-zinc-950 text-white"
      role="dialog"
      aria-modal="true"
      aria-labelledby="receipt-camera-title"
    >
      <div className="mx-auto flex h-full min-h-0 w-full max-w-5xl flex-col lg:my-auto lg:h-[min(90dvh,56rem)] lg:rounded-[var(--radius-card)] lg:border lg:border-white/10 lg:bg-zinc-950 lg:shadow-2xl">
        <header className="flex min-h-16 shrink-0 items-center justify-between gap-3 px-4 pt-[env(safe-area-inset-top)] sm:px-6 lg:pt-0">
          <button
            type="button"
            aria-label="Tutup pemindai"
            onClick={handleClose}
            className="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-white/85 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-300"
          >
            <X size={21} aria-hidden />
          </button>
          <h2 id="receipt-camera-title" className="text-base font-semibold">
            Pindai Struk
          </h2>
          <span className="size-11" aria-hidden />
        </header>

        <div className="relative flex min-h-0 flex-1 items-center justify-center overflow-hidden bg-zinc-950">
          {view === 'review' && capturedPreview ? (
            <img
              src={capturedPreview}
              alt="Pratinjau foto struk"
              className="h-full w-full object-contain"
            />
          ) : (
            <>
              <video
                ref={videoRef}
                className="absolute inset-0 size-full object-contain"
                autoPlay
                muted
                playsInline
                aria-label="Pratinjau kamera langsung"
              />
              {!cameraError && (
                <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                  <div className="relative h-[70%] max-h-[36rem] w-[82%] max-w-[28rem] rounded-[1.75rem] border-2 border-brand-300/90 shadow-[0_0_0_9999px_rgb(9_9_11_/_42%)]">
                    <span className="absolute -left-0.5 -top-0.5 size-6 rounded-tl-[1.75rem] border-l-4 border-t-4 border-brand-300" />
                    <span className="absolute -right-0.5 -top-0.5 size-6 rounded-tr-[1.75rem] border-r-4 border-t-4 border-brand-300" />
                    <span className="absolute -bottom-0.5 -left-0.5 size-6 rounded-bl-[1.75rem] border-b-4 border-l-4 border-brand-300" />
                    <span className="absolute -bottom-0.5 -right-0.5 size-6 rounded-br-[1.75rem] border-b-4 border-r-4 border-brand-300" />
                    <span className="receipt-scanner-line absolute inset-x-3 h-0.5 bg-gradient-to-r from-transparent via-brand-200 to-transparent shadow-[0_0_12px_var(--brand-300)]" />
                  </div>
                </div>
              )}
              {isStarting && !cameraError && (
                <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-zinc-950/70 text-center">
                  <Loader2 className="motion-safe:animate-spin motion-reduce:animate-none text-brand-300" size={28} aria-hidden />
                  <p className="text-sm text-white/85">Menghubungkan ke kamera…</p>
                </div>
              )}
              {cameraError && (
                <div className="mx-5 max-w-md rounded-[var(--radius-card)] border border-white/10 bg-zinc-900 p-5 text-center sm:p-7">
                  <AlertCircle size={28} className="mx-auto text-brand-300" aria-hidden />
                  <p className="mt-3 text-sm leading-relaxed text-white/90" role="alert">
                    {cameraError}
                  </p>
                  <div className="mt-5 grid gap-2 sm:grid-cols-2">
                    <Button
                      variant="outline"
                      size="md"
                      onClick={() => void startCamera()}
                      leftIcon={<RefreshCw size={16} aria-hidden />}
                    >
                      Coba Lagi
                    </Button>
                    <Button
                      variant="primary"
                      size="md"
                      onClick={onUpload}
                      leftIcon={<ImageUp size={16} aria-hidden />}
                    >
                      Unggah dari Perangkat
                    </Button>
                  </div>
                </div>
              )}
            </>
          )}
        </div>

        {view === 'camera' ? (
          <footer className="shrink-0 space-y-3 px-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] pt-4 sm:px-6 lg:pb-6">
            {cameraNotice && (
              <p className="mx-auto max-w-lg text-center text-xs text-white/75" role="status">
                {cameraNotice}
              </p>
            )}
            {!cameraError && (
              <>
                <p className="text-center text-sm text-white/80">
                  Pastikan seluruh struk terlihat di dalam bingkai.
                </p>
                <div className="mx-auto flex max-w-sm items-center justify-between">
                  {torchAvailable ? (
                    <button
                      type="button"
                      aria-label={torchEnabled ? 'Matikan flash' : 'Nyalakan flash'}
                      aria-pressed={torchEnabled}
                      onClick={() => void handleToggleTorch()}
                      disabled={isStarting}
                      className="inline-flex size-12 items-center justify-center rounded-full text-white/90 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-300 disabled:opacity-30"
                    >
                      <Flashlight size={21} aria-hidden />
                    </button>
                  ) : (
                    <span className="size-12" aria-hidden />
                  )}
                  <button
                    type="button"
                    aria-label="Ambil foto struk"
                    onClick={() => void handleCapture()}
                    disabled={isStarting || isCapturing || !streamRef.current}
                    className="inline-flex size-[76px] items-center justify-center rounded-full border-[3px] border-white/90 p-1.5 transition hover:scale-[1.03] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-300 focus-visible:ring-offset-4 focus-visible:ring-offset-zinc-950 active:scale-95 disabled:opacity-40 motion-reduce:transition-none"
                  >
                    <span className="inline-flex size-full items-center justify-center rounded-full bg-brand-500 text-white">
                      {isCapturing ? (
                        <Loader2 className="motion-safe:animate-spin motion-reduce:animate-none" size={24} aria-hidden />
                      ) : (
                        <Camera size={25} aria-hidden />
                      )}
                    </span>
                  </button>
                  {cameras.length > 1 ? (
                    <button
                      type="button"
                      aria-label="Ganti kamera"
                      onClick={handleSwitchCamera}
                      disabled={isStarting}
                      className="inline-flex size-12 items-center justify-center rounded-full text-white/90 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-300 disabled:opacity-30"
                    >
                      <RefreshCw size={21} aria-hidden />
                    </button>
                  ) : (
                    <span className="size-12" aria-hidden />
                  )}
                </div>
              </>
            )}
          </footer>
        ) : (
          <footer className="grid shrink-0 grid-cols-2 gap-3 px-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] pt-4 sm:px-6 lg:pb-6">
            <Button
              variant="outline"
              size="lg"
              onClick={handleRetake}
              leftIcon={<RotateCcw size={17} aria-hidden />}
            >
              Ambil Ulang
            </Button>
            <Button
              variant="primary"
              size="lg"
              onClick={handleUsePhoto}
              leftIcon={<Check size={17} aria-hidden />}
            >
              Gunakan Foto
            </Button>
          </footer>
        )}
      </div>
    </div>
  )
}
