
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'

const directory = process.argv[2]
const accounts = JSON.parse(await readFile(join(directory, 'accounts.json'), 'utf8'))
const web = 'http://127.0.0.1:5189'
const api = 'http://127.0.0.1:8029'
const chrome = join(process.env.ProgramFiles, 'Google', 'Chrome', 'Application', 'chrome.exe')
const sessions = []

async function until(check, label, attempts = 100) {
  for (let i = 0; i < attempts; i++) {
    const value = await check().catch(() => false)
    if (value) return value
    await delay(250)
  }
  throw new Error(label)
}

async function connect(account, width, height) {
  const profile = join(directory, 'chrome-' + width + '-' + Date.now())
  const process = spawn(chrome, ['--headless=new', '--disable-background-networking', '--disable-component-update',
    '--no-proxy-server', '--host-resolver-rules=EXCLUDE 127.0.0.1, MAP * ~NOTFOUND',
    '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' })
  const session = { process }
  sessions.push(session)
  const port = parseInt(await until(() => readFile(join(profile, 'DevToolsActivePort'), 'utf8'), 'Chrome no inició'))
  const tabs = await fetch('http://127.0.0.1:' + port + '/json/list').then(r => r.json())
  const ws = new WebSocket(tabs.find(t => t.type === 'page').webSocketDebuggerUrl)
  session.ws = ws
  await new Promise((resolve, reject) => { ws.addEventListener('open', resolve, { once: true }); ws.addEventListener('error', reject, { once: true }) })
  const queue = new Map()
  let id = 0
  ws.addEventListener('message', ({ data }) => {
    const message = JSON.parse(data)
    if (message.method === 'Page.javascriptDialogOpening') ws.send(JSON.stringify({ id: ++id, method: 'Page.handleJavaScriptDialog', params: { accept: true } }))
    const reply = queue.get(message.id)
    if (reply) {
      clearTimeout(reply.timer)
      queue.delete(message.id)
      if (message.error) reply.reject(new Error('Falló el comando Chrome'))
      else reply.resolve(message.result)
    }
  })
  const send = (method, params = {}) => new Promise((resolve, reject) => {
    const key = ++id
    const timer = setTimeout(() => { queue.delete(key); reject(new Error('Tiempo de espera Chrome: ' + method)) }, 15000)
    queue.set(key, { resolve, reject, timer })
    ws.send(JSON.stringify({ id: key, method, params }))
  })
  const evaluate = async (fn, ...args) => {
    const result = await send('Runtime.evaluate', { expression: '(' + fn + ')(...' + JSON.stringify(args) + ')', returnByValue: true, awaitPromise: true })
    if (result.exceptionDetails) throw new Error('No pudo completarse la acción del navegador')
    return result.result.value
  }
  const navigate = (path) => send('Page.navigate', { url: web + path })
  await send('Page.enable')
  await send('Emulation.setDeviceMetricsOverride', { width, height, mobile: width < 500, deviceScaleFactor: 1 })
  await navigate('/login')
  await until(() => evaluate(() => !!document.querySelector('#password')), 'Formulario de acceso ausente')
  await evaluate(({ email, password }) => {
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set
    for (const [selector, value] of [['#email', email], ['#password', password]]) {
      const field = document.querySelector(selector)
      setter.call(field, value)
      field.dispatchEvent(new Event('input', { bubbles: true }))
    }
    document.querySelector('form').requestSubmit()
  }, account)
  await until(() => evaluate(() => location.pathname === '/' && !!document.querySelector('header')), 'No inició sesión el rol ' + account.role)
  async function request(path, method = 'GET', input, expected = 200) {
    const result = await evaluate(async (url, verb, body, base) => {
      const token = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11)
      const response = await fetch(base + url, { method: verb, credentials: 'include', headers: {
        Accept: 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
        ...(body ? { 'Content-Type': 'application/json' } : {}),
      }, ...(body ? { body: JSON.stringify(body) } : {}) })
      return { status: response.status, data: await response.json().catch(() => null) }
    }, path, method, input ?? null, api)
    assert.equal(result.status, expected, method + ' ' + path + ': ' + Object.keys(result.data?.errors ?? {}).join(','))
    return result.data
  }
  async function screenshot(name) {
    assert(await evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Desbordamiento: ' + name)
    const image = await send('Page.captureScreenshot', { format: 'png' })
    await writeFile(join(directory, 'e13-evidence', name + '.png'), Buffer.from(image.data, 'base64'))
  }
  return { send, evaluate, request, navigate, screenshot }
}

