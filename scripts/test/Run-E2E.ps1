[CmdletBinding()]
param(
    [int]$BackendPort = 8090,
    [int]$FrontendPort = 5190,
    [string]$Output = (Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) 'docs\evaluacion-final\evidencias\e2e'),
    # Recorrido a ejecutar dentro de scripts/test (por defecto, la verificación E2E).
    [ValidateSet('e2e.mjs', 'manual.mjs')][string]$Script = 'e2e.mjs'
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$backend = Join-Path $root 'backend'
$frontend = Join-Path $root 'frontend'
$lab = Join-Path $root 'docs\evaluacion-final\Revision_E3.8.2\laboratorio'
$cluster = Join-Path $lab 'pgsql'
$pg = 'C:/Program Files/PostgreSQL/17/bin'
$port = 55432
$database = 'navidad_solidaria_e2e'
$role = 'navidad_solidaria_test'
$work = Join-Path ([IO.Path]::GetTempPath()) 'nsm-e2e'
$chrome = @('C:\Program Files\Google\Chrome\Application\chrome.exe', 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe') | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $chrome) { throw 'No se encontró Chrome ni Edge.' }

$expectedId = (Get-Content (Join-Path $lab 'cluster-id.txt') -Raw).Trim()
$env:LC_MESSAGES = 'C'
if (-not (& "$pg/pg_controldata.exe" $cluster | Select-String ('^(Database system identifier|Identificador de sistema):\s+' + [regex]::Escape($expectedId) + '$'))) {
    throw 'El directorio de datos no corresponde al clúster desechable registrado.'
}

New-Item -ItemType Directory -Force $Output, $work | Out-Null
$state = Get-Content -Raw (Join-Path $lab 'privado\entorno.json') | ConvertFrom-Json
$secretNames = 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY', 'PGPASSWORD', 'E2E_ADMIN_PASSWORD'
foreach ($name in 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY') {
    [Environment]::SetEnvironmentVariable($name, [string]$state.$name, 'Process')
}
$env:PGPASSWORD = $state.DB_PASSWORD
$frontendUrl = "http://127.0.0.1:$FrontendPort"
$settings = @{
    APP_NAME = 'Navidad Solidaria Municipal'; APP_ENV = 'local'; APP_DEBUG = 'false'; APP_URL = $frontendUrl; FRONTEND_URL = $frontendUrl
    APP_CONFIG_CACHE = 'bootstrap/cache/config.e2e.php'; CORS_ALLOWED_ORIGINS = $frontendUrl; SANCTUM_STATEFUL_DOMAINS = "127.0.0.1:$FrontendPort"
    DB_CONNECTION = 'pgsql'; DB_HOST = '127.0.0.1'; DB_PORT = "$port"; DB_DATABASE = $database; DB_USERNAME = $role; DB_URL = ''; DB_SSLMODE = 'disable'
    DB_PERSISTENT = 'false'; DB_DISABLE_PREPARES = 'true'; SESSION_DRIVER = 'database'; CACHE_STORE = 'database'; QUEUE_CONNECTION = 'sync'
    MAIL_MAILER = 'array'; LOG_CHANNEL = 'stderr'; LOG_LEVEL = 'warning'; DELIVERY_EVIDENCE_DRIVER = 'local'; VITE_BACKEND_URL = "http://127.0.0.1:$BackendPort"; VITE_API_BASE_URL = ''
}
foreach ($entry in $settings.GetEnumerator()) { [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process') }
foreach ($name in 'SUPABASE_STORAGE_KEY', 'SUPABASE_STORAGE_URL', 'SUPABASE_STORAGE_TOKEN', 'PGSSLROOTCERT') { Remove-Item "Env:$name" -ErrorAction SilentlyContinue }

$started = $false
$processes = @()
$exit = 1
try {
    & "$pg/pg_isready.exe" -h 127.0.0.1 -p $port -t 1 | Out-Null
    if ($LASTEXITCODE -eq 2) {
        if (Test-Path (Join-Path $cluster 'postmaster.pid')) { throw 'Existe un postmaster.pid sin servidor activo.' }
        $launcher = Start-Process -FilePath "$pg/pg_ctl.exe" -ArgumentList @('-D', "`"$cluster`"", '-l', "`"$(Join-Path $work 'postgresql.log')`"", '-o', ('"-h 127.0.0.1 -p ' + $port + '"'), '-w', '-t', '30', 'start') `
            -NoNewWindow -PassThru -RedirectStandardOutput (Join-Path $work 'pg_ctl.out') -RedirectStandardError (Join-Path $work 'pg_ctl.err')
        $launcher.WaitForExit()
        if ($launcher.ExitCode) { throw 'No se pudo iniciar el clúster desechable.' }
        $started = $true
    }

    $psql = @('-X', '-h', '127.0.0.1', '-p', "$port", '-U', $role, '-v', 'ON_ERROR_STOP=1', '--no-password')
    $live = & "$pg/psql.exe" @psql -d postgres -Atc "select system_identifier||'|'||host(inet_server_addr())||'|'||inet_server_port() from pg_control_system()"
    if ($LASTEXITCODE -or $live -ne "$expectedId|127.0.0.1|$port") { throw 'El servidor activo no es el clúster desechable esperado.' }
    if ((& "$pg/psql.exe" @psql -d postgres -Atc "select 1 from pg_database where datname='$database'") -eq '1') {
        & "$pg/dropdb.exe" -w -h 127.0.0.1 -p $port -U $role $database
        if ($LASTEXITCODE) { throw 'No se pudo recrear la base E2E.' }
    }
    & "$pg/createdb.exe" -w -h 127.0.0.1 -p $port -U $role -O $role $database
    if ($LASTEXITCODE) { throw 'No se pudo crear la base E2E.' }

    Push-Location $backend
    try {
        if (Test-Path $env:APP_CONFIG_CACHE) { throw 'Existe una configuración en caché que podría alterar el destino.' }
        @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
$r = Illuminate\Support\Facades\DB::selectOne('select host(inet_server_addr()) as host, inet_server_port() as port, current_database() as db');
if ($c['host'] !== '127.0.0.1' || $r->host !== '127.0.0.1' || (string) $r->port !== getenv('DB_PORT') || $r->db !== 'navidad_solidaria_e2e') exit(12);
echo 'Destino E2E verificado: 127.0.0.1:'.$r->port.'/'.$r->db.PHP_EOL;
'@ | php
        if ($LASTEXITCODE) { throw 'Laravel no apunta a la base E2E.' }
        & php artisan migrate --force --no-interaction | Out-Null
        if ($LASTEXITCODE) { throw 'Las migraciones fallaron en la base E2E.' }
        & php artisan db:seed --class=RolePermissionSeeder --force --no-interaction | Out-Null
        if ($LASTEXITCODE) { throw 'No se pudieron sembrar los roles.' }

        $env:E2E_ADMIN_EMAIL = 'administrador.e2e@example.test'
        $env:E2E_ADMIN_PASSWORD = 'Nsm' + [Guid]::NewGuid().ToString('N').Substring(0, 16) + '7q'
        @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::query()->create(['name' => 'Administrador Municipal', 'email' => getenv('E2E_ADMIN_EMAIL'), 'password' => getenv('E2E_ADMIN_PASSWORD')]);
$user->forceFill(['is_active' => true, 'activation_review_required' => false])->save();
$user->assignRole(App\Support\RoleNames::ADMINISTRATOR);
echo 'Administrador inicial creado.'.PHP_EOL;
'@ | php
        if ($LASTEXITCODE) { throw 'No se pudo crear el administrador inicial.' }
    } finally {
        Pop-Location
    }

    $processes += Start-Process php -ArgumentList @('-d', 'extension=gd', '-d', 'zend_extension=opcache', '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-S', "127.0.0.1:$BackendPort", '-t', 'public', 'public/index.php') `
        -WorkingDirectory $backend -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $work 'php.out') -RedirectStandardError (Join-Path $work 'php.err')

    $dist = Join-Path $work 'dist'
    Push-Location $frontend
    try {
        & npx vite build --outDir $dist --emptyOutDir --logLevel error
        if ($LASTEXITCODE) { throw 'No se pudo construir el frontend.' }
    } finally {
        Pop-Location
    }
    $processes += Start-Process cmd -ArgumentList @('/c', 'npx', 'vite', 'preview', '--outDir', "`"$dist`"", '--host', '127.0.0.1', '--port', "$FrontendPort", '--strictPort') `
        -WorkingDirectory $frontend -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $work 'vite.out') -RedirectStandardError (Join-Path $work 'vite.err')

    $ready = $false
    for ($i = 0; $i -lt 60 -and -not $ready; $i++) {
        try { $ready = (Invoke-WebRequest -UseBasicParsing -TimeoutSec 3 "$frontendUrl/up").StatusCode -eq 200 } catch { Start-Sleep -Milliseconds 500 }
    }
    if (-not $ready) { throw 'La aplicación E2E no respondió en /up.' }

    $env:E2E_BASE = $frontendUrl
    $env:E2E_OUTPUT = $Output
    $env:E2E_CHROME = $chrome
    & node (Join-Path $PSScriptRoot $Script)
    $exit = $LASTEXITCODE
} finally {
    foreach ($process in $processes) { if ($process -and -not $process.HasExited) { & taskkill /PID $process.Id /T /F | Out-Null } }
    foreach ($name in $secretNames) { Remove-Item "Env:$name" -ErrorAction SilentlyContinue }
    if ($started) {
        & "$pg/pg_ctl.exe" -D $cluster -m fast -w -t 30 stop | Out-Null
        'Clúster desechable detenido.'
    }
}
exit $exit
