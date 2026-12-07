param()
. "$PSScriptRoot/Common.ps1"
SetDemoEnv
$baseline = "$Root/baseline"
if (Test-Path "$Root/d55-state.json") {
    $baseline = "$Root/validation-current"
    if (!(Test-Path "$baseline/manifest.json")) { throw 'Falta la copia de validación D5.5.' }
}
foreach($p in @(56456,8016,5176)){ if(InUse $p){throw "Puerto de validación ocupado: $p"} }
$clone="$Root/check-$([guid]::NewGuid().ToString('N'))"
New-Item -ItemType Directory -Path $clone | Out-Null
$roleTest='d5_validation_local'
$dbTest='navidad_d5_validation'
$pass=NewSecret
[IO.File]::WriteAllText("$clone/init.tmp",$pass,$Utf)
try {
    & "$Pg/initdb.exe" -D "$clone/data" -U $roleTest --auth=scram-sha-256 "--pwfile=$clone/init.tmp" --encoding=UTF8 --no-locale | Out-Null
    if($LASTEXITCODE -ne 0){throw 'initdb de validación falló.'}
} finally { Remove-Item -LiteralPath "$clone/init.tmp" }
$id=(& "$Pg/pg_controldata.exe" "$clone/data" | Select-String 'Database system identifier').ToString().Split(':')[-1].Trim()
if($id -notmatch '^\d{19}$' -or $id -eq (AssertFiles)){throw 'Identidad de validación inválida.'}
$env:PGPASSWORD=$pass
$env:DB_PASSWORD=$pass
$env:DB_USERNAME=$roleTest
$env:DB_DATABASE=$dbTest
$env:DB_PORT='56456'
$env:APP_URL='http://127.0.0.1:8016'
$env:VITE_API_BASE_URL=$env:APP_URL
$env:CORS_ALLOWED_ORIGINS='http://127.0.0.1:5176'
$env:SANCTUM_STATEFUL_DOMAINS='127.0.0.1:5176'
$env:SESSION_COOKIE='navidad_d5_validation'
$env:D5_VALIDATION='disposable'
$env:APP_CONFIG_CACHE="$clone/config.php"
function CheckClone($name) {
    $sql="select concat_ws('|',(select system_identifier from pg_control_system()),host(inet_server_addr()),inet_server_port(),current_database(),current_user,current_setting('listen_addresses'),replace(current_setting('data_directory'),chr(92),'/'),current_setting('server_version_num')::int/10000)"
    $result=& "$Pg/psql.exe" -X -w -h 127.0.0.1 -p 56456 -U $roleTest -d $name -At -v ON_ERROR_STOP=1 -c $sql
    $data="$clone/data".Replace('\','/')
    if($LASTEXITCODE -ne 0 -or $result -ne "$id|127.0.0.1|56456|$name|$roleTest|127.0.0.1|$data|17"){throw 'Identidad SQL de validación inesperada.'}
}
$apps=@()
try {
    $args='-D "{0}/data" -l "{0}/postgres.log" -o "-h 127.0.0.1 -p 56456" -w start' -f $clone
    $proc=Start-Process "$Pg/pg_ctl.exe" -ArgumentList $args -PassThru -WindowStyle Hidden -RedirectStandardOutput "$clone/pg.out" -RedirectStandardError "$clone/pg.err"
    for ($i=0; $i -lt 100 -and !(InUse 56456); $i++) { Start-Sleep -Milliseconds 300 }
    CheckClone 'postgres'
    & "$Pg/createdb.exe" -w -h 127.0.0.1 -p 56456 -U $roleTest $dbTest
    if($LASTEXITCODE -ne 0){throw 'No se creó la base de validación.'}
    CheckClone $dbTest
    $manifest=Get-Content -Raw "$baseline/manifest.json" | ConvertFrom-Json
    foreach($f in $manifest) {
        $candidate=[IO.Path]::GetFullPath((Join-Path $baseline $f.path))
        if(!$candidate.StartsWith([IO.Path]::GetFullPath($baseline)+'\',[StringComparison]::OrdinalIgnoreCase) -or (Get-FileHash -LiteralPath $candidate).Hash -ne $f.hash){throw 'Respaldo alterado.'}
    }
    & "$Pg/pg_restore.exe" -w -h 127.0.0.1 -p 56456 -U $roleTest -d $dbTest --exit-on-error --no-owner "$baseline/database.dump"
    if($LASTEXITCODE -ne 0){throw 'Restauración desechable incompleta.'}
    & robocopy.exe "$Root/backend" "$clone/backend" /E /XJ /XD storage /NFL /NDL /NJH /NJS /NP /R:0 /W:0 | Out-Null
    if($LASTEXITCODE -ge 8 -or (Test-Path "$clone/backend/.env")){throw 'Copia Laravel insegura o incompleta.'}
    New-Item -ItemType Directory -Force "$clone/backend/storage/framework/views","$clone/backend/storage/framework/sessions","$clone/backend/storage/logs" | Out-Null
    & robocopy.exe "$baseline/private" "$clone/backend/storage/app/private" /E /XJ /NFL /NDL /NJH /NJS /NP /R:0 /W:0 | Out-Null
    if($LASTEXITCODE -ge 8){throw 'Copia privada incompleta.'}
    Push-Location "$clone/backend"
    try{
        $effective=@'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo config('database.default').'|'.Illuminate\Support\Facades\DB::selectOne("select concat_ws('|',host(inet_server_addr()),inet_server_port(),current_database(),current_user) as identity")->identity;
'@ | & $Php
        if($LASTEXITCODE -ne 0 -or $effective -ne "pgsql|127.0.0.1|56456|$dbTest|$roleTest"){throw 'Conexión efectiva Laravel inesperada.'}
    } finally { Pop-Location }
    $apps+=Start-Process $Php -ArgumentList '-S','127.0.0.1:8016','../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php' -WorkingDirectory "$clone/backend/public" -PassThru -WindowStyle Hidden -RedirectStandardOutput "$clone/api.out" -RedirectStandardError "$clone/api.err"
    $apps+=Start-Process $Node -ArgumentList 'node_modules/vite/bin/vite.js','--host','127.0.0.1','--port','5176','--strictPort' -WorkingDirectory "$Repo/frontend" -PassThru -WindowStyle Hidden -RedirectStandardOutput "$clone/ui.out" -RedirectStandardError "$clone/ui.err"
    $up=$false
    for($i=0;$i -lt 40 -and !$up;$i++){
        try {
            $a=Invoke-WebRequest -UseBasicParsing 'http://127.0.0.1:8016/sanctum/csrf-cookie' -TimeoutSec 2
            $b=Invoke-WebRequest -UseBasicParsing 'http://127.0.0.1:5176/login' -TimeoutSec 2
            $up=$a.StatusCode -eq 204 -and $b.StatusCode -eq 200
        } catch { Start-Sleep -Milliseconds 300 }
    }
    if(!$up){throw 'API o interfaz de validación indisponible.'}
    $OutputEncoding=$Utf
    ReadProtected 'accounts.dpapi' | & $Node "$PSScriptRoot/Validate.mjs" api $clone
    if($LASTEXITCODE -ne 0){throw 'Validación API falló.'}
    if (Test-Path "$Root/d55-state.json") { $env:D55_PORTAL_VALIDATION='1' }
    ReadProtected 'accounts.dpapi' | & $Node "$PSScriptRoot/Validate.mjs" browser $clone
    if($LASTEXITCODE -ne 0){throw 'Validación visual falló.'}
    if ($env:D55_PORTAL_VALIDATION -eq '1') {
        $originalAccounts=ReadProtected 'accounts.dpapi' | ConvertFrom-Json
        $staff=ReadProtected 'portal-accounts.dpapi' | ConvertFrom-Json
        $staff[0] | Add-Member -NotePropertyName permissions -NotePropertyValue @('campaign_registrations.create')
        $staff[1] | Add-Member -NotePropertyName permissions -NotePropertyValue @('campaign_registrations.view')
        $staff[2] | Add-Member -NotePropertyName permissions -NotePropertyValue @('campaign_registrations.create','campaign_registrations.view','campaign_registrations.rejection.request')
        CheckClone $dbTest
        foreach ($account in @($staff[1],$staff[2])) {
            if ($account.email -notmatch '^d55-(consulta|integral)@example\.test$') { throw 'Cuenta de portal inesperada.' }
            $code=-join (& "$Pg/psql.exe" -X -w -h 127.0.0.1 -p 56456 -U $roleTest -d $dbTest -At -v ON_ERROR_STOP=1 -c "select r.code from campaign_registrations r join users u on u.id=r.created_by where u.email='$($account.email)' order by r.id limit 1")
            if ($LASTEXITCODE -ne 0 -or !$code) { throw 'No se encontró la postulación de demostración.' }
            $account | Add-Member -NotePropertyName code -NotePropertyValue $code
        }
        $staffPacket=@(foreach ($account in $staff) {
            @{email=$account.email;password=$account.password;permissions=@($account.permissions);code=$account.code}
        })
        $admin=$originalAccounts[0]
        $packet=ConvertTo-Json -InputObject @{admin=@{email=$admin.email;password=$admin.password;role=$admin.role};staff=$staffPacket} -Depth 5 -Compress
        $packet | & $Node "$PSScriptRoot/Validate.mjs" portal-browser $clone
        if ($LASTEXITCODE -ne 0) { throw 'Validación visual de funcionarios falló.' }
        $inventorySql="select md5(string_agg(md5(row_to_json(t)::text),',' order by id)) from inventory_balances t"
        $initialInventory=& "$Pg/psql.exe" -X -w -h 127.0.0.1 -p 56456 -U $roleTest -d $dbTest -At -v ON_ERROR_STOP=1 -c $inventorySql
        if ($LASTEXITCODE -ne 0 -or !$initialInventory) { throw 'Huella de inventario inicial no disponible.' }
        $packet | & $Node "$PSScriptRoot/Validate.mjs" portal $clone
        if ($LASTEXITCODE -ne 0) { throw 'Validación de postulación y rechazo falló.' }
        $finalInventory=& "$Pg/psql.exe" -X -w -h 127.0.0.1 -p 56456 -U $roleTest -d $dbTest -At -v ON_ERROR_STOP=1 -c $inventorySql
        if ($LASTEXITCODE -ne 0 -or $finalInventory -ne $initialInventory) { throw 'El recorrido de rechazo cambió el inventario.' }
        Write-Host 'Inventario intacto durante el registro, consulta y resolución de rechazos.'
    }
} finally {
    foreach($app in $apps){if(!$app.HasExited){$app.Kill();$null=$app.WaitForExit(10000)}}
    if(InUse 56456){
        CheckClone 'postgres'
        & "$Pg/pg_ctl.exe" -D "$clone/data" -w -m fast stop | Out-Null
        if($LASTEXITCODE -ne 0){throw 'No se detuvo el clúster de validación.'}
    }
    Write-Host "Evidencia desechable: $clone"
}
