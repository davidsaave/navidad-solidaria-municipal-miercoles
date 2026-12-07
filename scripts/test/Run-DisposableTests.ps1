[CmdletBinding()]
param(
    [string]$Filter,
    [string]$Output = (Join-Path ([IO.Path]::GetTempPath()) 'nsm-phpunit'),
    [switch]$KeepRunning,
    # Muestra el nombre de cada prueba en lugar de puntos.
    [switch]$TestDox
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$backend = Join-Path $root 'backend'
$lab = Join-Path $root 'docs\evaluacion-final\Revision_E3.8.2\laboratorio'
$cluster = Join-Path $lab 'pgsql'
$pg = 'C:/Program Files/PostgreSQL/17/bin'
$port = 55432
$database = 'navidad_solidaria_disposable_test'
$role = 'navidad_solidaria_test'

$expectedId = (Get-Content (Join-Path $lab 'cluster-id.txt') -Raw).Trim()
if (-not (& "$pg/pg_controldata.exe" $cluster | Select-String ('^(Database system identifier|Identificador de sistema):\s+' + [regex]::Escape($expectedId) + '$'))) {
    throw 'El directorio de datos no corresponde al clúster desechable registrado.'
}

New-Item -ItemType Directory -Force $Output | Out-Null
$state = Get-Content -Raw (Join-Path $lab 'privado\entorno.json') | ConvertFrom-Json
foreach ($name in 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY') {
    [Environment]::SetEnvironmentVariable($name, [string]$state.$name, 'Process')
}
$env:PGPASSWORD = $state.DB_PASSWORD
$env:LC_MESSAGES = 'C'
$env:PGOPTIONS = '-c statement_timeout=60000 -c lock_timeout=8000'
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_CONFIG_CACHE = 'bootstrap/cache/config.disposable.testing.php'
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = "$port"
$env:DB_DATABASE = $database
$env:DB_USERNAME = $role
$env:DB_URL = ''
$env:DB_SSLMODE = 'disable'
$env:DB_PERSISTENT = 'false'
$env:CACHE_STORE = 'array'
$env:MAIL_MAILER = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:DELIVERY_EVIDENCE_DRIVER = 'local'
foreach ($name in 'SUPABASE_STORAGE_KEY', 'SUPABASE_STORAGE_URL', 'SUPABASE_STORAGE_TOKEN', 'PGSSLROOTCERT') {
    Remove-Item "Env:$name" -ErrorAction SilentlyContinue
}
$env:TEMP = (New-Item -ItemType Directory -Force (Join-Path $Output 'temporales')).FullName
$env:TMP = $env:TEMP
$env:E36_SYNTHETIC_OUTPUT = (New-Item -ItemType Directory -Force (Join-Path $Output 'exportaciones')).FullName
$scan = (New-Item -ItemType Directory -Force (Join-Path $Output 'php-ini')).FullName
@('extension=gd', 'extension=sodium', 'extension=zip') | Set-Content -Encoding ASCII (Join-Path $scan 'nsm.ini')
$env:PHP_INI_SCAN_DIR = $scan

$started = $false
& "$pg/pg_isready.exe" -h 127.0.0.1 -p $port -t 1 | Out-Null
if ($LASTEXITCODE -eq 2) {
    if (Test-Path (Join-Path $cluster 'postmaster.pid')) { throw 'Existe un postmaster.pid sin servidor activo.' }
    $launcher = Start-Process -FilePath "$pg/pg_ctl.exe" -ArgumentList @('-D', "`"$cluster`"", '-l', "`"$(Join-Path $Output 'postgresql.log')`"", '-o', '"-h 127.0.0.1 -p ' + $port + '"', '-w', '-t', '30', 'start') `
        -NoNewWindow -PassThru -RedirectStandardOutput (Join-Path $Output 'pg_ctl.out') -RedirectStandardError (Join-Path $Output 'pg_ctl.err')
    $launcher.WaitForExit()
    if ($launcher.ExitCode) { throw 'No se pudo iniciar el clúster desechable.' }
    $started = $true
}

$psql = @('-X', '-h', '127.0.0.1', '-p', "$port", '-U', $role, '-v', 'ON_ERROR_STOP=1', '--no-password')
try {
    $live = & "$pg/psql.exe" @psql -d postgres -Atc "select system_identifier||'|'||host(inet_server_addr())||'|'||inet_server_port() from pg_control_system()"
    if ($LASTEXITCODE -or $live -ne "$expectedId|127.0.0.1|$port") { throw 'El servidor activo no es el clúster desechable esperado.' }

    $exists = & "$pg/psql.exe" @psql -d postgres -Atc "select 1 from pg_database where datname='$database'"
    if ($exists -ne '1') {
        & "$pg/createdb.exe" -w -h 127.0.0.1 -p $port -U $role -O $role $database
        if ($LASTEXITCODE) { throw 'No se pudo crear la base desechable.' }
    }

    Push-Location $backend
    try {
        if (Test-Path $env:APP_CONFIG_CACHE) { throw 'Existe una configuración en caché que podría alterar el destino.' }
        $check = @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (config('database.default') !== 'pgsql' || $c['host'] !== '127.0.0.1' || (string) $c['port'] !== getenv('DB_PORT') || $c['database'] !== getenv('DB_DATABASE') || $c['username'] !== getenv('DB_USERNAME')) exit(11);
$r = Illuminate\Support\Facades\DB::selectOne('select host(inet_server_addr()) as host, inet_server_port() as port, current_database() as db, current_user as role');
if ($r->host !== '127.0.0.1' || (string) $r->port !== getenv('DB_PORT') || $r->db !== $c['database'] || $r->role !== $c['username']) exit(12);
echo 'Destino verificado: 127.0.0.1:'.$r->port.'/'.$r->db.' como '.$r->role.PHP_EOL;
'@
        $check | php
        if ($LASTEXITCODE) { throw 'Laravel no apunta al destino desechable.' }

        [xml]$config = Get-Content -Raw 'phpunit.pgsql.xml'
        foreach ($variable in @($config.phpunit.php.env)) {
            if ($variable.name -in 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY', 'DB_PASSWORD') {
                [void]$variable.ParentNode.RemoveChild($variable)
            } elseif ($variable.name -in 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'APP_CONFIG_CACHE') {
                $variable.SetAttribute('value', [Environment]::GetEnvironmentVariable($variable.name))
            }
        }
        $config.DocumentElement.SetAttribute('bootstrap', [string](Join-Path $backend 'vendor/autoload.php'))
        foreach ($node in (@($config.SelectNodes('/phpunit/testsuites/testsuite/directory')) + @($config.SelectNodes('/phpunit/source/include/directory')))) {
            $node.InnerText = [string](Join-Path $backend $node.InnerText)
        }
        $configPath = Join-Path $Output 'phpunit.disposable.xml'
        $config.Save($configPath)

        $arguments = @('vendor/bin/phpunit', '-c', $configPath, '--do-not-cache-result', '--colors=never')
        if ($Filter) { $arguments += @('--filter', $Filter) }
        if ($TestDox) { $arguments += '--testdox' }
        & php @arguments 2>&1 | Tee-Object -FilePath (Join-Path $Output 'phpunit.out')
        $exit = $LASTEXITCODE
        "PHPUnit terminó con código $exit"
    } finally {
        Pop-Location
    }
} finally {
    foreach ($name in 'DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY', 'PGPASSWORD') {
        Remove-Item "Env:$name" -ErrorAction SilentlyContinue
    }
    if ($started -and -not $KeepRunning) {
        & "$pg/pg_ctl.exe" -D $cluster -m fast -w -t 30 stop | Out-Null
        'Clúster desechable detenido.'
    }
}
exit $exit
