[CmdletBinding()]
param(
    [string]$Output,
    [string]$Capture
)

# Genera Base_de_datos.sql a partir de las migraciones actuales (DDL), los roles y
# permisos sembrados por Laravel y los datos de prueba de datos-prueba.sql (DML).
# Todo ocurre en el clúster PostgreSQL desechable del laboratorio; nunca en Supabase.

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
if (-not $Output) { $Output = Join-Path $root 'entrega-final\EntregaFinal_Saavedra_Castro_TIHI43\01_Sistema\Base_de_datos.sql' }
if (-not $Capture) { $Capture = Join-Path $root 'docs\evaluacion-final\evidencias\informe\42-script-bd-psql.png' }
$backend = Join-Path $root 'backend'
$lab = Join-Path $root 'docs\evaluacion-final\Revision_E3.8.2\laboratorio'
$cluster = Join-Path $lab 'pgsql'
$pg = 'C:/Program Files/PostgreSQL/17/bin'
$port = 55432
$role = 'navidad_solidaria_test'
$source = 'navidad_tihi43_origen'
$check = 'navidad_tihi43'
$work = Join-Path ([IO.Path]::GetTempPath()) 'nsm-sql'
New-Item -ItemType Directory -Force $work, (Split-Path -Parent $Output), (Split-Path -Parent $Capture) | Out-Null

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
$settings = @{
    APP_ENV = 'local'; APP_DEBUG = 'false'; APP_CONFIG_CACHE = 'bootstrap/cache/config.sql.php'
    DB_CONNECTION = 'pgsql'; DB_HOST = '127.0.0.1'; DB_PORT = "$port"; DB_DATABASE = $source; DB_USERNAME = $role; DB_URL = ''; DB_SSLMODE = 'disable'
    DB_PERSISTENT = 'false'; CACHE_STORE = 'array'; SESSION_DRIVER = 'array'; QUEUE_CONNECTION = 'sync'; LOG_CHANNEL = 'stderr'; LOG_LEVEL = 'warning'
}
foreach ($entry in $settings.GetEnumerator()) { [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process') }

$dumpConn = @('-h', '127.0.0.1', '-p', "$port", '-U', $role, '--no-password')
$psql = @('-X') + $dumpConn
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

    foreach ($database in $source, $check) {
        & "$pg/dropdb.exe" -w -h 127.0.0.1 -p $port -U $role --if-exists $database
        & "$pg/createdb.exe" -w -h 127.0.0.1 -p $port -U $role -O $role $database
        if ($LASTEXITCODE) { throw "No se pudo crear $database." }
    }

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
        & php artisan db:seed --class=RolePermissionSeeder --force --no-interaction | Out-Null
        if ($LASTEXITCODE) { throw 'No se pudieron sembrar los roles.' }
    } finally {
        Pop-Location
    }

    $schema = Join-Path $work 'esquema.sql'
    $base = Join-Path $work 'base.sql'
    & "$pg/pg_dump.exe" @dumpConn -d $source --schema-only --no-owner --no-privileges -f $schema
    if ($LASTEXITCODE) { throw 'pg_dump del esquema falló.' }
    & "$pg/pg_dump.exe" @dumpConn -d $source --data-only --column-inserts --no-owner --no-privileges `
        -t public.migrations -t public.roles -t public.permissions -t public.role_has_permissions -f $base
    if ($LASTEXITCODE) { throw 'pg_dump de los datos base falló.' }

    $utf8 = New-Object System.Text.UTF8Encoding($false)
    $header = @"
-- ============================================================================
-- Navidad Solidaria Municipal · Script de base de datos (PostgreSQL 17)
-- Proyecto Integrado TIHI43 · INACAP Sede Santiago Sur
--
-- Contenido:
--   1. DDL: 48 tablas con llaves primarias, llaves foráneas, restricciones
--      CHECK y UNIQUE, índices, funciones y disparadores. Se generó con
--      pg_dump a partir de las migraciones de Laravel del proyecto.
--   2. DML base: registro de migraciones aplicadas, roles y permisos.
--   3. DML de prueba: territorios, organizaciones, puntos, campaña, horarios,
--      juguetes, existencias, beneficiarios e inscripciones ficticias.
--
-- Ejecución (en una base vacía):
--   createdb navidad_tihi43
--   psql -d navidad_tihi43 -v ON_ERROR_STOP=1 -f Base_de_datos.sql
--
-- Este script reemplaza a "php artisan migrate": no ejecute las migraciones
-- sobre una base creada con este archivo.
-- ============================================================================

"@
    $parts = @(
        $header,
        '-- ============================================================================', '-- 1. DDL', '-- ============================================================================',
        [IO.File]::ReadAllText($schema),
        '-- ============================================================================', '-- 2. DML BASE: MIGRACIONES APLICADAS, ROLES Y PERMISOS', '-- ============================================================================',
        [IO.File]::ReadAllText($base),
        [IO.File]::ReadAllText((Join-Path $here 'datos-prueba.sql'))
    )
    $text = ($parts -join "`n") -replace "`r`n", "`n"
    [IO.File]::WriteAllText($Output, $text, $utf8)
    "Script generado: $((Get-Content $Output).Count) líneas"

    # Verificación en una base vacía y captura real de la ventana de consola.
    $outDir = Split-Path -Parent $Output
    $fileName = Split-Path -Leaf $Output
    $q = 'C:/Program Files/PostgreSQL/17/bin/psql.exe'
    $conn = "-X -h 127.0.0.1 -p $port -U $role --no-password -d $check"
    $summary = "select (select count(*) from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE') as tablas, (select count(*) from pg_constraint where contype = 'p' and connamespace = 'public'::regnamespace) as llaves_primarias, (select count(*) from pg_constraint where contype = 'f' and connamespace = 'public'::regnamespace) as llaves_foraneas, (select count(*) from pg_constraint where contype = 'c' and connamespace = 'public'::regnamespace) as checks"
    $rows = "select 'roles' as tabla, count(*) from public.roles union all select 'permisos', count(*) from public.permissions union all select 'sectores', count(*) from public.sectors union all select 'puntos de entrega', count(*) from public.delivery_points union all select 'juguetes', count(*) from public.toys union all select 'existencias', count(*) from public.inventory_balances union all select 'inscripciones', count(*) from public.campaign_registrations"
    $badFk = "insert into public.delivery_points (sector_id, code, name) values (999999, 'P-X', 'Punto sin sector')"
    $badCheck = "insert into public.campaigns (name, year, status) values ('Prueba fuera de rango', 1999, 'open')"
    # Texto de los comandos que se muestran en pantalla (comillas simples duplicadas para el script interno).
    $echoFk = ('PS> psql -d ' + $check + ' -c "' + $badFk + '"').Replace("'", "''")
    $echoCheck = ('PS> psql -d ' + $check + ' -c "' + $badCheck + '"').Replace("'", "''")
    $demo = @"
function prompt { 'PS> ' }
chcp 65001 | Out-Null; [Console]::OutputEncoding = [Text.Encoding]::UTF8; `$env:PGCLIENTENCODING = 'UTF8'
Set-Location '$outDir'
Write-Host 'PS> psql -d $check -v ON_ERROR_STOP=1 -f $fileName' -ForegroundColor Yellow
& '$q' $conn -v ON_ERROR_STOP=1 -f '$fileName' 2>&1 | Select-Object -Last 9
Write-Host "Código de salida: `$LASTEXITCODE (0 = sin errores)"
Write-Host ''
Write-Host 'PS> psql -d $check -c "<recuento de tablas y restricciones>"' -ForegroundColor Yellow
& '$q' $conn -c "$summary"
Write-Host 'PS> psql -d $check -c "<filas cargadas por tabla>"' -ForegroundColor Yellow
& '$q' $conn -c "$rows"
Write-Host '$echoFk' -ForegroundColor Yellow
& '$q' $conn -c "$badFk" 2>&1 | ForEach-Object { "`$_" }
Write-Host '$echoCheck' -ForegroundColor Yellow
& '$q' $conn -c "$badCheck" 2>&1 | ForEach-Object { "`$_" }
"@
    $log = & (Join-Path $here 'Capture-ConsoleWindow.ps1') -Command $demo -Output $Capture -Title 'PostgreSQL 17 · psql' -Columns 120 -Rows 44 -TimeoutSeconds 300
    $log | Where-Object { $_ -notmatch '^\*+$|^(Inicio|Fin|Hora|Nombre de usuario|Usuario|Equipo|Aplicación|Id\. de proceso|PSVersion|PSEdition|PSCompatible|BuildVersion|CLRVersion|WSManStack|PSRemoting|SerializationVersion|Transcripción)' }
    $tables = & "$pg/psql.exe" @psql -d $check -Atc "select count(*) from information_schema.tables where table_schema='public' and table_type='BASE TABLE'"
    $fks = & "$pg/psql.exe" @psql -d $check -Atc "select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace"
    $regs = & "$pg/psql.exe" @psql -d $check -Atc "select count(*) from public.campaign_registrations"
    "Verificación: $tables tablas, $fks llaves foráneas, $regs inscripciones"
    if ($tables -ne '48' -or $regs -ne '6') { throw 'La verificación del script no coincide con lo esperado.' }
} finally {
    foreach ($database in $source, $check) { & "$pg/dropdb.exe" -w -h 127.0.0.1 -p $port -U $role --if-exists $database 2>$null }
    foreach ($name in 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY', 'PGPASSWORD') { Remove-Item "Env:$name" -ErrorAction SilentlyContinue }
    if ($started) { & "$pg/pg_ctl.exe" -D $cluster -m fast -w -t 30 stop | Out-Null; 'Clúster desechable detenido.' }
}