try {
  await mkdir(join(directory, 'e13-evidence'), { recursive: true })
  const admin = await connect(accounts.find(a => a.role === 'Administrador'), 1440, 900)
  const manager = await connect(accounts.find(a => a.role === 'Encargado'), 768, 1024)
  const carrierAccount = accounts.find(a => a.role === 'Entregador')
  const campaign = (await admin.request('/api/campaigns')).data.find(c => c.year === 2026)
  const sector = (await admin.request('/api/sectors')).data.find(s => s.code === 'E13-OPERATIVO')
  const schedule = { campaign_id: campaign.id, delivery_date: '2026-12-21', starts_at: '10:15', ends_at: '16:30' }
  const point = (await admin.request('/api/delivery-points', 'POST', {
    sector_id: sector.id, name: 'Sede ficticia verificada ' + Date.now(), code: 'E13-' + Date.now(), address: 'Dirección sintética 321', schedule,
  }, 201)).data
  const carrierId = (await admin.request('/api/users?search=' + encodeURIComponent(carrierAccount.email))).data[0].id
  await admin.request('/api/users/' + carrierId + '/delivery-point', 'PUT', { delivery_point_id: point.id })
  const toy = (await admin.request('/api/toys', 'POST', { name: 'Juguete sintético verificado', sku: 'E13-' + Date.now(), quantity: 2 }, 201)).data
  await admin.request('/api/toys/' + toy.id + '/distributions', 'POST', { quantity: 2, delivery_point_id: point.id }, 204)
  const carrier = await connect(carrierAccount, 390, 844)
  await until(() => carrier.evaluate(() => document.body.innerText.includes('Sede ficticia verificada')), 'Resumen territorial ausente')
  const rutBase = 20000000 + Date.now() % 1000000 * 2
  function fixtureRut(value) {
    const digits = String(value).split('').reverse()
    const sum = digits.reduce((total, digit, index) => total + Number(digit) * (2 + index % 6), 0)
    const digit = (11 - sum % 11) % 11
    return value + '-' + (digit === 10 ? 'K' : digit)
  }
  const recipientRut = fixtureRut(rutBase)
  const register = (first, pointId) => manager.request('/api/portal/registrations', 'POST', {
    campaign_id: campaign.id, delivery_point_id: pointId,
    child: { first_name: first + ' ' + Date.now(), last_name: 'Ficticio ' + Date.now(), sector_id: sector.id, birth_date: '2019-05-04' },
    guardian: { first_name: 'Apoderada', last_name: 'Ficticia E13', rut: pointId === point.id ? recipientRut : fixtureRut(rutBase + 1) },
    relationship: 'apoderado', is_primary: true, authorized_to_collect: true,
  }, 201)
  const beneficiary = (await register('Beneficiario', point.id)).data
  assert.equal(beneficiary.pickup.schedule.timezone, 'America/Santiago')
  const lookup = (code, status = 200) => carrier.request('/api/deliveries/lookup', 'POST', { code }, status)
  const unassigned = (await lookup(beneficiary.code)).data
  assert.equal(unassigned.ready, false)
  assert.equal((await carrier.request('/api/deliveries/pending')).total, 0)
  await admin.request('/api/campaign-registrations/' + unassigned.id + '/assignments', 'POST', { toy_id: toy.id, delivery_point_id: point.id }, 201)
  await until(() => carrier.evaluate(code => document.querySelector('tbody')?.innerText.includes(code), beneficiary.code), 'La cola no se actualizó sin recargar')
  await carrier.screenshot('pendiente-actualizado-movil')
  const originalPoint = (await admin.request('/api/delivery-points')).data.find(p => p.code === 'E13-PUNTO')
  const other = (await register('Otro beneficiario', originalPoint.id)).data
  await lookup(other.code, 404)
  const ready = (await lookup(beneficiary.code)).data
  assert.equal(ready.ready, true)
  const stem = '/api/campaign-registrations/' + unassigned.id + '/deliveries'
  const delivered = await carrier.evaluate(async (base, path, guardian, rut) => {
    const cookie = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN=')).slice(11)
    const drawing = document.createElement('canvas')
    drawing.width = 150; drawing.height = 50
    const context = drawing.getContext('2d')
    context.beginPath(); context.moveTo(5, 40); context.lineTo(51, 7); context.lineTo(100, 38); context.stroke()
    const signature = await new Promise(resolve => drawing.toBlob(resolve, 'image/png'))
    const form = new FormData()
    form.set('recipient_type', 'apoderado'); form.set('recipient_id', guardian)
    form.set('recipient_rut', rut); form.set('signature', signature, 'firma.png')
    const options = { method: 'POST', credentials: 'include', headers: { 'X-XSRF-TOKEN': decodeURIComponent(cookie), Accept: 'application/json' }, body: form }
    const first = await fetch(base + path, options)
    const duplicate = await fetch(base + path, options)
    return { status: first.status, duplicate: duplicate.status, body: await first.json() }
  }, api, stem, ready.guardians[0].id, recipientRut)
  assert.equal(delivered.status, 201)
  assert([409, 422].includes(delivered.duplicate))
  await until(() => carrier.evaluate(code => !document.querySelector('tbody')?.innerText.includes(code), beneficiary.code), 'La entrega siguió pendiente')
  await carrier.navigate('/delivery-history')
  await until(() => carrier.evaluate(code => document.body.innerText.includes(code), beneficiary.code), 'Entrega completada ausente')
  await carrier.screenshot('entrega-completada-movil')
  const inventory = (await admin.request('/api/inventory/balances?toy_id=' + toy.id + '&delivery_point_id=' + point.id)).data[0]
  assert.equal(Number(inventory.on_hand_quantity), 1)
  assert.equal(Number(inventory.reserved_quantity), 0)
  const receiptPath = '/api/deliveries/' + delivered.body.data.delivery_id + '/receipt'
  const receipt = (await carrier.request(receiptPath)).data
  await admin.request('/api/delivery-points/' + point.id, 'PATCH', { schedule: { ...schedule, delivery_date: '2026-12-22', confirmed_pending_count: 0 } })
  assert.equal((await carrier.request(receiptPath)).data.delivered_at, receipt.delivered_at)
  console.log('Chrome E1.3 aprobado: tres sesiones, alta programada, refresco automático, alcance, firma sin foto, duplicado, inventario y reprogramación.')
} finally {
  for (const session of sessions) { session.ws?.close(); session.process.kill() }
}
