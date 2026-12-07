import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { browserSuite } from './browser-harness.mjs'

const tag = 'C5-' + randomBytes(5).toString('hex')
const email = (index) => `${tag.toLowerCase()}-${index}@example.test`

await browserSuite({
  suite: 'c5',
  email,
  fixture: (phase) => `
$tag = '${tag}';
$emails = ['${email(0)}', '${email(1)}', '${email(2)}', '${email(3)}'];
$connection->transaction(function () use ($connection, $tag, $emails) {
    if ('${phase}' === 'setup') {
        if ($connection->table('users')->whereIn('email', $emails)->exists()
            || $connection->table('sectors')->where('code', $tag)->exists()
            || $connection->table('delivery_points')->where('code', $tag)->exists()
            || $connection->table('campaigns')->whereIn('name', [$tag, $tag.' Vacía'])->exists()
            || $connection->table('toy_categories')->where('name', $tag)->exists()
            || $connection->table('toys')->whereIn('sku', [$tag, $tag.'-OUT'])->exists()
            || $connection->table('suppliers')->where('legal_name', $tag)->exists()) {
            throw new RuntimeException('Identificadores sintéticos ocupados.');
        }
        foreach (App\\Support\\RoleNames::ALL as $index => $role) {
            $users[] = App\\Models\\User::factory()->create([
                'name' => $tag.' '.$role, 'email' => $emails[$index],
                'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
            ])->assignRole($role);
        }
        $actor = $users[0];
        [$year, $emptyYear] = collect(range(9600, 9699))->diff($connection->table('campaigns')->pluck('year'))->values()->all();
        $campaign = App\\Models\\Campaign::query()->create([
            'name' => $tag, 'year' => $year, 'created_by' => $actor->id, 'starts_on' => '2026-12-01',
        ]);
        App\\Models\\Campaign::query()->create(['name' => $tag.' Vacía', 'year' => $emptyYear, 'created_by' => $actor->id]);
        $sector = App\\Models\\Sector::query()->create(['code' => $tag, 'name' => $tag.' Sector']);
        $point = App\\Models\\DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => $tag, 'name' => $tag.' Punto']);
        $category = App\\Models\\ToyCategory::query()->create(['name' => $tag]);
        $toy = App\\Models\\Toy::query()->create(['toy_category_id' => $category->id, 'sku' => $tag, 'name' => $tag.' Juguete']);
        $emptyToy = App\\Models\\Toy::query()->create(['toy_category_id' => $category->id, 'sku' => $tag.'-OUT', 'name' => $tag.' Agotado']);
        $inventory = app(App\\Services\\InventoryService::class);
        $inventory->adjust($actor, $toy->id, $point->id, 2, $tag);
        $inventory->setMinimum($actor, $toy->id, $point->id, 1);
        $inventory->setMinimum($actor, $emptyToy->id, $point->id, 1);
        $supplier = App\\Models\\Supplier::query()->create(['legal_name' => $tag]);
        $buy = app(App\\Services\\PurchaseManagementService::class);
        $purchase = $buy->save($actor, null, ['campaign_id' => $campaign->id, 'supplier_id' => $supplier->id, 'items' => [
            ['toy_id' => $toy->id, 'ordered_quantity' => 3, 'unit_price_clp' => 16, 'price_basis' => 'gross'],
        ]]);
        $buy->transition($actor, $purchase, App\\Enums\\PurchaseStatus::Ordered);
        $buy->receive($actor, $purchase, ['delivery_point_id' => $point->id, 'document_reference' => $tag, 'items' => [
            ['purchase_item_id' => $purchase->items()->sole()->id, 'quantity' => 1],
        ]]);
        $guardians = app(App\\Services\\GuardianRegistrationService::class);
        $guardian = $guardians->create($actor, ['first_name' => $tag, 'last_name' => 'APODERADO-FICTICIO-C5', 'rut' => '11.111.111-1']);
        $deliver = app(App\\Services\\DeliveryService::class);
        foreach (range(1, 27) as $i) {
            $child = App\\Models\\Child::query()->create([
                'first_name' => 'MENOR-FICTICIO-C5', 'last_name' => $tag, 'birth_date' => '2020-01-01',
                'sector_id' => $sector->id, 'status' => 'active', 'duplicate_review_status' => 'no_aplica', 'created_by' => $actor->id,
            ]);
            $registration = App\\Models\\CampaignRegistration::query()->create([
                'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id,
                'sequence_number' => $i, 'code' => sprintf('NAV-%d-%06d', $year, $i),
                'status' => 'registrado', 'registered_at' => now(), 'created_by' => $actor->id,
            ]);
            if ($i > 2) continue;
            app(App\\Services\\ChildGuardianService::class)->link($actor, $child, $guardian, [
                'relationship' => 'apoderado', 'authorized_to_collect' => true,
            ]);
            $inventory->reserve($actor, $registration, $toy);
            $delivery = $deliver->deliver($actor, $registration, $guardian)->delivery;
            if ($i === 2) $deliver->void($actor, $users[1], $delivery, $tag);
        }
        return;
    }
    $users = $connection->table('users')->whereIn('email', $emails)->pluck('id');
    $campaigns = $connection->table('campaigns')->whereIn('name', [$tag, $tag.' Vacía'])->whereIn('created_by', $users)->pluck('id');
    $children = $connection->table('children')->where('last_name', $tag)->whereIn('created_by', $users)->pluck('id');
    $points = $connection->table('delivery_points')->where('code', $tag)->pluck('id');
    $registrations = $connection->table('campaign_registrations')->whereIn('campaign_id', $campaigns)
        ->whereIn('child_id', $children)->whereIn('delivery_point_id', $points)->whereIn('created_by', $users);
    $registrationIds = $registrations->pluck('id');
    $deliveries = $connection->table('deliveries')->whereIn('campaign_registration_id', $registrationIds)->pluck('id');
    $toys = $connection->table('toys')->whereIn('sku', [$tag, $tag.'-OUT'])->pluck('id');
    $suppliers = $connection->table('suppliers')->where('legal_name', $tag)->pluck('id');
    $purchases = $connection->table('purchases')->whereIn('campaign_id', $campaigns)->whereIn('supplier_id', $suppliers)
        ->whereIn('created_by', $users)->pluck('id');
    $receipts = $connection->table('purchase_receipts')->whereIn('purchase_id', $purchases)->whereIn('delivery_point_id', $points)->pluck('id');
    $balances = $connection->table('inventory_balances')->whereIn('delivery_point_id', $points)->whereIn('toy_id', $toys)->pluck('id');
    $connection->table('inventory_movements')->whereIn('inventory_balance_id', $balances)->whereIn('created_by', $users)->delete();
    $connection->table('delivery_receipts')->whereIn('delivery_id', $deliveries)->delete();
    $connection->table('delivery_items')->whereIn('delivery_id', $deliveries)->delete();
    $connection->table('deliveries')->whereIn('id', $deliveries)->delete();
    $connection->table('toy_assignments')->whereIn('campaign_registration_id', $registrationIds)->delete();
    $connection->table('inventory_balances')->whereIn('id', $balances)->delete();
    $connection->table('purchase_receipt_items')->whereIn('purchase_receipt_id', $receipts)->delete();
    $connection->table('purchase_receipts')->whereIn('id', $receipts)->delete();
    $connection->table('purchase_items')->whereIn('purchase_id', $purchases)->delete();
    $connection->table('purchases')->whereIn('id', $purchases)->delete();
    $registrations->delete();
    $connection->table('child_guardians')->whereIn('child_id', $children)->whereIn('created_by', $users)->delete();
    $connection->table('guardians')->where('first_name', $tag)->where('last_name', 'APODERADO-FICTICIO-C5')->delete();
    $connection->table('children')->whereIn('id', $children)->delete();
    $connection->table('campaigns')->whereIn('id', $campaigns)->delete();
    $connection->table('delivery_points')->whereIn('id', $points)->delete();
    $connection->table('sectors')->where('code', $tag)->delete();
    $connection->table('suppliers')->whereIn('id', $suppliers)->delete();
    $connection->table('toys')->whereIn('id', $toys)->delete();
    $connection->table('toy_categories')->where('name', $tag)->delete();
    $connection->table('activity_logs')->whereIn('actor_user_id', $users)->delete();
    App\\Models\\User::query()->whereIn('id', $users)->get()->each->delete();
});`,
  async scenario({ run, shown, click, fill, select, go, viewport, login, logout, until, cdp, profile, screenshot, api }) {
    const nav = "nav[aria-label='Navegación principal'] a"
    const fit = async () => assert(await run(() => document.documentElement.scrollWidth <= innerWidth), 'Desbordamiento horizontal')
    const focus = (selector) => run((selector) => document.querySelector(selector).scrollIntoView({ block: 'start', behavior: 'instant' }), selector)
    const metric = (label, value) => until(() => run((label, value) => [...document.querySelectorAll('dt')].some((item) =>
      item.innerText === label && item.nextElementSibling.innerText === value), label, value), 'Indicador inesperado: ' + label)
    const campaign = () => select('main select', tag + ' ·')
    const status = (path) => run(async (url) => (await fetch(url, { credentials: 'include', headers: { Accept: 'application/json' } })).status, api + path)

    await viewport(1440, 1000)
    await go('/login')
    await login(0)
    await click('Dashboard', nav)
    await shown('h1', 'Dashboard administrativo')
    await campaign()
    for (const [label, value] of [['Niños inscritos', '27'], ['Juguetes asignados', '2'], ['Entregas realizadas', '1'],
      ['Entregas pendientes con reserva', '1'], ['Avance de entregas', '3,7 %'], ['Total de compras', '$48'], ['Costo de recepciones', '$16']]) {
      await metric(label, value)
    }
    await fit()
    await screenshot('c51-escritorio-dashboard')
    await viewport(390, 844, true)
    await fit()
    await focus('main')
    await screenshot('c51-movil-dashboard')
    await viewport(1440, 1000)
    await cdp('Network.emulateNetworkConditions', { offline: false, latency: 350, downloadThroughput: -1, uploadThroughput: -1 })
    await select('main select', tag + ' Vacía')
    await shown('[role=status]', 'Cargando')
    await cdp('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 })
    await metric('Niños inscritos', '0')
    await metric('Avance de entregas', '0 %')

    await click('Estadísticas', nav)
    await shown('h1', 'Estadísticas por campaña')
    await select('main select', tag + ' Vacía')
    await shown('.card-body p', 'Sin datos.')
    await campaign()
    await shown('table', tag + ' Sector')
    for (const [title, values] of [
      ['Inscripciones vigentes por sector', [tag + ' Sector', '27']],
      ['Entregas vigentes por punto', [tag + ' Punto', '1']],
      ['Juguetes asignados por edad', ['6 años', '2']],
      ['Entregas vigentes por fecha UTC', ['1']],
      ['Unidades asignadas por estado', ['reservado', 'entregado']],
      ['Entregas por estado', ['anulada', 'entregada']],
      ['Inventario compartido disponible por punto', [tag + ' Punto', '1']],
    ]) {
      for (const value of values) await shown(`table[aria-label="${title}"] tbody`, value)
    }
    await fit()
    await screenshot('c51-escritorio-estadisticas')

    await viewport(390, 844, true)
    await fit()
    await focus('main')
    await screenshot('c51-movil-estadisticas')
    await click('Reportes', nav)
    await shown('h1', 'Reportes')
    const report = (name) => select('main > section > label select', name)
    const fields = 'main form label select'
    const pick = async (label, option) => {
      const index = await until(async () => {
        const found = await run((selector, label) => [...document.querySelectorAll(selector)].findIndex((item) =>
          item.parentElement.firstChild.textContent.trim() === label), fields, label)
        return found >= 0 ? String(found) : null
      }, 'Filtro ausente: ' + label)
      await run((selector, index) => { document.querySelectorAll(selector)[index].id = 'c51-current-filter' }, fields, index)
      await select('#c51-current-filter', option)
      await run(() => document.getElementById('c51-current-filter').removeAttribute('id'))
    }
    const apply = () => click('Aplicar filtros')
    await pick('Campaña', tag + ' ·')
    await pick('Sector', tag + ' Sector')
    await pick('Punto de entrega', tag + ' Punto')
    await apply()
    await shown('main nav', 'Página 1 de 2')
    await click('Siguiente')
    await shown('main nav', 'Página 2 de 2')
    assert.equal(await run(() => document.querySelectorAll('main tbody tr').length), 2)
    await pick('Estado', 'entregado')
    await click('Aplicar filtros')
    await shown('table', tag + ' Punto')
    assert.equal(await run(() => document.querySelectorAll('main tbody tr').length), 1)
    await fit()
    await focus('main')
    await screenshot('c51-movil-reportes')
    await viewport(1440, 1000)
    await fit()
    await focus('main')
    await screenshot('c51-escritorio-reportes')
    await viewport(390, 844, true)
    assert(!await run(() => document.querySelector('main').innerText.includes('MENOR-FICTICIO-C5')))

    const downloads = join(profile, 'downloads')
    await mkdir(downloads)
    await cdp('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: downloads })
    await click('Exportar CSV')
    const csv = await until(() => readFile(join(downloads, 'registrations.csv'), 'utf8').catch(() => null), 'No se descargó el CSV')
    assert(csv.includes(tag + ' Punto') && !csv.includes('MENOR-FICTICIO-C5'))
    const rows = csv.trim().split(/\r?\n/)
    assert.equal(rows.length, 2)
    assert.equal(rows[0].replace(/^\uFEFF/, '').replaceAll('"', ''), 'ID,Fecha (UTC),Sector,Punto de entrega,Estado')
    assert(rows[1].endsWith(',entregado'))
    await click('Exportar Excel')
    const xlsx = await until(() => readFile(join(downloads, 'registrations.xlsx')).catch(() => null), 'No se descargó el XLSX')
    assert.equal(xlsx.subarray(0, 2).toString(), 'PK')
    if (process.argv[2]) await writeFile(join(process.argv[2], 'c51-inscripciones-ficticias.xlsx'), xlsx)

    await fill('input[type=date]', '2026-12-02')
    await run(() => { document.querySelectorAll('input[type=date]')[1].id = 'c51-date-to' })
    await fill('#c51-date-to', '2026-12-01')
    await apply()
    await shown('[role=alert]', 'La fecha final')
    await focus('[role=alert]')
    await screenshot('c51-movil-error')
    await fill('input[type=date]', '')
    await fill('#c51-date-to', '')
    await pick('Campaña', tag + ' Vacía')
    await apply()
    await shown('main', 'Sin resultados para los filtros aplicados')

    for (const [name, filters, expected] of [
      ['Asignaciones', [['Estado', 'reservado']], tag + ' Juguete'],
      ['Entregas', [['Estado', 'anulada']], 'anulada'],
      ['Inventario actual', [['Punto de entrega', tag + ' Punto'], ['Estado', 'bajo']], tag + ' Juguete'],
      ['Movimientos de inventario', [['Estado', 'reversion entrega']], 'reversion entrega'],
      ['Compras', [['Estado', 'recepcion parcial']], '$48'],
      ['Recepciones', [['Punto de entrega', tag + ' Punto']], '$16'],
      ['Costos por campaña', [['Estado', 'recepcion parcial']], '$48'],
    ]) {
      await report(name)
      if (name !== 'Inventario actual') await pick('Campaña', tag + ' ·')
      for (const [label, value] of filters) await pick(label, value)
      await apply()
      await shown('main tbody', expected)
      await fit()
    }
    console.log('OK cambio de campaña, gráficos, 8 reportes, filtros, paginación, errores y CSV/XLSX')

    await logout()
    await login(1)
    await click('Reportes', nav)
    await shown('h1', 'Reportes')
    assert.equal(await status('/api/reports'), 200)
    for (const actor of [2, 3]) {
      await logout()
      await login(actor)
      assert(!await run((selector) => [...document.querySelectorAll(selector)].some((link) =>
        ['/dashboard', '/statistics', '/reports'].includes(link.getAttribute('href'))), nav))
      await go('/reports')
      await shown('.alert-warning', 'No tienes permiso')
      assert.equal(await status('/api/reports'), 403)
    }
    await logout()
    await go('/reports')
    await shown('h1', 'Iniciar sesión')
    assert.equal(await status('/api/reports'), 401)
    console.log('OK Administrador, Coordinador, Encargado, Entregador y sin sesión')
  },
})
