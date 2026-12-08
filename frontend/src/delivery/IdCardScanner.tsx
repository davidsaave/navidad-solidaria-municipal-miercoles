import { useEffect, useRef, useState } from 'react'
import { runFromIdScan, type IdScan } from './idCard'

// BarcodeDetector todavía no está en los tipos de TypeScript; solo se usa lo necesario.
type Detector = { detect: (source: HTMLVideoElement) => Promise<{ format: string; rawValue: string }[]> }
type DetectorClass = { new (options: { formats: string[] }): Detector; getSupportedFormats?: () => Promise<string[]> }

/**
 * CR-06: lee el QR (cédula vigente) o el PDF417 (cédula antigua) con la cámara del teléfono.
 * Usa el lector nativo del navegador cuando lee PDF417; si no, usa zxing-wasm para ambos códigos.
 * También acepta el texto de un lector de códigos USB, que se comporta como teclado.
 */
export function IdCardScanner({ scanned, cancel }: { scanned: (scan: IdScan) => void; cancel: () => void }) {
  const video = useRef<HTMLVideoElement>(null)
  const callback = useRef(scanned)
  const [message, setMessage] = useState('Solicitando acceso a la cámara…')
  const [manual, setManual] = useState('')
  const [manualFormat, setManualFormat] = useState<IdScan['format']>('pdf417')

  useEffect(() => { callback.current = scanned }, [scanned])

  useEffect(() => {
    const preview = video.current
    if (!preview) return
    let closed = false
    let stop = () => {}

    function accept(scan: IdScan) {
      if (closed) return
      if (!runFromIdScan(scan)) {
        setMessage('El código leído no corresponde a una cédula de identidad chilena. Intenta de nuevo.')
        return
      }
      closed = true
      stop()
      callback.current(scan)
    }

    async function start(element: HTMLVideoElement) {
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) throw new Error('Cámara no disponible')
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
      if (closed) { stream.getTracks().forEach((track) => track.stop()); return }
      element.srcObject = stream
      await element.play()
      const Native = (window as unknown as { BarcodeDetector?: DetectorClass }).BarcodeDetector
      const supported = Native?.getSupportedFormats ? await Native.getSupportedFormats() : []
      const formats = ['qr_code', 'pdf417'].filter((format) => supported.includes(format))
      if (Native && formats.includes('pdf417')) {
        const detector = new Native({ formats })
        const timer = window.setInterval(() => {
          void detector.detect(element).then((codes) => {
            const code = codes.find((item) => item.format === 'qr_code' || item.format === 'pdf417')
            if (code) accept({ format: code.format === 'qr_code' ? 'qr' : 'pdf417', payload: code.rawValue })
          }).catch(() => {})
        }, 300)
        stop = () => { window.clearInterval(timer); stream.getTracks().forEach((track) => track.stop()); element.srcObject = null }
        setMessage('Acerca el QR o el código PDF417 del reverso de la cédula.')
        return
      }
      // Sin lector nativo de PDF417 (por ejemplo, Safari en iPhone) se usa zxing-wasm, que lee ambos códigos.
      setMessage('Preparando el lector de códigos…')
      const { readIdCardFrame } = await import('./zxingIdCardReader')
      if (closed) { stream.getTracks().forEach((track) => track.stop()); return }
      const canvas = document.createElement('canvas')
      let reading = false
      const timer = window.setInterval(() => {
        if (reading || closed) return
        reading = true
        void readIdCardFrame(element, canvas).then((scan) => { if (scan) accept(scan) }).catch(() => {}).finally(() => { reading = false })
      }, 300)
      stop = () => { window.clearInterval(timer); stream.getTracks().forEach((track) => track.stop()); element.srcObject = null }
      setMessage('Acerca el QR o el código PDF417 del reverso de la cédula.')
    }

    void start(preview).catch(() => {
      if (closed) return
      stop()
      setMessage(window.isSecureContext
        ? 'No se pudo usar la cámara. Revisa el permiso del sitio o usa un lector USB.'
        : 'La cámara requiere HTTPS o localhost. Puedes usar un lector USB.')
    })
    return () => { closed = true; stop() }
  }, [])

  const manualScan = { format: manualFormat, payload: manual }
  return <section className="border rounded p-3 mb-3" aria-label="Lector de cédula">
    <h3 className="h6">Escanear cédula de quien retira</h3>
    <video ref={video} className="w-100 mw-100 rounded bg-dark" style={{ maxHeight: 280 }} muted playsInline aria-label="Vista previa de la cámara" />
    <p role="status" className="my-2">{message}</p>
    <div className="row g-2 align-items-end">
      <div className="col-sm-4"><label className="form-label" htmlFor="id-scan-format">Lector USB</label>
        <select id="id-scan-format" className="form-select" value={manualFormat} onChange={(event) => setManualFormat(event.target.value as IdScan['format'])}>
          <option value="pdf417">PDF417 (cédula antigua)</option><option value="qr">QR (cédula vigente)</option>
        </select></div>
      <div className="col-sm-8"><label className="form-label" htmlFor="id-scan-text">Texto leído</label>
        <input id="id-scan-text" className="form-control" autoComplete="off" maxLength={2048} value={manual} onChange={(event) => setManual(event.target.value)}
          onKeyDown={(event) => {
            // Los lectores USB terminan con Enter: se usa la lectura en vez de enviar el formulario de entrega.
            if (event.key !== 'Enter') return
            event.preventDefault()
            if (runFromIdScan(manualScan)) scanned(manualScan)
          }} /></div>
    </div>
    <div className="d-flex flex-wrap gap-2 mt-2">
      <button type="button" className="btn btn-outline-success" disabled={!runFromIdScan(manualScan)} onClick={() => scanned(manualScan)}>Usar lectura USB</button>
      <button type="button" className="btn btn-outline-secondary" onClick={cancel}>Cancelar escaneo</button>
    </div>
  </section>
}
