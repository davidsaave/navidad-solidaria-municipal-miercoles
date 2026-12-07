import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api, responseMessage } from '../lib/api'
import { Feedback, OptionSelect, Pagination, ResultsState } from '../inventory/InventoryControls'
import { useInventoryOptions, useInventoryPage } from '../inventory/inventoryApi'
import { clp, purchaseStatuses, type PurchaseDetail, type Receipt, type Totals } from './purchaseTypes'

type Line = { key: number; toy_id: string; ordered_quantity: string; unit_price_clp: string; price_basis: 'net' | 'gross' }
const emptyLine = (key: number): Line => ({ key, toy_id: '', ordered_quantity: '1', unit_price_clp: '', price_basis: 'net' })

export function PurchaseDetailPage() {
  const { id } = useParams()
  const [loaded, setLoaded] = useState<{ id: string; purchase?: PurchaseDetail; error?: string }>()
  useEffect(() => {
    if (!id) return
    const controller = new AbortController()
    api.get<{ data: PurchaseDetail }>('/api/purchases/' + id, { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setLoaded({ id, purchase: data.data }) })
      .catch((error: unknown) => { if (!controller.signal.aborted) setLoaded({ id, error: responseMessage(error) }) })
    return () => controller.abort()
  }, [id])
  if (!id) return <PurchaseDetailView key="new" />
  if (loaded?.id !== id) return <p role="status">Cargando compra…</p>
  if (loaded.error) return <Feedback error={loaded.error} />
  return <PurchaseDetailView key={id} initial={loaded.purchase} />
}

function PurchaseDetailView({ initial }: { initial?: PurchaseDetail }) {
  const navigate = useNavigate()
  const [purchase, setPurchase] = useState(initial)
  const [editing, setEditing] = useState(!initial)
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const pending = useRef(false)
  const path = '/api/purchases' + (purchase ? '/' + purchase.id : '')
  const receipts = purchase && ['ordenada', 'recepcion_parcial'].includes(purchase.status)

  async function action(operation: () => Promise<void>) {
    if (pending.current) return
    pending.current = true
    setBusy(true)
    setError('')
    setNotice('')
    try { await operation() }
    catch (failure) { setError(responseMessage(failure)) }
    finally { pending.current = false; setBusy(false) }
  }

  const save = (payload: Record<string, unknown>) => action(async () => {
    const { data } = purchase ? await api.patch<{ data: PurchaseDetail }>(path, payload) : await api.post<{ data: PurchaseDetail }>(path, payload)
    if (!purchase) {
      await navigate('/purchases/' + data.data.id, { replace: true })
      return
    }
    setPurchase(data.data)
    setEditing(false)
    setNotice('Compra actualizada.')
  })

  function transition(status: 'ordenada' | 'anulada') {
    if (!window.confirm(status === 'ordenada' ? '¿Confirmar el pedido? La compra quedará cerrada para edición.' : '¿Anular la compra?')) return
    void action(async () => {
      const { data } = await api.patch<{ data: PurchaseDetail }>(path + '/status', { status })
      setPurchase(data.data)
      setEditing(false)
      setNotice(status === 'ordenada' ? 'Compra ordenada.' : 'Compra anulada.')
    })
  }

  const receive = (payload: Record<string, unknown>) => action(async () => {
    await api.post(path + '/receipts', payload)
    setRevision((value) => value + 1)
    setNotice('Recepción registrada.')
    try {
      const { data } = await api.get<{ data: PurchaseDetail }>(path)
      setPurchase(data.data)
    } catch (failure) {
      setError('La recepción quedó registrada. No se pudo actualizar el detalle. ' + responseMessage(failure))
    }
  })

  return <section>
    <div className="d-flex gap-3 flex-wrap justify-content-between align-items-center mb-4">
      <h1 className="h3 mb-0">{purchase ? purchase.document_reference || 'Compra ' + purchase.id : 'Nueva compra'}</h1>
      <Link className="btn btn-outline-secondary" to="/purchases">Volver a compras</Link>
    </div>
    <Feedback error={error} notice={notice} />
    {busy && <p role="status">Procesando…</p>}
    {editing && <PurchaseEditor purchase={purchase} busy={busy} save={save} cancel={purchase ? () => setEditing(false) : undefined} />}
    {purchase && !editing && <>
      <div className="card border-0 shadow-sm mb-4"><div className="card-body">
        <dl className="row">
          <dt className="col-sm-4">Estado</dt><dd className="col-sm-8">{purchaseStatuses[purchase.status]}</dd>
          <dt className="col-sm-4">Proveedor</dt><dd className="col-sm-8">{purchase.supplier.legal_name}</dd>
          <dt className="col-sm-4">Campaña</dt><dd className="col-sm-8">{purchase.campaign.name} · {purchase.campaign.year}</dd>
          {purchase.ordered_on && <><dt className="col-sm-4">Fecha de orden</dt><dd className="col-sm-8">{purchase.ordered_on.slice(0, 10)}</dd></>}
          {purchase.notes && <><dt className="col-sm-4">Notas</dt><dd className="col-sm-8 text-break">{purchase.notes}</dd></>}
        </dl>
        <div className="table-responsive"><table className="table align-middle">
          <thead><tr><th>Juguete</th><th>Ordenado</th><th>Recibido</th><th>Pendiente</th><th>Neto por unidad</th><th>IVA por unidad</th><th>Total por unidad</th></tr></thead>
          <tbody>{purchase.items.map((item) => <tr key={item.id}>
            <td>{item.toy.name}</td><td>{item.ordered_quantity}</td><td>{item.received_quantity}</td>
            <td>{item.ordered_quantity - item.received_quantity}</td><td>{clp(item.unit_net_price_clp)}</td><td>{clp(item.unit_vat_clp)}</td><td>{clp(item.unit_total_clp)}</td>
          </tr>)}</tbody>
        </table></div>
        <Amounts values={[purchase.subtotal_clp, purchase.vat_clp, purchase.total_clp]} />
        <div className="d-flex flex-wrap gap-2">
          {purchase.status === 'borrador' && <>
            <button type="button" disabled={busy} className="btn btn-outline-success" onClick={() => setEditing(true)}>Editar compra</button>
            <button type="button" disabled={busy} className="btn btn-success" onClick={() => transition('ordenada')}>Ordenar compra</button>
          </>}
          {['borrador', 'ordenada'].includes(purchase.status) && <button type="button" disabled={busy} className="btn btn-outline-danger" onClick={() => transition('anulada')}>Anular compra</button>}
        </div>
      </div></div>
      {receipts && <ReceiptForm key={'receipt-form-' + revision} purchase={purchase} busy={busy} receive={receive} />}
      <ReceiptHistory key={'receipt-history-' + revision} path={path} />
    </>}
  </section>
}

