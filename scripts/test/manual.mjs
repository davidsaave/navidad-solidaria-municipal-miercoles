// Recorrido automatizado que genera las capturas del manual de usuario.
// Usa el mismo entorno desechable que e2e.mjs (Run-E2E.ps1 -Script manual.mjs):
// datos sintéticos, base PostgreSQL local y Chrome sin interfaz.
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
const results = { started_at: new Date().toISOString(), checks: [], screenshots: [] }
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const desktop = { width: 1280, height: 800, mobile: false }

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
  const profile = join(tmpdir(), 'nsm-manual-' + randomBytes(4).toString('hex'))
  const port = 9300 + Math.floor(Math.random() * 400)
  const child = spawn(chromePath, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--disable-extensions',
    '--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream',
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
  let sequence = 0
  socket.addEventListener('message', (event) => {
    const message = JSON.parse(event.data)
    if (message.id && pending.has(message.id)) {
      const { resolve, reject } = pending.get(message.id)
      pending.delete(message.id)
      if (message.error) reject(new Error(message.error.message))
      else resolve(message.result)
    }
  })
  const opened = new Promise((resolve) => socket.addEventListener('open', resolve, { once: true }))
  return {
    opened,
    close: () => socket.close(),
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

async function evaluate(expression) {
  const { result, exceptionDetails } = await cdp.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
  if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? exceptionDetails.text)
  return result.value
}

async function waitFor(expression, timeout = 30000) {
  const started = Date.now()
  while (Date.now() - started < timeout) {
    try { if (await evaluate(expression)) return } catch { /* documento en transición */ }
    await wait(100)
  }
  throw new Error('Tiempo de espera agotado: ' + expression)
}

const settled = `(() => {
  const main = document.querySelector('main') ?? document.body
  if (!main || main.querySelector('.spinner-border')) return false
  return !/Cargando/.test(main.innerText) && main.innerText.trim().length > 0
})()`

async function open(path) {
  await cdp.send('Page.navigate', { url: base + path })
  await waitFor('document.readyState === "complete"')
  await wait(200)
  await waitFor(settled, 45000)
  // Algunas vistas inician una segunda carga después de elegir la campaña por defecto.
  await wait(800)
  await waitFor(settled, 45000)
  await wait(300)
}

// Captura la página completa (hasta 1500 px de alto) o solo la ventana visible.
async function shot(name, { viewportOnly = false } = {}) {
  await wait(250)
  const metrics = await cdp.send('Page.getLayoutMetrics')
  const width = Math.ceil(metrics.cssLayoutViewport.clientWidth)
  const height = viewportOnly ? Math.ceil(metrics.cssLayoutViewport.clientHeight) : Math.min(Math.ceil(metrics.cssContentSize.height), 1500)
  const top = viewportOnly ? Math.floor(metrics.cssVisualViewport.pageY) : 0
  const { data } = await cdp.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: !viewportOnly, clip: { x: 0, y: top, width, height, scale: 1 } })
  await writeFile(join(shots, name + '.png'), Buffer.from(data, 'base64'))
  results.screenshots.push(name + '.png')
  console.log('Captura ' + name)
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

// Completa el campo cuyo rótulo comienza con el texto indicado.
async function fillLabel(text, value, nth = 0) {
  await evaluate(`(() => {
    const labels = [...document.querySelectorAll('label')].filter((item) => item.textContent.trim().startsWith(${JSON.stringify(text)}))
    const label = labels[${nth}]
    if (!label) throw new Error('No existe el rótulo ' + ${JSON.stringify(text)})
    const element = label.querySelector('input, select, textarea') ?? document.getElementById(label.htmlFor)
    const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(element), 'value').set
    setter.call(element, ${JSON.stringify(value)})
    element.dispatchEvent(new Event('input', { bubbles: true }))
    element.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
}

// Elige en una lista la opción cuyo texto contiene el valor indicado.
async function chooseLabel(text, option) {
  await waitFor(`(() => {
    const label = [...document.querySelectorAll('label')].find((item) => item.textContent.trim().startsWith(${JSON.stringify(text)}))
    const select = label?.querySelector('select')
    return select && !select.disabled && [...select.options].some((item) => item.textContent.includes(${JSON.stringify(option)}) && !item.disabled)
  })()`)
  const value = await evaluate(`(() => {
    const label = [...document.querySelectorAll('label')].find((item) => item.textContent.trim().startsWith(${JSON.stringify(text)}))
    return [...label.querySelector('select').options].find((item) => item.textContent.includes(${JSON.stringify(option)}) && !item.disabled).value
  })()`)
  await fillLabel(text, value)
}

async function checkLabel(text) {
  await evaluate(`(() => {
    const label = [...document.querySelectorAll('label')].find((item) => item.textContent.trim().startsWith(${JSON.stringify(text)}))
    const box = label.querySelector('input[type=checkbox]')
    if (!box.checked) box.click()
  })()`)
}

async function click(selector) {
  await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`)
}

