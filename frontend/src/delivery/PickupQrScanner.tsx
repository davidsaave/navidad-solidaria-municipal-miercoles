import { useEffect, useRef, useState } from 'react'

function cameraMessage(error: unknown) {
  if (error instanceof DOMException && error.name === 'NotAllowedError') {
    return 'El permiso de cámara fue rechazado. Revisa los permisos del sitio o usa el código de inscripción.'
  }
  if (error instanceof DOMException && error.name === 'NotFoundError') {
    return 'No hay una cámara disponible. Puedes consultar por el código de inscripción.'
  }
  return 'No se pudo iniciar la cámara. Comprueba que esté disponible y que el sitio tenga permiso para usarla.'
}

export function PickupQrScanner({ scanned, cancel }: { scanned: (value: string) => void; cancel: () => void }) {
  const video = useRef<HTMLVideoElement>(null)
  const callback = useRef(scanned)
  const [attempt, setAttempt] = useState(0)
  const [message, setMessage] = useState('')
  const [failed, setFailed] = useState(false)

  useEffect(() => { callback.current = scanned }, [scanned])

  useEffect(() => {
    const preview = video.current
    if (!preview) return
    let closed = false
    let completed = false
    let stop = () => {}

    async function start(element: HTMLVideoElement) {
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        throw new Error('Contexto de cámara no disponible')
      }
      const { default: QrScanner } = await import('qr-scanner')
      if (closed) return
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
      if (closed) {
        stream.getTracks().forEach((track) => track.stop())
        return
      }
      element.srcObject = stream
      const scanner = new QrScanner(element, (result) => {
        if (closed || completed) return
        if (result.data.trim() !== result.data || !/^NSM1\.[A-Za-z0-9_-]{100,480}$/.test(result.data)) {
          setMessage('Este QR no corresponde a una constancia municipal. Intenta con otro código o usa la búsqueda manual.')
          return
        }
        completed = true
        stop()
        callback.current(result.data)
      }, { preferredCamera: 'environment', returnDetailedScanResult: true, maxScansPerSecond: 8 })
      stop = () => {
        stop = () => {}
        stream.getTracks().forEach((track) => track.stop())
        void scanner.pause(true)
        scanner.destroy()
        element.srcObject = null
      }
      await scanner.start()
      if (!closed && !completed) setMessage('Coloca el QR de la constancia frente a la cámara.')
    }

    void start(preview).catch((error: unknown) => {
      if (closed || completed) return
      stop()
      setFailed(true)
      setMessage(!window.isSecureContext
        ? 'La cámara requiere HTTPS o localhost. Puedes consultar por el código de inscripción.'
        : cameraMessage(error))
    })
    return () => { closed = true; if (!completed) stop() }
  }, [attempt])

  return <section className="card card-body mb-4" aria-label="Lector de código QR">
    <h2 className="h5">Escanear QR</h2>
    <video ref={video} className={failed ? 'd-none' : 'w-100 mw-100 rounded bg-dark'} style={{ maxHeight: 320 }} muted playsInline aria-label="Vista previa de la cámara" />
    <p role="status" className="my-2">{message || 'Solicitando acceso a la cámara…'}</p>
    <div className="d-flex flex-wrap gap-2">
      <button type="button" className="btn btn-outline-secondary" onClick={cancel}>Cancelar escaneo</button>
      {failed && <button type="button" className="btn btn-outline-success" onClick={() => {
        setFailed(false)
        setMessage('')
        setAttempt((value) => value + 1)
      }}>Reintentar</button>}
    </div>
  </section>
}
