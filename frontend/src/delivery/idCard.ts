export type IdScan = { format: 'qr' | 'pdf417'; payload: string }

/** Extrae el RUN de la cédula: el QR trae una URL con el parámetro RUN y el PDF417 empieza con el RUN y su dígito. */
export function runFromIdScan(scan: IdScan): string | null {
  if (scan.format === 'qr') {
    try {
      const run = new URL(scan.payload.trim()).searchParams.get('RUN')
      return run && /^[0-9.]{7,10}-?[0-9kK]$/.test(run) ? run.toUpperCase() : null
    } catch {
      return null
    }
  }
  const match = /^\s*0?(\d{7,8})\s*([0-9kK])/.exec(scan.payload)
  return match ? match[1] + '-' + match[2].toUpperCase() : null
}
