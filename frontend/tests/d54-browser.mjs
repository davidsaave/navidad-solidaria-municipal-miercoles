import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { browserSuite } from './browser-harness.mjs'

const tag = 'D54-' + randomBytes(4).toString('hex')
const email = (index) => tag.toLowerCase() + '-' + index + '@example.test'
const rejection = 'campaign_registrations.rejection.request'
const actions = [
  ['campaign_registrations.create', '/portal/nueva'],
  ['campaign_registrations.view', '/portal/consulta'],
  [rejection, '/portal/rechazo'],
]
const codeFor = (index) => 'NAV-' + tag.toUpperCase() + '-' + index

await browserSuite({
  suite: 'd54',
  email,
  retainFixtures: true,
  fixture: (phase) => `
if ($connection->getDatabaseName() !== 'navidad_d54_browser' || (int) $connection->getConfig('port') !== 56473) exit(8);
$tag = '${tag}';
$emails = json_decode('${JSON.stringify(Array.from({ length: 9 }, (_, index) => email(index)))}', true);
if ('${phase}' === 'setup') {
    if ($connection->table('users')->exists() || $connection->table('campaigns')->exists()) exit(4);
    $actions = json_decode('${JSON.stringify(actions.map(([permission]) => permission))}', true);
    foreach ($emails as $index => $address) {
        $user = App\\Models\\User::factory()->create([
            'email' => $address, 'name' => 'Funcionario ficticio '.($index + 1),
            'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
        ]);
        if ($index === 8) {
            $user->assignRole(App\\Support\\RoleNames::ADMINISTRATOR);
        } else {
            foreach ($actions as $bit => $permission) {
                if ($index & (1 << $bit)) $user->givePermissionTo($permission);
            }
        }
    }
    $sector = App\\Models\\Sector::query()->create(['code'=>$tag,'name'=>$tag.' Sector']);
    $point = App\\Models\\DeliveryPoint::query()->create(['code'=>$tag,'name'=>$tag.' Punto','sector_id'=>$sector->id,'is_active'=>true]);
    $campaign = App\\Models\\Campaign::query()->create(['name'=>'Campaña sintética D54','year'=>now()->year,'status'=>'open','starts_on'=>now()->toDateString()]);
    foreach ([4, 7] as $index) {
        $owner = App\\Models\\User::query()->where('email', $emails[$index])->sole();
        $child = App\\Models\\Child::query()->create(['first_name'=>'Beneficiaria','last_name'=>'Ficticia','birth_date'=>'2020-01-01','sector_id'=>$sector->id,'created_by'=>$owner->id]);
        App\\Models\\CampaignRegistration::query()->create(['campaign_id'=>$campaign->id,'child_id'=>$child->id,'delivery_point_id'=>$point->id,
            'code'=>'NAV-'.strtoupper($tag).'-'.$index,'sequence_number'=>$index,'status'=>'registrado','registered_at'=>now(),'created_by'=>$owner->id]);
    }
} elseif ('${phase}' === 'revoke') {
    $reviewer = App\\Models\\User::query()->where('email', $emails[8])->sole();
    $target = App\\Models\\User::query()->where('email', $emails[7])->sole();
    app(App\\Services\\AdminUserManager::class)->syncRegistrationPermissions($reviewer, $target, ['campaign_registrations.create', 'campaign_registrations.view']);
}
`,
  async scenario({ run, shown, fill, click, go, screenshot, viewport, login, logout, until, api, runFixture }) {
    const cards = () => run(() => [...document.querySelectorAll('main a[href^="/portal/"]')].map((item) => item.getAttribute('href')).sort())
    for (let index = 0; index < 8; index++) {
      const mobile = index === 4
      await viewport(mobile ? 390 : 1440, mobile ? 844 : 1000, mobile)
      await go('/')
      await login(index)
      await shown('h1', 'Hola')
      assert.deepEqual(await cards(), actions.filter((_, bit) => index & (1 << bit)).map(([, path]) => path).sort())
      assert.equal(await run(() => !!document.querySelector('aside')), index === 0)
      if (index === 7) await screenshot('portal-escritorio')
      await go('/admin/solicitudes-rechazo')
      await shown('.alert-warning', 'No tienes permiso')
      await go('/portal/rechazo')
      if (index < 4) {
        await shown('.alert-warning', 'No tienes permiso')
      } else {
        await shown('h1', 'Solicitar rechazo')
      }
      if (index === 4 || index === 7) {
        await fill('main input', codeFor(index))
        await click('Buscar postulación')
        try {
          await shown('main h2', codeFor(index))
        } catch (error) {
          console.log(await run(() => document.querySelector('main [role=alert]')?.textContent ?? 'Sin mensaje de la API'))
          throw error
        }
        assert(await run(() => document.querySelector('main textarea').required))
        await fill('main textarea', 'Motivo sintético de la postulación ' + index)
        await click('Revisar solicitud')
        await shown('main p', 'Confirma el envío para revisión')
        await click('Confirmar solicitud')
        await shown('article p', 'Solicitud pendiente de revisión')
        if (mobile) {
          assert(await run(() => document.documentElement.scrollWidth <= innerWidth))
          await screenshot('portal-rechazo-movil')
        }
      }
      await logout()
    }
    console.log('Ocho combinaciones del portal, rutas protegidas y alta de solicitudes.')

    await go('/dashboard')
    await login(8)
    await shown('h1', 'Dashboard administrativo')
    await shown('h2', 'Operación de la campaña')
    assert(await run(() => ['dashboard', 'statistics', 'inventory', 'purchases', 'admin/users'].every((path) => document.querySelector(`aside a[href="/${path}"]`))))
    await click('Solicitudes de rechazo', 'aside a')
    await shown('h1', 'Solicitudes de rechazo')
    await shown('article', codeFor(4))
    await screenshot('revision-administrativa-escritorio')
    for (const [index, decision, state] of [[4, 'Aprobar', 'Solicitud aprobada'], [7, 'Denegar', 'Solicitud denegada']]) {
      await shown('article', codeFor(index))
      assert(await run((code, label) => {
        const row = [...document.querySelectorAll('article')].find((item) => item.querySelector('h2')?.textContent === code)
        const button = [...(row?.querySelectorAll('button') ?? [])].find((item) => item.textContent === label)
        if (!button || button.disabled) return false
        button.click()
        return true
      }, codeFor(index), decision))
      await shown('form h2', 'Confirmar')
      await fill('form textarea', 'Justificación sintética de revisión')
      await click('Confirmar decisión')
      await shown('main [role=status]', state)
      await until(() => run((code) => ![...document.querySelectorAll('article h2')].some((item) => item.textContent === code), codeFor(index)), 'La cola no se actualizó.')
    }
    await click('Historial')
    await shown('article', 'Solicitud aprobada')
    await shown('article', 'Solicitud denegada')
    await screenshot('historial-administrativo-escritorio')
    await logout()

    await go('/portal/rechazo')
    await login(7)
    await shown('article', 'Solicitud denegada')
    await go('/')
    await shown('h1', 'Hola')
    runFixture('revoke')
    assert.equal(await run(async (url) => (await fetch(url, { credentials: 'include', headers: { Accept: 'application/json' } })).status, api + '/api/portal/rejections'), 403)
    await run(() => window.dispatchEvent(new Event('focus')))
    await until(async () => !(await cards()).includes('/portal/rechazo'), 'La tarjeta revocada sigue visible.')
    await go('/portal/rechazo')
    await shown('.alert-warning', 'No tienes permiso')
    await logout()
    console.log('Panel general conservado, aprobación, denegación, historial propio y revocación en sesión verificados.')
  },
})
