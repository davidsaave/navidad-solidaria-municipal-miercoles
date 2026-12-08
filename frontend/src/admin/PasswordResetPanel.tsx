import { useState, type FormEvent } from 'react'
import { api, operationError } from '../lib/api'

// CR-02: la administración asigna una contraseña temporal y la cuenta debe cambiarla al ingresar.
export function PasswordResetPanel({ userId }: { userId: number }) {
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (busy) return
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await api.put(`/api/users/${userId}/password`, { password, password_confirmation: confirmation })
      setPassword('')
      setConfirmation('')
      setNotice('Contraseña temporal asignada. Se cerraron las sesiones abiertas y la persona deberá cambiarla al ingresar.')
    } catch (reason) {
      setError(operationError(reason, 'No se pudo restablecer la contraseña.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className="border-top pt-3 mt-3" onSubmit={submit} aria-labelledby={`reset-title-${userId}`}>
      <h3 className="h6" id={`reset-title-${userId}`}>Restablecer contraseña</h3>
      <p className="small text-secondary">Asigna una contraseña temporal de al menos 12 caracteres con letras y números.</p>
      {error && <p className="alert alert-danger py-2" role="alert">{error}</p>}
      {notice && <p className="alert alert-success py-2" role="status">{notice}</p>}
      <label className="form-label" htmlFor={`reset-password-${userId}`}>Contraseña temporal</label>
      <input className="form-control mb-2" id={`reset-password-${userId}`} type="password" autoComplete="new-password" minLength={12} required
        value={password} onChange={(event) => setPassword(event.target.value)} />
      <label className="form-label" htmlFor={`reset-confirmation-${userId}`}>Confirmar contraseña temporal</label>
      <input className="form-control mb-3" id={`reset-confirmation-${userId}`} type="password" autoComplete="new-password" required
        value={confirmation} onChange={(event) => setConfirmation(event.target.value)} />
      <button className="btn btn-outline-success" disabled={busy || !password || password !== confirmation} type="submit">
        {busy ? 'Guardando…' : 'Asignar contraseña temporal'}
      </button>
    </form>
  )
}
