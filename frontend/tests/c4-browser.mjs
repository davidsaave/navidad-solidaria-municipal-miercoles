import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { browserSuite } from './browser-harness.mjs'

const tag = 'C4-' + randomBytes(5).toString('hex')
const email = (index) => tag.toLowerCase() + '-' + index + '@example.test'
const point = tag + ' Punto'
const mainToy = tag + ' Pelota'
const guardianRut = '12.345.678-5'
const thirdRut = '11.111.111-1'
const expiredFixtureCode = '123456'
const layout = "nav[aria-label='Navegación principal'] a"

await browserSuite({
  suite: 'c4',
  email,
  fixture: (phase) => `
$tag = '${tag}';
$emails = json_decode('${JSON.stringify([0, 1, 2, 3].map(email))}', true);
$connection->transaction(function () use ($connection, $tag, $emails) {
    if ('${phase}' === 'setup') {
        if ($connection->table('users')->whereIn('email', $emails)->exists()
            || $connection->table('sectors')->where('code', $tag)->exists()
            || $connection->table('delivery_points')->where('code', $tag)->exists()
            || $connection->table('guardians')->where('first_name', $tag)->exists()
            || $connection->table('toy_categories')->where('name', $tag)->exists()
            || $connection->table('toys')->whereIn('sku', [$tag.'-A', $tag.'-B', $tag.'-C'])->exists()) {
            throw new RuntimeException('Identificadores de prueba ya ocupados.');
        }
        $users = [];
        foreach (App\\Support\\RoleNames::ALL as $i => $role) {
            $actual = Spatie\\Permission\\Models\\Role::findByName($role, 'web')->permissions->pluck('name')->all();
            $expected = App\\Support\\PermissionCatalog::ROLE_PERMISSIONS[$role];
            if (array_diff($expected, $actual) || array_diff($actual, $expected)) throw new RuntimeException('Matriz local distinta.');
            $users[] = App\\Models\\User::factory()->create([
                'name' => $role.' C4 de prueba', 'email' => $emails[$i],
                'password' => getenv('BROWSER_TEST_PASSWORD'), 'is_active' => true,
            ])->assignRole($role);
        }
        $actor = $users[0];
        $year = collect(range(9700, 9799))->diff($connection->table('campaigns')->pluck('year'))->firstOrFail();
        $campaign = App\\Models\\Campaign::query()->create(['name' => $tag.' Campaña', 'year' => $year, 'starts_on' => '2026-12-01', 'created_by' => $actor->id]);
        $sector = App\\Models\\Sector::query()->create(['code' => $tag, 'name' => $tag.' Sector']);
        $point = App\\Models\\DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => $tag, 'name' => $tag.' Punto']);
        $category = App\\Models\\ToyCategory::query()->create(['name' => $tag]);
        $toys = [];
        foreach ([['A','Pelota',3,5,8], ['B','Sin stock',0,5,8], ['C','Otra edad',1,8,10]] as [$sku,$name,$stock,$min,$max]) {
            $toy = App\\Models\\Toy::query()->create(['toy_category_id' => $category->id, 'sku' => $tag.'-'.$sku,
                'name' => $tag.' '.$name, 'recommended_age_min' => $min, 'recommended_age_max' => $max]);
            App\\Models\\InventoryBalance::query()->create(['toy_id' => $toy->id, 'delivery_point_id' => $point->id,
                'on_hand_quantity' => $stock, 'reserved_quantity' => 0]);
            $toys[] = $toy;
        }
        $guardian = app(App\\Services\\GuardianRegistrationService::class)->create($actor, [
            'first_name' => $tag, 'last_name' => 'Apoderado', 'rut' => '${guardianRut}',
        ]);
        for ($i = 1; $i <= 3; $i++) {
            $child = App\\Models\\Child::query()->create(['first_name' => $tag, 'last_name' => 'Caso '.$i,
                'birth_date' => '2020-01-01', 'sector_id' => $sector->id, 'status' => 'active',
                'duplicate_review_status' => 'no_aplica', 'created_by' => $actor->id]);
            app(App\\Services\\ChildGuardianService::class)->link($actor, $child, $guardian, [
                'relationship' => 'apoderado', 'authorized_to_collect' => true,
            ]);
            $registration = App\\Models\\CampaignRegistration::query()->create([
                'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id,
                'sequence_number' => $i, 'code' => sprintf('NAV-%04d-%06d', $year, $i),
                'status' => 'registrado', 'registered_at' => now(), 'created_by' => $actor->id,
            ]);
            if ($i > 1) app(App\\Services\\InventoryService::class)->reserve($actor, $registration, $toys[0]);
            if ($i === 2) {
                $issued = app(App\\Services\\DeliveryAuthorizationService::class)
                    ->issueCode($actor, $registration, $guardian, $tag.' Vencido', '${thirdRut}');
                $connection->table('delivery_authorizations')->where('id', $issued['authorization']->id)->update([
                    'expires_at' => '2000-01-01T00:00:00+00:00',
                    'code_hmac' => hash_hmac('sha256', 'delivery-code:${expiredFixtureCode}', config('services.delivery_authorization_hmac_key')),
                ]);
            }
        }
        return;
    }
    $users = $connection->table('users')->whereIn('email', $emails)->pluck('id');
    $campaigns = $connection->table('campaigns')->where('name', $tag.' Campaña')->whereIn('created_by', $users)->pluck('id');
    $points = $connection->table('delivery_points')->where('code', $tag)->pluck('id');
    $r = $connection->table('campaign_registrations')->whereIn('campaign_id', $campaigns)->whereIn('delivery_point_id', $points)->whereIn('created_by', $users);
    $registrations = $r->pluck('id');
    $children = $r->pluck('child_id');
    $toys = $connection->table('toys')->whereIn('sku', [$tag.'-A', $tag.'-B', $tag.'-C'])->pluck('id');
    $assignments = $connection->table('toy_assignments')->whereIn('campaign_registration_id', $registrations)->pluck('id');
    $deliveries = $connection->table('deliveries')->whereIn('campaign_registration_id', $registrations)->pluck('id');
    $connection->table('delivery_evidence')->whereIn('delivery_id', $deliveries)->delete();
    $connection->table('delivery_receipts')->whereIn('delivery_id', $deliveries)->delete();
    $connection->table('inventory_movements')->whereIn('toy_assignment_id', $assignments)->delete();
    $connection->table('delivery_items')->whereIn('delivery_id', $deliveries)->delete();
    $connection->table('deliveries')->whereIn('id', $deliveries)->delete();
    $connection->table('delivery_authorizations')->whereIn('campaign_registration_id', $registrations)->delete();
    $connection->table('toy_assignments')->whereIn('id', $assignments)->delete();
    $connection->table('inventory_balances')->whereIn('delivery_point_id', $points)->whereIn('toy_id', $toys)->delete();
    $r->delete();
    $connection->table('child_guardians')->whereIn('child_id', $children)->whereIn('created_by', $users)->delete();
    $connection->table('children')->whereIn('id', $children)->whereIn('created_by', $users)->delete();
    $connection->table('guardians')->where('first_name', $tag)->where('last_name', 'Apoderado')->delete();
    $connection->table('campaigns')->whereIn('id', $campaigns)->delete();
    $connection->table('toys')->whereIn('id', $toys)->delete();
    $connection->table('toy_categories')->where('name', $tag)->delete();
    $connection->table('delivery_points')->whereIn('id', $points)->delete();
    $connection->table('sectors')->where('code', $tag)->delete();
    $connection->table('activity_logs')->whereIn('actor_user_id', $users)->delete();
    App\\Models\\User::query()->whereIn('id', $users)->get()->each->delete();
});`,
  async scenario({ run, shown, fill, click, rowClick, select, go, screenshot, viewport, login, logout, until, requests, responses, cdp, api, profile }) {
    const heading = (s) => shown('h1', s)
    const alert = (s) => shown('[role=alert]', s)
    const notice = (s) => shown('[role=status]', s)
    const nav = async (name, title = name) => { await click(name, layout); await heading(title) }
    const enter = async (selector, value) => {
      await until(() => run((s) => {
        const field = document.querySelector(s)
        return field && !field.matches(':disabled')
      }, selector), 'Campo no disponible: ' + selector)
      await fill(selector, value)
    }
    const fits = async () => assert(await run(() => document.documentElement.scrollWidth <= innerWidth), 'Desbordamiento horizontal')
    const scroll = (selector) => run((s) => document.querySelector(s).scrollIntoView({ block: 'center', behavior: 'instant' }), selector)
    const confirm = async (press) => {
      const pending = press()
      await until(() => cdp('Page.handleJavaScriptDialog', { accept: true }).then(() => true, () => false), 'Faltó la confirmación')
      await pending
    }
    const request = (path, method = 'GET', payload = null) => run(async (url, verb, body) => {
      const csrf = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1]
      const response = await fetch(url, {
        method: verb, credentials: 'include', body: body === null ? undefined : JSON.stringify(body),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}) },
      })
      return {
        status: response.status,
        mime: response.headers.get('content-type'),
        private: response.headers.get('cache-control')?.includes('private'),
        data: response.headers.get('content-type')?.includes('json') ? await response.json() : null,
      }
    }, api + path, method, payload)
    const root = (registration) => '/api/campaign-registrations/' + registration.id
    const history = async (registration) => {
      await go('/delivery-history')
      await heading('Historial de entregas')
      await enter('#delivery-history-search', registration.code)
      await shown('tr', registration.code)
    }
    const lookup = async (registration, rut) => {
      await nav('Entregas')
      await enter('#delivery-code', registration.code)
      if (rut) await enter('#delivery-lookup-rut', rut)
      await click('Consultar inscripción')
    }
    const png = join(profile, 'evidencia-c4.png')
    await writeFile(png, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/bV8AAAAASUVORK5CYII=', 'base64'))
    const attach = async (selector) => {
      await until(() => run((s) => Boolean(document.querySelector(s)), selector), 'Campo de evidencia no disponible')
      const { root } = await cdp('DOM.getDocument')
      const { nodeId } = await cdp('DOM.querySelector', { nodeId: root.nodeId, selector })
      assert(nodeId)
      await cdp('DOM.setFileInputFiles', { nodeId, files: [png] })
    }

    await viewport(1440, 1000)
    await go('/deliveries')
    await heading('Iniciar sesión')
    assert.equal((await request('/api/deliveries')).status, 401)
    await login(0)
    await cdp('Network.emulateNetworkConditions', { offline: false, latency: 400, downloadThroughput: -1, uploadThroughput: -1 })
    const admin = (await request('/api/me')).data.data.id
    const list = (await request('/api/campaign-registrations?search=' + tag)).data.data
      .sort((a, b) => a.code.localeCompare(b.code))
    assert.equal(list.length, 3)
    const [first, second, third] = list
    const guardian = first.child.guardians[0].id
    const stock = async (physical, reserved) => {
      const rows = (await request('/api/inventory/balances?delivery_point_id=' + first.delivery_point.id)).data.data
      const balance = rows.find((row) => row.toy.name === mainToy)
      assert.deepEqual([balance.on_hand_quantity, balance.reserved_quantity, balance.available_quantity], [physical, reserved, physical - reserved])
    }
    await nav('Asignaciones', 'Asignación de juguetes')
    await notice('Cargando…')
    await cdp('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 })
    await enter('#preparation-search', first.code)
    await shown('tr', first.code)
    await rowClick(first.code, 'Seleccionar')
    await shown('h2', point)
    await shown('tr', mainToy)
    assert.equal((await request(root(first) + '/assignment-options')).data.total, 1)
    const zero = (await request('/api/toys?search=' + encodeURIComponent(tag + '-B'))).data.data[0]
    const selectedToy = (await request(root(first) + '/assignment-options')).data.data[0].toy
    const assignment = { toy_id: selectedToy.id, delivery_point_id: first.delivery_point.id }
    assert.equal((await request(root(first) + '/assignments', 'POST', { ...assignment, delivery_point_id: 1 + first.delivery_point.id })).status, 422)
    assert.equal((await request(root(first) + '/assignments', 'POST', { ...assignment, toy_id: zero.id })).status, 422)
    await confirm(() => click('Reservar unidad'))
    await notice('Juguete asignado')
    await shown('tr', 'reservado')
    await stock(3, 3)
    assert.equal((await request(root(first) + '/assignments', 'POST', assignment)).status, 422)
    await click('Liberar reserva')
    await enter('#release-reason', 'Prueba de liberación')
    await click('Confirmar liberación')
    await notice('Reserva liberada')
    await shown('tr', 'cancelado')
    await stock(3, 2)
    await confirm(() => click('Reservar unidad'))
    await notice('Juguete asignado')
    await fits()
    await screenshot('escritorio-asignacion')
    console.log('OK asignación: edad, punto, stock, duplicado, reserva y liberación')

    await nav('Entregas')
    await enter('#pending-search', first.code)
    await shown('tr', first.code)
    await rowClick(first.code, 'Registrar')
    await select('#delivery-recipient', 'Apoderado')
    await enter('#delivery-recipient-rut', thirdRut)
    await confirm(() => click('Confirmar entrega'))
    await alert('no coincide')
    await enter('#delivery-recipient-rut', guardianRut)
    await confirm(() => click('Confirmar entrega'))
    await notice('Entrega registrada')
    const firstDelivery = (await request('/api/deliveries?search=' + first.code)).data.data[0]
    assert.equal(firstDelivery.delivered_by, admin)
    assert(Number.isFinite(Date.parse(firstDelivery.delivered_at)))
    assert.equal((await request(root(first) + '/deliveries', 'POST', {
      recipient_type: 'apoderado', recipient_id: guardian, recipient_rut: guardianRut,
    })).status, 422)
    await stock(2, 2)
    await click('Ver comprobante', 'a')
    await heading('Comprobante de entrega')
    const firstReceipt = (await request('/api/deliveries/' + firstDelivery.id + '/receipt')).data.data
    assert.match(firstReceipt.receipt_uuid, /^[a-f0-9-]{36}$/)
    assert.equal(firstReceipt.signature_mime_type, null)
    assert.equal((await request('/api/deliveries/' + firstDelivery.id + '/receipt/signature')).status, 404)
    await shown('dd', firstReceipt.receipt_uuid)
    await fits()
    await screenshot('escritorio-comprobante')
    await history(first)
    await rowClick(first.code, 'Gestionar')
    await attach('#delivery-photo')
    await click('Subir fotografía')
    await notice('Fotografía guardada')
    const photoId = (await request('/api/deliveries/' + firstDelivery.id + '/evidence')).data.data[0].id
    const photoPath = '/api/delivery-evidence/' + photoId + '/download'
    const photo = await request(photoPath)
    assert.equal(photo.status, 200)
    assert.equal(photo.mime, 'image/png')
    assert(photo.private)
    const voidRoot = '/api/deliveries/' + firstDelivery.id
    const reason = 'Rectificación ficticia'
    assert(await run(() => document.querySelector('#void-reason').validity.valueMissing))
    await enter('#void-operator', String(admin))
    await enter('#approval-reason', reason)
    await click('Emitir aprobación')
    await alert('otro usuario')
    await logout()
    assert.equal((await request(photoPath)).status, 401)
    await login(1)
    await history(first)
    await rowClick(first.code, 'Gestionar')
    await enter('#approval-reason', reason)
    await click('Emitir aprobación')
    await notice('Aprobación emitida')
    const approval = await run(() => document.querySelector('#issued-approval').value)
    assert(approval.length > 40, 'Faltó aprobación privada')
    await click('Ocultar aprobación')
    await logout()
    await login(0)
    await history(first)
    await rowClick(first.code, 'Gestionar')
    await enter('#void-reason', reason)
    await enter('#void-token', approval)
    await confirm(() => click('Confirmar anulación'))
    await notice('Entrega anulada')
    await shown('tr', 'Anulada')
    await stock(3, 3)
    assert.equal((await request(voidRoot + '/void', 'POST', { reason, approval })).status, 422)
    await click('Comprobante', 'a')
    await notice('Entrega anulada')
    await shown('dd', firstReceipt.receipt_uuid)
    await screenshot('escritorio-anulada')
    for (const [event, subject] of [['delivery.void_approval_issued', firstDelivery.id], ['delivery.voided', firstDelivery.id], ['delivery.photo_downloaded', photoId]]) {
      const audit = await request('/api/audit-logs?per_page=100&event=' + event)
      assert.equal(audit.status, 200)
      assert(audit.data.data.some((entry) => entry.event === event && entry.subject_id === subject))
    }
    console.log('OK apoderado, comprobante privado, fotografía y anulación por dos usuarios')

    await nav('Autorizaciones', 'Autorizaciones de terceros')
    await enter('#preparation-search', second.code)
    await shown('tr', second.code)
    await rowClick(second.code, 'Seleccionar')
    const authPath = root(second) + '/delivery-authorizations'
    await shown('h2', second.code)
    const expiredList = await request(authPath)
    assert.equal(expiredList.status, 200)
    const expired = expiredList.data.data.find((entry) => entry.authorized_person_name === tag + ' Vencido')
    assert(expired, 'Falta la autorización vencida de prueba')
    assert.equal(expired.expired, true, 'Fecha de vencimiento devuelta: ' + expired.expires_at)
    assert.equal(expired.revoked_at, null)
    await shown('tr', 'Vencida')
    const thirdPayload = (id, code) => ({ recipient_type: 'tercero_autorizado', recipient_id: id, recipient_rut: thirdRut, code })
    const attempt = (id, code) => request(root(second) + '/deliveries', 'POST', thirdPayload(id, code))
    assert.equal((await attempt(expired.id, expiredFixtureCode)).status, 422)
    const issue = async (name) => {
      await select('#authorization-guardian', 'Apoderado')
      await enter('#authorized-name', name)
      await enter('#authorized-rut', thirdRut)
      await click('Registrar autorización')
      await notice('Autorización registrada')
      const code = await until(() => run(() => document.querySelector('.alert-warning strong')?.textContent), 'Faltó el código de seis dígitos')
      assert(/^\d{6}$/.test(code), 'El código no tiene seis dígitos')
      await click('Ocultar código')
      const records = (await request(authPath)).data.data
      assert(records.every((item) => !('code' in item) && !('code_hmac' in item) && !('authorized_person_rut_hmac' in item)))
      const record = records.find((item) => item.authorized_person_name === name)
      if (name.endsWith('Revocable')) {
        const [id] = [...requests].findLast(([, entry]) => entry.method === 'POST' && entry.url.endsWith(authPath))
        const { body } = await cdp('Network.getResponseBody', { requestId: id })
        const issuedExpiry = JSON.parse(body).data.authorization.expires_at
        const shiftMinutes = (Date.parse(record.expires_at) - Date.parse(issuedExpiry)) / 60000
        assert.equal(shiftMinutes, 0, 'El vencimiento persistido debe coincidir con el anunciado')
        console.log('Diferencia entre vencimiento emitido y persistido (minutos): ' + shiftMinutes)
      }
      return { code, id: record.id }
    }
    const revoked = await issue(tag + ' Revocable')
    await shown('tr', tag + ' Revocable')
    await confirm(() => rowClick(tag + ' Revocable', 'Revocar'))
    await notice('Autorización revocada')
    assert.equal((await attempt(revoked.id, revoked.code)).status, 422)
    const locked = await issue(tag + ' Bloqueable')
    for (let i = 0; i < 5; i++) {
      const denied = await attempt(locked.id, '000000')
      assert.equal(denied.status, 422)
      assert(!JSON.stringify(denied.data).includes(locked.code), 'La respuesta expuso el código')
    }
    assert((await request(authPath)).data.data.find((entry) => entry.id === locked.id).locked_at)
    assert.equal((await attempt(locked.id, locked.code)).status, 422)
    const active = await issue(tag + ' Tercero')
    await logout()
    await login(3)
    assert.equal(await run(() => document.querySelectorAll('nav a[href="/toy-assignments"],nav a[href="/delivery-authorizations"]').length), 0)
    assert.equal((await request('/api/deliveries/pending')).status, 403)
    assert.equal((await request(authPath)).status, 403)
    assert.equal((await request(photoPath)).status, 404)
    assert.equal((await request('/api/deliveries/lookup', 'POST', { code: second.code, recipient_rut: '22.222.222-2' })).status, 404)
    await viewport(390, 844, true)
    await lookup(second, guardianRut)
    await shown('h2', 'Registrar entrega')
    assert.equal(await run(() => [...document.querySelector('#delivery-recipient').options].some((option) => option.value.startsWith('tercero_'))), false)
    await enter('#delivery-lookup-rut', thirdRut)
    await click('Consultar inscripción')
    await select('#delivery-recipient', 'Tercero autorizado')
    await enter('#delivery-third-code', '000000')
    await confirm(() => click('Confirmar entrega'))
    await alert('autorizacion no es valida')
    await enter('#delivery-third-code', active.code)
    await attach('#delivery-signature')
    await confirm(() => click('Confirmar entrega'))
    await notice('Entrega registrada')
    assert.equal((await attempt(active.id, active.code)).status, 422)
    await click('Ver comprobante', 'a')
    await heading('Comprobante de entrega')
    await shown('button', 'Descargar firma')
    const beforeDownload = responses.length
    await click('Descargar firma')
    await until(() => responses.slice(beforeDownload).some((entry) => entry.method === 'GET'
      && entry.url.endsWith('/receipt/signature') && entry.status === 200), 'La descarga de firma desde React no respondió')
    await fits()
    await screenshot('movil-comprobante')
    await history(second)
    await enter('#delivery-history-search', '')
    await shown('tr', second.code)
    const own = (await request('/api/deliveries')).data
    assert.equal(own.total, 1)
    const sig = await request('/api/deliveries/' + own.data[0].id + '/receipt/signature')
    assert.equal(sig.status, 200)
    assert(sig.private)
    await fits()
    await screenshot('movil-historial')
    await logout()

    await login(2)
    const consumed = (await request(authPath)).data.data.find((entry) => entry.id === active.id)
    assert(consumed?.consumed_at)
    await viewport(390, 844, true)
    await nav('Autorizaciones', 'Autorizaciones de terceros')
    await enter('#preparation-search', third.code)
    await shown('tr', third.code)
    await rowClick(third.code, 'Seleccionar')
    await select('#authorization-method', 'Presencial')
    await select('#authorization-guardian', 'Apoderado')
    await enter('#authorized-name', tag + ' Presencial')
    await enter('#authorized-rut', thirdRut)
    assert(await run(() => document.querySelector('#authorization-document').validity.valueMissing))
    await enter('#authorization-document', 'ACTA-' + tag)
    await click('Registrar autorización')
    await notice('Autorización registrada')
    await shown('tr', 'ACTA-' + tag)
    await fits()
    await scroll('#authorization-method')
    await screenshot('movil-autorizacion')
    await lookup(third)
    await select('#delivery-recipient', 'Presencial')
    await fits()
    await scroll('#delivery-recipient')
    await screenshot('movil-entrega')
    await enter('#delivery-recipient-rut', thirdRut)
    await confirm(() => click('Confirmar entrega'))
    await notice('Entrega registrada')
    const managed = (await request('/api/deliveries')).data
    assert.equal(managed.total, 1)
    assert.equal((await request('/api/deliveries/' + managed.data[0].id + '/receipt')).status, 404)
    assert.equal((await request(voidRoot + '/void-approval', 'POST', { reason, operator_id: admin })).status, 403)
    await logout()
    console.log('OK terceros: código vencido, revocado, bloqueo, uso, presencial y permisos en móvil')
  },
})
