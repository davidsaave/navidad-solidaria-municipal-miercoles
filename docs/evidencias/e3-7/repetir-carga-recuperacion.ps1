if (!(Test-Path -LiteralPath 'artisan') -or !(Test-Path -LiteralPath 'vendor/autoload.php')) {
    throw 'Ejecuta desde backend del proyecto con las dependencias presentes.'
}

$ErrorActionPreference='Stop'
$bin='C:/Program Files/PostgreSQL/17/bin'
$run=Join-Path ([IO.Path]::GetTempPath()) ('navidad-e37-load-'+[guid]::NewGuid())
[void][IO.Directory]::CreateDirectory($run)
$cluster=Join-Path $run 'data'
$secret=[Convert]::ToBase64String([Guid]::NewGuid().ToByteArray())+[Guid]::NewGuid().ToString('N')
$pw=Join-Path $run 'pg-password'
[IO.File]::WriteAllText($pw,$secret+[Environment]::NewLine)
try {
    & "$bin/initdb.exe" -D $cluster -U e1_test --auth=scram-sha-256 --pwfile=$pw --encoding=UTF8 --no-locale 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "initdb exit $LASTEXITCODE" }
    $args = '-D "{0}" -l "{1}" -o "-h 127.0.0.1 -p 56590" -t 25 -w start' -f $cluster,(Join-Path $run 'postgres.log')
    $starter=Start-Process "$bin/pg_ctl.exe" -ArgumentList $args -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $run 'start.out') -RedirectStandardError (Join-Path $run 'start.err')
    $null=$starter.Handle
    if (!$starter.WaitForExit(30000) -or $starter.ExitCode -ne 0) { throw 'PostgreSQL no confirmó el inicio' }
    $env:PGPASSWORD=$secret
    $env:PGCONNECT_TIMEOUT='5'
    $env:PGSSLMODE='disable'
    $identity=& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56590 -U e1_test -d postgres -At -c 'select host(inet_server_addr()), inet_server_port(), current_database(), current_user'
    if ($LASTEXITCODE -ne 0 -or $identity -ne '127.0.0.1|56590|postgres|e1_test') { throw 'Unexpected PostgreSQL identity' }
    & "$bin/createdb.exe" -w -h 127.0.0.1 -p 56590 -U e1_test e1_disposable
    if ($LASTEXITCODE -ne 0) { throw "createdb exit $LASTEXITCODE" }
    $env:LARAVEL_STORAGE_PATH=Join-Path $run 'laravel-storage'
    foreach ($sub in @('app/private','framework/cache/data','framework/sessions','framework/views','logs')) { [void][IO.Directory]::CreateDirectory((Join-Path $env:LARAVEL_STORAGE_PATH $sub)) }
    $env:LOG_CHANNEL='single'
    $env:APP_PREVIOUS_KEYS='(empty)'
    $env:APP_ENV='testing'
    $env:APP_DEBUG='false'
    $env:APP_CONFIG_CACHE=Join-Path $run 'config.php'
    $env:DB_CONNECTION='pgsql'
    $env:DB_HOST='127.0.0.1'
    $env:DB_PORT='56590'
    $env:DB_DATABASE='e1_disposable'
    $env:DB_USERNAME='e1_test'
    $env:DB_PASSWORD=$secret
    $env:DB_URL=' '
    $env:DB_SSLMODE='disable'
    $env:CACHE_STORE='array'
    $env:SESSION_DRIVER='array'
    $env:QUEUE_CONNECTION='sync'
    $env:MAIL_MAILER='array'
    $env:APP_KEY='base64:'+ [Convert]::ToBase64String([Guid]::NewGuid().ToByteArray()+[Guid]::NewGuid().ToByteArray())
    $env:PERSONAL_DATA_HMAC_KEY=[Guid]::NewGuid().ToString('N')+[Guid]::NewGuid().ToString('N')
    $env:DELIVERY_AUTHORIZATION_HMAC_KEY=[Guid]::NewGuid().ToString('N')+[Guid]::NewGuid().ToString('N')
    $verify=@'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (config('database.default') !== 'pgsql' || $c['host'] !== '127.0.0.1' || (string) $c['port'] !== '56590' || $c['database'] !== 'e1_disposable' || $c['username'] !== 'e1_test' || trim((string) $c['url']) !== '' || $c['sslmode'] !== 'disable') { exit(2); }
