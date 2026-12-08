// Prueba de resistencia: N sesiones simultáneas navegando pantallas de solo lectura durante M minutos.
// La ejecuta Run-Resistencia.ps1, que pide la contraseña sin mostrarla y la pasa por variable de entorno.
import { mkdirSync, writeFileSync } from 'node:fs'
import { dirname } from 'node:path'

const base = (process.env.NSM_BASE ?? 'http://127.0.0.1:5173').replace(/\/$/, '')
// NSM_EMAILS (separados por coma) reparte las sesiones entre varias cuentas con la misma contraseña.
const emails = (process.env.NSM_EMAILS ?? process.env.NSM_EMAIL ?? "").split(",").map((e) => e.trim()).filter(Boolean)
const password = process.env.NSM_PASSWORD
const sessions = Number(process.env.NSM_SESSIONS ?? 50)
const minutes = Number(process.env.NSM_MINUTES ?? 30)
// La API admite 5 inicios de sesión por minuto por cuenta y 30 por IP.
const loginEvery = Number(process.env.NSM_LOGIN_EVERY_MS ?? Math.max(2100, Math.ceil(12500 / Math.max(1, emails.length))))
const campaign = process.env.NSM_CAMPAIGN_ID ?? '1'
const output = process.env.NSM_OUTPUT
if (!emails.length || !password) throw new Error('Faltan NSM_EMAIL (o NSM_EMAILS) o NSM_PASSWORD.')

// Pantallas que un funcionario consulta durante la campaña. Ninguna modifica datos.
const pages = [
  '/api/me',
  `/api/dashboard/summary?campaign_id=${campaign}`,
  `/api/campaign-registrations?campaign_id=${campaign}`,
  '/api/municipal-reviews?status=pending',
  '/api/deliveries/pending',
  '/api/deliveries',
  '/api/toys',
  '/api/inventory/balances',
  '/api/reports',
]

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const samples = []
const events = []
let stopping = false
let sustainedFrom = null

class Session {
  constructor (id) { this.id = id; this.email = emails[(id - 1) % emails.length]; this.cookies = new Map() }

