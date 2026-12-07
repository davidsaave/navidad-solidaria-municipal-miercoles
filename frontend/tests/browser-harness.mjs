import assert from 'node:assert/strict'
import { spawn, spawnSync } from 'node:child_process'
import { once } from 'node:events'
import { mkdtemp, mkdir, readFile, realpath, rm, writeFile } from 'node:fs/promises'
import { randomBytes } from 'node:crypto'
import { tmpdir } from 'node:os'
import { basename, dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { setTimeout as pause } from 'node:timers/promises'

const commandTimeout = 10000
const exited = (child) => child.exitCode !== null || child.signalCode !== null

async function stop(child, tree) {
  if (!child.pid || exited(child)) return
  if (tree && process.platform === 'win32') {
    spawnSync('taskkill.exe', ['/PID', String(child.pid), '/T', '/F'], {
      stdio: 'ignore', windowsHide: true, timeout: 5000,
    })
  }
  if (exited(child)) return
  const stopped = once(child, 'exit', { signal: AbortSignal.timeout(3000) })
  child.kill('SIGKILL')
  await stopped
}

export async function browserSuite({ suite, fixture, email, scenario, trackAudit = false, retainFixtures = false }) {

  const frontend = fileURLToPath(new URL('../', import.meta.url))
  const backend = resolve(frontend, '../backend')
  const evidence = resolve(process.argv[2] ?? join(tmpdir(), 'navidad-' + suite + '-evidence'))
  const browser = process.env.C1_CHROME ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe'
  const web = 'http://127.0.0.1:5173'
  const api = 'http://127.0.0.1:8000'
  const secret = () => randomBytes(32).toString('base64')
  const password = secret()
  const auditRun = trackAudit ? randomBytes(32).toString('hex') : ''
  assert(process.env.DB_PASSWORD, 'Falta DB_PASSWORD para PostgreSQL local desechable')
  const env = {
    ...process.env,
    APP_ENV: 'testing', APP_DEBUG: 'false', APP_URL: api, APP_KEY: 'base64:' + secret(), BCRYPT_ROUNDS: '4',
    APP_CONFIG_CACHE: 'bootstrap/cache/config.disposable.browser.php',
    PERSONAL_DATA_HMAC_KEY: secret(), DELIVERY_AUTHORIZATION_HMAC_KEY: secret(),
    DB_CONNECTION: 'pgsql', DB_HOST: '127.0.0.1', DB_PORT: '55432',
    DB_DATABASE: 'navidad_solidaria_disposable_test', DB_USERNAME: 'navidad_solidaria_test',
    DB_URL: '', DB_SSLMODE: 'disable', BROWSER_AUDIT_RUN: auditRun,
    SESSION_DRIVER: 'file', SESSION_DOMAIN: '', SESSION_SECURE_COOKIE: 'false',
    SESSION_COOKIE: 'navidad_c1_browser', SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:5173',
    CORS_ALLOWED_ORIGINS: web, CACHE_STORE: 'array', MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync',
    VITE_API_BASE_URL: api, BROWSER_TEST_PASSWORD: password,
  }
  function database(phase) {
    const result = spawnSync('php', [], {
      cwd: backend, env, encoding: 'utf8', timeout: 15000, windowsHide: true,
      input: `<?php
  require 'vendor/autoload.php';
  $app = require 'bootstrap/app.php';
  if ($app->configurationIsCached()) exit(1);
  $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
  $db = config('database.connections.pgsql');
  if (config('database.default') !== 'pgsql' || $db['host'] !== '127.0.0.1'
      || $db['database'] !== 'navidad_solidaria_disposable_test' || (string) $db['port'] !== '55432'
      || !empty($db['url']) || isset($db['read']) || isset($db['write'])) exit(2);
  $connection = Illuminate\\Support\\Facades\\DB::connection();
  $server = $connection->selectOne('select host(inet_server_addr()) as host, current_database() as name, inet_server_port() as port, current_user as username');
  if ($server->host !== '127.0.0.1' || $server->name !== 'navidad_solidaria_disposable_test'
      || (int) $server->port !== 55432 || $server->username !== 'navidad_solidaria_test') exit(3);
  ${phase === 'cleanup' && trackAudit ? `
  $removed = $connection->table('activity_logs')->where('metadata->browser_test_run', getenv('BROWSER_AUDIT_RUN'))->delete();
  echo 'Eventos de auditoría de esta ejecución eliminados: '.$removed.PHP_EOL;
  ` : ''}
  ${fixture(phase)}`,
    })
    const occupied = /^[a-z_]+\s*$/.test(result.stderr ?? '') ? ` Tabla ocupada: ${result.stderr.trim()}.` : ''
    assert.equal(result.status, 0, `PostgreSQL local (${phase}): ${result.error?.code ?? result.status}.${occupied}`)
    if (result.stdout.trim()) console.log(result.stdout.trim())
  }

  async function until(predicate, description, timeout = 10000) {
    const deadline = Date.now() + timeout
    while (Date.now() < deadline) {
      interruption.signal.throwIfAborted()
      const result = await predicate()
      if (result) return result
      await pause(60)
    }
    throw new Error(description)
  }

  const processes = []
  function start(name, command, args, cwd, tree = false) {
    const child = spawn(command, args, { cwd, env, stdio: 'ignore', windowsHide: true })
    const entry = { name, child, tree }
    child.on('error', (error) => { entry.error = error })
    processes.push(entry)
    return entry
  }

  const profile = await mkdtemp(join(tmpdir(), 'navidad-c1-chrome-'))
  env.LARAVEL_STORAGE_PATH = join(profile, 'laravel-storage')
  const interruption = new AbortController()
  const onInterrupt = () => interruption.abort(new Error('Ejecución de navegador interrumpida'))
  process.once('SIGINT', onInterrupt)
  process.once('SIGTERM', onInterrupt)
  let socket
  let laravel
  let seeded = false
  const errors = []
  try {
    await mkdir(join(env.LARAVEL_STORAGE_PATH, 'framework', 'sessions'), { recursive: true })
    const fetchLocal = (url) => fetch(url, { signal: AbortSignal.timeout(1000) }).catch(() => null)
    for (const address of [web, api]) {
      assert(!(await fetchLocal(address)), `Puerto ocupado: ${address}`)
    }
    interruption.signal.throwIfAborted()
    database('setup')
    seeded = true
    console.log('PostgreSQL verificado: 127.0.0.1:55432 / navidad_solidaria_disposable_test')
    const router = trackAudit ? '../tests/Support/browser-audit-router.php'
      : '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
    laravel = start('Laravel', 'php', ['-S', '127.0.0.1:8000', router], join(backend, 'public'))
    start('Vite', process.execPath, ['node_modules/vite/bin/vite.js', '--host', '127.0.0.1', '--strictPort'], frontend)
    start('Chrome', browser, ['--headless=new', '--disable-background-networking', '--disable-component-update',
      '--no-first-run', '--no-default-browser-check', '--host-resolver-rules=EXCLUDE 127.0.0.1, MAP * ~NOTFOUND',
      '--no-proxy-server', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], frontend, true)
    const ready = (predicate, description) => until(() => {
      for (const { name, child, error } of processes) {
        if (error || exited(child)) throw new Error(`${name} terminó durante el arranque: ${error?.code ?? child.exitCode ?? child.signalCode}`)
      }
      return predicate()
    }, description)
    await ready(async () => (await fetchLocal(api + '/up'))?.ok, 'Laravel no respondió')
    await ready(async () => (await fetchLocal(web))?.ok, 'Vite no respondió')
    const port = await ready(async () => {
      try {
        const [line] = (await readFile(join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')
        return Number(line) || null
      } catch (error) {
        if (error.code !== 'ENOENT') throw error
        return null
      }
    }, 'Chrome no publicó su puerto DevTools')
    const devtools = `http://127.0.0.1:${port}`
    const info = await ready(async () => (await fetchLocal(devtools + '/json/version'))?.json(), 'Chrome DevTools no respondió')
    const page = await ready(async () => {
      const pages = await (await fetchLocal(devtools + '/json/list'))?.json()
      return pages?.find((target) => target.type === 'page' && target.webSocketDebuggerUrl)
    }, 'Chrome DevTools no publicó una página')
    const endpoint = new URL(page.webSocketDebuggerUrl)
    assert.equal(endpoint.origin, `ws://127.0.0.1:${port}`)
    socket = new WebSocket(endpoint)
    try {
      await once(socket, 'open', { signal: AbortSignal.any([interruption.signal, AbortSignal.timeout(commandTimeout)]) })
    } catch (error) {
      throw new Error('No se pudo abrir la conexión WebSocket de Chrome DevTools', { cause: error })
    }
    console.log(info.Browser + ' / Chrome DevTools Protocol')

    let id = 0
    const pending = new Map()
    const requests = new Map()
    const responses = []
    let disconnected
    function failConnection(error) {
      disconnected ??= error
      for (const reply of pending.values()) {
        reply.finish(new Error(`CDP ${reply.method}: ${disconnected.message}`, { cause: disconnected }))
      }
    }
    socket.addEventListener('close', ({ code }) => failConnection(new Error(`DevTools desconectado (WebSocket ${code})`)))
    socket.addEventListener('error', () => failConnection(new Error('Error de WebSocket de DevTools')))
    interruption.signal.addEventListener('abort', () => failConnection(interruption.signal.reason), { once: true })
    socket.addEventListener('message', ({ data }) => {
      let message
      try {
        message = JSON.parse(data)
      } catch {
        failConnection(new Error('DevTools envió un mensaje inválido'))
        return
      }
      if (message.id) {
        const reply = pending.get(message.id)
        if (!reply) return
        const error = message.error ? new Error(`CDP ${reply.method}: ${message.error.message}`) : null
        reply.finish(error, message.result)
      } else if (message.method === 'Network.requestWillBeSent') {
        requests.set(message.params.requestId, { method: message.params.request.method, url: message.params.request.url })
      } else if (message.method === 'Network.responseReceived') {
        const { url, status } = message.params.response
        responses.push({ url, status, method: requests.get(message.params.requestId)?.method })
      } else if (message.method === 'Runtime.exceptionThrown') {
        console.error(message.params.exceptionDetails.exception?.description ?? message.params.exceptionDetails.text)
      } else if (message.method === 'Network.loadingFailed' && !message.params.canceled) {
        console.error('Solicitud del navegador fallida:', message.params.errorText)
      }
    })
    function cdp(method, params = {}) {
      interruption.signal.throwIfAborted()
      if (disconnected || socket.readyState !== WebSocket.OPEN) {
        throw new Error(`CDP ${method}: ${disconnected?.message ?? 'WebSocket cerrado'}`)
      }
      const requestId = ++id
      return new Promise((resolve, reject) => {
        const finish = (error, result) => {
          clearTimeout(timer)
          pending.delete(requestId)
          if (error) reject(error)
          else resolve(result)
        }
        const timer = setTimeout(() => finish(new Error(`CDP ${method}: sin respuesta después de ${commandTimeout} ms`)), commandTimeout)
        pending.set(requestId, { method, finish })
        try {
          socket.send(JSON.stringify({ id: requestId, method, params }))
        } catch (error) {
          finish(new Error(`CDP ${method}: no se pudo enviar el comando`, { cause: error }))
        }
      })
    }
    await cdp('Page.enable')
    await cdp('Network.enable')
    await cdp('Runtime.enable')
    if (trackAudit) {
      const cookie = await cdp('Network.setCookie', {
        url: api, name: 'navidad_browser_audit', value: auditRun, httpOnly: true, sameSite: 'Strict',
      })
      assert(cookie.success, 'No se pudo configurar el identificador de auditoría de C1')
    }
    const run = async (fn, ...args) => {
      const { result, exceptionDetails } = await cdp('Runtime.evaluate', {
        expression: `(${fn})(...${JSON.stringify(args)})`, returnByValue: true, awaitPromise: true,
      })
      if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? exceptionDetails.text)
      return result.value
    }
    const shown = (selector, value) => until(() => run((s, v) =>
      [...document.querySelectorAll(s)].some((element) => element.innerText.includes(v)), selector, value),
    `No se mostró «${value}» en ${selector}`)
    const fill = (selector, value) => run((s, v) => {
      const field = document.querySelector(s)
      if (!field) throw new Error('Campo ausente: ' + s)
      const prototype = Object.getPrototypeOf(field)
      Object.getOwnPropertyDescriptor(prototype, 'value').set.call(field, v)
      field.dispatchEvent(new Event(field.matches('select') ? 'change' : 'input', { bubbles: true }))
    }, selector, value)
    const click = (label, selector = 'button') => until(() => run((label, selector) => {
      const target = [...document.querySelectorAll(selector)].find((element) => element.innerText.trim() === label)
      if (!target || target.disabled) return false
      target.click()
      return true
    }, label, selector), 'Control no disponible: ' + label)
    const rowClick = (name, label) => run((name, label) => {
      const row = [...document.querySelectorAll('tr')].find((element) => element.innerText.includes(name))
      const button = [...row.querySelectorAll('button')].find((element) => element.innerText.trim() === label)
      button.click()
    }, name, label)
    const select = async (selector, label) => {
      const value = await until(() => run((s, l) =>
        [...(document.querySelector(s)?.options ?? [])].find((item) => item.text.includes(l))?.value,
      selector, label), `Opción ausente: ${label}`)
      await fill(selector, value)
    }
    const go = (path) => cdp('Page.navigate', { url: web + path })
    const screenshot = async (name) => {
      await mkdir(evidence, { recursive: true })
      const { data } = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false })
      await writeFile(join(evidence, name + '.png'), Buffer.from(data, 'base64'))
    }
    const viewport = (width, height, mobile = false) => cdp('Emulation.setDeviceMetricsOverride', {
      width, height, mobile, deviceScaleFactor: 1,
    })
    const login = async (index, badPassword) => {
      await shown('h1', 'Iniciar sesión')
      await fill('#email', email(index))
      await fill('#password', badPassword ? 'clave incorrecta de prueba' : password)
      await click('Ingresar')
      if (badPassword) await shown('[role=alert]', 'credenciales')
      else await shown('header', 'Cerrar sesión')
    }
    const logout = async () => {
      await click('Cerrar sesión')
      await shown('h1', 'Iniciar sesión')
    }

    await scenario({ runFixture: database, run, shown, fill, click, rowClick, select, go, screenshot, viewport, login, logout, until, responses, requests, cdp, api, profile })
  } catch (error) {
    errors.push(error)
  } finally {
    try {
      socket?.close()
    } catch (error) {
      errors.push(new Error('No se pudo cerrar el WebSocket de DevTools', { cause: error }))
    }
    for (const { name, child, tree } of processes.reverse()) {
      try {
        await stop(child, tree)
      } catch (error) {
        errors.push(new Error(`No se pudo detener ${name} (PID ${child.pid})`, { cause: error }))
      }
    }
    try {
      if (seeded && !retainFixtures) {
        assert(!laravel?.child.pid || exited(laravel.child), 'Laravel sigue activo. No es seguro limpiar los fixtures.')
        database('cleanup')
        console.log('Datos sintéticos eliminados de PostgreSQL local')
      }
    } catch (error) {
      errors.push(error)
    }
    try {
      const absoluteProfile = await realpath(profile)
      assert.equal(dirname(absoluteProfile), await realpath(tmpdir()))
      assert(basename(absoluteProfile).startsWith('navidad-c1-chrome-'))
      await rm(absoluteProfile, { recursive: true, maxRetries: 5, retryDelay: 200 })
    } catch (error) {
      errors.push(new Error('No se pudo eliminar el perfil temporal de Chrome', { cause: error }))
    }
    process.removeListener('SIGINT', onInterrupt)
    process.removeListener('SIGTERM', onInterrupt)
  }
  if (errors.length === 1) throw errors[0]
  if (errors.length > 1) throw new AggregateError(errors, 'Falló la ejecución o la limpieza de la suite')
}
