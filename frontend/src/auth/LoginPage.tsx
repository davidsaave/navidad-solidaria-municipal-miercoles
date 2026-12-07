import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import { ArrowRight, Eye, EyeOff, Gift, LockKeyhole, Mail } from 'lucide-react'
import { useAuth } from './useAuth'
import { responseMessage } from '../lib/api'

export function LoginPage() {
  const { user, loading, login } = useAuth()
  const location = useLocation()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [visible, setVisible] = useState(false)
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  if (loading) return <main className="auth-shell"><p role="status">Cargando sesión…</p></main>
  if (user) return <Navigate to={location.state?.from ?? '/'} replace />

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setSubmitting(true)
    try {
      await login(email, password)
    } catch (requestError) {
      setError(responseMessage(requestError))
    } finally {
      setSubmitting(false)
    }
  }

  return <main className="login-page">
    <section className="login-brand" aria-label="Navidad Solidaria Municipal">
      <div className="brand-lockup"><span className="brand-icon"><Gift aria-hidden="true" size={21} /></span><span>Navidad Solidaria<small>Municipal</small></span></div>
      <div className="login-brand-copy">
        <p>Campaña municipal</p>
        <h2>Navidad Solidaria<br />Municipal</h2>
        <p>Gestiona postulaciones y coordina la entrega de juguetes de la campaña.</p>
      </div>
      <svg className="login-art" viewBox="0 0 500 260" fill="none" aria-hidden="true">
        <circle cx="310" cy="146" r="100" stroke="#6f9885" strokeDasharray="4 7" />
        <circle cx="310" cy="146" r="76" stroke="#487a65" />
        <path d="M72 186h337M145 211h247" stroke="#487a65" strokeLinecap="round" />
        <path d="M274 123h116v83H274z" fill="#2f7255" stroke="#92b8a5" strokeWidth="2" />
        <rect x="265" y="105" width="134" height="23" rx="5" fill="#b52d3a" />
        <path d="M326 106h15v100h-15z" fill="#d4ad65" />
        <path d="M333 106c-14-2-44-10-44-27 0-8 8-12 17-10 12 3 20 21 27 37zm0 0c14-2 44-10 44-27 0-8-8-12-17-10-12 3-20 21-27 37z" stroke="#d4ad65" strokeWidth="3" />
        <path d="M146 151h91v61h-91z" fill="#f7f5ef" />
        <rect x="139" y="138" width="105" height="18" rx="4" fill="#d4ad65" />
        <path d="M185 138h13v74h-13z" fill="#b52d3a" />
        <path d="M192 138c-31-4-36-22-22-23 12-1 18 13 22 23zm0 0c31-4 36-22 22-23-12-1-18 13-22 23z" stroke="#d4ad65" strokeWidth="3" />
        <path d="M108 70v27m-13-13h26m302 37v28m-14-14h28M221 64v15m-7-7h14m188-41v15m-7-7h14" stroke="#d4ad65" strokeWidth="2" strokeLinecap="round" />
      </svg>
    </section>
    <section className="login-form-panel">
      <div className="login-form-inner">
        <span className="login-lock"><LockKeyhole size={22} aria-hidden="true" /></span>
        <h1>Iniciar sesión</h1>
        <p className="text-secondary mb-4">Ingresa con la cuenta que te asignó el administrador.</p>
        {error && <div className="alert alert-danger" role="alert">{error}</div>}
        <form onSubmit={submit} aria-busy={submitting}>
          <div className="mb-3">
            <label className="form-label" htmlFor="email">Correo electrónico</label>
            <div className="login-field">
              <Mail size={18} aria-hidden="true" />
              <input className="form-control" autoComplete="username" id="email" onChange={(event) => setEmail(event.target.value)} required type="email" value={email} />
            </div>
          </div>
          <div className="mb-4">
            <label className="form-label" htmlFor="password">Contraseña</label>
            <div className="login-field">
              <LockKeyhole size={18} aria-hidden="true" />
              <input className="form-control" autoComplete="current-password" id="password" onChange={(event) => setPassword(event.target.value)} required type={visible ? 'text' : 'password'} value={password} />
              <button className="password-toggle" type="button" aria-label={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'} aria-controls="password" onClick={() => setVisible(!visible)}>
                {visible ? <EyeOff size={19} aria-hidden="true" /> : <Eye size={19} aria-hidden="true" />}
              </button>
            </div>
          </div>
          <button className="btn btn-success login-submit" disabled={submitting} type="submit">
            {submitting ? 'Ingresando…' : 'Ingresar'}{submitting ? <span className="spinner-border spinner-border-sm" aria-hidden="true" /> : <ArrowRight size={18} aria-hidden="true" />}
          </button>
        </form>
        <Link className="login-recovery" to="/forgot-password">¿Olvidaste tu contraseña?</Link>
      </div>
    </section>
  </main>
}

