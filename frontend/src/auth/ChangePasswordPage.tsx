import { useState, type FormEvent } from 'react'
import { api, responseMessage } from '../lib/api'
import type { AuthUser } from './authContextValue'
import { useAuth } from './useAuth'

const RULES = [
  { test: (value: string) => value.length >= 12, label: 'Al menos 12 caracteres' },
  { test: (value: string) => /[a-záéíóúñ]/.test(value) && /[A-ZÁÉÍÓÚÑ]/.test(value), label: 'Mayúsculas y minúsculas' },
  { test: (value: string) => /\d/.test(value), label: 'Al menos un número' },
  { test: (value: string) => /[^\p{L}\p{N}]/u.test(value), label: 'Al menos un símbolo' },
]

export function ChangePasswordPage() {
  const { user, logout, replaceUser } = useAuth()
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const valid = RULES.every((rule) => rule.test(password)) && password === confirmation && password !== current

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setBusy(true)
    try {
      const response = await api.put<{ data: AuthUser }>('/api/password', {
        current_password: current,
        password,
        password_confirmation: confirmation,
      })
      replaceUser(response.data.data)
    } catch (requestError) {
      setError(responseMessage(requestError))
    } finally {
      setBusy(false)
    }
  }

  async function signOut() {
    try {
      await logout()
    } catch {
      window.location.assign('/login')
    }
  }

  return (
    <main className="auth-shell">
      <section className="card auth-card shadow-sm">
        <div className="card-body p-4 p-md-5">
          <p className="text-success fw-semibold mb-2">Navidad Solidaria Municipal</p>
          <h1 className="h3 mb-3">Cambia tu contraseña</h1>
          <p className="text-secondary">Hola, {user?.name}. Por seguridad debes reemplazar la contraseña entregada por el administrador antes de usar el sistema.</p>
          {error && <div className="alert alert-danger" role="alert">{error}</div>}
          <form onSubmit={submit}>
            <label className="form-label" htmlFor="current-password">Contraseña actual</label>
            <input autoComplete="current-password" className="form-control mb-3" id="current-password" onChange={(event) => setCurrent(event.target.value)} required type="password" value={current} />
            <label className="form-label" htmlFor="new-password">Nueva contraseña</label>
            <input aria-describedby="password-rules" autoComplete="new-password" className="form-control mb-2" id="new-password" maxLength={72} onChange={(event) => setPassword(event.target.value)} required type="password" value={password} />
            <ul className="list-unstyled small mb-3" id="password-rules">
              {RULES.map((rule) => {
                const ok = rule.test(password)
                return <li className={ok ? 'text-success' : 'text-secondary'} key={rule.label}>{ok ? '✓' : '•'} {rule.label}</li>
              })}
              {password !== '' && password === current && <li className="text-danger">Debe ser distinta de la actual</li>}
            </ul>
            <label className="form-label" htmlFor="confirm-password">Confirma la nueva contraseña</label>
            <input autoComplete="new-password" className="form-control mb-3" id="confirm-password" onChange={(event) => setConfirmation(event.target.value)} required type="password" value={confirmation} />
            {confirmation !== '' && confirmation !== password && <p className="small text-danger mt-n2">Las contraseñas no coinciden.</p>}
            <button className="btn btn-success w-100" disabled={busy || !valid} type="submit">
              {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}{busy ? 'Guardando…' : 'Guardar nueva contraseña'}
            </button>
          </form>
          <div className="mt-3 text-center"><button className="btn btn-link" onClick={() => void signOut()} type="button">Cerrar sesión</button></div>
        </div>
      </section>
    </main>
  )
}
