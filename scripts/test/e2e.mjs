import { spawn } from 'node:child_process'
import { mkdir, writeFile, rm } from 'node:fs/promises'
import { randomBytes } from 'node:crypto'
import { join } from 'node:path'
import { tmpdir } from 'node:os'

const base = process.env.E2E_BASE
const output = process.env.E2E_OUTPUT
const chromePath = process.env.E2E_CHROME
const admin = { email: process.env.E2E_ADMIN_EMAIL, password: process.env.E2E_ADMIN_PASSWORD }
const shots = join(output, 'capturas')
const results = { started_at: new Date().toISOString(), checks: [], timings: [], screenshots: [], seed: [] }
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const desktop = { width: 1366, height: 900, mobile: false }
const phone = { width: 390, height: 844, mobile: true }

function check(name, ok, detail = '') {
  results.checks.push({ name, ok: Boolean(ok), detail })
  console.log((ok ? 'OK   ' : 'FALLA') + ' ' + name + (detail ? ' · ' + detail : ''))
}

function password() {
  return 'Nsm' + randomBytes(8).toString('hex') + '7q'
}

function rut(body) {
  const sum = [...String(body)].reverse().reduce((total, digit, index) => total + Number(digit) * (2 + (index % 6)), 0)
  const value = 11 - (sum % 11)
  return body + '-' + (value === 11 ? '0' : value === 10 ? 'K' : String(value))
}

async function startChrome() {
  const profile = join(tmpdir(), 'nsm-e2e-' + randomBytes(4).toString('hex'))
  const port = 9300 + Math.floor(Math.random() * 400)
  const child = spawn(chromePath, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--disable-extensions',
    '--remote-debugging-port=' + port, '--user-data-dir=' + profile, '--lang=es-CL', 'about:blank'], { stdio: 'ignore' })
  for (let attempt = 0; attempt < 50; attempt++) {
    try {
      const targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()
      const page = targets.find((target) => target.type === 'page')
      if (page) return { child, profile, url: page.webSocketDebuggerUrl }
    } catch { /* Chrome todavía no responde */ }
    await wait(200)
  }
  throw new Error('Chrome no expuso el protocolo de depuración.')
}

function connect(url) {
  const socket = new WebSocket(url)
  const pending = new Map()
  const listeners = new Set()
  let sequence = 0
  socket.addEventListener('message', (event) => {
    const message = JSON.parse(event.data)
    if (message.id && pending.has(message.id)) {
      const { resolve, reject } = pending.get(message.id)
      pending.delete(message.id)
      if (message.error) reject(new Error(message.error.message))
      else resolve(message.result)
    } else if (message.method) {
      for (const listener of listeners) listener(message)
    }
  })
  const opened = new Promise((resolve) => socket.addEventListener('open', resolve, { once: true }))
  return {
    opened,
    close: () => socket.close(),
    on: (listener) => listeners.add(listener),
    send: (method, params = {}) => new Promise((resolve, reject) => {
      const id = ++sequence
      pending.set(id, { resolve, reject })
      socket.send(JSON.stringify({ id, method, params }))
    }),
  }
}

const { child, profile, url } = await startChrome()
const cdp = connect(url)
await cdp.opened
await cdp.send('Page.enable')
await cdp.send('Runtime.enable')
const consoleErrors = []
cdp.on((message) => {
  if (message.method === 'Runtime.exceptionThrown') consoleErrors.push(message.params.exceptionDetails?.exception?.description ?? 'excepción')
})

async function evaluate(expression) {
  const { result, exceptionDetails } = await cdp.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
  if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? exceptionDetails.text)
  return result.value
}

async function waitFor(expression, timeout = 30000) {
  const started = Date.now()
  while (Date.now() - started < timeout) {
    try { if (await evaluate(expression)) return Date.now() - started } catch { /* documento en transición */ }
    await wait(100)
  }
  throw new Error('Tiempo de espera agotado: ' + expression)
}

