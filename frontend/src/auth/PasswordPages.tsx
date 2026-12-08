import { useState, type FormEvent } from 'react'
import type { ReactNode } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, initializeCsrf, responseMessage } from '../lib/api'

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')

    try {
      const response = await api.post('/api/forgot-password', { email })
      setMessage(response.data.message)
    } catch (requestError) {
      setError(responseMessage(requestError))
    }
  }

  return (
    <AuthForm title="Recuperar contraseña">
      <p className="text-secondary">Si la cuenta existe, recibirás instrucciones para restablecer la contraseña.</p>
      {message && <div className="alert alert-success" role="status">{message}</div>}
      {error && <div className="alert alert-danger" role="alert">{error}</div>}
      <form onSubmit={submit}>
        <label className="form-label" htmlFor="email">Correo electrónico</label>
        <input className="form-control mb-3" id="email" onChange={(event) => setEmail(event.target.value)} required type="email" value={email} />
        <button className="btn btn-success w-100" type="submit">Enviar instrucciones</button>
      </form>
    </AuthForm>
  )
}

export function ResetPasswordPage() {
  const [searchParams] = useSearchParams()
  const [email, setEmail] = useState(searchParams.get('email') ?? '')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')

    try {
      await initializeCsrf()
      const response = await api.post('/api/reset-password', {
        email,
        token: searchParams.get('token'),
        password,
        password_confirmation: confirmation,
      })
      setMessage(response.data.message)
    } catch (requestError) {
      setError(responseMessage(requestError))
    }
  }

  return (
    <AuthForm title="Crear nueva contraseña">
      {message && <div className="alert alert-success" role="status">{message} <Link to="/login">Inicia sesión</Link>.</div>}
      {error && <div className="alert alert-danger" role="alert">{error}</div>}
      <form onSubmit={submit}>
        <label className="form-label" htmlFor="email">Correo electrónico</label>
        <input className="form-control mb-3" id="email" onChange={(event) => setEmail(event.target.value)} required type="email" value={email} />
        <label className="form-label" htmlFor="password">Nueva contraseña</label>
        <input className="form-control mb-3" id="password" minLength={12} onChange={(event) => setPassword(event.target.value)} required type="password" value={password} aria-describedby="password-rules" />
        <p className="form-text mt-n2 mb-3" id="password-rules">Al menos 12 caracteres, con mayúsculas, minúsculas, un número y un símbolo.</p>
        <label className="form-label" htmlFor="confirmation">Confirma la contraseña</label>
        <input className="form-control mb-3" id="confirmation" onChange={(event) => setConfirmation(event.target.value)} required type="password" value={confirmation} />
        <button className="btn btn-success w-100" type="submit">Restablecer contraseña</button>
      </form>
    </AuthForm>
  )
}

function AuthForm({ title, children }: { title: string; children: ReactNode }) {
  return (
    <main className="auth-shell">
      <section className="card auth-card shadow-sm">
        <div className="card-body p-4 p-md-5">
          <p className="text-success fw-semibold mb-2">Navidad Solidaria Municipal</p>
          <h1 className="h3 mb-4">{title}</h1>
          {children}
          <div className="mt-3 text-center"><Link to="/login">Volver al inicio de sesión</Link></div>
        </div>
      </section>
    </main>
  )
}
