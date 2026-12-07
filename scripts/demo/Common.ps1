$ErrorActionPreference = 'Stop'
$Repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$Root = Join-Path ([Environment]::GetFolderPath('LocalApplicationData')) 'NavidadSolidaria-D5'
$Pg = 'C:/Program Files/PostgreSQL/17/bin'
$Php = (Get-Command php.exe).Source
$Node = (Get-Command node.exe).Source
$Db = 'navidad_solidaria_demo'
$Role = 'navidad_d5_local'
$Utf = [Text.UTF8Encoding]::new($false)
Add-Type -AssemblyName System.Security
function NewSecret {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    [Convert]::ToBase64String($bytes)
}
function SaveProtected($Name,$Value) {
    [IO.File]::WriteAllBytes((Join-Path $Root $Name),[Security.Cryptography.ProtectedData]::Protect($Utf.GetBytes($Value),$null,'CurrentUser'))
}
function ReadProtected($Name) {
    $Utf.GetString([Security.Cryptography.ProtectedData]::Unprotect([IO.File]::ReadAllBytes((Join-Path $Root $Name)),$null,'CurrentUser'))
}
function InUse([int]$Port) {
    $socket = [Net.Sockets.TcpClient]::new()
    try { $socket.Connect('127.0.0.1',$Port); $true }
    catch [Net.Sockets.SocketException] { $false }
    finally { $socket.Dispose() }
}
function SetDemoEnv {
    Get-ChildItem Env: | Where-Object Name -Match '^(PG|DB_|APP_|SESSION_|SANCTUM_|MAIL_|AUTH_|REDIS_|CACHE_|QUEUE_|AWS_|SUPABASE_|VITE_|CORS_|PERSONAL_DATA_|DELIVERY_AUTHORIZATION_|LARAVEL_STORAGE_PATH)' |
        ForEach-Object { [Environment]::SetEnvironmentVariable($_.Name,$null,'Process') }
    $s = ReadProtected 'runtime.dpapi' | ConvertFrom-Json
    $values = @{
        D5_ROOT=$Root; APP_ENV='local'; APP_DEBUG='false'; APP_URL='http://127.0.0.1:8015'; APP_KEY=$s.app
        APP_CONFIG_CACHE="$Root/unused-config.php"; DB_CONNECTION='pgsql'; DB_HOST='127.0.0.1'; DB_PORT='56455'
        DB_DATABASE=$Db; DB_USERNAME=$Role; DB_PASSWORD=$s.database; DB_SSLMODE='disable'; PGPASSWORD=$s.database
        PGSSLMODE='disable'; SESSION_DRIVER='database'; SESSION_COOKIE='navidad_d5_session'; SESSION_SECURE_COOKIE='false'
        SANCTUM_STATEFUL_DOMAINS='127.0.0.1:5175'; CORS_ALLOWED_ORIGINS='http://127.0.0.1:5175'
        VITE_API_BASE_URL='http://127.0.0.1:8015'; MAIL_MAILER='array'; CACHE_STORE='array'; QUEUE_CONNECTION='sync'
        PERSONAL_DATA_HMAC_KEY=$s.personal; DELIVERY_AUTHORIZATION_HMAC_KEY=$s.delivery
    }
    foreach($key in $values.Keys){[Environment]::SetEnvironmentVariable($key,$values[$key],'Process')}
}
function ClusterId {
    $some = (& "$Pg/pg_controldata.exe" "$Root/data" | Select-String 'Database system identifier').ToString().Split(':')[-1].Trim()
    if ($LASTEXITCODE -ne 0 -or $some -notmatch '^\d{19}$') { throw 'Identidad de clúster inválida.' }
    $some
}
function AssertFiles {
    $id = ClusterId
    if ($id -ne [IO.File]::ReadAllText("$Root/cluster.id").Trim()) { throw 'Directorio ajeno a D5.' }
    $id
}
function AssertDb([string]$Name=$Db) {
    if ($Name -notin @($Db,'postgres')) { throw 'Base fuera de D5.' }
    $id = AssertFiles
    $dir = (Join-Path $Root 'data').Replace('\','/')
    $sql = "select concat_ws('|',(select system_identifier from pg_control_system()),host(inet_server_addr()),inet_server_port(),current_database(),session_user,current_user,current_setting('listen_addresses'),replace(current_setting('data_directory'),chr(92),'/'),(current_setting('server_version_num')::int/10000)::text)"
    $actual = & "$Pg/psql.exe" -X -w -h 127.0.0.1 -p 56455 -U $Role -d $Name -At -v ON_ERROR_STOP=1 -c $sql
    if ($LASTEXITCODE -ne 0 -or $actual -ne "$id|127.0.0.1|56455|$Name|$Role|$Role|127.0.0.1|$dir|17") { throw 'Identidad SQL inesperada.' }
}
function StartDb {
    $null = AssertFiles
    if (InUse 56455) { AssertDb; return }
    $args = '-D "{0}/data" -l "{0}/postgres.log" -o "-h 127.0.0.1 -p 56455" -t 25 -w start' -f $Root
    $start = Start-Process "$Pg/pg_ctl.exe" -ArgumentList $args -WindowStyle Hidden -PassThru -RedirectStandardOutput "$Root/start.out" -RedirectStandardError "$Root/start.err"
    $null = $start.Handle
    if (!$start.WaitForExit(30000) -or $start.ExitCode -ne 0) { throw 'pg_ctl no confirmó el arranque de D5.' }
    & "$Pg/pg_isready.exe" -h 127.0.0.1 -p 56455 -t 3 -q
    if ($LASTEXITCODE -ne 0) { throw 'PostgreSQL D5 no acepta conexiones.' }
    $instance = Get-Content -LiteralPath "$Root/data/postmaster.pid"
    $data = (Join-Path $Root 'data').Replace('\','/')
    if ($instance[1].Replace('\','/') -ne $data -or $instance[3] -ne '56455' -or
        (Get-Process -Id ([int]$instance[0])).ProcessName -ne 'postgres') { throw 'Proceso PostgreSQL D5 inesperado.' }
    AssertDb 'postgres'
}

function Fixture([string]$Mode) {
    if (Test-Path "$Root/backend/.env") { throw 'La copia D5 contiene .env.' }
    Push-Location "$Root/backend"
    try {
        & $Php -d extension=sodium "$PSScriptRoot/Fixture.php" $Mode
        if ($LASTEXITCODE -ne 0) { throw "Falló el auxiliar D5 ($Mode)." }
    } finally { Pop-Location }
}