async function clickButton(text, scope = 'document') {
  const done = await evaluate(`(() => {
    const element = [...${scope}.querySelectorAll('button, a')].find((item) => item.textContent.trim() === ${JSON.stringify(text)} && !item.disabled)
    if (!element) return false
    element.click()
    return true
  })()`)
  if (!done) throw new Error('No se encontró el botón ' + text)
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

async function seed(step, method, path, body) {
  const response = await api(method, path, body)
  if (response.status >= 300) throw new Error('Semilla ' + step + ' · ' + response.status + ' · ' + JSON.stringify(response.data?.errors ?? response.data?.message ?? ''))
  return response.data?.data
}

async function login(account) {
  await cdp.send('Network.clearBrowserCookies').catch(() => {})
  await open('/login')
  await waitFor('Boolean(document.querySelector("#email"))')
  await fill('#email', account.email)
  await fill('#password', account.password)
  await click('form button[type="submit"]')
  const outcome = await Promise.race([
    waitFor('location.pathname !== "/login"', 30000).then(() => 'ok'),
    waitFor('Boolean(document.querySelector(".alert-danger"))', 30000).then(() => 'rejected'),
  ])
  if (outcome === 'ok') await waitFor(settled, 45000)
  return outcome
}

async function logout() {
  await api('POST', '/api/logout')
  await cdp.send('Network.clearBrowserCookies').catch(() => {})
}

// Traza una firma sobre el lienzo con eventos reales del mouse.
async function sign(selector) {
  await evaluate(`document.querySelector(${JSON.stringify(selector)}).scrollIntoView({ block: 'center' })`)
  await wait(300)
  const box = await evaluate(`(() => { const r = document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect(); return { x: r.left, y: r.top, w: r.width, h: r.height } })()`)
  const points = []
  for (let i = 0; i <= 40; i++) {
    const t = i / 40
    points.push({ x: box.x + box.w * (0.12 + 0.7 * t), y: box.y + box.h * (0.55 - 0.25 * Math.sin(t * Math.PI * 3)) })
  }
  await cdp.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: points[0].x, y: points[0].y, button: 'left', buttons: 1, clickCount: 1 })
  for (const point of points.slice(1)) await cdp.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: point.x, y: point.y, button: 'left', buttons: 1 })
  await cdp.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: points.at(-1).x, y: points.at(-1).y, button: 'left', buttons: 0, clickCount: 1 })
}

async function createUser({ name, email, secret, role, select }, capture) {
  await open('/admin/users')
  await fill('#user-name', name)
  await fill('#user-email', email)
  await fill('#user-password', secret)
  await fill('#user-password-confirmation', secret)
  await click('#role-' + role)
  if (select) {
    await waitFor(`Boolean(document.querySelector(${JSON.stringify(select.selector)})) && !document.querySelector(${JSON.stringify(select.selector)}).disabled && document.querySelector(${JSON.stringify(select.selector)}).options.length > 1`)
    await fill(select.selector, String(select.value))
  }
  if (capture) await shot(capture)
  await click('form button[type="submit"].btn-success')
  await waitFor(`Boolean(document.querySelector('.alert-success, .alert-danger'))`, 30000)
  return evaluate(`Boolean(document.querySelector('.alert-success'))`)
}