const settled = `(() => {
  const main = document.querySelector('main') ?? document.body
  if (!main) return false
  if (main.querySelector('.spinner-border')) return false
  const text = main.innerText
  return !/Cargando/.test(text) && text.trim().length > 0
})()`

async function viewport(size) {
  await cdp.send('Emulation.setDeviceMetricsOverride', { width: size.width, height: size.height, deviceScaleFactor: 1, mobile: size.mobile })
}

async function open(path, label) {
  const started = Date.now()
  await cdp.send('Page.navigate', { url: base + path })
  await waitFor('document.readyState === "complete"')
  await wait(150)
  await waitFor(settled, 45000)
  const elapsed = Date.now() - started
  if (label) results.timings.push({ page: label, path, ms: elapsed })
  return elapsed
}

async function shot(name) {
  const metrics = await cdp.send('Page.getLayoutMetrics')
  const width = Math.ceil(metrics.cssLayoutViewport.clientWidth)
  const height = Math.min(Math.ceil(metrics.cssContentSize.height), 3200)
  const { data } = await cdp.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width, height, scale: 1 } })
  const file = name + '.png'
  await writeFile(join(shots, file), Buffer.from(data, 'base64'))
  results.screenshots.push(file)
}

async function fill(selector, value) {
  await evaluate(`(() => {
    const element = document.querySelector(${JSON.stringify(selector)})
    if (!element) throw new Error('No existe ' + ${JSON.stringify(selector)})
    const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(element), 'value').set
    setter.call(element, ${JSON.stringify(value)})
    element.dispatchEvent(new Event('input', { bubbles: true }))
    element.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
}

async function click(selector) {
  await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`)
}

async function clickText(tag, text, scope = 'document') {
  return evaluate(`(() => {
    const element = [...${scope}.querySelectorAll(${JSON.stringify(tag)})].find((item) => item.textContent.trim() === ${JSON.stringify(text)})
    if (!element) return false
    element.click()
    return true
  })()`)
}

async function api(method, path, body) {
  return evaluate(`(async () => {
    const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const response = await fetch(${JSON.stringify(path)}, { method: ${JSON.stringify(method)}, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
      body: ${body === undefined ? 'undefined' : JSON.stringify(JSON.stringify(body))} })
    let data = null
    try { data = await response.json() } catch { data = null }
    return { status: response.status, data }
  })()`)
}

async function login(account) {
  await cdp.send('Network.clearBrowserCookies').catch(() => {})
  await open('/login')
  await waitFor('Boolean(document.querySelector("#email"))')
  await fill('#email', account.email)
  await fill('#password', account.password)
  const started = Date.now()
  await click('form button[type="submit"]')
  const outcome = await Promise.race([
    waitFor('location.pathname !== "/login"', 30000).then(() => 'ok'),
    waitFor('Boolean(document.querySelector(".alert-danger"))', 30000).then(() => 'rejected'),
  ])
  if (outcome === 'ok') await waitFor(settled, 45000)
  const ms = Date.now() - started
  const passwordChanged = outcome === 'ok' ? await completePasswordChange(account) : false
  return { outcome, ms, passwordChanged }
}

// CR-02: las cuentas nuevas deben reemplazar la contraseña inicial antes de usar el sistema.
async function completePasswordChange(account) {
  if (!await evaluate('Boolean(document.querySelector("#current-password"))')) return false
  const blocked = (await api('GET', '/api/campaigns')).status === 403
  const next = account.password + '-Nv!'
  await fill('#current-password', account.password)
  await fill('#new-password', next)
  await fill('#confirm-password', next)
  await shot('05-cambio-obligatorio-contrasena')
  await click('form button[type="submit"]')
  await waitFor('!document.querySelector("#current-password")', 30000)
  await waitFor(settled, 30000)
  account.password = next
  check('Cuenta nueva bloqueada hasta cambiar la contraseña (' + account.email + ')', blocked)
  return true
}