$r = Illuminate\Support\Facades\DB::selectOne('select host(inet_server_addr()) as address, inet_server_port() as port, current_database() as name, current_user as role');
if ($r->address !== '127.0.0.1' || (int) $r->port !== 56590 || $r->name !== 'e1_disposable' || $r->role !== 'e1_test') { exit(3); }
echo "Verified disposable PostgreSQL identity\n";
'@
    $verifyFile=Join-Path $run 'verify.php'
    [IO.File]::WriteAllText($verifyFile,$verify)
    $env:DB_URL='(empty)'
    & php $verifyFile
    if ($LASTEXITCODE -ne 0) { throw "Laravel connection guard exit $LASTEXITCODE" }
    & php artisan migrate --force --no-interaction
    if ($LASTEXITCODE -ne 0) { throw "Migration exit $LASTEXITCODE" }

    $env:APP_URL='http://127.0.0.1:8040'
    $env:SANCTUM_STATEFUL_DOMAINS='127.0.0.1:5209'
    $env:CORS_ALLOWED_ORIGINS='http://127.0.0.1:5209'
    $env:SESSION_DRIVER='file'
    $env:SESSION_COOKIE='navidad_e37_load'
    $env:SESSION_SECURE_COOKIE='false'
    $env:SESSION_DOMAIN='(null)'
    $env:CACHE_STORE='file'
    $env:BCRYPT_ROUNDS='4'
    $fixture=@'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
(new Database\Seeders\RolePermissionSeeder)->run();
$pwd = bin2hex(random_bytes(16));
$accounts = [];
$sector = App\Models\Sector::query()->create(['code'=>'E35','name'=>'Territorio sintético']);
$p = App\Models\DeliveryPoint::query()->create(['sector_id'=>$sector->id,'code'=>'E35-P','name'=>'Punto de prueba','address'=>'Dirección de prueba']);
$org = App\Models\Organization::query()->create(['sector_id'=>$sector->id,'type'=>'junta_vecinos','name'=>'Junta sintética']);
foreach (['administrador'=>App\Support\RoleNames::ADMINISTRATOR,'encargado'=>App\Support\RoleNames::MANAGER,'entregador'=>App\Support\RoleNames::DELIVERER] as $id=>$role) {
    $accounts[$id] = ['email'=>"$id@example.test",'password'=>$pwd, 'role'=>$id];
    $users[$id] = App\Models\User::factory()->create(['email'=>"$id@example.test",'name'=>ucfirst($id).' sintético','password'=>$pwd,'delivery_point_id'=>$id==='entregador'?$p->id:null]);
    $users[$id]->assignRole($role);
}
$admin=$users['administrador'];
$org->memberships()->create(['user_id'=>$users['encargado']->id,'granted_by'=>$admin->id,'granted_at'=>now()]);
$c = App\Models\Campaign::query()->create(['year'=>2026,'name'=>'Campaña QR sintética','status'=>'open','starts_on'=>'2026-12-01']);
$p->schedules()->create(['campaign_id'=>$c->id,'delivery_date'=>'2026-12-15','starts_at'=>'10:00','ends_at'=>'16:00']);
$child = App\Models\Child::query()->create(['first_name'=>'Persona','last_name'=>'Sintética','birth_date'=>'2020-01-01','sector_id'=>$sector->id,'created_by'=>$admin->id]);
$guardian=app(App\Services\GuardianRegistrationService::class)->create($admin,['first_name'=>'Receptor','last_name'=>'Sintético','rut'=>'12345678-5']);
app(App\Services\ChildGuardianService::class)->link($admin,$child,$guardian,['relationship'=>'madre','authorized_to_collect'=>true]);
$entry=App\Models\CampaignRegistration::query()->create(['campaign_id'=>$c->id,'child_id'=>$child->id,'delivery_point_id'=>$p->id,'organization_id'=>$org->id,'sequence_number'=>1,'code'=>'NAV-2026-000001','status'=>'registrado','validation_status'=>'validated','registered_at'=>now(),'created_by'=>$admin->id]);
$t=App\Models\Toy::query()->create(['sku'=>'E35-TOY','name'=>'Juguete sintético']);
App\Models\InventoryBalance::query()->create(['toy_id'=>$t->id,'delivery_point_id'=>$p->id,'on_hand_quantity'=>2,'reserved_quantity'=>0]);
app(App\Services\InventoryService::class)->reserve($admin,$entry,$t,1);

