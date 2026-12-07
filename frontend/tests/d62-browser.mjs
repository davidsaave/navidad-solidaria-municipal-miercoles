
import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { browserSuite } from './browser-harness.mjs'

const seed = randomBytes(5).toString('hex')
const adminEmail = 'd62-admin-' + seed + '@example.test'
const staffEmail = (index) => 'd62-func-' + index + '-' + seed + '@example.test'
const phrase = randomBytes(18).toString('base64url') + ' 7A'

await browserSuite({
  suite: 'd62',
  email: () => adminEmail,
  retainFixtures: true,
  fixture: (phase) => phase === 'setup' ? `
if ($connection->table('users')->exists()) exit(4);
$administrator = App\\Models\\User::factory()->create(['name' => 'Administrador sintético D62', 'email' => '${adminEmail}', 'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true]);
$administrator->assignRole(App\\Support\\RoleNames::ADMINISTRATOR);
` : '',
  async scenario({ run, shown, fill, click, go, screenshot, viewport, login, logout, until, responses, api }) {
    for (const [index, width, height] of [[0, 1440, 900], [1, 390, 844]]) {
      await viewport(width, height, width < 500)
      await go('/login?inicio=' + index)
      await login(0)
      await go('/admin/users')
      await shown('h1', 'Usuarios')
      await click('Crear usuario')
      await until(() => run(() => !!document.querySelector('#user-password')), 'Campos de alta ausentes')
      const after = () => run(() => document.documentElement.scrollWidth <= innerWidth)
      assert(await after(), 'El formulario desborda el viewport')
      await shown('tbody', 'Administrador sintético D62')
      await run(async () => {
        document.querySelector('#user-password').scrollIntoView({ block: 'center', behavior: 'instant' })
        await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)))
      })
      await screenshot(index === 0 ? 'creacion-escritorio' : 'creacion-movil')
      await fill('#user-name', 'Funcionario ficticio D62 ' + index)
      await fill('#user-email', staffEmail(index))
      await fill('#user-password', phrase)
      await fill('#user-password-confirmation', phrase)
      assert(await run(() => {
        const button = document.querySelector('[aria-controls="user-password"]')
        button.click()
        return !!button
      }))
      await until(() => run(() => document.querySelector('#user-password').type === 'text'), 'No se mostró la contraseña')
      await run(() => document.querySelector('[aria-controls="user-password"]').click())
      await until(() => run(() => document.querySelector('#user-password').type === 'password'), 'No se ocultó la contraseña')
      await run(() => document.getElementById('campaign_registrations.create').click())
      const before = responses.filter((r) => r.method === 'POST' && new URL(r.url).pathname === '/api/users').length
      await run(() => {
        const form = document.querySelector('#user-name').form
        form.requestSubmit()
        form.requestSubmit()
      })
      await shown('[role=status]', 'Usuario creado')
      assert.equal(responses.filter((r) => r.method === 'POST' && new URL(r.url).pathname === '/api/users').length, before + 1)
      await fill('#activation-reference', 'D62-REVISION-' + index)
      await fill('#activation-expires', new Date(Date.now() + 172800000).toISOString().slice(0, 16))
      await click('Registrar aprobación')
      await shown('[role=status]', 'Aprobación registrada')
      await fill('#search-users', staffEmail(index))
      await shown('tbody tr', staffEmail(index))
      await run((address) => {
        const row = [...document.querySelectorAll('tbody tr')].find((r) => r.innerText.includes(address))
        ;[...row.querySelectorAll('button')].find((b) => b.innerText === 'Activar').click()
      }, staffEmail(index))
      await shown('[role=status]', 'Usuario activado')
      await logout()
      await go('/login?d62=' + index)
      await shown('h1', 'Iniciar sesión')
      await fill('#email', staffEmail(index))
      await fill('#password', phrase)
      await click('Ingresar')
      await shown('h1', 'Funcionario ficticio D62 ' + index)
      assert.deepEqual(await run(() => [...document.querySelectorAll('main a[href^="/portal/"]')].map((a) => a.getAttribute('href'))), ['/portal/nueva'])
      assert.equal(await run((url) => fetch(url, { credentials: 'include', headers: { Accept: 'application/json' } }).then((r) => r.status), api + '/api/users'), 403)
      await go('/admin/users')
      await shown('.alert-warning', 'No tienes permiso')
      await logout()
      await go('/login?admin=' + index)
    }
    console.log('D6.2: alta, doble envío, aprobación, activación y portal verificados en escritorio y móvil.')
  },
})