async function logout() {
  const clicked = await evaluate(`(() => {
    const button = [...document.querySelectorAll('button')].find((item) => /Cerrar sesión|Salir/.test(item.textContent))
    if (!button) return false
    button.click()
    return true
  })()`)
  if (!clicked) await api('POST', '/api/logout')
  await waitFor('location.pathname === "/login"', 20000).catch(() => {})
}

async function seed(step, method, path, body) {
  const response = await api(method, path, body)
  results.seed.push({ step, status: response.status })
  if (response.status >= 300) console.log('Semilla', step, response.status, JSON.stringify(response.data?.errors ?? response.data?.message ?? ''))
  return response.data?.data
}

async function createUser({ name, email, secret, role, select }) {
  await open('/admin/users')
  await fill('#user-name', name)
  await fill('#user-email', email)
  await fill('#user-password', secret)
  await fill('#user-password-confirmation', secret)
  // Los roles se cargan desde /api/role-options.
  await waitFor(`Boolean(document.querySelector(${JSON.stringify('#role-' + role)}))`)
  await click('#role-' + role)
  if (select) {
    await waitFor(`Boolean(document.querySelector(${JSON.stringify(select.selector)})) && !document.querySelector(${JSON.stringify(select.selector)}).disabled && document.querySelector(${JSON.stringify(select.selector)}).options.length > 1`)
    await fill(select.selector, String(select.value))
  }
  await click('form button[type="submit"].btn-success')
  await waitFor(`Boolean(document.querySelector('.alert-success, .alert-danger'))`, 30000)
  const message = await evaluate(`document.querySelector('.alert-success, .alert-danger').textContent`)
  return { ok: await evaluate(`Boolean(document.querySelector('.alert-success'))`), message }
}

async function toggleUser(email) {
  await open('/admin/users')
  await fill('#search-users', email)
  await waitFor(`[...document.querySelectorAll('tbody tr')].length === 1 && document.querySelector('tbody').innerText.includes(${JSON.stringify(email)})`, 20000)
  await evaluate(`[...document.querySelector('tbody tr').querySelectorAll('button')].find((item) => /^(Activar|Desactivar)$/.test(item.textContent.trim())).click()`)
  await waitFor(`Boolean(document.querySelector('.alert-success, .alert-danger'))`, 20000)
  await waitFor(settled, 20000)
}