$domains = [];
for ($i = 0; $i < 7; $i++) {
    $territory = $i === 0 ? $sector : App\Models\Sector::query()->create(['code'=>"E37-$i", 'name'=>"Territorio prueba $i"]);
    $point = $i === 0 ? $p : App\Models\DeliveryPoint::query()->create(['sector_id'=>$territory->id,'code'=>"E37-P-$i",'name'=>"Punto prueba $i"]);
    if ($i !== 0) {
        $point->schedules()->create(['campaign_id'=>$c->id,'delivery_date'=>'2026-12-15','starts_at'=>'10:00','ends_at'=>'16:00']);
    }
    foreach (['junta_vecinos','jardin_infantil','otra'] as $j=>$type) {
        $organization = $i===0 && $j===0 ? $org : App\Models\Organization::query()->create(['sector_id'=>$territory->id,'type'=>$type,'name'=>"Organizacion prueba $i-$j"]);
        $domains[] = [$territory->id, $point->id, $organization->id];
    }
}
$db = Illuminate\Support\Facades\DB::connection();
foreach ($domains as $index => [$sectorId,$pointId,$orgId]) {
    $db->statement(<<<'SQL'
        with fixture as (
            insert into children (first_name,last_name,birth_date,sex,sector_id,created_by)
            select 'E37', 'E37-'||n, date '2026-12-01' - (n % 11) * interval '1 year',
                   case n % 3 when 0 then 'F' when 1 then 'M' else null end, ?, ?
            from generate_series(2,13500) n where (n-2) % 21 = ?
            returning id, substring(last_name from 5)::integer as n
        )
        insert into campaign_registrations (campaign_id,child_id,delivery_point_id,organization_id,sequence_number,code,
            status,created_by,registered_at,age_reference_on,validation_status,cancelled_at,cancellation_reason)
        select ?,id,?,?,n,'E37-'||lpad(n::text,6,'0'),
            case when n % 20 = 3 then 'anulado' else 'registrado' end, ?, current_timestamp,'2026-12-01',
            case n % 20 when 0 then 'pending' when 1 then 'observed' when 2 then 'duplicate' when 3 then null else 'validated' end,
            case when n % 20 = 3 then current_timestamp end, case when n % 20 = 3 then 'Anulacion sintetica' end
        from fixture
        SQL, [$sectorId,$admin->id,$index,$c->id,$pointId,$orgId,$admin->id]);
}
$secondary = App\Models\Campaign::query()->create(['year'=>2027,'name'=>'Aislamiento sintetico','status'=>'open','starts_on'=>'2027-12-01']);
$db->table('campaign_registrations')->insert(['campaign_id'=>$secondary->id,'child_id'=>$child->id,'delivery_point_id'=>$p->id,'organization_id'=>$org->id,'sequence_number'=>1,'code'=>'E37-SECOND','status'=>'registrado','registered_at'=>now(),'validation_status'=>'validated','created_by'=>$admin->id]);
$match = $db->table('campaign_registrations')->where('sequence_number',4)->first();
$candidate = $db->table('campaign_registrations')->where('sequence_number',5)->first();
$db->table('municipal_registration_matches')->insert(['campaign_registration_id'=>$match->id,'candidate_child_id'=>$candidate->child_id]);
$duplicate = $db->table('campaign_registrations')->where('sequence_number',2)->first();
$db->table('children')->where('id',$duplicate->child_id)->update(['municipal_canonical_id'=>$candidate->child_id,'duplicate_review_status'=>'duplicado_confirmado']);

$inventory = app(App\Services\InventoryService::class);
$inventory->receiveCentral($admin,$t,700);
foreach (array_unique(array_column($domains,1)) as $pointId) {
    $inventory->distribute($admin,$t,$pointId,20);
    $pending = App\Models\CampaignRegistration::query()->where('delivery_point_id',$pointId)->where('campaign_id',$c->id)
        ->where('sequence_number','>',10)->where('validation_status','validated')->where('status','registrado')->orderBy('id')->firstOrFail();
    $inventory->reserve($admin,$pending,$t,1);
    if ($pointId === $p->id) {
        $pending->update(['validation_status'=>'observed']);
    }
}
$upload = static fn (string $name) => Illuminate\Http\UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAYAAABWdVznAAAAXklEQVR4AZXBWw2AQAxFwcM1USX1UMn1UCVVAXxAQja8dmZZd0wQk8TBwvlDHDoLC+eLuOgsLJw3YtBZWDhPxI3OwsK5Ix50FhbOSLzoLCycK/Ghs7BwTuKHzuIkJm0jRRwU4VczAQAAAABJRU5ErkJggg==',true));
$service = app(App\Services\DeliveryService::class);
$initialDelivery = $service->deliver($users['entregador'],$entry->fresh(),$guardian,$upload('signature.png'),null,'12345678-5',$upload('photo.png'))->delivery;
$service->void($users['entregador'],$admin,$initialDelivery,'Anulacion sintetica');
$service->deliver($users['entregador'],$entry->fresh(),$guardian,$upload('signature.png'),null,'12345678-5',$upload('photo.png'));
for ($n=0;$n<50;$n++) {
    $who = ['administrador','encargado','entregador'][$n%3];
    $role = [App\Support\RoleNames::ADMINISTRATOR,App\Support\RoleNames::MANAGER,App\Support\RoleNames::DELIVERER][$n%3];
    $operator = App\Models\User::factory()->create(['email'=>"load-$n@example.test",'name'=>"E37 operador $n",'password'=>$pwd,
        'delivery_point_id'=>$who==='entregador'?$p->id:null]);
    $operator->assignRole($role);
    if ($who==='encargado') {
        $org->memberships()->create(['user_id'=>$operator->id,'granted_by'=>$admin->id,'granted_at'=>now()]);
    }
    $actors[]=['email'=>$operator->email,'password'=>$pwd,'role'=>$who];
}
$writeIds = $db->table('campaign_registrations')->where('campaign_id',$c->id)->where('validation_status','pending')->orderBy('id')->limit(8)->pluck('id')->all();
file_put_contents($argv[1], json_encode(['accounts'=>$accounts,'actors'=>$actors,'writeIds'=>$writeIds,'code'=>$entry->code,'id'=>$entry->id,'rut'=>'12345678-5'], JSON_THROW_ON_ERROR));

