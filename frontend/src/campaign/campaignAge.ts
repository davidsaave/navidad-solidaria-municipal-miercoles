const santiagoDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Santiago', year: 'numeric', month: '2-digit', day: '2-digit' })

export function ageForCampaign(birthDate: string, startsOn: string | null) {
  if (!birthDate) return null
  const reference = startsOn?.slice(0, 10) ?? santiagoDate.format(new Date())
  if (birthDate > reference) return null
  const age = Number(reference.slice(0, 4)) - Number(birthDate.slice(0, 4)) - Number(reference.slice(5) < birthDate.slice(5))
  const group = age <= 3 ? '0-3' : age <= 7 ? '4-7' : age <= 10 ? '8-10' : null
  return { age, group }
}
