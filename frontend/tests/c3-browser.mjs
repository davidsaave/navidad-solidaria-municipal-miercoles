import assert from 'node:assert/strict'
import { randomBytes, randomInt } from 'node:crypto'
import { browserSuite } from './browser-harness.mjs'

const tag = 'C3-' + randomBytes(5).toString('hex')
const email = (index) => tag.toLowerCase() + '-' + index + '@example.test'
const names = { campaign: tag + ' Campaña', point: tag + ' Punto', supplier: tag + ' Proveedor', order: tag + ' Compra' }
const toyNames = [tag + ' Pelota', tag + ' Rompecabezas']
const layout = "nav[aria-label='Navegación principal'] a"
const body = String(randomInt(10_000_000, 99_999_999))
const check = 11 - [...body].reverse().reduce((sum, value, index) => sum + Number(value) * (index % 6 + 2), 0) % 11
const digit = check === 11 ? '0' : check === 10 ? 'K' : String(check)
const validRut = body + '-' + digit
const invalidRut = body + '-' + (digit === '0' ? '1' : '0')

await browserSuite({
  suite: 'c3',
  email,
  fixture: (phase) => `
$tag = '${tag}';
$emails = json_decode('${JSON.stringify([0, 1, 2, 3].map(email))}', true);
$connection->transaction(function () use ($connection, $tag, $emails) {
    if ('${phase}' === 'setup') {
        if ($connection->table('users')->whereIn('email', $emails)->exists()
            || $connection->table('sectors')->where('code', $tag)->exists()
            || $connection->table('delivery_points')->where('code', $tag)->exists()
            || $connection->table('toy_categories')->where('name', $tag)->exists()
            || $connection->table('toys')->whereIn('sku', [$tag.'-1', $tag.'-2'])->exists()
            || $connection->table('suppliers')->where('legal_name', 'like', $tag.' %')->exists()) {
            throw new RuntimeException('Los identificadores de prueba ya existen.');
        }
        $users = [];
        foreach (App\\Support\\RoleNames::ALL as $index => $role) {
            $assigned = Spatie\\Permission\\Models\\Role::findByName($role, 'web')->permissions->pluck('name')->all();
            $expected = App\\Support\\PermissionCatalog::ROLE_PERMISSIONS[$role];
            if (array_diff($expected, $assigned) || array_diff($assigned, $expected)) {
                throw new RuntimeException('La matriz local de permisos difiere de la aprobada.');
            }
            $users[] = App\\Models\\User::factory()->create([
                'name' => $role.' C3 de prueba', 'email' => $emails[$index],
                'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
            ])->assignRole($role);
        }
        $year = collect(range(9900, 9999))->diff($connection->table('campaigns')->pluck('year'))->first();
        if (!$year) throw new RuntimeException('No hay un año libre para la campaña ficticia.');
        App\\Models\\Campaign::query()->create(['name' => $tag.' Campaña', 'year' => $year, 'created_by' => $users[0]->id]);
        $sector = App\\Models\\Sector::query()->create(['code' => $tag, 'name' => $tag.' Sector']);
        App\\Models\\DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => $tag, 'name' => $tag.' Punto']);
        $category = App\\Models\\ToyCategory::query()->create(['name' => $tag]);
        foreach (['Pelota', 'Rompecabezas'] as $index => $name) {
            App\\Models\\Toy::query()->create(['toy_category_id' => $category->id, 'sku' => $tag.'-'.($index + 1), 'name' => $tag.' '.$name]);
        }
        for ($index = 1; $index <= 21; $index++) {
            App\\Models\\Supplier::query()->create(['legal_name' => $tag.' Paginación '.$index]);
        }
        return;
    }
    $users = $connection->table('users')->whereIn('email', $emails)->pluck('id');
    $campaigns = $connection->table('campaigns')->where('name', $tag.' Campaña')->whereIn('created_by', $users)->pluck('id');
    $suppliers = $connection->table('suppliers')->where('legal_name', 'like', $tag.' %')->pluck('id');
    $purchases = $connection->table('purchases')->whereIn('campaign_id', $campaigns)->whereIn('supplier_id', $suppliers)
        ->whereIn('created_by', $users)->pluck('id');
    $points = $connection->table('delivery_points')->where('code', $tag)->pluck('id');
    $toys = $connection->table('toys')->whereIn('sku', [$tag.'-1', $tag.'-2'])->pluck('id');
    $receipts = $connection->table('purchase_receipts')->whereIn('purchase_id', $purchases)
        ->whereIn('delivery_point_id', $points)->whereIn('received_by', $users)->pluck('id');
    $lines = $connection->table('purchase_receipt_items')->whereIn('purchase_receipt_id', $receipts)->pluck('id');
    $connection->table('inventory_movements')->whereIn('purchase_receipt_item_id', $lines)->whereIn('created_by', $users)->delete();
    $connection->table('inventory_balances')->whereIn('toy_id', $toys)->whereIn('delivery_point_id', $points)->delete();
    $connection->table('purchase_receipt_items')->whereIn('id', $lines)->delete();
    $connection->table('purchase_receipts')->whereIn('id', $receipts)->delete();
    $connection->table('purchase_items')->whereIn('purchase_id', $purchases)->delete();
    $connection->table('purchases')->whereIn('id', $purchases)->delete();
    $connection->table('suppliers')->whereIn('id', $suppliers)->delete();
    $connection->table('toys')->whereIn('id', $toys)->delete();
    $connection->table('toy_categories')->where('name', $tag)->delete();
    $connection->table('campaigns')->whereIn('id', $campaigns)->delete();
    $connection->table('delivery_points')->whereIn('id', $points)->delete();
    $connection->table('sectors')->where('code', $tag)->delete();
    $connection->table('activity_logs')->whereIn('actor_user_id', $users)->delete();
    App\\Models\\User::query()->whereIn('id', $users)->get()->each->delete();
});`,
  async scenario({ run, shown, fill, click, rowClick, select, go, screenshot, viewport, login, logout, until, responses, requests, cdp, api }) {
    const heading = (text) => shown('h1', text)
    const alert = (text) => shown('[role=alert]', text)
    const notice = (text) => shown('[role=status]', text)
    const enter = async (selector, value) => {
      await until(() => run((s) => Boolean(document.querySelector(s)), selector), 'Campo ausente: ' + selector)
      await fill(selector, value)
    }
    const nav = async (label, title = label) => { await click(label, layout); await heading(title) }
    const fits = async () => assert(await run(() => document.documentElement.scrollWidth <= innerWidth), 'Desbordamiento horizontal de página')
    const scroll = (selector) => run((s) => document.querySelector(s).scrollIntoView({ block: 'center', behavior: 'instant' }), selector)
    const confirm = async (label) => {
      const pressed = click(label)
      await until(() => cdp('Page.handleJavaScriptDialog', { accept: true }).then(() => true, () => false), 'Faltó la confirmación de ' + label)
      await pressed
    }
    const request = (path, method = 'GET', payload) => run(async (url, verb, body) => {
      const csrf = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1]
      const response = await fetch(url, {
        method: verb, credentials: 'include', body: body === null ? undefined : JSON.stringify(body),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}) },
      })
      const data = response.headers.get('content-type')?.includes('json') ? await response.json() : null
      return { status: response.status, data }
    }, api + path, method, payload ?? null)
    const values = (...amounts) => until(() => run((amounts) => {
      const format = new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 })
      return [...document.querySelectorAll('dl')].some((list) => {
        const values = [...list.querySelectorAll('dd')].map((cell) => cell.textContent)
        return amounts.every((amount, index) => values[index] === format.format(amount))
      })
    }, amounts), 'Montos CLP no visibles: ' + amounts.join(', '))
    const checkCost = async (net, vat, total, received) => {
      await nav('Costos por campaña')
      await select('#cost-campaign', names.campaign)
      await until(() => run((amounts) => {
        const format = new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 })
        return [...document.querySelectorAll('tbody tr')].some((row) =>
          amounts.every((amount, index) => row.cells[index + 1].textContent === format.format(amount)))
      }, [net, vat, total, received]), 'Resumen de costos CLP incorrecto')
    }

    await viewport(1440, 1000)
    await go('/purchases')
    await heading('Iniciar sesión')
    assert.equal((await request('/api/purchases')).status, 401)
    await login(0)
    await nav('Proveedores')
    await enter('#supplier-search', tag)
    await shown('[aria-label=Paginación]', 'Página 1 de 2')
    await click('Siguiente')
    await shown('[aria-label=Paginación]', 'Página 2 de 2')
    await enter('#legal-name', names.supplier)
    await enter('#supplier-rut', invalidRut)
    await click('Guardar')
    await alert('RUT')
    await enter('#supplier-rut', validRut)
    await enter('#supplier-email', 'c3contacto@example.test')
    await click('Guardar')
    await notice('Proveedor guardado')
    await enter('#supplier-search', names.supplier)
    await shown('tr', names.supplier)
    await shown('label', 'Reemplazar RUT')
    assert.equal(await run(() => document.querySelector('#supplier-rut').value), '')
    await select('#supplier-status', 'Inactivo')
    await enter('#supplier-phone', '+56911112222')
    await click('Guardar')
    await shown('tr', 'Inactivo')
    await select('#supplier-active', 'Inactivo')
    await shown('tr', names.supplier)
    await select('#supplier-status', 'Activo')
    await click('Guardar')
    await shown('p', 'No hay resultados')
    await select('#supplier-active', 'Activo')
    await shown('tr', names.supplier)
    await click('Nuevo')
    await enter('#legal-name', tag + ' Opcional')
    await click('Guardar')
    await notice('Proveedor guardado')
    await shown('label', 'RUT opcional')
    await fits()
    await screenshot('escritorio-proveedores')
    console.log('OK proveedores: paginación, RUT, estados y contactos')

    await cdp('Network.emulateNetworkConditions', { offline: false, latency: 400, downloadThroughput: -1, uploadThroughput: -1 })
    await nav('Compras')
    await notice('Cargando…')
    await cdp('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 })
    await click('Nueva compra', 'a')
    await heading('Nueva compra')
    await select('#order-campaign', names.campaign)
    await select('#order-supplier', names.supplier)
    await enter('#order-reference', names.order)
    await select('#line-toy-0', toyNames[0])
    await enter('#line-quantity-0', '2')
    await enter('#line-price-0', '1000')
    await click('Añadir artículo')
    await select('#line-toy-1', toyNames[1])
    await select('#line-basis-1', 'Con IVA')
    await enter('#line-price-1', '3')
    await values(2003, 380, 2383)
    assert(responses.some((entry) => entry.method === 'POST' && entry.url.endsWith('/api/purchases/quote') && entry.status === 200))
    await fits()
    await screenshot('escritorio-formulario-compra')
    await click('Guardar compra')
    await heading(names.order)
    await shown('dd', names.campaign)
    await shown('dd', names.supplier)
    await values(2003, 380, 2383)
    const purchaseId = await run(() => location.pathname.split('/').at(-1))
    const purchasePath = '/api/purchases/' + purchaseId
    const first = (await request(purchasePath)).data.data
    assert.deepEqual(first.items.map((item) => [item.toy.name, item.ordered_quantity, item.unit_net_price_clp, item.unit_vat_clp, item.unit_total_clp]), [
      [toyNames[0], 2, 1000, 190, 1190], [toyNames[1], 1, 3, 0, 3],
    ])
    const detailRoute = '/purchases/' + purchaseId
    await checkCost(2003, 380, 2383, 0)
    await go(detailRoute)
    await heading(names.order)
    await click('Editar compra')
    await until(() => run(() => document.querySelector('#line-basis-1')?.value === 'gross'
      && document.querySelector('#line-price-1')?.value === '3'), 'La edición no restituyó el precio con IVA original')
    await enter('#line-price-1', '16')
    await values(2013, 383, 2396)
    await click('Guardar compra')
    await notice('Compra actualizada')
    const revised = (await request(purchasePath)).data.data
    assert.deepEqual([revised.items[1].unit_net_price_clp, revised.items[1].unit_vat_clp, revised.items[1].unit_total_clp], [13, 3, 16])
    await checkCost(2013, 383, 2396, 0)
    await go(detailRoute)
    await heading(names.order)
    await confirm('Ordenar compra')
    await notice('Compra ordenada')
    await shown('dd', 'Ordenada')
    assert.equal((await request(purchasePath, 'PATCH', { notes: 'Edición incompatible' })).status, 409)
    console.log('OK compras y costos: bruto exacto de $3 y $16, edición y vista previa Laravel')

    const receiptPath = purchasePath + '/receipts'
    const prepareReceipt = async (reference, quantity) => {
      await until(() => run(() => {
        const field = document.querySelector('#receipt-reference')
        return field && !field.matches(':disabled')
      }), 'El formulario de recepción sigue procesando')
      await select('#receipt-point', names.point)
      await enter('#receipt-reference', reference)
      await enter('#received-' + revised.items[0].id, quantity)
      await until(() => run(() => !document.querySelector('#receipt-reference').form
        .querySelector('button[type=submit]').matches(':disabled')), 'El formulario de recepción no quedó habilitado')
    }
    await prepareReceipt(tag + '-GUIA-1', '3')
    assert(await run(() => document.querySelector('[id^=received-]').validity.rangeOverflow))
    // The server must reject excessive quantities even if native form validation is skipped.
    await run(() => { document.querySelector('#receipt-reference').form.noValidate = true })
    await click('Registrar recepción')
    await alert('excede')
    assert(responses.some((entry) => entry.method === 'POST' && entry.url.endsWith(receiptPath) && entry.status === 422))
    await prepareReceipt(tag + '-GUIA-1', '1')
    const firstRequest = requests.size
    await run(() => {
      const formButton = document.querySelector('#receipt-reference').form.querySelector('button[type=submit]')
      formButton.click()
      formButton.click()
    })
    await notice('Procesando…')
    await notice('Recepción registrada')
    await shown('dd', 'Recepción parcial')
    await shown('tr', tag + '-GUIA-1')
    assert.equal(await run(() => document.querySelectorAll('#receipt-reference').length), 1)
    assert.equal([...requests.values()].slice(firstRequest).filter((entry) => entry.method === 'POST' && entry.url.endsWith(receiptPath)).length, 1)
    await fits()
    await screenshot('escritorio-recepcion-parcial')
    await prepareReceipt(tag + '-GUIA-1', '1')
    const beforeDuplicate = responses.length
    await click('Registrar recepción')
    const duplicate = await until(() => responses.slice(beforeDuplicate).find((entry) =>
      entry.method === 'POST' && entry.url.endsWith(receiptPath)), 'La interfaz no envió el intento duplicado')
    assert.equal(duplicate.status, 409, 'La referencia duplicada debe devolver HTTP 409')
    await alert('Ya se registró una recepción')
    assert.equal((await request(purchasePath + '/status', 'PATCH', { status: 'anulada' })).status, 409)
    await prepareReceipt(tag + '-GUIA-2', '1')
    await enter('#received-' + revised.items[1].id, '1')
    await click('Registrar recepción')
    await notice('Recepción registrada')
    await shown('dd', 'Recibida')
    await shown('tr', tag + '-GUIA-2')
    await shown('tr', tag + '-GUIA-1')
    const receipts = (await request(receiptPath)).data
    assert.equal(receipts.total, 2)
    assert.equal(receipts.data[0].receiver.name, 'Administrador C3 de prueba')
    assert.equal(receipts.data[0].delivery_point.name, names.point)
    await nav('Inventario', 'Inventario por punto de entrega')
    await select('#inventory-point', names.point)
    for (const [index, physical] of [2, 1].entries()) {
      await until(() => run((name, quantity) => [...document.querySelectorAll('tbody tr')].some((row) =>
        row.cells[0].textContent === name && row.cells[2].textContent === String(quantity)
        && row.cells[3].textContent === '0' && row.cells[4].textContent === String(quantity)),
      toyNames[index], physical), 'Saldo incorrecto de ' + toyNames[index])
    }
    await checkCost(2013, 383, 2396, 2396)
    await fits()
    await screenshot('escritorio-costos')
    await nav('Proveedores')
    await enter('#supplier-search', names.supplier)
    await shown('tr', names.supplier)
    await rowClick(names.supplier, 'Ver y editar')
    await shown('h2', 'Editar proveedor')
    await confirm('Eliminar proveedor')
    await alert('El proveedor tiene compras relacionadas')
    assert(responses.some((entry) => entry.method === 'DELETE' && entry.url.includes('/api/suppliers/') && entry.status === 409))
    await shown('tr', names.supplier)
    await screenshot('escritorio-proveedor-bloqueado')
    await logout()
    console.log('OK recepciones: parcial, saldo, excesos, duplicado, inventario e historial')

    await login(1)
    await viewport(390, 844, true)
    await nav('Proveedores')
    await enter('#supplier-search', names.supplier)
    await shown('tr', names.supplier)
    await fits()
    await screenshot('movil-proveedores')
    await nav('Compras')
    await enter('#purchase-search', names.order)
    await shown('tr', names.order)
    await fits()
    await screenshot('movil-compras')
    await click('Nueva compra', 'a')
    await heading('Nueva compra')
    await select('#order-campaign', names.campaign)
    await select('#order-supplier', names.supplier)
    await select('#line-toy-0', toyNames[0])
    await enter('#line-price-0', '1000')
    await values(1000, 190, 1190)
    await fits()
    await scroll('form fieldset fieldset')
    await screenshot('movil-formulario-compra')
    await enter('#order-reference', tag + ' Anulación móvil')
    await click('Guardar compra')
    await heading(tag + ' Anulación móvil')
    await confirm('Anular compra')
    await notice('Compra anulada')
    await shown('dd', 'Anulada')
    await go(detailRoute)
    await heading(names.order)
    await shown('tr', tag + '-GUIA-2')
    await fits()
    const scrolled = await run(() => {
      const table = document.querySelector('section > div.card:last-child .table-responsive')
      if (!table || table.scrollWidth <= table.clientWidth) return false
      table.scrollLeft = table.scrollWidth
      return table.scrollLeft > 0
    })
    assert(scrolled, 'La tabla ancha no admite desplazamiento interno en móvil')
    await scroll('section > div.card:last-child table')
    await screenshot('movil-historial')
    await checkCost(2013, 383, 2396, 2396)
    await fits()
    await screenshot('movil-costos')
    await logout()
    await viewport(1440, 1000)

    for (const index of [2, 3]) {
      await login(index)
      assert.equal(await run(() => document.querySelectorAll('nav a[href="/purchases"],nav a[href="/suppliers"],nav a[href="/purchase-costs"]').length), 0)
      for (const route of ['/suppliers', '/purchases', detailRoute, '/purchase-costs']) {
        await go(route)
        await shown('.alert-warning', 'No tienes permiso')
      }
      for (const [path, method] of [['/api/suppliers', 'GET'], [purchasePath, 'GET'], [receiptPath, 'POST'], ['/api/purchases', 'POST']]) {
        assert.equal((await request(path, method)).status, 403)
      }
      await logout()
    }
    await go(detailRoute)
    await heading('Iniciar sesión')
    assert.equal((await request(purchasePath)).status, 401)
    console.log('OK permisos, diseño responsive, carga y desplazamiento interno')
  },
})
