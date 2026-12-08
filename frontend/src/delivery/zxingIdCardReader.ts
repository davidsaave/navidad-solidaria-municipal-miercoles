import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader'
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url'
import type { IdScan } from './idCard'

// El .wasm se sirve desde la propia aplicación; así no depende de un CDN externo.
prepareZXingModule({
  overrides: { locateFile: (path: string, prefix: string) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) },
})

/**
 * Lee el QR o el PDF417 de la cédula desde un cuadro de video. Sirve en navegadores sin
 * BarcodeDetector con PDF417 (Safari en iPhone, Chrome de escritorio en Windows, Firefox).
 */
export async function readIdCardFrame(video: HTMLVideoElement, canvas: HTMLCanvasElement): Promise<IdScan | null> {
  const width = video.videoWidth
  const height = video.videoHeight
  if (!width || !height) return null
  canvas.width = width
  canvas.height = height
  const context = canvas.getContext('2d', { willReadFrequently: true })
  if (!context) return null
  context.drawImage(video, 0, 0, width, height)
  const results = await readBarcodes(context.getImageData(0, 0, width, height), {
    formats: ['QRCode', 'PDF417'],
    tryHarder: true,
    maxNumberOfSymbols: 1,
  })
  const code = results.find((result) => result.isValid && result.text)
  if (!code) return null
  return { format: code.format.includes('PDF417') ? 'pdf417' : 'qr', payload: code.text }
}