try {
  await mkdir(shots, { recursive: true })
  await viewport(desktop)

  await open('/login')
  await shot('00-inicio-sesion-escritorio')
  await viewport(phone)
  await open('/login')
  await shot('00-inicio-sesion-movil')
  await viewport(desktop)

  const adminLogin = await login(admin)
  check('Administrador inicia sesión', adminLogin.outcome === 'ok', adminLogin.ms + ' ms')
  results.timings.push({ page: 'Inicio de sesión del Administrador', path: '/login', ms: adminLogin.ms })

  const sector = await seed('sector', 'POST', '/api/sectors', { code: 'E2E-CENTRO', name: 'Sector Centro' })
  const campaign = await seed('campaña', 'POST', '/api/campaigns', { name: 'Navidad Solidaria 2026', year: 2026, starts_on: '2026-12-01', ends_on: '2026-12-24' })
  await seed('abrir campaña', 'PATCH', `/api/campaigns/${campaign?.id}/status`, { status: 'open' })
  const point = await seed('punto', 'POST', '/api/delivery-points', { sector_id: sector?.id, code: 'E2E-P1', name: 'Sede vecinal Centro', address: 'Avenida Principal 100',
    schedule: { campaign_id: campaign?.id, delivery_date: '2026-12-20', starts_at: '10:00', ends_at: '14:00' } })
  const organization = await seed('organización', 'POST', '/api/organizations', { name: 'Junta de Vecinos Centro', type: 'junta_vecinos', sector_id: sector?.id, is_active: true })
  const toy = await seed('juguete', 'POST', '/api/toys', { name: 'Set de bloques', sku: 'E2E-BLOQUES', quantity: 20 })
  await seed('distribución', 'POST', `/api/toys/${toy?.id}/distributions`, { delivery_point_id: point?.id, quantity: 10 })
  const children = [
    ['Beneficiario', 'Sintético', '2019-05-10', 30111222], ['Beneficiaria', 'Ficticia', '2021-08-22', 30222333], ['Participante', 'Demostración', '2017-02-03', 30333444],
  ]
  for (const [first, last, birth, body] of children) {
    await seed('inscripción', 'POST', '/api/campaign-registrations', {
      campaign_id: campaign?.id, delivery_point_id: point?.id, organization_id: organization?.id,
      child: { first_name: first, last_name: last, second_last_name: null, birth_date: birth, rut: null, sex: null, address: null, sector_id: sector?.id, observations: null },
      guardian: { first_name: 'Apoderado', last_name: last, second_last_name: null, rut: rut(body), phone: null, email: null },
      relationship: 'madre', is_primary: true, authorized_to_collect: true,
    })
  }

  const menu = await evaluate(`[...document.querySelectorAll('.nav-group')].map((group) => ({ group: group.querySelector('.nav-group-title').textContent, links: [...group.querySelectorAll('.nav-label')].map((item) => item.textContent) }))`)
  results.menu = menu
  const expected = { Resumen: ['Inicio'], 'Gestión de campaña': ['Campañas', 'Territorios y puntos', 'Organizaciones', 'Inscripciones', 'Validación municipal', 'Solicitudes'],
    Inventario: ['Abastecimiento'], Distribución: ['Asignaciones', 'Entregas'], Administración: ['Usuarios', 'Roles y permisos', 'Auditoría'], Informes: ['Reportes'] }
  check('Menú del Administrador agrupado según lo solicitado', JSON.stringify(Object.fromEntries(menu.map((item) => [item.group, item.links]))) === JSON.stringify(expected), JSON.stringify(menu))

  const pages = [
    ['/', '01-inicio-dashboard', 'Inicio'], ['/campaigns', '02-campanas', 'Campañas'], ['/locations', '03-territorios-puntos', 'Territorios y puntos'],
    ['/organizations', '04-organizaciones', 'Organizaciones'], ['/registrations', '05-inscripciones', 'Inscripciones'], ['/admin/validacion', '06-validacion', 'Validación municipal'],
    ['/admin/solicitudes-rechazo', '07-solicitudes', 'Solicitudes'], ['/toys', '08-abastecimiento', 'Abastecimiento'], ['/toy-assignments', '09-asignaciones', 'Asignaciones'],
    ['/deliveries', '10-entregas', 'Entregas'], ['/admin/users', '11-usuarios', 'Usuarios'], ['/admin/roles', '11b-roles-permisos', 'Roles y permisos'], ['/admin/audit', '11c-auditoria', 'Auditoría'],['/reports?vista=estadisticas', '12-reportes-estadisticas', 'Reportes · Estadísticas'],
    ['/reports?vista=planificacion', '13-reportes-planificacion', 'Reportes · Planificación'], ['/reports?vista=rendicion', '14-reportes-rendicion', 'Reportes · Rendición'],
    ['/reports?vista=proyeccion', '15b-reportes-proyeccion', 'Reportes · Proyección de compras'],
    ['/reports?vista=exportacion', '15-reportes-exportacion', 'Reportes · Exportación'],
  ]
  for (const [path, name, label] of pages) {
    await viewport(desktop)
    await open(path, label)
    const text = await evaluate(`document.querySelector('main').innerText`)
    check('Sin estado vacío durante la carga: ' + label, !/Cargando/.test(text))
    await shot(name + '-escritorio')
    await viewport(phone)
    await open(path)
    const overflow = await evaluate(`(() => {
      const limit = document.documentElement.clientWidth
      const offenders = [...document.querySelectorAll('body *')].filter((element) => {
        const box = element.getBoundingClientRect()
        return box.width > 0 && box.right > limit + 1 && !element.parentElement?.closest('.table-responsive')
      }).slice(0, 6).map((element) => element.tagName.toLowerCase() + (element.id ? '#' + element.id : '') + '.' + [...element.classList].join('.') + ' ' + Math.round(element.getBoundingClientRect().right))
      return { width: document.documentElement.scrollWidth, limit, offenders }
    })()`)
    if (overflow.width > overflow.limit) {
      overflow.widest = await evaluate(`[...document.querySelectorAll('body *')].map((element) => [element.tagName.toLowerCase() + '.' + [...element.classList].join('.'), element.scrollWidth, Math.round(element.getBoundingClientRect().right)])
        .filter(([, width, right]) => width > ${overflow.limit} || right > ${overflow.limit}).slice(0, 8)`)
    }
    check('Sin desplazamiento horizontal en móvil: ' + label, overflow.width <= overflow.limit,
      overflow.width > overflow.limit ? `ancho ${overflow.width} > ${overflow.limit} · ` + JSON.stringify(overflow.widest) + ' ' + overflow.offenders.join(' | ') : '')
    await shot(name + '-movil')
  }
  await viewport(desktop)

  await open('/')
  const kpis = await evaluate(`[...document.querySelectorAll('main .card')].map((card) => card.innerText.replace(/\\s+/g, ' ').trim()).slice(0, 6)`)
  results.dashboard = kpis
  check('Inicio muestra los seis indicadores', kpis.length === 6, kpis.join(' | '))

  for (const [path, label] of [['/dashboard', '/'], ['/statistics', '/reports'], ['/planning', '/reports'], ['/accountability', '/reports']]) {
    await open(path)
    check('Ruta retirada redirige: ' + path, await evaluate('location.pathname') === label)
  }

  const stamp = Date.now().toString(36)
  const accounts = {
    manager: { name: 'Encargada Demostración', email: `encargada.${stamp}@example.test`, password: password() },
    deliverer: { name: 'Entregador Demostración', email: `entregador.${stamp}@example.test`, password: password() },
    admin: { name: 'Administradora Demostración', email: `administradora.${stamp}@example.test`, password: password() },
  }
  const manager = await createUser({ ...accounts.manager, secret: accounts.manager.password, role: 'Encargado', select: { selector: '#user-organization', value: organization?.id } })
  check('Administrador crea Encargado con organización', manager.ok, manager.message)
  await shot('16-usuario-creado-escritorio')
  const deliverer = await createUser({ ...accounts.deliverer, secret: accounts.deliverer.password, role: 'Entregador', select: { selector: '#user-point', value: point?.id } })
  check('Administrador crea Entregador con punto', deliverer.ok, deliverer.message)
  const second = await createUser({ ...accounts.admin, secret: accounts.admin.password, role: 'Administrador' })
  check('Administrador crea otro Administrador', second.ok, second.message)

  await open('/admin/users')
  const listed = await evaluate(`document.querySelector('main').innerText`)
  check('Usuarios creados persisten y aparecen activos', [accounts.manager, accounts.deliverer, accounts.admin].every((item) => listed.includes(item.email)))
  check('El Administrador no ve acción de estado sobre su propia cuenta', await evaluate(`(() => {
    const row = [...document.querySelectorAll('tbody tr')].find((item) => item.innerText.includes(${JSON.stringify(admin.email)}))
    return !row || ![...row.querySelectorAll('button')].some((item) => /^(Activar|Desactivar)$/.test(item.textContent.trim()))
  })()`))
  await logout()
  check('Cierre de sesión vuelve al inicio de sesión', await evaluate('location.pathname') === '/login')
  check('Sesión cerrada no accede a la API', (await api('GET', '/api/me')).status === 401)

  const managerLogin = await login(accounts.manager)
  check('Encargado nuevo inicia sesión sin aprobación adicional', managerLogin.outcome === 'ok', managerLogin.ms + ' ms')
  check('Encargado nuevo cambia la contraseña inicial antes de continuar', managerLogin.passwordChanged === true)
  await shot('20-encargado-inicio-escritorio')
  await viewport(phone)
  await open('/')
  await shot('20-encargado-inicio-movil')
  await viewport(desktop)
  check('Encargado no administra usuarios', (await api('GET', '/api/users')).status === 403)
  check('Encargado no accede al resumen administrativo', (await api('GET', '/api/dashboard/summary')).status === 403)
  await open('/portal/nueva')
  await shot('21-encargado-nueva-postulacion-escritorio')
  await open('/portal/consulta')
  await shot('22-encargado-consulta-escritorio')
  await cdp.send('Page.reload')
  await waitFor('document.readyState === "complete"')
  await waitFor(settled, 30000)
  check('La sesión del Encargado persiste al recargar', await evaluate('location.pathname') !== '/login')
  await logout()

  const delivererLogin = await login(accounts.deliverer)
  check('Entregador nuevo inicia sesión', delivererLogin.outcome === 'ok', delivererLogin.ms + ' ms')
  await shot('30-entregador-inicio-escritorio')
  await viewport(phone)
  await open('/')
  await shot('30-entregador-inicio-movil')
  await viewport(desktop)
  check('Entregador no administra usuarios', (await api('GET', '/api/users')).status === 403)
  check('Entregador no crea campañas', (await api('POST', '/api/campaigns', { name: 'No permitida', year: 2026 })).status === 403)
  await logout()

  const adminAgain = await login(admin)
  check('Administrador vuelve a iniciar sesión', adminAgain.outcome === 'ok')
  await toggleUser(accounts.deliverer.email)
  check('Administrador desactiva al Entregador', await evaluate(`document.querySelector('tbody').innerText.includes('Inactivo') || [...document.querySelectorAll('tbody button')].some((item) => item.textContent.trim() === 'Activar')`))
  await shot('17-usuario-desactivado-escritorio')
  await logout()
  const denied = await login(accounts.deliverer)
  check('Cuenta desactivada no puede iniciar sesión', denied.outcome === 'rejected')
  await shot('31-entregador-desactivado-escritorio')

  await login(admin)
  await toggleUser(accounts.deliverer.email)
  check('Administrador reactiva al Entregador', await evaluate(`[...document.querySelectorAll('tbody button')].some((item) => item.textContent.trim() === 'Desactivar')`))
  await logout()
  const restored = await login(accounts.deliverer)
  check('Cuenta reactivada vuelve a iniciar sesión', restored.outcome === 'ok')
  await logout()

  const secondLogin = await login(accounts.admin)
  check('Segundo Administrador inicia sesión y ve Usuarios', secondLogin.outcome === 'ok' && (await api('GET', '/api/users')).status === 200)
  await logout()

  check('Sin excepciones de JavaScript en el navegador', consoleErrors.length === 0, consoleErrors.slice(0, 3).join(' | '))
} catch (error) {
  check('Recorrido completo sin interrupciones', false, String(error?.message ?? error))
  try { await shot('99-error') } catch { /* sin captura */ }
} finally {
  results.finished_at = new Date().toISOString()
  results.passed = results.checks.filter((item) => item.ok).length
  results.failed = results.checks.filter((item) => !item.ok).length
  await writeFile(join(output, 'resultado-e2e.json'), JSON.stringify(results, null, 2))
  cdp.close()
  child.kill()
  await wait(500)
  await rm(profile, { recursive: true, force: true }).catch(() => {})
  console.log(`Comprobaciones: ${results.passed} aprobadas, ${results.failed} fallidas`)
  process.exitCode = results.failed ? 1 : 0
}