'@
    $fixtureScript=Join-Path $run 'fixture.php'
    $fixtureData=Join-Path $run 'fixture.json'
    [IO.File]::WriteAllText($fixtureScript,$fixture)
    & php -d extension=gd -d extension=sodium $fixtureScript $fixtureData
    if ($LASTEXITCODE -ne 0 -or !(Test-Path -LiteralPath $fixtureData)) { throw 'No se generaron los datos sintéticos' }

    $benchmark=@'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection();
$folder=$argv[1];
$campaign=App\Models\Campaign::query()->findOrFail(1);
$db->enableQueryLog();
$db->flushQueryLog();
$start=hrtime(true);
$planData=app(App\Services\MunicipalPlanning::class)->snapshot($campaign,['campaign_id'=>1]);
$elapsed=(hrtime(true)-$start)/1e6;
$query=$db->getQueryLog()[0];
$plan=$db->select('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$query['query'],$query['bindings']);
file_put_contents($folder.'/plan-planificacion.json',array_values((array)$plan[0])[0]);
$manager=App\Models\User::query()->where('email','encargado@example.test')->firstOrFail();
$controller=app(App\Http\Controllers\Api\CampaignRegistrationController::class);
$rut=app(App\Services\RutProtectionService::class);
$observed=[];
foreach (['uno'=>['type'=>'code','value'=>'NAV-2026-000001'],'treinta'=>['type'=>'name','value'=>'E37']] as $name=>$filters) {
    $request=Illuminate\Http\Request::create('/api/portal/registration-search','POST',$filters);
    $request->setUserResolver(fn ()=>$manager);
    $db->flushQueryLog();
    $result=$controller->portalSearch($request,$rut)->getData(true)['data'];
    $observed[$name]=['rows'=>count($result),'queries'=>count($db->getQueryLog())];
}
file_put_contents($folder.'/consultas.json',json_encode(['planningMs'=>$elapsed,'portal'=>$observed],JSON_THROW_ON_ERROR));
'@
    $benchPath=Join-Path $run 'measure.php'
    [IO.File]::WriteAllText($benchPath,$benchmark)
    & php $benchPath $run
    if ($LASTEXITCODE -ne 0 -or !(Test-Path -LiteralPath (Join-Path $run 'consultas.json'))) { throw 'Falló la medición de consultas' }
    $harness=@'

import { readFile, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { cpus, totalmem, freemem } from 'node:os'
import { setTimeout as sleep } from 'node:timers/promises'
import assert from 'node:assert/strict'

const root = process.argv[2]
const fixture = JSON.parse(await readFile(join(root, 'fixture.json'), 'utf8'))
const origin = 'http://127.0.0.1:5209'
const base = (index) => 'http://127.0.0.1:' + (8040 + index % 4)
const report = []
const cookies = (response, jar) => {
  for (const header of response.headers.getSetCookie()) {
    const item = header.split(';', 1)[0]
    const eq = item.indexOf('=')
    jar.set(item.slice(0, eq), item.slice(eq+1))
  }
}
async function request(session, path, body, exportName) {
  const started = performance.now()
  const jar = session.jar
  const token = jar.get('XSRF-TOKEN')
  const response = await fetch(base(session.index) + path, {
    method: body ? 'POST' : 'GET',
    redirect: 'error',
    signal: AbortSignal.timeout(35000),
    headers: {
      Accept: 'application/json', Origin: origin, 'X-Requested-With': 'XMLHttpRequest',
      Cookie: [...jar].map(([k,v])=>k+'='+v).join('; '),
      ...(body?{'Content-Type':'application/json'}:{}),
      ...(token?{'X-XSRF-TOKEN':decodeURIComponent(token)}:{})
    },
    ...(body?{body:JSON.stringify(body)}:{})
  })
  cookies(response, jar)
  if (exportName && response.ok) {
    const bytes = Buffer.from(await response.arrayBuffer())
    assert.equal(bytes.toString('ascii',0,2),'PK')
    await writeFile(join(root,exportName),bytes)
  } else {
    await response.arrayBuffer()
  }
  return {status:response.status,ms:performance.now()-started}
}

function stats(name, level, samples, elapsed) {
  const ms = samples.map(x=>x.ms).sort((a,b)=>a-b)
  const q = (v)=>ms[Math.max(0,Math.ceil(ms.length*v)-1)]
  const codes = Object.fromEntries([...new Set(samples.map(x=>x.status))].map(code=>[code,samples.filter(x=>x.status===code).length]))
  const summary = {name,level,count:ms.length,rps:ms.length*1000/elapsed,mean:ms.reduce((a,b)=>a+b,0)/ms.length,p50:q(.5),p95:q(.95),p99:q(.99),max:ms.at(-1),codes}
  report.push(summary)
  return summary
}
const sessions = fixture.actors.map((item,index)=>({item,index,jar:new Map()}))
async function login(group) {
  const start = performance.now()
  const results = await Promise.all(group.map(async session=>{
    const ready=await request(session,'/sanctum/csrf-cookie')
    assert.equal(ready.status,204)
    return request(session,'/api/login',{email:session.item.email,password:session.item.password})
  }))
  const observed=stats('login',group.length,results,performance.now()-start)
  assert.equal(observed.codes[200],group.length)
}
const routes = {
  administrador:'/api/municipal-planning?campaign_id=1',
  encargado:'/api/portal/registration-options',
  entregador:'/api/deliveries/pending?per_page=20',
}
const read = (session)=>request(session,routes[session.item.role])
function resources() {
  return {cpus: cpus().map(x=>x.times), free:freemem()}
}
async function wave(level, rounds, name) {
  assert(freemem()>Math.max(512*1024*1024,totalmem()*0.08),'Memoria disponible por debajo del mínimo')
  const group=sessions.slice(0,level)
  const start=performance.now()
  const before=resources()
  const samples=(await Promise.all(group.map(async session=>{
    const rows=[]
    for (let i=0;i<rounds;i++) {
      rows.push(await read(session))
      if(name==='sostenida') await sleep(500)
    }
    return rows
  }))).flat()
  const result=stats(name,level,samples,performance.now()-start)
  const after=resources()
  const sums = (array)=>array.reduce((values,x)=>[values[0]+x.idle,values[1]+Object.values(x).reduce((a,b)=>a+b,0)],[0,0])
  const [beforeIdle,beforeTotal]=sums(before.cpus), [afterIdle,afterTotal]=sums(after.cpus)
  result.hostCPU = afterTotal>beforeTotal ? 100*(1-(afterIdle-beforeIdle)/(afterTotal-beforeTotal)) : null
  result.hostFreeBytes=Math.min(before.free,after.free)
  if(result.codes[200]!==samples.length) throw new Error('Estados inesperados '+JSON.stringify(result.codes))
}
const first = Date.now()
try {
  await login(sessions.slice(0,25))
  await wave(1,3,'lectura')
  await wave(10,3,'lectura')
  await wave(25,3,'lectura')
  const writers=sessions.slice(0,24).filter(x=>x.item.role==='administrador')
  const writeStart=performance.now()
  const writes=await Promise.all(writers.map((session,i)=>request(session,'/api/municipal-reviews/'+fixture.writeIds[i]+'/decisions',{decision:'validated'})))
  const written=stats('validación',writers.length,writes,performance.now()-writeStart)
  assert.equal(written.codes[200],writers.length)
  const start=performance.now()
  const [detail, regular]=await Promise.all([
    request(sessions[0],'/api/reports/registrations/export',{campaign_id:1,format:'xlsx'},'detalle-e37.xlsx'),
    Promise.all(sessions.slice(1,11).map(read)),
  ])
  stats('detalle con lecturas',1,[detail],detail.ms)
  stats('lecturas con detalle',10,regular,performance.now()-start)
  assert.equal(detail.status,200)
  const rendition=await request(sessions[0],'/api/municipal-accountability/export',{campaign_id:1},'rendicion-e37.xlsx')
  stats('rendición',1,[rendition],rendition.ms)
  assert.equal(rendition.status,200)
  await sleep(Math.max(0,63000-(Date.now()-first)))
  await login(sessions.slice(25))
  await wave(50,3,'lectura')
  await wave(10,25,'sostenida')
} finally {
  await writeFile(join(root,'carga.json'),JSON.stringify({host:{processors:cpus().length,model:cpus()[0].model,ramBytes:totalmem()},report},null,2))
  console.log(JSON.stringify(report))
}

'@
    $harnessFile=Join-Path $run 'load.mjs'
    [IO.File]::WriteAllText($harnessFile,$harness)
    $ports=@(8040,8041,8042,8043)
    $servers=@()
    try {
        foreach ($port in $ports) {
            $socket=[Net.Sockets.TcpClient]::new()
            try { $socket.Connect('127.0.0.1',$port); throw 'Puerto HTTP de auditoría ocupado' } catch [Net.Sockets.SocketException] {} finally { $socket.Dispose() }
            $php=(Get-Command php.exe).Source
            $servers+=Start-Process $php -ArgumentList ("-d extension=gd -d extension=sodium -d extension=zip -S 127.0.0.1:$port -t public public/index.php") -WindowStyle Hidden -PassThru -WorkingDirectory (Get-Location).Path -RedirectStandardOutput (Join-Path $run "$port.out") -RedirectStandardError (Join-Path $run "$port.err")
        }
        $ports | ForEach-Object {
            $r=Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1:$_/up" -TimeoutSec 5
            if ($r.StatusCode -ne 200) { throw 'API de auditoría no disponible' }
        }
        $begin=(& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56590 -U e1_test -d e1_disposable -At -c "select count(*) from pg_stat_activity where datname=current_database()")
        $monitor=Start-Job -ArgumentList $run -ScriptBlock {
            param($folder)
            $exe='C:/Program Files/PostgreSQL/17/bin/psql.exe'
            $path=Join-Path $folder 'postgres-carga.txt'
            for ($i=0;$i -lt 36;$i++) {
                & $exe -X -w -h 127.0.0.1 -p 56590 -U e1_test -d e1_disposable -At -c "select count(*),count(*) filter (where wait_event_type='Lock') from pg_stat_activity where datname=current_database() and pid<>pg_backend_pid()" 2>$null | Add-Content -LiteralPath $path
                Start-Sleep -Seconds 3
            }
        }
        try {
            & node $harnessFile $run
            $loadExit=$LASTEXITCODE
        } finally {
            Stop-Job -Job $monitor
            Remove-Job -Job $monitor
        }
        "Inicio conexiones con observador: $begin"
    } finally {
        foreach ($server in $servers) { if (!$server.HasExited) { $server.Kill(); $server.WaitForExit() } }
        [IO.File]::WriteAllText($fixtureData,'')
    }
    $sql=@'
select concat_ws('|',
   (select count(*) from information_schema.tables where table_schema='public'),
   (select count(*) from campaign_registrations where campaign_id=1),
   (select count(*) from children), (select count(*) from deliveries),
   (select count(*) from delivery_receipts), (select count(*) from delivery_evidence),
   (select count(*) from activity_logs), (select count(*) from users),
   (select count(*) from model_has_roles), (select count(*) from municipal_registration_matches),
   (select sum(on_hand_quantity) from inventory_balances), (select sum(reserved_quantity) from inventory_balances),
   (select count(*) from inventory_movements),
   (select count(*) from campaign_effective_awards),
   (select count(*) from inventory_balances where on_hand_quantity<0 or reserved_quantity>on_hand_quantity),
   (select md5(string_agg(id::text||':'||code||':'||child_id::text, ',' order by id)) from campaign_registrations))
'@
    $source=& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56590 -U e1_test -d e1_disposable -At -v ON_ERROR_STOP=1 -c $sql
    if ($LASTEXITCODE -ne 0 -or $source -notmatch '^\d+\|13500\|13500\|2\|2\|2\|') { throw 'El origen no cumple el inventario sintético esperado' }
    $plan=Join-Path $run 'plan-registros.json'
    & "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56590 -U e1_test -d e1_disposable -At -v ON_ERROR_STOP=1 -c 'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) SELECT id FROM campaign_registrations WHERE campaign_id = 1 ORDER BY id DESC LIMIT 500' | Set-Content -Encoding UTF8 -LiteralPath $plan
    $backup=Join-Path $run 'campaign.pgdump'
    $clock=[Diagnostics.Stopwatch]::StartNew()
    & "$bin/pg_dump.exe" -w -h 127.0.0.1 -p 56590 -U e1_test --format=custom --file=$backup e1_disposable
    if ($LASTEXITCODE -ne 0) { throw 'Respaldo falló' }
    $evidence=Join-Path $run 'evidence-backup'
    Copy-Item -LiteralPath (Join-Path $env:LARAVEL_STORAGE_PATH 'app/private') -Destination $evidence -Recurse
    $backupMs=$clock.ElapsedMilliseconds
    $restoreCluster=Join-Path $run 'restore-pg'
    [IO.File]::WriteAllText($pw,$secret+[Environment]::NewLine)
    try {
        & "$bin/initdb.exe" -D $restoreCluster -U e1_test --auth=scram-sha-256 --pwfile=$pw --encoding=UTF8 --no-locale 2>&1 | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo inicializar destino desechable' }
        $restoreArgs='-D "{0}" -l "{1}" -o "-h 127.0.0.1 -p 56599" -t 25 -w start' -f $restoreCluster,(Join-Path $run 'restore.log')
        $restorer=Start-Process "$bin/pg_ctl.exe" -ArgumentList $restoreArgs -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $run 'restore-start.out') -RedirectStandardError (Join-Path $run 'restore-start.err')
        $null=$restorer.Handle
        if (!$restorer.WaitForExit(30000) -or $restorer.ExitCode -ne 0) { throw 'Destino desechable no iniciado' }
        $identity=& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56599 -U e1_test -d postgres -At -c 'select host(inet_server_addr()), inet_server_port(), current_database(), current_user'
        if ($LASTEXITCODE -ne 0 -or $identity -ne '127.0.0.1|56599|postgres|e1_test') { throw 'Identidad de restauración inesperada' }
        & "$bin/createdb.exe" -w -h 127.0.0.1 -p 56599 -U e1_test e1_disposable
        if ($LASTEXITCODE -ne 0) { throw 'No se creó base desechable de restauración' }
        $clock.Restart()
        & "$bin/pg_restore.exe" -w -h 127.0.0.1 -p 56599 -U e1_test -d e1_disposable --exit-on-error --single-transaction $backup
        if ($LASTEXITCODE -ne 0) { throw 'Restauración falló' }
        $restoredStore=Join-Path $run 'restored-storage'
        [void][IO.Directory]::CreateDirectory($restoredStore)
        Copy-Item -LiteralPath $evidence -Destination (Join-Path $restoredStore 'private') -Recurse
        $restoreMs=$clock.ElapsedMilliseconds
        $restored=& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56599 -U e1_test -d e1_disposable -At -v ON_ERROR_STOP=1 -c $sql
        if ($LASTEXITCODE -ne 0 -or $restored -ne $source) { throw 'Diferencias tras restauración' }
        function Hashes($directory) {
            Get-ChildItem -LiteralPath $directory -File -Recurse | Where-Object {$_.Extension -eq '.png'} | ForEach-Object { (Get-FileHash -LiteralPath $_.FullName).Hash } | Sort-Object
        }
        $beforeHashes=@(Hashes $evidence)
        $restoredHashes=@(Hashes (Join-Path $restoredStore 'private'))
        if ($beforeHashes.Count -ne 4 -or ($beforeHashes -join ',') -ne ($restoredHashes -join ',')) { throw 'Diferencias en archivos de evidencia' }

        $tx=Join-Path $run 'transaction.sql'
        [IO.File]::WriteAllText($tx, "BEGIN; UPDATE inventory_balances SET on_hand_quantity=on_hand_quantity+1 WHERE id=(SELECT min(id) FROM inventory_balances); SELECT pg_sleep(30); COMMIT;")
        $env:PGAPPNAME='e37-uncommitted-inventory'
        $writer=Start-Process "$bin/psql.exe" -ArgumentList ('-X -w -h 127.0.0.1 -p 56599 -U e1_test -d e1_disposable -v ON_ERROR_STOP=1 -f "{0}"' -f $tx) -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $run 'transaction.out') -RedirectStandardError (Join-Path $run 'transaction.err')
        $env:PGAPPNAME='e37-audit'
        $waiting=$false
        for ($attempt=0;$attempt -lt 25 -and !$waiting;$attempt++) {
            $waiting=(& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56599 -U e1_test -d e1_disposable -At -c "select exists(select 1 from pg_stat_activity where application_name='e37-uncommitted-inventory' and wait_event='PgSleep' and xact_start is not null)") -eq 't'
            if (!$waiting) { Start-Sleep -Milliseconds 200 }
        }
        if (!$waiting) { throw 'No se observó una transacción activa antes del reinicio' }
        $clock.Restart()
        & "$bin/pg_ctl.exe" -D $restoreCluster -w -m immediate stop | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'No se detuvo el destino desechable' }
        $restarter=Start-Process "$bin/pg_ctl.exe" -ArgumentList $restoreArgs -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $run 'restart.out') -RedirectStandardError (Join-Path $run 'restart.err')
        $null=$restarter.Handle
        if (!$restarter.WaitForExit(30000) -or $restarter.ExitCode -ne 0) { throw 'No se reinició el destino desechable' }
        $restartMs=$clock.ElapsedMilliseconds
        $afterCrash=& "$bin/psql.exe" -X -w -h 127.0.0.1 -p 56599 -U e1_test -d e1_disposable -At -v ON_ERROR_STOP=1 -c $sql
        if ($LASTEXITCODE -ne 0 -or $afterCrash -ne $source) { throw 'La transacción interrumpida alteró el respaldo restaurado' }
        $env:DB_PORT='56599'
        $restoreApp=@'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config=config('database.connections.pgsql');
