import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { browserSuite } from './browser-harness.mjs'

const tag = 'D53-' + randomBytes(4).toString('hex')
const email = (index) => tag.toLowerCase() + '-' + index + '@example.test'

await browserSuite({
  suite: 'd53',
  email,
  fixture: (phase) => `
$tag = '${tag}';
$emails = json_decode('${JSON.stringify(Array.from({ length: 6 }, (_, index) => email(index)))}', true);
if ('${phase}' === 'setup') {
    if ($connection->table('users')->exists() || $connection->table('campaigns')->exists()) exit(4);
    $permissions = [[], ['campaign_registrations.create'], ['campaign_registrations.view'], ['campaign_registrations.create', 'campaign_registrations.view'], [], ['campaign_registrations.view', 'inventory.manage']];
    foreach ($emails as $index => $address) {
        $operator = App\\Models\\User::factory()->create([
            'email' => $address, 'name' => 'Funcionario ficticio '.($index + 1),
            'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
        ]);
        $operator->givePermissionTo($permissions[$index]);
        if ($index === 4) $operator->assignRole(App\\Support\\RoleNames::ADMINISTRATOR);
    }
    $staff = App\\Models\\User::query()->where('email', $emails[3])->sole();
    $sector = App\\Models\\Sector::query()->create(['code'=>$tag,'name'=>$tag.' Sector']);
    App\\Models\\DeliveryPoint::query()->create(['code'=>$tag,'name'=>$tag.' Punto','sector_id'=>$sector->id,'is_active'=>true]);
    App\\Models\\Campaign::query()->create(['name'=>$tag.' Campana','year'=>now()->year,'status'=>'open','starts_on'=>now()->toDateString(),'created_by'=>$staff->id]);
} elseif ('${phase}' === 'revoke') {
    $actor = App\\Models\\User::query()->where('email', $emails[4])->sole();
    $target = App\\Models\\User::query()->where('email', $emails[3])->sole();
    app(App\\Services\\AdminUserManager::class)->syncRegistrationPermissions($actor, $target, ['campaign_registrations.view']);
} elseif ('${phase}' === 'cleanup') {
    $connection->transaction(function () use ($connection, $emails, $tag) {
        $users = App\\Models\\User::query()->whereIn('email', $emails)->get();
        $ids = $users->modelKeys();
        $children = $connection->table('children')->whereIn('created_by', $ids)->pluck('id');
        $guardians = $connection->table('child_guardians')->whereIn('child_id', $children)->pluck('guardian_id');
        $campaigns = $connection->table('campaigns')->where('name', $tag.' Campana')->pluck('id');
        $connection->table('campaign_registrations')->whereIn('campaign_id', $campaigns)->delete();
        $connection->table('campaign_code_counters')->whereIn('campaign_id', $campaigns)->delete();
        $connection->table('child_guardians')->whereIn('child_id', $children)->delete();
        $connection->table('children')->whereIn('id', $children)->delete();
        $connection->table('guardians')->whereIn('id', $guardians)->delete();
        $connection->table('campaigns')->whereIn('id', $campaigns)->delete();
        $connection->table('delivery_points')->where('code', $tag)->delete();
        $connection->table('sectors')->where('code', $tag)->delete();
        $connection->table('activity_logs')->whereIn('actor_user_id', $ids)->delete();
        $users->each->delete();
    });
}
`,
  async scenario({ run, shown, fill, click, rowClick, select, go, screenshot, viewport, login, logout, until, cdp, runFixture, api }) {
    const actions = () => run(() => [...document.querySelectorAll('main a[href^="/portal/"]')].map((item) => item.getAttribute('href')).sort())
    const expected = [[], ['/portal/nueva'], ['/portal/consulta'], ['/portal/consulta', '/portal/nueva']]
    for (const [index, paths] of expected.entries()) {
      await viewport(index === 3 ? 390 : index === 2 ? 768 : 1440, 844, index === 3)
      await go('/')
      await login(index)
      await shown('h1', 'Hola')
      assert.deepEqual(await actions(), paths)
      assert.equal(await run(() => !!document.querySelector('aside')), index === 0)
      if (index > 0) {
        assert(await run(() => !document.querySelector('a[href="/dashboard"], a[href="/inventory"]')))
        assert(await run(() => !!document.querySelector('header a[href="/"]')))
      }
      await go('/admin/users')
      await shown('[role=alert], .alert-warning', 'No tienes permiso')
      await go(index === 1 ? '/portal/consulta' : index === 2 ? '/portal/nueva' : '/inventory')
      await shown('.alert-warning', 'No tienes permiso')
      if (index === 3) {
        await go('/')
        await shown('h1', 'Hola')
        await until(() => run(() => document.documentElement.scrollWidth <= innerWidth), 'El portal desborda el ancho móvil.')
        await screenshot('portal-movil')
        await run(() => {
          const action = document.querySelector('a[href="/portal/nueva"]')
          action.focus()
        })
        assert(await run(() => document.activeElement.getAttribute('href') === '/portal/nueva'))
        await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 })
        await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 })
        await shown('h2', 'Paso 1')
        const inputs = (values) => run((entries) => {
          const fields = [...document.querySelectorAll('main form input')]
          for (const [index, value] of entries) {
            const item = fields[index]
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(item, value)
            item.dispatchEvent(new Event('input', { bubbles: true }))
          }
        }, values)
        await inputs([[0, 'Beneficiaria'], [1, 'Ficticia'], [4, (new Date().getFullYear() - 6) + '-01-05']])
        await click('Continuar')
        await shown('h2', 'Paso 2')
        await inputs([[0, 'Apoderada'], [1, 'Ficticia'], [3, '12.345.678-5'], [4, 'madre']])
        await click('Continuar')
        await shown('h2', 'Paso 3')
        for (const [index, label] of ['Campana', 'Sector', 'Punto'].entries()) {
          await select(`main form label:nth-of-type(${index + 1}) select`, tag + ' ' + label)
        }
        await click('Continuar')
        await shown('h2', 'Paso 4')
        await click('Confirmar postulación')
        await shown('h1', 'Postulación registrada')
        const code = await run(() => document.querySelector('main strong').textContent)
        await go('/portal/consulta')
        await shown('h1', 'Consultar postulación')
        await fill('main input', code)
        await click('Buscar')
        await shown('article', 'Beneficiaria Ficticia')
        await viewport(1440, 1000)
        await go('/')
        await shown('h1', 'Hola')
        await screenshot('portal-escritorio')
        runFixture('revoke')
        assert.equal(await run(async (url) => (await fetch(url, { credentials: 'include', headers: { Accept: 'application/json' } })).status, api + '/api/portal/registration-options'), 403)
        await run(() => window.dispatchEvent(new Event('focus')))
        await until(async () => JSON.stringify(await actions()) === JSON.stringify(['/portal/consulta']), 'El portal no actualizó los permisos en la sesión abierta.')
        await go('/portal/nueva')
        await shown('.alert-warning', 'No tienes permiso')
        console.log('Permiso retirado con la sesión abierta: 403, tarjeta retirada y ruta bloqueada.')
      }
      await logout()
    }

    await go('/dashboard')
    await login(4)
    await shown('h1', 'Dashboard')
    assert(await run(() => ['dashboard','statistics','inventory','purchases','admin/users','admin/roles'].every((path) => document.querySelector(`aside a[href="/${path}"]`))))
    await screenshot('administrador-escritorio')
    await go('/admin/users')
    await shown('h1', 'Usuarios')
    await shown('tr', 'Funcionario ficticio 1')
    await rowClick('Funcionario ficticio 1', 'Editar')
    await shown('legend', 'Permisos individuales de postulaciones')
    await run(() => document.getElementById('campaign_registrations.create').click())
    await shown('fieldset p', 'Registrar postulaciones')
    await click('Guardar permisos individuales')
    await shown('[role=status]', 'Permisos individuales guardados.')
    console.log('Administrador: dashboard, menú general, edición individual y vista previa verificados.')
    await logout()
    await go('/')
    await login(5)
    await shown('h1', 'Hola')
    assert(await run(() => !!document.querySelector('aside a[href="/inventory"]')))
    await logout()
  },
})
