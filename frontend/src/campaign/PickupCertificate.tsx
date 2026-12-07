import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { pickupStatus, scheduleDate, scheduleHours, type Pickup } from './pickup'

type PickupRegistration = {
  code: string
  child_name: string
  campaign: string
  sector: string
  organization?: string | null
  status: string
  validation_status?: string | null
  possible_duplicate?: boolean
  pickup_qr?: string | null
  pickup: Pickup
}

export function PickupCertificate({ details }: { details: PickupRegistration }) {
  const [open, setOpen] = useState(false)
  return <>
    <button type="button" className="btn btn-outline-success" onClick={() => setOpen(true)}>Ver constancia de retiro</button>
    {open && createPortal(<CertificateDialog details={details} close={() => setOpen(false)} />, document.body)}
  </>
}

function CertificateDialog({ details, close }: { details: PickupRegistration; close: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [image, setImage] = useState('')
  const [error, setError] = useState('')
  const { pickup, pickup_qr: payload } = details

  useEffect(() => { dialog.current?.showModal() }, [])
  useEffect(() => {
    if (!payload) return
    let cancelled = false
    import('qrcode').then(({ toDataURL }) => toDataURL(payload, { width: 600, margin: 4, errorCorrectionLevel: 'M' }))
      .then((url) => { if (!cancelled) setImage(url) })
      .catch(() => { if (!cancelled) setError('No fue posible preparar el QR. Cierra la constancia y vuelve a intentarlo.') })
    return () => { cancelled = true }
  }, [payload])

  const status = details.status === 'anulado' || details.status === 'entregado'
    ? pickupStatus(details.status)
    : details.validation_status !== 'validated' || details.possible_duplicate
      ? 'Informativa · Requiere validación municipal'
      : pickupStatus(details.status)

  return <dialog ref={dialog} className="pickup-certificate border rounded shadow p-4" onClose={close} aria-label="Constancia de retiro">
    <h2 className="h4">Navidad Solidaria Municipal</h2>
    <h3 className="h5">Constancia de inscripción y retiro</h3>
    <dl className="row mt-3 mb-2">
      <dt className="col-sm-5">Campaña</dt><dd className="col-sm-7">{details.campaign}</dd>
      <dt className="col-sm-5">Código de inscripción</dt><dd className="col-sm-7">{details.code}</dd>
      <dt className="col-sm-5">Beneficiario</dt><dd className="col-sm-7">{details.child_name}</dd>
      <dt className="col-sm-5">Territorio</dt><dd className="col-sm-7">{details.sector}</dd>
      {details.organization && <><dt className="col-sm-5">Organización</dt><dd className="col-sm-7">{details.organization}</dd></>}
      <dt className="col-sm-5">Estado</dt><dd className="col-sm-7">{status}</dd>
      <dt className="col-sm-5">Punto de entrega</dt><dd className="col-sm-7">{pickup.name}</dd>
      <dt className="col-sm-5">Dirección</dt><dd className="col-sm-7">{pickup.address || 'Por definir'}</dd>
      <dt className="col-sm-5">Fecha programada</dt><dd className="col-sm-7">{pickup.schedule ? scheduleDate(pickup.schedule.delivery_date) : 'Por definir'}</dd>
      <dt className="col-sm-5">Inicio y término</dt><dd className="col-sm-7">{pickup.schedule ? scheduleHours(pickup.schedule) + ' (hora de Chile continental)' : 'Por definir'}</dd>
    </dl>
    <p>El adulto responsable registrado debe identificarse en el punto de entrega y firmar al recibir el regalo. El comprobante se emite al confirmar la entrega.</p>
    {image && <img className="img-fluid d-block mx-auto" src={image} width={260} height={260} alt="Código QR para consultar la inscripción" />}
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    {payload && !image && !error && <p role="status">Preparando el código QR…</p>}
    <div className="d-flex gap-2 d-print-none">
      <button type="button" className="btn btn-success" disabled={Boolean(payload && !image)} onClick={() => window.print()}>Imprimir constancia</button>
      <button type="button" className="btn btn-outline-secondary" onClick={() => dialog.current?.close()}>Cerrar constancia</button>
    </div>
  </dialog>
}