$db=Illuminate\Support\Facades\DB::connection();
if (config('database.default')!=='pgsql' || $config['host']!=='127.0.0.1' || (int)$config['port']!==56599 || $config['database']!=='e1_disposable' || $config['username']!=='e1_test' || !empty($config['url'])) { exit(2); }
$id=$db->selectOne('select host(inet_server_addr()) as host, inet_server_port() as port, current_database() as db, current_user as actor');
if ($id->host!=='127.0.0.1' || (int)$id->port!==56599 || $id->db!=='e1_disposable' || $id->actor!=='e1_test') { exit(3); }
$guardian=App\Models\Guardian::query()->sole();
$rut=app(App\Services\RutProtectionService::class);
if ($rut->lookupHash($rut->decrypt($guardian->rut_ciphertext))!==$guardian->rut_hmac) { exit(4); }
$campaign=App\Models\Campaign::query()->findOrFail(1);
$data=app(App\Services\MunicipalWorkbook::class)->snapshot(fn () => app(App\Services\MunicipalAccountability::class)->preview($campaign,['campaign_id'=>1]));
if ($data['totals']['registered']!==13500 || $data['inventory']['physical']!==701 || $data['inventory']['reserved']!==7
    || $data['reconciliation']->inconsistent_lines!==0 || $data['reconciliation']->physical_difference!==0
    || $data['reconciliation']->reserved_difference!==0 || $data['annulments']!==1) { exit(5); }