function Amounts({ values }: { values: [string | bigint, string | bigint, string | bigint] }) {
  return <dl className="row mb-3">
    {['Subtotal', 'IVA 19 %', 'Total CLP'].map((label, index) => <div className="col-12 col-sm-4" key={label}>
      <dt>{label}</dt><dd className="text-break">{clp(values[index])}</dd>
    </div>)}
  </dl>
}

function PurchaseEditor({ purchase, busy, save, cancel }: {
  purchase?: PurchaseDetail; busy: boolean; save: (data: Record<string, unknown>) => void; cancel?: () => void
}) {
  const campaigns = useInventoryOptions('/api/campaigns')
  const suppliers = useInventoryOptions('/api/suppliers', 'legal_name')
  const toys = useInventoryOptions('/api/toys')
  const [campaign, setCampaign] = useState(purchase ? String(purchase.campaign_id) : '')
  const [supplier, setSupplier] = useState(purchase ? String(purchase.supplier_id) : '')
  const [lines, setLines] = useState<Line[]>(() => purchase?.items.map((item, index) => ({
    key: index, toy_id: String(item.toy_id), ordered_quantity: String(item.ordered_quantity),
    unit_price_clp: String(item.price_basis === 'gross' ? item.unit_total_clp : item.unit_net_price_clp), price_basis: item.price_basis,
  })) ?? [emptyLine(0)])
  const nextKey = useRef(lines.length)
  const prices = lines.map((line) => ({
    ordered_quantity: Number(line.ordered_quantity),
    unit_price_clp: line.unit_price_clp === '' ? null : Number(line.unit_price_clp),
    price_basis: line.price_basis,
  }))
  const ready = prices.every((item) => item.unit_price_clp !== null && Number.isSafeInteger(item.unit_price_clp)
    && item.unit_price_clp >= 0 && Number.isSafeInteger(item.ordered_quantity) && item.ordered_quantity > 0)
  const quotePayload = ready ? JSON.stringify({ items: prices }) : ''
  const [preview, setPreview] = useState<{ payload: string; totals?: Totals; error?: string }>()
  const current = preview?.payload === quotePayload ? preview : undefined
  useEffect(() => {
    if (!quotePayload) return
    const controller = new AbortController()
    const timer = window.setTimeout(() => {
      api.post<{ data: Totals }>('/api/purchases/quote', JSON.parse(quotePayload), { signal: controller.signal })
        .then(({ data }) => { if (!controller.signal.aborted) setPreview({ payload: quotePayload, totals: data.data }) })
        .catch((error: unknown) => { if (!controller.signal.aborted) setPreview({ payload: quotePayload, error: responseMessage(error) }) })
    }, 250)
    return () => { window.clearTimeout(timer); controller.abort() }
  }, [quotePayload])

  function update(key: number, patch: Partial<Line>) {
    setLines((current) => current.map((line) => line.key === key ? { ...line, ...patch } : line))
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    save({
      campaign_id: Number(campaign), supplier_id: Number(supplier),
      document_reference: form.get('document_reference') || null, notes: form.get('notes') || null,
      items: lines.map((line, index) => ({ toy_id: Number(line.toy_id), ...prices[index] })),
    })
  }

  return <form onSubmit={submit} className="card border-0 shadow-sm"><div className="card-body">
    <Feedback error={campaigns?.error || suppliers?.error || toys?.error} />
    <fieldset disabled={busy} className="row g-3">
      <div className="col-12 col-md-6"><OptionSelect required id="order-campaign" label="Campaña" options={campaigns?.options} value={campaign} change={setCampaign} /></div>
      <div className="col-12 col-md-6"><OptionSelect required id="order-supplier" label="Proveedor" options={suppliers?.options} value={supplier} change={setSupplier} /></div>
      <div className="col-12 col-md-6"><label htmlFor="order-reference" className="form-label">Referencia de compra</label><input id="order-reference" name="document_reference" className="form-control" defaultValue={purchase?.document_reference ?? ''} maxLength={100} /></div>
      <div className="col-12"><label htmlFor="order-notes" className="form-label">Notas</label><textarea id="order-notes" name="notes" className="form-control" defaultValue={purchase?.notes ?? ''} maxLength={5000} /></div>
      <div className="col-12"><h2 className="h5">Artículos</h2>
        <p className="small text-secondary">El precio con IVA se conserva exactamente. Para un precio neto, el IVA se redondea por unidad al peso más cercano.</p>
        {lines.map((line) => <fieldset className="border rounded p-3 mb-3" key={line.key}><legend className="float-none w-auto px-2 fs-6">Artículo</legend>
          <div className="row g-3">
            <div className="col-12 col-md-6"><OptionSelect required id={'line-toy-' + line.key} label="Juguete" options={toys?.options} value={line.toy_id} change={(value) => update(line.key, { toy_id: value })} /></div>
            <div className="col-12 col-md-6"><label htmlFor={'line-quantity-' + line.key} className="form-label">Cantidad</label><input id={'line-quantity-' + line.key} type="number" className="form-control" min="1" max="2147483647" required value={line.ordered_quantity} onChange={(event) => update(line.key, { ordered_quantity: event.target.value })} /></div>
            <div className="col-12 col-md-6"><label htmlFor={'line-basis-' + line.key} className="form-label">Tipo de precio</label><select id={'line-basis-' + line.key} className="form-select" value={line.price_basis} onChange={(event) => update(line.key, { price_basis: event.target.value === 'gross' ? 'gross' : 'net' })}>
              <option value="net">Neto</option><option value="gross">Con IVA</option></select></div>
            <div className="col-12 col-md-6"><label htmlFor={'line-price-' + line.key} className="form-label">Precio unitario CLP</label><input id={'line-price-' + line.key} type="number" className="form-control" min="0" step="1" max={line.price_basis === 'gross' ? 1071000000000000 : 900000000000000} required value={line.unit_price_clp} onChange={(event) => update(line.key, { unit_price_clp: event.target.value })} /></div>
            {lines.length > 1 && <div className="col-12"><button type="button" className="btn btn-sm btn-outline-danger" onClick={() => setLines(lines.filter((item) => item.key !== line.key))}>Quitar artículo</button></div>}
          </div>
        </fieldset>)}
        <button type="button" className="btn btn-outline-success" disabled={lines.length >= 100} onClick={() => { const key = nextKey.current++; setLines([...lines, emptyLine(key)]) }}>Añadir artículo</button>
      </div>
      <div className="col-12">
        {!quotePayload && <p className="text-secondary">Completa las cantidades y los precios para ver los importes.</p>}
        {quotePayload && !current && <p role="status">Calculando importes…</p>}
        <Feedback error={current?.error} />
        {current?.totals && <Amounts values={[current.totals.subtotal_clp, current.totals.vat_clp, current.totals.total_clp]} />}
      </div>
      <div className="col-12 d-flex flex-wrap gap-2">
        <button type="submit" className="btn btn-success" disabled={!current?.totals || !campaign || !supplier || lines.some((line) => !line.toy_id)}>Guardar compra</button>
        {cancel && <button type="button" className="btn btn-outline-secondary" onClick={cancel}>Cancelar edición</button>}
      </div>
    </fieldset>
  </div></form>
}

