<?php

use App\Enums\PurchaseStatus;
use App\Models\Campaign;
use App\Models\DeliveryPoint;
use App\Models\Sector;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\AdminUserManager;
use App\Services\CampaignRegistrationService;
use App\Services\ChildGuardianService;
use App\Services\ChildRegistrationService;
use App\Services\DeliveryAuthorizationService;
use App\Services\DeliveryEvidenceService;
use App\Services\DeliveryService;
use App\Services\GuardianRegistrationService;
use App\Services\InstitutionalAdministration;
use App\Services\InstitutionalAuthorization;
use App\Services\InstitutionalConsumptionJournal;
use App\Services\InventoryService;
use App\Services\PurchaseManagementService;
use App\Services\SupplierRegistrationService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function insist(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function fixtureRut(int $body): string
{
    $sum = 0;
    foreach (str_split(strrev((string) $body)) as $index => $digit) {
        $sum += (int) $digit * (2 + $index % 6);
    }
    $digit = (11 - $sum % 11) % 11;

    return $body.'-'.($digit === 10 ? 'K' : $digit);
}

function fixtureJson(mixed $data): string
{
    return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function utc($date): string
{
    return $date->format('Y-m-d\TH:i:s\Z');
}

function fixtureSummary($db): array
{
    $counts = [];
    foreach (['users', 'campaigns', 'sectors', 'delivery_points', 'children', 'guardians', 'toy_categories', 'toys', 'suppliers',
        'purchases', 'campaign_registrations', 'toy_assignments', 'deliveries', 'delivery_receipts', 'delivery_authorizations',
        'user_activation_approvals', 'activity_logs'] as $table) {
        $counts[$table] = $db->table($table)->count();
    }
    $counts['delivered'] = $db->table('deliveries')->where('status', 'entregada')->count();
    $counts['voided'] = $db->table('deliveries')->where('status', 'anulada')->count();
    $counts['received'] = (int) $db->table('purchase_receipt_items')->sum('quantity');
    $counts['stock'] = (int) $db->table('inventory_balances')->sum('on_hand_quantity');
    $counts['reserved'] = (int) $db->table('inventory_balances')->sum('reserved_quantity');
    $counts['available'] = $counts['stock'] - $counts['reserved'];
    $counts['out_of_stock'] = $db->table('inventory_balances')->where('on_hand_quantity', 0)->count();
    $counts['low_stock'] = $db->table('inventory_balances')->whereRaw('on_hand_quantity - reserved_quantity BETWEEN 1 AND minimum_quantity')->count();
    $counts['partial_purchases'] = $db->table('purchases')->where('status', 'recepcion_parcial')->count();
    $counts['audit_recovery'] = $db->table('institutional_admin_authorizations')->count();
    return $counts;
}

try {
    $root = realpath((string) getenv('D5_ROOT'));
    $base = $root ? realpath($root.'/backend') : false;
    insist($root && $base && realpath(getcwd()) === $base && ! is_file("$base/.env")
        && ! is_file("$base/.env.local") && ! is_file("$root/unused-config.php"), 'Raíz o archivos de entorno incompatibles.');
    require $base.'/vendor/autoload.php';
    $app = require $base.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $db = DB::connection();
    insist(! $app->configurationIsCached()
        && [$db->getDriverName(), $db->getConfig('host'), (string) $db->getConfig('port'), $db->getDatabaseName(), $db->getConfig('username'), $db->getConfig('url') ?: '']
            === ['pgsql', '127.0.0.1', '56455', 'navidad_solidaria_demo', 'navidad_d5_local', ''], 'Conexión efectiva fuera de D5.');
    $id = $db->selectOne("select host(inet_server_addr()) as host, inet_server_port() as port, current_database() as db, session_user as session_actor, current_user as actor,
        current_setting('data_directory') as path, current_setting('listen_addresses') as listen,
        (select system_identifier::text from pg_control_system()) as cluster, current_setting('server_version_num')::int/10000 as major");
    insist($id->host === '127.0.0.1' && (int) $id->port === 56455 && $id->db === 'navidad_solidaria_demo'
        && $id->actor === 'navidad_d5_local' && $id->session_actor === $id->actor && $id->listen === '127.0.0.1'
        && $id->cluster === trim(file_get_contents("$root/cluster.id")) && (int) $id->major === 17
        && realpath($id->path) === realpath("$root/data"), 'Identidad del clúster incorrecta.');
    $mode = $argv[1] ?? '';
    $tables = fn () => (int) $db->scalar("select count(*) from pg_tables where schemaname='public'");
    $names = array_map(fn ($file) => basename($file, '.php'), glob($base.'/database/migrations/*.php'));
    $version = count($names);
    $expected = [28 => 41, 29 => 42, 31 => 42, 33 => 43][$version] ?? null;
    insist($expected !== null && ($version !== 29 || end($names) === '2026_11_26_000001_create_registration_rejection_requests'), 'Cantidad inesperada de migraciones.');
    insist($mode !== 'legacy-schema' || $version === 28, 'El respaldo original de D5 requiere el esquema de 28 migraciones.');
    insist($mode !== 'e2-schema' || $version === 33, 'E1.3.1 requiere 33 migraciones.');
    if ($mode === 'initialize') {
        insist($tables() === 0, 'La inicialización requiere una base vacía.');
        insist($kernel->call('migrate', ['--no-interaction' => true]) === 0, 'Fallaron las migraciones.');
    }
    insist($tables() === $expected && $db->table('migrations')->orderBy('id')->pluck('migration')->all() === $names, 'Inventario D5 divergente.');
    if ($version === 31) {
        insist(array_slice($names, -2) === [
            '2026_11_29_000001_allow_central_inventory_and_uncategorized_toys',
            '2026_11_29_000002_assign_deliverers_to_delivery_points',
        ], 'Migraciones E1 inesperadas.');
    }
    if ($version === 33) {
        insist(array_slice($names, -2) === [
            '2026_11_29_000003_support_user_retirement_and_optional_activation_reference',
            '2026_11_29_000004_create_delivery_schedules',
        ], 'Migraciones E1.3 inesperadas.');
    }
    if (in_array($mode, ['schema', 'legacy-schema', 'e2-schema'], true)) {
        echo "D5: {$expected} tablas y {$version} migraciones verificadas.\n";
        exit;
    }
    if ($mode === 'verify' || $mode === 'snapshot') {
        $summary = fixtureSummary($db);
        if ($mode === 'verify') {
            foreach (['users'=>8,'campaigns'=>2,'sectors'=>4,'delivery_points'=>6,'children'=>100,'guardians'=>80,'toy_categories'=>6,
                'toys'=>20,'suppliers'=>4,'purchases'=>6,'campaign_registrations'=>100,'toy_assignments'=>70,'delivered'=>40,
                'voided'=>1,'received'=>150,'stock'=>110,'reserved'=>30,'available'=>80,'user_activation_approvals'=>8,'audit_recovery'=>1] as $key=>$expected) {
                insist($summary[$key] === $expected, "Cantidad D5 inesperada: $key.");
            }
            insist($summary['low_stock'] > 0 && $summary['out_of_stock'] > 0 && $summary['partial_purchases'] > 0, 'Falta un estado de inventario o compra.');
        }
        insist(! $db->table('inventory_balances')->whereRaw('reserved_quantity < 0 or on_hand_quantity < reserved_quantity')->exists(), 'Inventario incoherente.');
        $summary['iva_differences'] = $db->table('purchase_items')->whereRaw('unit_total_clp <> unit_net_price_clp + unit_vat_clp')->count();
        insist($summary['iva_differences'] === 0, 'Montos incoherentes.');
        echo fixtureJson($summary), PHP_EOL;
        exit;
    }
    insist($mode === 'initialize', 'Operación D5 no permitida.');
    app(RolePermissionSeeder::class)->run();
    $installation = (string) Str::uuid();
    $ledger = (string) Str::uuid();
    $db->table('administration_installation')->insert(['singleton'=>true,'installation_id'=>$installation,'environment'=>'local','state'=>'initial']);
    $journal = "$root/journal";
    insist(mkdir($journal,0700), 'No se pudo aprovisionar el diario.');
    $journalKey = random_bytes(32);
    file_put_contents("$journal/key", base64_encode($journalKey));
    file_put_contents("$journal/entries", '');
    file_put_contents("$journal/head", hash_hmac('sha256', "navidad-institutional-journal-v1\n".$ledger."\n".$installation, $journalKey)."\n");
    sodium_memzero($journalKey);

    $roles = [RoleNames::ADMINISTRATOR,RoleNames::ADMINISTRATOR,RoleNames::COORDINATOR,RoleNames::COORDINATOR,
        RoleNames::MANAGER,RoleNames::MANAGER,RoleNames::DELIVERER,RoleNames::DELIVERER];
    $credentials = [];
    foreach ($roles as $i=>$role) {
        $credentials[] = ['email'=>'d5-'.($i+1).'@example.test','name'=>'Cuenta D5 '.($i+1),'role'=>$role,'password'=>bin2hex(random_bytes(24)).'A1'];
    }
    $keys = sodium_crypto_sign_keypair();
    $policy = "$root/trust.json";
    file_put_contents($policy,fixtureJson(['installation_id'=>$installation,'environment'=>'local','ledger_id'=>$ledger,
        'keys'=>['demo'=>base64_encode(sodium_crypto_sign_publickey($keys))],'revoked_authorizations'=>[],'valid_until'=>utc(now('UTC')->addHour())]));
    $first = $credentials[0];
    $payload = fixtureJson(['version'=>1,'authorization_id'=>(string)Str::uuid(),'key_id'=>'demo','installation_id'=>$installation,
      'environment'=>'local','operation'=>'bootstrap','account_id'=>null,
      'identity_sha256'=>InstitutionalAuthorization::identity(null,$first['name'],$first['email'],[RoleNames::ADMINISTRATOR]),
      'identity_reference'=>'D5-SYNTHETIC-REVIEW','reason'=>'initial_setup','issued_at'=>utc(now('UTC')->subSecond()),
      'authorization_expires_at'=>utc(now('UTC')->addMinutes(10)),'approval_expires_at'=>utc(now('UTC')->addDays(90))]);
    $signed = fixtureJson(['payload'=>base64_encode($payload),'signature'=>base64_encode(sodium_crypto_sign_detached($payload,sodium_crypto_sign_secretkey($keys)))]);
    sodium_memzero($keys);
    (new InstitutionalAdministration(new InstitutionalAuthorization($policy),new InstitutionalConsumptionJournal($journal)))
        ->execute($signed,'bootstrap',$first['password'],['name'=>$first['name'],'email'=>$first['email']]);
    $admin = User::query()->sole();

    DB::transaction(function () use ($credentials,$admin,$root): void {
        $users = [$admin];
        $manager = app(AdminUserManager::class);
        foreach (array_slice($credentials,1) as $i=>$data) {
            $target = User::query()->create(['name'=>$data['name'],'email'=>$data['email'],'password'=>$data['password'],'is_active'=>false]);
            $target->forceFill(['activation_review_required'=>true])->save();
            $manager->syncRoles($admin,$target,[$data['role']]);
            $manager->approveActivation($admin,$target,['name'=>$data['name'],'email'=>$data['email'],'roles'=>[$data['role']],
                'reference'=>'D5-REVISION-'.($i+2)],now('UTC')->addDays($i===0?15:90));
            $users[] = $manager->updateStatus($admin,$target,true);
        }

        $year = now()->year;
        $start = now()->startOfDay()->subDays(4);
        $campaign = Campaign::query()->create(['year'=>$year,'name'=>"Navidad Solidaria $year · Demostración",'status'=>'open',
            'starts_on'=>$start->toDateString(),'ends_on'=>$start->copy()->addDays(48)->toDateString(),'created_by'=>$admin->id]);
        Campaign::query()->create(['year'=>$year-1,'name'=>'Navidad Solidaria · Campaña anterior','status'=>'closed',
            'starts_on'=>($year-1).'-11-01','ends_on'=>($year-1).'-12-24','created_by'=>$admin->id]);
        $sectors = [];
        foreach (['Norte','Sur','Centro','Ribera'] as $k=>$name) {
            $sectors[] = Sector::query()->create(['name'=>$name.' · D5','code'=>'D5-S'.($k+1)]);
        }
        $points = [];
        foreach (['Biblioteca','Polideportivo','Centro Cultural','Sede Vecinal','Gimnasio','Casa Comunitaria'] as $k=>$name) {
            $points[] = DeliveryPoint::query()->create(['name'=>$name.' · D5','code'=>'D5-P'.($k+1),
                'sector_id'=>$sectors[$k%4]->id,'address'=>'Vía ficticia D5 '.(100+$k)]);
        }
        $categories = [];
        foreach (['Arte','Construcción','Juegos de mesa','Música','Movimiento','Exploración'] as $name) {
            $categories[] = ToyCategory::query()->create(['name'=>$name]);
        }
        $toys = [];
        $names = ['Lápices de colores','Bloques suaves','Dominó ilustrado','Maracas','Pelota ligera','Lupa infantil','Acuarelas',
            'Rompecabezas','Memoria de animales','Tambor infantil','Aros de juego','Brújula didáctica','Arcilla moldeable',
            'Piezas magnéticas','Damas','Xilófono','Cuerda de salto','Kit de huellas','Cuaderno de dibujo','Figuras de ensamblaje'];
        foreach($names as $k=>$name) {
            $toys[]=Toy::query()->create(['toy_category_id'=>$categories[$k%6]->id,'sku'=>sprintf('D5-T%02d',$k+1),
                'name'=>$name,'recommended_age_min'=>1,'recommended_age_max'=>10,'unit_cost'=>2300+$k*130]);
        }
        $suppliers = [];
        foreach (['Brújula','Taller Azul','Arcoíris','Trébol'] as $k=>$name) {
            $suppliers[] = app(SupplierRegistrationService::class)->create($admin,['legal_name'=>"$name · Proveedor sintético",
                'rut'=>fixtureRut(93000010+$k),'contact_email'=>'proveedor'.($k+1).'@example.test']);
        }

        $purchases = app(PurchaseManagementService::class);
        $inventory = app(InventoryService::class);
        $supply = [];
        foreach($points as $k=>$point) {
            $items = [];
            $supply[$k] = [];
            for($j=0;$j<5;$j++){
                $toy=$toys[($k*5+$j)%20];
                $supply[$k][]=$toy;
                $items[]=['toy_id'=>$toy->id,'ordered_quantity'=>($k%2===0 && $j===0)?7:5,
                    'price_basis'=>$j%2===0?'net':'gross','unit_price_clp'=>$j%2===0?1900+$j*135:2450+$j*125];
            }
            $purchase=$purchases->save($admin,null,['campaign_id'=>$campaign->id,'supplier_id'=>$suppliers[$k%4]->id,
                'document_reference'=>'D5-OC-'.($k+1),'items'=>$items]);
            $purchase=$purchases->transition($admin,$purchase,PurchaseStatus::Ordered);
            $purchases->receive($admin,$purchase,['delivery_point_id'=>$point->id,'document_reference'=>'D5-REC-'.($k+1),
                'items'=>$purchase->items()->get()->map(fn($item)=>['purchase_item_id'=>$item->id,'quantity'=>5])->all()]);
            foreach($supply[$k] as $toy){$inventory->setMinimum($admin,$toy->id,$point->id,3);}
        }

        $guardians = [];
        for($i=0;$i<80;$i++) {
            $guardians[]=app(GuardianRegistrationService::class)->create($users[4],['first_name'=>'Apoderado D5',
                'last_name'=>sprintf('Ficticio %03d',$i+1),'rut'=>fixtureRut(92000001+$i),'email'=>'apoderado'.($i+1).'@example.test']);
        }
        $image=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/v38AXV0DAlDmHI4AAAAASUVORK5CYII=',true);
        $png="$root/sample.png";
        file_put_contents($png,$image);
        $upload=fn()=>new UploadedFile($png,'evidencia-sintetica.png','image/png',UPLOAD_ERR_OK,true);
        $deliveries=app(DeliveryService::class);
        $registrations=app(CampaignRegistrationService::class);
        for($i=0;$i<100;$i++) {
            $loc=$i%6;
            $point=$points[$loc];
            $child=app(ChildRegistrationService::class)->create($users[4],['first_name'=>'Beneficiario D5',
                'last_name'=>sprintf('Ficticio %03d',$i+1),'birth_date'=>$start->copy()->subYears(1+$i%10)->toDateString(),
                'address'=>'Vía ficticia D5 '.(200+$i),'sector_id'=>$point->sector_id,'rut'=>fixtureRut(91000001+$i)]);
            $guardian=$guardians[$i%80];
            app(ChildGuardianService::class)->link($users[4],$child,$guardian,['relationship'=>'apoderado','is_primary'=>true,'authorized_to_collect'=>true]);
            $registration=$registrations->register($users[4],$campaign,$child,$point);
            if($i>=95){$registrations->cancel($users[4],$registration,'Ejemplo sintético de anulación');}
            if($i>=70){continue;}
            $inventory->reserve($users[4],$registration,$supply[$loc][intdiv(intdiv($i,6),5)]);
            if($i>=41){continue;}
            $recipient=$guardian;
            $rut=null;
            if($i%7===0){
                $rut=fixtureRut(94000001+$i);
                $recipient=app(DeliveryAuthorizationService::class)->documentInPerson($users[2],$registration,$guardian,
                    'Tercero sintético '.($i+1),$rut,'D5-TERCERO-'.($i+1));
            }
            $receipt=$deliveries->deliver($users[6],$registration,$recipient,$i%8===0?$upload():null,null,$rut);
            if($i===1){app(DeliveryEvidenceService::class)->uploadPhoto($users[6],$receipt->delivery,$upload());}
            if($i===40){$deliveries->void($users[6],$admin,$receipt->delivery,'Ejemplo sintético de reversión');}
        }
        insist(count(Storage::disk('local')->allFiles())>0,'Falta evidencia sintética.');
    });
    echo fixtureJson($credentials), PHP_EOL;
} catch (Throwable $failure) {
    if ($failure instanceof Illuminate\Validation\ValidationException) {
        fwrite(STDERR, 'Validación de la carga D5: '.implode(', ',array_keys($failure->errors())).PHP_EOL);
    } elseif ($failure instanceof RuntimeException && ! $failure instanceof Illuminate\Database\QueryException) {
        fwrite(STDERR, $failure->getMessage().PHP_EOL);
    } else {
        fwrite(STDERR, get_class($failure).' en '.basename($failure->getFile()).':'.$failure->getLine().PHP_EOL);
    }
    exit(2);
}
