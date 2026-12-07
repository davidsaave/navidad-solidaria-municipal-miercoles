[CmdletBinding()]
param(
    [string]$Output
)

# Aplica las migraciones de Laravel en una base vacía del clúster desechable y exporta
# el catálogo (tablas, columnas, PK, FK, UNIQUE y CHECK) a JSON para dibujar el modelo.
# Nunca se conecta a Supabase.

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
if (-not $Output) { $Output = Join-Path $root 'docs\evaluacion-final\evidencias\modelo\esquema.json' }
$backend = Join-Path $root 'backend'
$lab = Join-Path $root 'docs\evaluacion-final\Revision_E3.8.2\laboratorio'
$cluster = Join-Path $lab 'pgsql'
$pg = 'C:/Program Files/PostgreSQL/17/bin'
$port = 55432
$role = 'navidad_solidaria_test'
$database = 'navidad_tihi43_modelo'
$work = Join-Path ([IO.Path]::GetTempPath()) 'nsm-modelo'
New-Item -ItemType Directory -Force $work, (Split-Path -Parent $Output) | Out-Null

$expectedId = (Get-Content (Join-Path $lab 'cluster-id.txt') -Raw).Trim()
$env:LC_MESSAGES = 'C'
if (-not (& "$pg/pg_controldata.exe" $cluster | Select-String ('^(Database system identifier|Identificador de sistema):\s+' + [regex]::Escape($expectedId) + '$'))) {
    throw 'El directorio de datos no corresponde al clúster desechable registrado.'
}
$state = Get-Content -Raw (Join-Path $lab 'privado\entorno.json') | ConvertFrom-Json
foreach ($name in 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY') {
    [Environment]::SetEnvironmentVariable($name, [string]$state.$name, 'Process')
}
$env:PGPASSWORD = $state.DB_PASSWORD
$env:PGCLIENTENCODING = 'UTF8'
$settings = @{
    APP_ENV = 'local'; APP_DEBUG = 'false'; APP_CONFIG_CACHE = 'bootstrap/cache/config.modelo.php'
    DB_CONNECTION = 'pgsql'; DB_HOST = '127.0.0.1'; DB_PORT = "$port"; DB_DATABASE = $database; DB_USERNAME = $role; DB_URL = ''; DB_SSLMODE = 'disable'
    DB_PERSISTENT = 'false'; CACHE_STORE = 'array'; SESSION_DRIVER = 'array'; QUEUE_CONNECTION = 'sync'; LOG_CHANNEL = 'stderr'; LOG_LEVEL = 'warning'
}
foreach ($entry in $settings.GetEnumerator()) { [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process') }

$psql = @('-X', '-h', '127.0.0.1', '-p', "$port", '-U', $role, '--no-password')
$started = $false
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
    $live = & "$pg/psql.exe" @psql -d postgres -Atc "select system_identifier||'|'||host(inet_server_addr())||'|'||inet_server_port() from pg_control_system()"
    if ($LASTEXITCODE -or $live -ne "$expectedId|127.0.0.1|$port") { throw 'El servidor activo no es el clúster desechable esperado.' }

    & "$pg/dropdb.exe" -w -h 127.0.0.1 -p $port -U $role --if-exists $database
    & "$pg/createdb.exe" -w -h 127.0.0.1 -p $port -U $role -O $role $database
    if ($LASTEXITCODE) { throw "No se pudo crear $database." }

    Push-Location $backend
    try {
        if (Test-Path $env:APP_CONFIG_CACHE) { throw 'Existe una configuración en caché que podría alterar el destino.' }
        @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$r = Illuminate\Support\Facades\DB::selectOne('select host(inet_server_addr()) as host, inet_server_port() as port, current_database() as db');
if ($r->host !== '127.0.0.1' || (string) $r->port !== getenv('DB_PORT') || $r->db !== getenv('DB_DATABASE')) exit(12);
'@ | php
        if ($LASTEXITCODE) { throw 'Laravel no apunta a la base desechable.' }
        & php artisan migrate --force --no-interaction | Out-Null
        if ($LASTEXITCODE) { throw 'Las migraciones fallaron.' }
    } finally {
        Pop-Location
    }

    $raw = Join-Path $work 'esquema.json'
    & "$pg/psql.exe" @psql -d $database -At -v ON_ERROR_STOP=1 -f (Join-Path $here 'esquema-catalogo.sql') -o $raw
    if ($LASTEXITCODE) { throw 'No se pudo leer el catálogo.' }
    $json = [IO.File]::ReadAllText($raw, [Text.Encoding]::UTF8) | ConvertFrom-Json
    [IO.File]::WriteAllText($Output, ([IO.File]::ReadAllText($raw, [Text.Encoding]::UTF8)).Trim(), (New-Object System.Text.UTF8Encoding($false)))
    "Catálogo exportado: $(@($json.tables).Count) tablas, $(@($json.constraints | Where-Object type -eq 'f').Count) llaves foráneas"
} finally {
    & "$pg/dropdb.exe" -w -h 127.0.0.1 -p $port -U $role --if-exists $database 2>$null
    foreach ($name in 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY', 'PGPASSWORD') { Remove-Item "Env:$name" -ErrorAction SilentlyContinue }
    if ($started) { & "$pg/pg_ctl.exe" -D $cluster -m fast -w -t 30 stop | Out-Null; 'Clúster desechable detenido.' }
}