config(['filesystems.disks.local.root'=>$argv[2].'/private']);
$disk=Illuminate\Support\Facades\Storage::disk('local');
foreach (App\Models\DeliveryReceipt::query()->get() as $receipt) {
    if (!$disk->exists($receipt->signature_storage_key) || hash('sha256',$disk->get($receipt->signature_storage_key))!==$receipt->signature_sha256) { exit(6); }
}
foreach (App\Models\DeliveryEvidence::query()->get() as $evidence) {
    if (!$disk->exists($evidence->storage_key) || hash('sha256',$disk->get($evidence->storage_key))!==$evidence->sha256) { exit(7); }
}
$summary=['totals'=>$data['totals'],'annulments'=>$data['annulments'],'inventory'=>$data['inventory'],'reconciliation'=>$data['reconciliation']];
file_put_contents($argv[1],json_encode($summary, JSON_THROW_ON_ERROR));
'@
        $checkScript=Join-Path $run 'restored-app.php'
        $checkOutput=Join-Path $run 'conciliacion-restaurada.json'
        [IO.File]::WriteAllText($checkScript,$restoreApp)
        & php -d extension=gd -d extension=zip $checkScript $checkOutput $restoredStore
        if ($LASTEXITCODE -ne 0 -or !(Test-Path -LiteralPath $checkOutput)) { throw "Laravel restaurado no aprobó comprobaciones: $LASTEXITCODE" }
        $recovery=[ordered]@{backupMs=$backupMs; restoreMs=$restoreMs; restartMs=$restartMs; rollbackVerified=$true; bytes=(Get-Item -LiteralPath $backup).Length; overview=($source -split '\|'); privateHashes=$beforeHashes.Count; loadExit=$loadExit}
        [IO.File]::WriteAllText((Join-Path $run 'recuperacion.json'),($recovery|ConvertTo-Json -Depth 4))
        $recovery|ConvertTo-Json -Compress
        "Evidencia sintética: $run"
    } finally {
        if (Test-Path -LiteralPath (Join-Path $restoreCluster 'postmaster.pid')) { & "$bin/pg_ctl.exe" -D $restoreCluster -m fast -w stop | Out-Null }
    }
} finally {
    if (Test-Path -LiteralPath (Join-Path $cluster 'postmaster.pid')) { & "$bin/pg_ctl.exe" -D $cluster -m fast -w stop | Out-Null }
    if (Test-Path -LiteralPath $pw) { [IO.File]::WriteAllText($pw,'') }
}

