export const validationLabels: Record<string, string> = {
  pending: 'Pendiente de validación',
  validated: 'Validado',
  observed: 'Observado',
  duplicate: 'Duplicado confirmado',
  legacy: 'Histórico sin decisión municipal',
  matches: 'Posibles coincidencias',
}

export function validationLabel(value?: string | null) {
  return validationLabels[value ?? 'legacy'] ?? validationLabels.legacy
}