  headers (extra = {}) {
    const xsrf = this.cookies.get('XSRF-TOKEN')
    return {
      Accept: 'application/json', Origin: base, Referer: base + '/',
      Cookie: [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; '),
      ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
      ...extra,
    }
  }

  async request (method, path, body) {
    const started = performance.now()
    let status = 0
    try {
      const response = await fetch(base + path, {
        method, redirect: 'manual', signal: AbortSignal.timeout(30000),
        headers: this.headers(body ? { 'Content-Type': 'application/json' } : {}),
        body: body ? JSON.stringify(body) : undefined,
      })
      for (const cookie of response.headers.getSetCookie()) {
        const [pair] = cookie.split(';')
        const index = pair.indexOf('=')
        this.cookies.set(pair.slice(0, index).trim(), pair.slice(index + 1).trim())
      }
      await response.arrayBuffer()
      status = response.status
    } catch {
      status = 0 // tiempo agotado o conexión rechazada
    }
    return { status, ms: performance.now() - started }
  }

  async login () {
    await this.request('GET', '/sanctum/csrf-cookie')
    const result = await this.request('POST', '/api/login', { email: this.email, password })
    events.push({ at: Date.now(), session: this.id, event: 'login', status: result.status, ms: Math.round(result.ms) })
    return result.status === 200
  }
}

const active = new Set()

async function runSession (session) {
  while (!stopping) {
    const path = pages[Math.floor(Math.random() * pages.length)]
    const { status, ms } = await session.request('GET', path)
    samples.push({ at: Date.now(), session: session.id, path: path.split('?')[0], status, ms: Math.round(ms) })
    if (status === 401 || status === 419) {
      active.delete(session.id)
      events.push({ at: Date.now(), session: session.id, event: 'session_lost', status })
      return
    }
    await sleep(3000 + Math.random() * 5000) // tiempo de lectura de una persona
  }
}

const percentile = (values, p) => {
  if (!values.length) return null
  const sorted = [...values].sort((a, b) => a - b)
  return sorted[Math.min(sorted.length - 1, Math.floor((p / 100) * sorted.length))]
}

function summarize (list) {
  const ms = list.map((s) => s.ms)
  const errors = list.filter((s) => s.status === 0 || s.status >= 500 || s.status === 429).length
  return {
    requests: list.length, errors, error_rate: list.length ? +(errors / list.length * 100).toFixed(2) : 0,
    p50_ms: percentile(ms, 50), p95_ms: percentile(ms, 95), max_ms: ms.length ? Math.max(...ms) : null,
    avg_ms: ms.length ? Math.round(ms.reduce((a, b) => a + b, 0) / ms.length) : null,
  }
}

const startedAt = Date.now()
let lastReport = startedAt
const reporter = setInterval(() => {
  const now = Date.now()
  const window = samples.filter((s) => s.at > lastReport)
  const s = summarize(window)
  lastReport = now
  const elapsed = ((now - startedAt) / 60000).toFixed(1)
  console.log(`[${elapsed} min] sesiones activas ${active.size}/${sessions} · peticiones ${s.requests} · errores ${s.errors} · p50 ${s.p50_ms ?? '-'} ms · p95 ${s.p95_ms ?? '-'} ms`)
}, 60000)

console.log(`Prueba de resistencia contra ${base}: ${sessions} sesiones, ${minutes} min sostenidos.`)
const workers = []
for (let i = 1; i <= sessions && !stopping; i++) {
  const session = new Session(i)
  let ok = await session.login()
  if (!ok) { // límite de inicios de sesión: esperar y reintentar una vez
    await sleep(61000)
    ok = await session.login()
  }
  if (ok) {
    active.add(i)
    workers.push(runSession(session).then(() => session))
  } else {
    console.log(`La sesión ${i} no pudo iniciar.`)
  }
  if (i < sessions) await sleep(loginEvery)
}
sustainedFrom = Date.now()
console.log(`Sesiones abiertas: ${active.size}. Comienzan ${minutes} minutos sostenidos.`)
await sleep(minutes * 60000)
stopping = true
const finished = await Promise.all(workers)
clearInterval(reporter)
for (const session of finished) await session.request('POST', '/api/logout')

const sustained = samples.filter((s) => s.at >= sustainedFrom)
const byPath = Object.fromEntries([...new Set(sustained.map((s) => s.path))].sort()
  .map((path) => [path, summarize(sustained.filter((s) => s.path === path))]))
const perMinute = []
for (let t = startedAt; t < Date.now(); t += 60000) {
  const slice = samples.filter((s) => s.at >= t && s.at < t + 60000)
  perMinute.push({ minute: perMinute.length + 1, sustained: t >= sustainedFrom, ...summarize(slice) })
}
const result = {
  base, sessions_requested: sessions, sessions_opened: events.filter((e) => e.event === 'login' && e.status === 200).length,
  sessions_lost: events.filter((e) => e.event === 'session_lost').length,
  minutes_sustained: minutes, started_at: new Date(startedAt).toISOString(), sustained_from: new Date(sustainedFrom).toISOString(),
  finished_at: new Date().toISOString(), statuses: sustained.reduce((acc, s) => ({ ...acc, [s.status]: (acc[s.status] ?? 0) + 1 }), {}),
  sustained_summary: summarize(sustained), by_path: byPath, per_minute: perMinute,
  logins: events.filter((e) => e.event === 'login').map(({ session, status, ms }) => ({ session, status, ms })),
}
console.log('\nResumen del periodo sostenido:', JSON.stringify(result.sustained_summary))
console.log('Sesiones abiertas:', result.sessions_opened, '· perdidas:', result.sessions_lost, '· códigos:', JSON.stringify(result.statuses))
if (output) {
  mkdirSync(dirname(output), { recursive: true })
  writeFileSync(output, JSON.stringify(result, null, 2))
  console.log('Resultado guardado en', output)
}
