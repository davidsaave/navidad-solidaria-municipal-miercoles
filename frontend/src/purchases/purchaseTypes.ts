export type PurchaseStatus = 'borrador' | 'ordenada' | 'recepcion_parcial' | 'recibida' | 'anulada'
export const purchaseStatuses: Record<PurchaseStatus, string> = {
  borrador: 'Planificada', ordenada: 'Ordenada', recepcion_parcial: 'Recepción parcial',
  recibida: 'Recibida', anulada: 'Anulada',
}
export type PurchaseItem = {
  id: number; toy_id: number; toy: { id: number; name: string; sku: string }
  ordered_quantity: number; received_quantity: number
  unit_net_price_clp: number; unit_vat_clp: number; unit_total_clp: number
  price_basis: 'net' | 'gross'
}
export type Totals = { subtotal_clp: string; vat_clp: string; total_clp: string }
export type Purchase = Totals & {
  id: number; campaign_id: number; supplier_id: number; ordered_on: string | null
  campaign: { id: number; name: string; year: number }; supplier: { id: number; legal_name: string }
  status: PurchaseStatus; document_reference: string | null; notes: string | null
}
export type PurchaseDetail = Purchase & { items: PurchaseItem[] }
export type Receipt = {
  id: number; document_reference: string | null; received_at: string
  delivery_point: { name: string }; receiver: { name: string }
  items: { id: number; quantity: number; purchase_item: PurchaseItem }[]
}

const currency = new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 })
export function clp(value: string | bigint | number) {
  return currency.format(BigInt(value))
}