function ReceiptForm({ purchase, busy, receive }: { purchase: PurchaseDetail; busy: boolean; receive: (data: Record<string, unknown>) => void }) {
  const points = useInventoryOptions('/api/delivery-points')
  const [point, setPoint] = useState('')
  const [quantities, setQuantities] = useState<Record<number, string>>({})
  const pending = purchase.items.filter((item) => item.received_quantity < item.ordered_quantity)
  const items = pending.filter((item) => Number(quantities[item.id]) > 0)
    .map((item) => ({ purchase_item_id: item.id, quantity: Number(quantities[item.id]) }))
  return <form className="card border-0 shadow-sm mb-4" onSubmit={(event) => {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    receive({ delivery_point_id: Number(point), document_reference: form.get('reference'), items })
  }}><div className="card-body">
    <h2 className="h5">Registrar recepción</h2>
    <Feedback error={points?.error} />
    <fieldset disabled={busy} className="row g-3">
      <div className="col-12 col-md-6"><OptionSelect required id="receipt-point" label="Punto de entrega" options={points?.options} value={point} change={setPoint} /></div>
      <div className="col-12 col-md-6"><label htmlFor="receipt-reference" className="form-label">Referencia del comprobante</label><input id="receipt-reference" name="reference" className="form-control" required maxLength={100} /></div>
      {pending.map((item) => <div key={item.id} className="col-12 col-md-6">
        <label htmlFor={'received-' + item.id} className="form-label">{item.toy.name} · {item.ordered_quantity - item.received_quantity} pendientes</label>
        <input id={'received-' + item.id} className="form-control" type="number" min="0" max={item.ordered_quantity - item.received_quantity}
          value={quantities[item.id] ?? ''} onChange={(event) => setQuantities({ ...quantities, [item.id]: event.target.value })} />
      </div>)}
      <div className="col-12"><button type="submit" className="btn btn-success" disabled={!point || !items.length}>Registrar recepción</button></div>
    </fieldset>
  </div></form>
}

function ReceiptHistory({ path }: { path: string }) {
  const [page, setPage] = useState(1)
  const result = useInventoryPage<Receipt>(path + '/receipts', { page }, 0)
  return <div className="card border-0 shadow-sm"><div className="card-body">
    <h2 className="h5">Historial de recepciones</h2>
    <ResultsState result={result} />
    {result?.page?.data.length ? <div className="table-responsive"><table className="table align-middle">
      <thead><tr><th>Referencia</th><th>Fecha</th><th>Punto</th><th>Responsable</th><th>Artículos recibidos</th></tr></thead>
      <tbody>{result.page.data.map((receipt) => <tr key={receipt.id}>
        <td>{receipt.document_reference ?? '—'}</td><td>{new Date(receipt.received_at).toLocaleString('es-CL')}</td>
        <td>{receipt.delivery_point.name}</td><td>{receipt.receiver.name}</td>
        <td><ul className="mb-0">{receipt.items.map((item) => <li key={item.id}>{item.purchase_item.toy.name} · {item.quantity}</li>)}</ul></td>
      </tr>)}</tbody>
    </table></div> : null}
    <Pagination page={result?.page} change={setPage} />
  </div></div>
}
