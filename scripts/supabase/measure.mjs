import { writeFile } from 'node:fs/promises'

const base = process.env.MEASURE_BASE ?? 'http://127.0.0.1:8000'
const origin = process.env.MEASURE_ORIGIN ?? 'http://127.0.0.1:5173'
const rounds = Number(process.env.MEASURE_ROUNDS ?? 3)
const output = process.env.MEASURE_OUTPUT

function client() {
  const cookies = new Map()
  return async (path, method = 'GET', body) => {
    const headers = { Accept: 'application/json', Origin: origin, Referer: origin + '/', 'X-Requested-With': 'XMLHttpRequest' }
    if (cookies.size) headers.Cookie = [...cookies].map(([k, v]) => k + '=' + v).join('; ')
    if (cookies.has('XSRF-TOKEN')) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookies.get('XSRF-TOKEN'))
    if (body !== undefined) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body) }
    const started = performance.now()
    const response = await fetch(base + path, { method, headers, body, redirect: 'manual', signal: AbortSignal.timeout(90000) })
    const text = await response.text()
    const elapsed = performance.now() - started
    for (const header of response.headers.getSetCookie()) {
      const cookie = header.split(';', 1)[0]
      const offset = cookie.indexOf('=')
      cookies.set(cookie.slice(0, offset), cookie.slice(offset + 1))
    }
    return { status: response.status, elapsed, bytes: text.length, text }
  }
}

const pages = {
  'Sesión (/api/me)': ['/api/me'],
  'Inicio (resumen de 6 indicadores)': ['/api/dashboard/summary'],
  'Dashboard anterior (/api/dashboard)': ['/api/dashboard'],
  Campañas: ['/api/campaigns?per_page=15'],
  'Territorios y puntos': ['/api/sectors?per_page=100', '/api/delivery-points?per_page=100'],
  Organizaciones: ['/api/organizations?per_page=15'],
  Inscripciones: ['/api/campaign-registrations?per_page=15', '/api/campaigns?per_page=100', '/api/sectors?per_page=100', '/api/delivery-points?per_page=100'],
  'Validación municipal': ['/api/municipal-reviews?per_page=15', '/api/campaigns?per_page=100', '/api/sectors?per_page=100', '/api/organizations?per_page=100'],
  Abastecimiento: ['/api/toys?per_page=15', '/api/delivery-points?per_page=100'],
  Asignaciones: ['/api/campaign-registrations?per_page=15&assignment=pending'],
  Entregas: ['/api/deliveries/summary', '/api/deliveries/pending?per_page=15', '/api/deliveries?per_page=15'],
  Usuarios: ['/api/users?per_page=15', '/api/roles', '/api/delivery-points?per_page=100'],
  Reportes: ['/api/reports', '/api/dashboard'],
  Planificación: ['/api/municipal-planning'],
  Rendición: ['/api/municipal-accountability'],
}

const request = client()
const results = { base, rounds, measured_at: new Date().toISOString(), login: [], pages: {} }

const csrf = await request('/sanctum/csrf-cookie')
results.csrf_ms = Math.round(csrf.elapsed)
const login = await request('/api/login', 'POST', { email: process.env.MEASURE_EMAIL, password: process.env.MEASURE_PASSWORD })
if (login.status !== 200) throw new Error('Inicio de sesión rechazado con HTTP ' + login.status)
results.login.push(Math.round(login.elapsed))

for (const [page, endpoints] of Object.entries(pages)) {
  const samples = []
  for (let round = 0; round < rounds; round++) {
    const started = performance.now()
    const responses = await Promise.all(endpoints.map((endpoint) => request(endpoint)))
    samples.push({
      page_ms: Math.round(performance.now() - started),
      calls: responses.map((r, i) => ({ endpoint: endpoints[i], status: r.status, ms: Math.round(r.elapsed), bytes: r.bytes })),
    })
  }
  const pageTimes = samples.map((s) => s.page_ms).sort((a, b) => a - b)
  results.pages[page] = { median_ms: pageTimes[Math.floor(pageTimes.length / 2)], samples }
  const statuses = [...new Set(samples.flatMap((s) => s.calls.map((c) => c.status)))].join(',')
  console.log(`${page.padEnd(24)} mediana ${String(results.pages[page].median_ms).padStart(6)} ms  HTTP ${statuses}`)
}

const logout = await request('/api/logout', 'POST')
results.logout_status = logout.status
console.log(`csrf ${results.csrf_ms} ms · login ${results.login[0]} ms · logout HTTP ${logout.status}`)
if (output) await writeFile(output, JSON.stringify(results, null, 2))
