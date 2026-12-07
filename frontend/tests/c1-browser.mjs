import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { browserSuite } from './browser-harness.mjs'

const tag = 'C1-' + randomBytes(5).toString('hex')
const email = (index) => tag.toLowerCase() + '-' + index + '@example.test'
const tables = [
  'child_guardians', 'campaign_registrations', 'campaign_code_counters',
  'children', 'guardians', 'delivery_points', 'sectors', 'campaigns',
  'model_has_permissions', 'model_has_roles', 'users',
]

await browserSuite({
  suite: 'c1',
  trackAudit: true,
  email,
  fixture: (phase) => `$tables = json_decode('${JSON.stringify(tables)}', true);
$emails = json_decode('${JSON.stringify([0, 1, 2, 3].map(email))}', true);
$tag = '${tag}';
$connection->transaction(function () use ($connection, $tables, $emails, $tag) {
    if ('${phase}' === 'setup') {
        foreach ($tables as $table) {
            if ($connection->table($table)->exists()) {
                fwrite(STDERR, $table.PHP_EOL);
                exit(4);
            }
        }
        foreach (App\\Support\\RoleNames::ALL as $index => $role) {
            $assigned = Spatie\\Permission\\Models\\Role::findByName($role, 'web')->permissions->pluck('name')->all();
            $expected = App\\Support\\PermissionCatalog::ROLE_PERMISSIONS[$role];
            if (array_diff($expected, $assigned) || array_diff($assigned, $expected)) exit(6);
            App\\Models\\User::factory()->create([
                'name' => $role.' de prueba', 'email' => $emails[$index],
                'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
            ])->assignRole($role);
        }
    } else {
        $users = $connection->table('users')->whereIn('email', $emails)->pluck('id');
        $campaigns = $connection->table('campaigns')->whereIn('created_by', $users)->pluck('id');
        $children = $connection->table('children')->whereIn('created_by', $users)->pluck('id');
        $links = $connection->table('child_guardians')->whereIn('child_id', $children)->whereIn('created_by', $users);
        $guardians = $links->pluck('guardian_id');
        $connection->table('campaign_registrations')->whereIn('campaign_id', $campaigns)->whereIn('created_by', $users)->delete();
        $links->delete();
        $connection->table('children')->whereIn('id', $children)->delete();
        $connection->table('guardians')->whereIn('id', $guardians)->delete();
        $connection->table('delivery_points')->whereIn('code', [$tag.'-PT-A', $tag.'-PT-B', $tag.'-PT-X'])->delete();
        $connection->table('sectors')->whereIn('code', [$tag.'-SINT-A', $tag.'-SINT-B'])->delete();
        $connection->table('campaign_code_counters')->whereIn('campaign_id', $campaigns)->delete();
        $connection->table('campaigns')->whereIn('id', $campaigns)->delete();
        App\\Models\\User::query()->whereIn('id', $users)->get()->each->delete();
    }
});`,
  async scenario({ run, shown, fill, click, rowClick, select, go, screenshot, viewport, login, logout, until, responses, api }) {
    await viewport(1440, 1000)
    await go('/campaigns')
    await login(1, true)
    await login(1)
    await shown('h1', 'Campañas')
    await fill('#campaign-name', 'Campaña sintética')
    await fill('#campaign-year', '2026')
    await fill('#starts-on', '2026-12-01')
    await fill('#ends-on', '2026-11-30')
    assert(await run(() => document.querySelector('#ends-on').validity.rangeUnderflow))
    const before = responses.length
    await click('Guardar')
    assert(!responses.slice(before).some((r) => r.method === 'POST' && r.url.endsWith('/api/campaigns')))
    await fill('#ends-on', '2026-12-20')
    await click('Guardar')
    await shown('[role=status]', 'Campaña creada')
    await shown('tr', 'Campaña sintética')
    await rowClick('Campaña sintética', 'Editar')
    assert.equal(await run(() => document.querySelector('#starts-on').value), '2026-12-01', 'Fecha perdida al editar campaña')
    await fill('#campaign-name', 'Campaña sintética editada')
    await click('Guardar')
    await shown('[role=status]', 'Campaña actualizada')
    await shown('tr', 'Campaña sintética editada')
    await rowClick('Campaña sintética editada', 'Abrir')
    await shown('tr', 'open')
    await fill('#campaign-search', 'sin resultados sintéticos')
    await shown('.card-body p', 'No hay campañas que mostrar')
    await fill('#campaign-search', '')
    await shown('tr', 'Campaña sintética editada')
    await screenshot('escritorio-campanas')
    console.log('OK campañas: fechas, alta, edición, apertura y actualización sin recarga')

    await click('Sectores y puntos', 'nav a')
    await shown('h1', 'Sectores y puntos')
    async function createSector(code, name) {
      await fill('#sector-code', tag + '-' + code)
      await fill('#sector-name', name)
      await click('Guardar sector')
      await shown('tr', name)
    }
    await createSector('SINT-A', 'Sector sintético A')
    await createSector('SINT-B', 'Sector sintético B')
    await rowClick('SINT-A', 'Editar')
    await fill('#sector-name', 'Sector sintético principal')
    await click('Guardar sector')
    await shown('tr', 'Sector sintético principal')
    async function createPoint(sector, code, name) {
      await select('#point-sector', sector)
      await fill('#point-code', tag + '-' + code)
      await fill('#point-name', name)
      await click('Guardar punto')
      await shown('tr', name)
    }
    await createPoint('Sector sintético principal', 'PT-A', 'Punto sintético')
    await createPoint('Sector sintético principal', 'PT-X', 'Punto inactivo de prueba')
    await createPoint('Sector sintético B', 'PT-B', 'Punto de otro sector')
    await rowClick('PT-A', 'Editar')
    await fill('#point-name', 'Punto sintético editado')
    await click('Guardar punto')
    await shown('tr', 'Punto sintético editado')
    await rowClick('PT-X', 'Desactivar')
    await shown('[role=status]', 'Elemento desactivado')
    await until(() => run(() => [...document.querySelectorAll('tr')].some((row) => row.innerText.includes('PT-X') && row.innerText.includes('Inactivo'))), 'Punto sin estado actualizado')
    await rowClick('PT-X', 'Activar')
    await shown('[role=status]', 'Elemento activado')
    await until(() => run(() => [...document.querySelectorAll('tr')].some((row) => row.innerText.includes('PT-X') && row.innerText.includes('Desactivar'))), 'Punto sin reactivar')
    await rowClick('PT-X', 'Desactivar')
    await shown('[role=status]', 'Elemento desactivado')
    await until(() => run(() => [...document.querySelectorAll('tr')].some((row) => row.innerText.includes('PT-X') && row.innerText.includes('Inactivo'))), 'Punto aún activo')
    await rowClick('SINT-B', 'Desactivar')
    await until(() => run(() => [...document.querySelectorAll('tr')].some((row) => row.innerText.includes('SINT-B') && row.innerText.includes('Inactivo'))), 'Sector aún activo')
    assert(!(await run(() => document.querySelector('#point-sector').innerText.includes('Sector sintético B'))))
    await rowClick('SINT-B', 'Activar')
    await until(() => run(() => [...document.querySelectorAll('tr')].some((row) => row.innerText.includes('SINT-B') && row.innerText.includes('Desactivar'))), 'Sector sin reactivar')
    await screenshot('escritorio-territorio')
    console.log('OK territorio: alta, edición, asociación y activación/desactivación')

    await click('Inscripciones', 'nav a')
    await shown('h1', 'Inscripciones')
    async function completeForm(birth, rut, childName = 'Menor Sintético') {
      await select('#registration-campaign', 'Campaña sintética editada')
      await select('#registration-sector', 'Sector sintético principal')
      await select('#registration-point', 'Punto sintético editado')
      const options = await run(() => document.querySelector('#registration-point').innerText)
      assert(!options.includes('Punto inactivo de prueba') && !options.includes('Punto de otro sector'))
      await fill('#child-first', childName)
      await fill('#child-last', 'Ejemplo')
      await fill('#child-birth', birth)
      await fill('#guardian-first', 'Apoderada Sintética')
      await fill('#guardian-last', 'Ejemplo')
      await fill('#guardian-rut', rut)
      await click('Buscar posibles duplicados')
      await shown('[role=status]', 'coincidencia')
    }
    const confirm = () => click('Confirmar inscripción')
    await completeForm('2020-01-01', '12.345.678-4')
    await confirm()
    await shown('[role=alert]', 'RUT')
    await completeForm('2014-01-01', '12.345.678-5')
    await confirm()
    await shown('[role=alert]', 'edad')
    await completeForm('2026-01-01', '12.345.678-5')
    await confirm()
    await shown('[role=alert]', 'edad')
    assert.equal(responses.filter((r) => r.method === 'POST' && r.url.endsWith('/api/campaign-registrations') && r.status === 422).length, 3)
    await completeForm('2020-01-01', '12.345.678-5')
    const responseStart = responses.length
    await run(() => {
      const submit = document.querySelector('form button[type=submit]')
      submit.click()
      submit.click()
    })
    await shown('form button[type=submit]:disabled', 'Guardando…')
    await shown('[role=status]', 'Inscripción confirmada: NAV-2026-000001')
    await shown('tr', 'NAV-2026-000001')
    assert.equal(responses.slice(responseStart).filter((r) => r.method === 'POST' && r.url.endsWith('/api/campaign-registrations')).length, 1)
    await completeForm('2020-01-01', '12.345.678-5')
    await shown('h3', 'Posibles coincidencias')
    await confirm()
    await shown('[role=alert]', 'Selecciona cómo resolver')
    await run(() => document.querySelector('#duplicate-new').click())
    await fill('#guardian-rut', '11.111.111-1')
    await confirm()
    await shown('[role=status]', 'Inscripción confirmada: NAV-2026-000002')
    await fill('[aria-label="Buscar inscripción"]', 'NAV-2026-000001')
    await until(() => run(() => document.querySelectorAll('tbody tr').length === 1 && document.querySelector('tbody').innerText.includes('NAV-2026-000001')), 'No se filtró por código')
    await screenshot('escritorio-inscripciones')
    await run(() => document.querySelector('tbody').scrollIntoView({ block: 'center', behavior: 'instant' }))
    await screenshot('escritorio-consulta')
    console.log('OK inscripciones: filtros, RUT, edad, duplicados, doble clic, confirmación y consulta por código')

    await logout()
    for (const index of [0, 2, 3]) {
      await login(index)
      if (index === 3) {
        assert(!(await run(() => document.querySelector('nav a[href="/registrations"]'))))
        for (const path of ['/campaigns', '/locations', '/registrations']) {
          await go(path)
          await shown('[role=alert], .alert-warning', 'No tienes permiso')
          assert(!(await run(() => document.body.innerText.includes('Menor Sintético'))))
        }
        const status = await run(async (url) => (await fetch(url, {
          credentials: 'include', headers: { Accept: 'application/json' },
        })).status, api + '/api/campaign-registrations/code/NAV-2026-000001')
        assert.equal(status, 403)
      } else {
        await click('Campañas', 'nav a')
        await shown('tr', 'Campaña sintética editada')
        assert.equal(await run(() => Boolean(document.querySelector('#campaign-name'))), index === 0)
        await click('Sectores y puntos', 'nav a')
        await shown('tr', 'Sector sintético principal')
        assert.equal(await run(() => Boolean(document.querySelector('#sector-name'))), index === 0)
        await click('Inscripciones', 'nav a')
        await select('#registration-campaign', 'Campaña sintética editada')
        await shown('tr', 'NAV-2026-000001')
        if (index === 2) {
          await viewport(390, 844, true)
          const fits = () => run(() => document.documentElement.scrollWidth <= innerWidth)
          assert(await fits(), 'Desbordamiento horizontal en inscripciones')
          await screenshot('movil-inscripciones')
          await completeForm('2016-12-01', '22.222.222-2', 'Menor Sintético Móvil')
          await confirm()
          await shown('[role=status]', 'Inscripción confirmada: NAV-2026-000003')
          await fill('[aria-label="Buscar inscripción"]', 'NAV-2026-000003')
          await until(() => run(() => document.querySelectorAll('tbody tr').length === 1 && document.querySelector('tbody').innerText.includes('NAV-2026-000003')), 'Búsqueda móvil sin resultado')
          await run(() => document.querySelector('tbody').scrollIntoView({ block: 'center', behavior: 'instant' }))
          await screenshot('movil-consulta')
          await click('Sectores y puntos', 'nav a')
          await shown('tr', 'Sector sintético principal')
          assert(await fits(), 'Desbordamiento horizontal en territorio')
          await screenshot('movil-territorio')
          await click('Campañas', 'nav a')
          await shown('tr', 'Campaña sintética editada')
          assert(await fits(), 'Desbordamiento horizontal en campañas')
          await screenshot('movil-campanas')
          await viewport(1440, 1000)
        }
      }
      if (index === 3) {
        await go('/')
        await shown('header', 'Cerrar sesión')
      }
      await logout()
    }
    await go('/registrations')
    await shown('h1', 'Iniciar sesión')
    console.log('OK acceso: cuatro roles, 403 por código, cierre de sesión y vistas móviles')
  },
})