try {
  await mkdir(shots, { recursive: true })
  await cdp.send('Emulation.setDeviceMetricsOverride', { width: desktop.width, height: desktop.height, deviceScaleFactor: 1, mobile: false })

  // Acceso
  await open('/login')
  await shot('01-acceso-inicio-sesion')
  await open('/forgot-password')
  await shot('02-acceso-recuperar-contrasena')

  check('Administrador inicia sesión', await login(admin) === 'ok')

  // Datos sintéticos de la campaña
  const centro = await seed('sector', 'POST', '/api/sectors', { code: 'CENTRO', name: 'Sector Centro' })
  const norte = await seed('sector', 'POST', '/api/sectors', { code: 'NORTE', name: 'Sector Norte' })
  const campaign = await seed('campaña', 'POST', '/api/campaigns', { name: 'Navidad Solidaria 2026', year: 2026, starts_on: '2026-12-01', ends_on: '2026-12-24' })
  await seed('abrir campaña', 'PATCH', `/api/campaigns/${campaign.id}/status`, { status: 'open' })
  const point = await seed('punto', 'POST', '/api/delivery-points', { sector_id: centro.id, code: 'P-CENTRO', name: 'Sede vecinal Centro', address: 'Avenida Principal 100',
    schedule: { campaign_id: campaign.id, delivery_date: '2026-12-20', starts_at: '10:00', ends_at: '14:00' } })
  await seed('punto', 'POST', '/api/delivery-points', { sector_id: norte.id, code: 'P-NORTE', name: 'Gimnasio municipal Norte', address: 'Calle Los Aromos 250',
    schedule: { campaign_id: campaign.id, delivery_date: '2026-12-21', starts_at: '10:00', ends_at: '13:00' } })
  const organization = await seed('organización', 'POST', '/api/organizations', { name: 'Junta de Vecinos Centro', type: 'junta_vecinos', sector_id: centro.id, is_active: true })
  await seed('organización', 'POST', '/api/organizations', { name: 'Jardín Infantil Los Aromos', type: 'jardin_infantil', sector_id: norte.id, is_active: true })
  const toys = []
  for (const [name, sku] of [['Set de bloques', 'BLOQ-01'], ['Muñeca de trapo', 'MUN-01'], ['Pelota de fútbol', 'PEL-01']]) {
    const toy = await seed('juguete', 'POST', '/api/toys', { name, sku, quantity: 20 })
    await seed('distribución', 'POST', `/api/toys/${toy.id}/distributions`, { delivery_point_id: point.id, quantity: 8 })
    toys.push(toy)
  }
  const registrations = []
  for (const [first, last, birth, body] of [['Tomás', 'Prueba', '2019-05-10', 30111222], ['Valentina', 'Ejemplo', '2021-08-22', 30222333],
    ['Benjamín', 'Ficticio', '2017-02-03', 30333444], ['Isidora', 'Demostración', '2022-11-15', 30444555]]) {
    const created = await seed('inscripción', 'POST', '/api/campaign-registrations', {
      campaign_id: campaign.id, delivery_point_id: point.id, organization_id: organization.id,
      child: { first_name: first, last_name: last, second_last_name: null, birth_date: birth, rut: null, sex: null, address: null, sector_id: centro.id, observations: null },
      guardian: { first_name: 'Apoderado', last_name: last, second_last_name: null, rut: rut(body), phone: null, email: null },
      relationship: 'madre', is_primary: true, authorized_to_collect: true,
    })
    registrations.push({ ...created, guardianRut: rut(body) })
  }
  for (const item of registrations.slice(0, 3)) await seed('validación', 'POST', `/api/municipal-reviews/${item.id}/decisions`, { decision: 'validated' })
  for (const item of registrations.slice(0, 2)) await seed('asignación', 'POST', `/api/campaign-registrations/${item.id}/assignments`, { toy_id: toys[0].id, delivery_point_id: point.id })
  check('Datos sintéticos preparados', registrations.length === 4)

  // Cuentas de Encargado y Entregador creadas desde Usuarios
  const stamp = Date.now().toString(36)
  const manager = { name: 'Encargada Junta Centro', email: `encargada.${stamp}@example.test`, password: password() }
  const deliverer = { name: 'Entregador Sede Centro', email: `entregador.${stamp}@example.test`, password: password() }
  check('Crea Encargado', await createUser({ ...manager, secret: manager.password, role: 'Encargado', select: { selector: '#user-organization', value: organization.id } }, '25-admin-usuarios-crear'))
  await shot('26-admin-usuarios-creado')
  check('Crea Entregador', await createUser({ ...deliverer, secret: deliverer.password, role: 'Entregador', select: { selector: '#user-point', value: point.id } }))

  // Pantallas del Administrador
  for (const [path, name] of [['/', '10-admin-inicio'], ['/campaigns', '11-admin-campanas'], ['/locations', '12-admin-territorios-puntos'],
    ['/organizations', '13-admin-organizaciones'], ['/registrations', '14-admin-inscripciones'], ['/admin/validacion', '15-admin-validacion'],
    ['/toys', '18-admin-abastecimiento'], ['/deliveries', '21-admin-entregas']]) {
    await open(path)
    await shot(name)
  }

  // Validación municipal de la cuarta inscripción
  await open('/admin/validacion')
  await evaluate(`[...document.querySelectorAll('tbody tr')].find((row) => row.innerText.includes(${JSON.stringify(registrations[3].code)})).querySelector('button').click()`)
  await waitFor(`Boolean(document.querySelector('article.card'))`)
  await evaluate('window.scrollTo(0, 0)')
  await shot('16-admin-validacion-revision')
  await clickButton('Guardar decisión')
  await waitFor(`document.querySelector('article.card')?.innerText.includes('Validada') || document.querySelector('.alert-success') !== null`, 20000).catch(() => {})
  await wait(800)

  // Asignación de juguete a la tercera inscripción
  await open('/toy-assignments')
  await fill('#preparation-search', registrations[2].code)
  await waitFor(`[...document.querySelectorAll('tbody tr')].length === 1`, 20000)
  await clickButton('Seleccionar')
  await waitFor(`[...document.querySelectorAll('button')].some((item) => item.textContent.trim() === 'Reservar unidad')`, 20000)
  await shot('19-admin-asignacion-seleccion')
  await evaluate('window.confirm = () => true')
  await clickButton('Reservar unidad')
  await waitFor(`document.body.innerText.includes('Juguete asignado')`, 20000)
  await waitFor(settled, 20000)
  await shot('20-admin-asignacion-reservada')
  await logout()

  // Encargado: portal de postulaciones
  check('Encargado inicia sesión', await login(manager) === 'ok')
  await shot('30-encargado-inicio')
  await open('/portal/nueva')
  await fillLabel('Nombres', 'Martina')
  await fillLabel('Apellido paterno', 'Ejemplo')
  await fillLabel('Apellido materno', 'Sintética')
  await fillLabel('Fecha de nacimiento', '2020-04-18')
  await fillLabel('Sexo', 'F')
  await shot('31-encargado-postulacion-paso1')
  await clickButton('Continuar')
  await waitFor(`document.body.innerText.includes('Paso 2 de 4')`)
  await fillLabel('Nombres', 'Carolina')
  await fillLabel('Apellido paterno', 'Ejemplo')
  await fillLabel('RUT', rut(30555666))
  await fillLabel('Parentesco', 'Madre')
  await checkLabel('Autorizado para retirar')
  await shot('32-encargado-postulacion-paso2')
  await clickButton('Continuar')
  await waitFor(`document.body.innerText.includes('Paso 3 de 4')`)
  await chooseLabel('Campaña', 'Navidad Solidaria 2026')
  await chooseLabel('Territorio', 'Sector Centro')
  await chooseLabel('Organización', 'Junta de Vecinos Centro')
  await chooseLabel('Punto de entrega', 'Sede vecinal Centro')
  await shot('33-encargado-postulacion-paso3')
  await clickButton('Continuar')
  await waitFor(`document.body.innerText.includes('Paso 4 de 4')`)
  await shot('34-encargado-postulacion-paso4')
  await clickButton('Confirmar postulación')
  await waitFor(`document.body.innerText.includes('Inscripción registrada correctamente')`, 30000)
  const newCode = await evaluate(`(document.body.innerText.match(/NAV-\\d{4}-\\d{6}/) ?? [])[0]`)
  check('Encargado registra una postulación', Boolean(newCode), newCode)
  await shot('35-encargado-postulacion-confirmada')
  await clickButton('Ver constancia de retiro')
  await waitFor(`Boolean(document.querySelector('dialog[open]'))`, 20000)
  await evaluate(`document.querySelector('dialog[open]').scrollTop = 0`)
  await shot('36-encargado-constancia', { viewportOnly: true })
  await evaluate(`document.querySelector('dialog[open]').close()`)

  await open('/portal/consulta')
  await fillLabel('Dato de búsqueda', newCode)
  await clickButton('Buscar')
  await waitFor(`Boolean(document.querySelector('article.card'))`, 20000)
  await shot('37-encargado-consulta')

  await open('/portal/rechazo')
  await fillLabel('Código de inscripción', newCode)
  await clickButton('Buscar postulación')
  await waitFor(`Boolean(document.querySelector('textarea'))`, 20000)
  await fillLabel('Motivo de la solicitud', 'La familia informó que recibirá el regalo por otra vía.')
  await clickButton('Revisar solicitud')
  await waitFor(`document.body.innerText.includes('Confirma el envío')`)
  await shot('38-encargado-rechazo-confirmar')
  await clickButton('Confirmar solicitud')
  await waitFor(`document.body.innerText.includes('Solicitud pendiente de revisión')`, 20000)
  await shot('39-encargado-rechazo-enviada')
  await logout()

  // Administrador: revisión de la solicitud de rechazo
  await login(admin)
  await open('/admin/solicitudes-rechazo')
  await shot('17-admin-solicitudes')
  await clickButton('Rechazar')
  await waitFor(`Boolean(document.querySelector('form textarea'))`)
  await fillLabel('Motivo del rechazo', 'La inscripción cumple los requisitos y se mantiene vigente.')
  await shot('17b-admin-solicitudes-resolver', { viewportOnly: true })
  await clickButton('Confirmar decisión')
  await waitFor(`document.body.innerText.includes('La inscripción conserva su estado')`, 20000)
  await logout()

  // Entregador: entrega con firma y comprobante
  check('Entregador inicia sesión', await login(deliverer) === 'ok')
  await shot('40-entregador-inicio')
  await clickButton('Escanear QR')
  await wait(2500)
  await shot('41-entregador-escanear-qr')
  await clickButton('Cancelar escaneo')
  await open('/')
  await fill('#delivery-code', registrations[0].code)
  await clickButton('Consultar inscripción')
  await waitFor(`Boolean(document.querySelector('#delivery-recipient'))`, 20000)
  await evaluate(`(() => { const s = document.querySelector('#delivery-recipient'); return s.options[1].value })()`).then((value) => fill('#delivery-recipient', value))
  await fill('#delivery-recipient-rut', registrations[0].guardianRut)
  await sign('canvas')
  await wait(300)
  await evaluate(`document.querySelector('form canvas').closest('form').scrollIntoView({ block: 'start' })`)
  await shot('42-entregador-registrar-entrega', { viewportOnly: true })
  await evaluate('window.confirm = () => true')
  await clickButton('Confirmar entrega', `document.querySelector('form canvas').closest('form')`)
  await waitFor(`document.body.innerText.includes('Entrega confirmada correctamente')`, 30000)
  check('Entregador confirma la entrega con firma', true)
  await evaluate('window.scrollTo(0, 0)')
  await shot('43-entregador-entrega-confirmada', { viewportOnly: true })
  await clickButton('Ver comprobante')
  await waitFor(`document.body.innerText.includes('Identificador')`, 20000)
  await clickButton('Ver firma')
  await waitFor(`Boolean(document.querySelector('img[alt="Firma registrada en el comprobante"]'))`, 20000)
  await shot('44-entregador-comprobante')
  await open('/delivery-history')
  await shot('45-entregador-entregas-completadas')

  // Seguridad: una segunda entrega de la misma inscripción no se permite
  await open('/')
  await fill('#delivery-code', registrations[0].code)
  await clickButton('Consultar inscripción')
  await waitFor(`Boolean(document.querySelector('.alert-info, .alert-danger'))`, 20000)
  const repeated = await evaluate(`!document.querySelector('#delivery-recipient')`)
  check('La inscripción ya entregada no permite otra entrega', repeated)
  await shot('46-entregador-entrega-repetida', { viewportOnly: true })
  check('Entregador no accede a la administración de usuarios', (await api('GET', '/api/users')).status === 403)
  await logout()

  // Administrador: reportes y control de cuentas
  await login(admin)
  for (const [view, name] of [['estadisticas', '22-admin-reportes-estadisticas'], ['planificacion', '23-admin-reportes-planificacion'],
    ['rendicion', '24-admin-reportes-rendicion'], ['exportacion', '24b-admin-reportes-exportacion']]) {
    await open('/reports?vista=' + view)
    await shot(name)
  }
  await open('/delivery-history')
  await shot('21b-admin-entregas-completadas')
  await open('/admin/users')
  await fill('#search-users', deliverer.email)
  await waitFor(`[...document.querySelectorAll('tbody tr')].length === 1`, 20000)
  await evaluate(`[...document.querySelector('tbody tr').querySelectorAll('button')].find((item) => item.textContent.trim() === 'Desactivar').click()`)
  await waitFor(`Boolean(document.querySelector('.alert-success'))`, 20000)
  await waitFor(settled, 20000)
  await shot('27-admin-usuarios-desactivado')
  await logout()
  check('Cuenta desactivada no puede iniciar sesión', await login(deliverer) === 'rejected')
  await shot('03-acceso-cuenta-desactivada')
} catch (error) {
  check('Recorrido completo sin interrupciones', false, String(error?.message ?? error))
  try { await shot('99-error') } catch { /* sin captura */ }
} finally {
  results.finished_at = new Date().toISOString()
  results.passed = results.checks.filter((item) => item.ok).length
  results.failed = results.checks.filter((item) => !item.ok).length
  await writeFile(join(output, 'resultado-manual.json'), JSON.stringify(results, null, 2))
  cdp.close()
  child.kill()
  await wait(500)
  await rm(profile, { recursive: true, force: true }).catch(() => {})
  console.log(`Comprobaciones: ${results.passed} aprobadas, ${results.failed} fallidas`)
  process.exitCode = results.failed ? 1 : 0
}
