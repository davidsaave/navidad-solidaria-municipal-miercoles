import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { browserSuite } from './browser-harness.mjs'

const prefix = 'C2-' + randomBytes(5).toString('hex')
const category = prefix + ' Categoría'
const point = prefix + ' Punto'
const seedToy = prefix + ' Reserva'
const toy = prefix + ' Juguete'
const email = (index) => prefix.toLowerCase() + '-' + index + '@example.test'
const layout = "nav[aria-label='Navegación principal'] a"

await browserSuite({
  suite: 'c2',
  email,
  fixture: (phase) => `
$tag = '${prefix}';
$emails = json_decode('${JSON.stringify([0, 1, 2, 3].map(email))}', true);
$connection->transaction(function () use ($connection, $tag, $emails) {
    if ('${phase}' === 'setup') {
        if ($connection->table('users')->whereIn('email', $emails)->exists()
            || $connection->table('sectors')->where('code', $tag)->exists()
            || $connection->table('delivery_points')->where('code', $tag)->exists()
            || $connection->table('toy_categories')->whereIn('name', [$tag.' Categoría', $tag.' Paginación'])->exists()
            || $connection->table('toys')->where('sku', 'like', $tag.'-%')->exists()) {
            throw new RuntimeException('Los identificadores de prueba ya existen.');
        }
        foreach (App\\Support\\RoleNames::ALL as $index => $role) {
            $assigned = Spatie\\Permission\\Models\\Role::findByName($role, 'web')->permissions->pluck('name')->all();
            $expected = App\\Support\\PermissionCatalog::ROLE_PERMISSIONS[$role];
            if (array_diff($expected, $assigned) || array_diff($assigned, $expected)) {
                throw new RuntimeException('La matriz local de permisos difiere de la aprobada.');
            }
            App\\Models\\User::factory()->create([
                'name' => $role.' de prueba', 'email' => $emails[$index],
                'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
            ])->assignRole($role);
        }
        $sector = App\\Models\\Sector::query()->create(['code' => $tag, 'name' => $tag.' Sector']);
        $point = App\\Models\\DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => $tag, 'name' => $tag.' Punto']);
        $category = App\\Models\\ToyCategory::query()->create(['name' => $tag.' Paginación']);
        for ($i = 0; $i < 21; $i++) {
            $toy = App\\Models\\Toy::query()->create([
                'toy_category_id' => $category->id, 'sku' => $tag.'-'.$i, 'name' => $tag.($i === 0 ? ' Reserva' : ' Página '.$i),
            ]);
            App\\Models\\InventoryBalance::query()->create([
                'toy_id' => $toy->id, 'delivery_point_id' => $point->id,
                'on_hand_quantity' => $i === 0 ? 5 : 2, 'reserved_quantity' => $i === 0 ? 2 : 0,
            ]);
        }
        return;
    }
    $users = $connection->table('users')->whereIn('email', $emails)->pluck('id');
    $toys = $connection->table('toys')->where('sku', 'like', $tag.'-%')->pluck('id');
    $points = $connection->table('delivery_points')->where('code', $tag)->pluck('id');
    $balances = $connection->table('inventory_balances')->whereIn('toy_id', $toys)->whereIn('delivery_point_id', $points)->pluck('id');
    $connection->table('inventory_movements')->whereIn('inventory_balance_id', $balances)->whereIn('created_by', $users)->delete();
    $connection->table('inventory_balances')->whereIn('id', $balances)->delete();
    $connection->table('toys')->whereIn('id', $toys)->delete();
    $connection->table('toy_categories')->whereIn('name', [$tag.' Categoría', $tag.' Paginación'])->delete();
    $connection->table('delivery_points')->whereIn('id', $points)->delete();
    $connection->table('sectors')->where('code', $tag)->delete();
    $connection->table('activity_logs')->whereIn('actor_user_id', $users)->delete();
    App\\Models\\User::query()->whereIn('id', $users)->get()->each->delete();
});`,
  async scenario({ run, shown, fill, click, rowClick, select, go, screenshot, viewport, login, logout, until, responses, requests, cdp, api, profile }) {
    const alert = (text) => shown('[role=alert]', text)
    const notice = (text) => shown('[role=status]', text)
    const selectMovementPair = async () => {
      await until(() => run((toy, pointName) => {
        if (location.pathname !== '/inventory/movements' || !document.querySelector('#movement-operation')) return false
        const toyField = document.querySelector('#movement-toy')
        const pointField = document.querySelector('#movement-point')
        const toyOption = [...(toyField?.options ?? [])].find((option) => option.text === toy)
        const pointOption = [...(pointField?.options ?? [])].find((option) => option.text === pointName)
        if (!toyOption || !pointOption) return false

        const setValue = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value').set
        setValue.call(toyField, toyOption.value)
        toyField.dispatchEvent(new Event('change', { bubbles: true }))
        setValue.call(pointField, pointOption.value)
        pointField.dispatchEvent(new Event('change', { bubbles: true }))
        return true
      }, seedToy, point), 'Opciones del movimiento ausentes')

      await until(() => run((toy, pointName) =>
        document.querySelector('#movement-toy').selectedOptions[0]?.text === toy &&
        document.querySelector('#movement-point').selectedOptions[0]?.text === pointName &&
        !document.querySelector('form button[type=submit]').disabled
      , seedToy, point), 'El formulario debe conservar el juguete y el punto seleccionados juntos')
    }
    const button = (text) => click(text)
    const nav = (text) => click(text, layout)
    const fits = async () => assert(await run(() => document.documentElement.scrollWidth <= innerWidth), 'La página desborda el ancho del móvil')
    const scroll = (selector) => run((s) => document.querySelector(s).scrollIntoView({ block: 'center', behavior: 'instant' }), selector)
    const json = (path, method = 'GET') => run(async (url, method) => {
      const csrf = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1]
      const response = await fetch(url, {
        method, credentials: 'include',
        headers: { Accept: 'application/json', ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}) },
      })
      return { status: response.status, data: response.headers.get('content-type')?.includes('json') ? await response.json() : null }
    }, api + path, method)

    await viewport(1440, 1000)
    await go('/')
    await login(0)
    await nav('Categorías')
    await shown('h1', 'Categorías de juguetes')
    await fill('#item-name', category)
    await button('Guardar')
    await notice('Categoría guardada')
    await shown('tr', category)
    await fill('#catalog-search', category)
    await shown('tr', category)
    await screenshot('escritorio-categorias')

    await nav('Juguetes')
    await shown('h1', 'Catálogo de juguetes')
    await fill('#catalog-search', prefix)
    await shown('tr', prefix)
    await button('Siguiente')
    await shown('[aria-label=Paginación]', 'Página 2')
    await fill('#catalog-search', toy)
    await shown('p', 'No hay resultados')
    await select('#toy-category', category)
    await fill('#item-name', toy)
    await fill('#toy-sku', prefix + '-0')
    await button('Guardar')
    await alert('')
    assert(responses.some((r) => r.method === 'POST' && r.url.endsWith('/api/toys') && r.status === 422))
    await fill('#toy-sku', prefix + '-CRUD')
    await fill('#toy-min-age', '7')
    await fill('#toy-max-age', '3')
    await button('Guardar')
    await alert('edad máxima')
    await fill('#toy-min-age', '3')
    await fill('#toy-max-age', '7')
    await select('#toy-sex', 'Unisex')
    await fill('#toy-cost', '-1')
    assert(await run(() => document.querySelector('#toy-cost').validity.rangeUnderflow))
    await fill('#toy-cost', '42.50')
    const photo = join(profile, 'juguete.png')
    await writeFile(photo, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/bV8AAAAASUVORK5CYII=', 'base64'))
    const { root } = await cdp('DOM.getDocument')
    const { nodeId } = await cdp('DOM.querySelector', { nodeId: root.nodeId, selector: '#toy-photo' })
    await cdp('DOM.setFileInputFiles', { nodeId, files: [photo] })
    await button('Guardar')
    await notice('Juguete guardado')
    await shown('tr', toy)
    await until(() => run(() => document.querySelector('form img')?.naturalWidth > 0), 'La fotografía autenticada no se mostró')
    await fill('#item-name', toy + ' editado')
    await select('#item-active', 'Inactivo')
    await button('Guardar')
    await shown('tr', toy + ' editado')
    await select('#catalog-status', 'Inactivo')
    await shown('tr', toy + ' editado')
    const result = await json('/api/toys?search=' + encodeURIComponent(prefix + '-CRUD'))
    const [saved] = result.data.data
    assert.equal(saved.unit_cost, '42.50')
    assert.equal(saved.is_active, false)
    assert.equal(saved.recommended_age_min, 3)
    assert.equal(saved.recommended_age_max, 7)
    assert.equal(saved.recommended_sex, 'unisex')
    assert.equal(saved.category.name, category)
    assert.equal(saved.has_photo, true)
    assert(!('photo_path' in saved))
    await select('#item-active', 'Activo')
    await button('Guardar')
    await shown('p', 'No hay resultados')
    await select('#catalog-status', 'Activo')
    await shown('tr', toy + ' editado')
    assert(await run(() => ['#catalog-search', '#catalog-status', '#catalog-category']
      .every((selector) => document.querySelector(selector).clientWidth >= 100)), 'Los filtros del catálogo son demasiado estrechos')
    await fits()
    await screenshot('escritorio-juguetes')
    await scroll('form img')
    await screenshot('escritorio-fotografia')
    console.log('OK catálogo: búsquedas, paginación, validaciones y foto autenticada')

    await nav('Inventario')
    await select('#inventory-point', point)
    await shown('[aria-label=Paginación]', 'Página 1 de 2')
    await button('Siguiente')
    await shown('[aria-label=Paginación]', 'Página 2 de 2')
    await select('#inventory-toy', seedToy)
    const balance = async (values) => until(() => run((name, expected) => {
      const row = [...document.querySelectorAll('tbody tr')].find((item) => item.cells[0].textContent === name)
      return row && expected.every((value, index) => row.cells[index + 2].textContent === String(value))
    }, seedToy, values), 'Saldo visible incorrecto: ' + values.join(', '))
    await balance([5, 2, 3, 0])
    await select('#movement-toy', seedToy)
    await select('#movement-point', point)
    await fill('#minimum-stock', '3')
    await button('Guardar mínimo')
    await notice('Stock mínimo guardado')
    await balance([5, 2, 3, 3])
    await screenshot('escritorio-existencias')
    await click('Alertas', 'nav a')
    await select('#alert-status', 'Bajo')
    await shown('tr', seedToy)
    await screenshot('escritorio-alertas')

    await click('Movimientos e historial', 'nav a')
    await select('#movement-toy', seedToy)
    await select('#movement-point', point)
    const move = async (type, quantity, reason) => {
      await select('#movement-operation', type)
      await fill('#movement-quantity', quantity)
      await fill('#movement-reason', reason)
    }
    await move('Entrada', '2', 'Ingreso ficticio')
    const mark = requests.size
    await run(() => {
      const submit = document.querySelector('form button[type=submit]')
      submit.click()
      submit.click()
    })
    await shown('form fieldset:disabled button', 'Guardando…')
    await shown('tr', 'Ingreso ficticio')
    assert.equal([...requests.values()].slice(mark).filter((r) => r.method === 'POST' && r.url.endsWith('/api/inventory/movements')).length, 1)
    await move('Ajuste con signo', '-1', '')
    assert(await run(() => document.querySelector('#movement-reason').validity.valueMissing))
    await fill('#movement-reason', '   ')
    await button('Registrar movimiento')
    await alert('')
    assert(responses.some((r) => r.method === 'POST' && r.url.endsWith('/api/inventory/movements') && r.status === 422))
    await move('Salida', '9', 'Salida imposible')
    await button('Registrar movimiento')
    await alert('stock físico')
    await screenshot('escritorio-error-stock')
    await move('Salida', '5', 'Salida ficticia')
    await button('Registrar movimiento')
    await shown('tr', 'Salida ficticia')
    await select('#movement-type', 'Ajuste manual')
    await select('#inventory-point', point)
    await shown('tr', 'Administrador de prueba')
    await scroll('table')
    await screenshot('escritorio-movimientos')
    const seeded = (await json('/api/toys?search=' + encodeURIComponent(seedToy))).data.data[0]
    await nav('Juguetes')
    await shown('h1', 'Catálogo de juguetes')
    await fill('#catalog-search', seedToy)
    await shown('tr', seedToy)
    await rowClick(seedToy, 'Ver y editar')
    await button('Eliminar juguete')
    await shown('[aria-label="Confirmar eliminación"]', seedToy)
    await button('Confirmar eliminación')
    await alert('El registro tiene relaciones u operaciones asociadas. Puedes desactivarlo.')
    assert(responses.some((r) => r.method === 'DELETE' && r.url.endsWith('/api/toys/' + seeded.id) && r.status === 409))
    await shown('tr', seedToy)
    await scroll('[role=alert]')
    await screenshot('escritorio-eliminacion-bloqueada')
    await nav('Inventario')
    await click('Existencias', 'nav a')
    await balance([2, 2, 0, 3])
    await click('Alertas', 'nav a')
    await select('#alert-status', 'Agotado')
    await shown('tr', seedToy)
    console.log('OK inventario: paginación, saldos, mínimo, alertas, entradas y salidas, historial y doble envío')
    await logout()
    assert.equal((await json('/api/toys/' + saved.id + '/photo')).status, 401)

    for (const index of [1, 2, 3]) {
      await login(index)
      if (index === 1) {
        await nav('Juguetes')
        await shown('h1', 'Catálogo de juguetes')
        await fill('#catalog-search', toy)
        await shown('tr', toy)
        await rowClick(toy, 'Ver y editar')
        await button('Eliminar juguete')
        await shown('[aria-label="Confirmar eliminación"]', toy)
        await scroll('[aria-label="Confirmar eliminación"]')
        await screenshot('escritorio-confirmar-eliminacion')
        await button('Cancelar')
        assert(!(await run(() => document.querySelector('[aria-label="Confirmar eliminación"]'))))
        assert(![...requests.values()].some((r) => r.method === 'DELETE' && r.url.endsWith('/api/toys/' + saved.id)))
        await shown('tr', toy)
        await button('Eliminar juguete')
        await button('Confirmar eliminación')
        await notice('Juguete eliminado.')
        await shown('p', 'No hay resultados')
        await shown('h2', 'Crear juguete')
        assert(responses.some((r) => r.method === 'DELETE' && r.url.endsWith('/api/toys/' + saved.id) && r.status === 204))
        assert.equal((await json('/api/toys/' + saved.id)).status, 404)
        await scroll('[role=status]')
        await screenshot('escritorio-eliminacion-confirmada')
      }
      if (index === 3) {
        assert.equal(await run(() => document.querySelectorAll('nav a[href="/inventory"],nav a[href="/toys"],nav a[href="/toy-categories"]').length), 0)
        for (const route of ['/toys', '/toy-categories', '/inventory', '/inventory/movements', '/inventory/alerts']) {
          await go(route)
          await shown('.alert-warning', 'No tienes permiso')
        }
        for (const path of ['/api/toys', '/api/inventory/balances', '/api/inventory/movements', '/api/toys/' + seeded.id + '/photo']) {
          assert.equal((await json(path)).status, 403)
        }
        assert.equal((await json('/api/inventory/movements', 'POST')).status, 403)
        assert.equal((await json('/api/toys/' + seeded.id, 'DELETE')).status, 403)
      } else {
        if (index === 2) await viewport(390, 844, true)
        await nav('Categorías')
        await shown('h2', 'Crear categoría')
        if (index === 2) { await fits(); await screenshot('movil-categorias') }
        await nav('Juguetes')
        await shown('h2', 'Crear juguete')
        await fill('#catalog-search', seedToy)
        await shown('tr', seedToy)
        await rowClick(seedToy, 'Ver y editar')
        await shown('button', 'Eliminar juguete')
        if (index === 2) { await fits(); await screenshot('movil-juguetes') }
        await nav('Inventario')
        await shown('h2', 'Configurar stock mínimo')
        await select('#inventory-toy', seedToy)
        await balance(index === 2 ? [3, 2, 1, 3] : [2, 2, 0, 3])
        if (index === 2) { await fits(); await screenshot('movil-existencias') }
        await click('Movimientos e historial', 'nav a')
        await selectMovementPair()
        await move('Ajuste con signo', '1', index === 2 ? 'Ajuste móvil' : 'Ajuste coordinador')
        await button('Registrar movimiento')
        await notice('Movimiento registrado')
        if (index === 2) { await fits(); await screenshot('movil-movimientos') }
        await click('Alertas', 'nav a')
        await select('#alert-status', 'Bajo')
        await shown('tr', seedToy)
        if (index === 2) { await fits(); await screenshot('movil-alertas'); await viewport(1440, 1000) }
      }
      await logout()
    }
    console.log('OK permisos: cuatro roles, navegación, autorizaciones y 390 × 844')
    console.log('OK bajas: 204 sin historial, 409 con historial; fotografía sin sesión: 401')
  },
})
