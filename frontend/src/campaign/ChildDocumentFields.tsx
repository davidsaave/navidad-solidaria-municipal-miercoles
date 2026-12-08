import { MIN_JUSTIFICATION, documentLabels, formatRut, type DocumentType } from './childDocument'

export function DocumentField({ idPrefix, type, number, onChange, disabled }: {
  idPrefix: string
  type: DocumentType
  number: string
  onChange: (type: DocumentType, number: string) => void
  disabled?: boolean
}) {
  return <fieldset className="row g-2" disabled={disabled}>
    <legend className="form-label fs-6 mb-1">Documento del niño o niña (opcional)</legend>
    <div className="col-5">
      <label className="visually-hidden" htmlFor={`${idPrefix}-document-type`}>Tipo de documento</label>
      <select className="form-select" id={`${idPrefix}-document-type`} value={type} onChange={(event) => onChange(event.target.value as DocumentType, '')}>
        <option value="rut">RUT</option>
        <option value="ipe">IPE</option>
      </select>
    </div>
    <div className="col-7">
      <label className="visually-hidden" htmlFor={`${idPrefix}-document-number`}>Número de {documentLabels[type]}</label>
      <input className="form-control" id={`${idPrefix}-document-number`} maxLength={20} autoComplete="off" aria-describedby={`${idPrefix}-document-help`}
        placeholder={type === 'rut' ? '12.345.678-5' : 'Código IPE'} value={number}
        onChange={(event) => onChange(type, type === 'rut' ? formatRut(event.target.value) : event.target.value.toUpperCase())} />
    </div>
    <p className="form-text mt-1 mb-0" id={`${idPrefix}-document-help`}>
      {type === 'rut' ? 'Se valida el dígito verificador.' : 'Identificador Provisorio Escolar: entre 5 y 20 letras o números, con al menos un número.'}
    </p>
  </fieldset>
}

export function DuplicateJustification({ id, value, onChange }: { id: string; value: string; onChange: (value: string) => void }) {
  const short = value.trim().length < MIN_JUSTIFICATION
  return <div className="mt-2">
    <label className="form-label" htmlFor={id}>Justificación de la nueva inscripción <span aria-hidden="true">*</span></label>
    <textarea className="form-control" id={id} rows={3} maxLength={1000} required value={value} onChange={(event) => onChange(event.target.value)}
      aria-describedby={`${id}-help`} />
    <p className="form-text mb-0" id={`${id}-help`}>
      {short ? `Explica por qué se inscribe nuevamente (mínimo ${MIN_JUSTIFICATION} caracteres).` : 'La inscripción quedará observada hasta que la municipalidad revise la duplicidad. No se podrá entregar dos veces.'}
    </p>
  </div>
}
