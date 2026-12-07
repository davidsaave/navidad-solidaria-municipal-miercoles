param([switch]$NoBrowser)
. "$PSScriptRoot/Common.ps1"
SetDemoEnv
if (Test-Path "$Root/d55-maintenance") { throw 'La actualización D5.5 requiere completar las comprobaciones antes de arrancar.' }
if (!(Test-Path "$Root/accounts.dpapi")) { throw 'La preparación D5 está incompleta.' }
if (Test-Path "$Root/e2-maintenance") { throw 'El corte E2 requiere completar la verificación antes de arrancar.' }
if ((Test-Path "$Root/e2-state.json") -and !(Test-Path "$Root/frontend-release-e131/frontend/vite.config.ts")) {
    throw 'Falta el frontend verificado de E1.3.1.'
}
$state = "$Root/processes.json"
if (Test-Path $state) { throw 'Ejecuta Stop.ps1 antes de reiniciar.' }
foreach ($port in @(8015,5175)) { if (InUse $port) { throw "Puerto ocupado: $port." } }
StartDb
AssertDb
$release = if (Test-Path "$Root/e2-state.json") { 'E1.3.1' } elseif (Test-Path "$Root/e11-state.json") { 'E1.1' } else { 'D5' }
if ($release -eq 'E1.3.1') { Fixture 'e2-schema' } else { Fixture 'schema' }
$records = @()
function Launch($Image,$Arguments,$Directory,$Name) {
    $params = @{ FilePath=$Image; ArgumentList=$Arguments; WorkingDirectory=$Directory; WindowStyle='Hidden'; PassThru=$true
        RedirectStandardOutput="$Root/$Name.stdout"; RedirectStandardError="$Root/$Name.stderr" }
    $p = Start-Process @params
    $script:records += @{ pid=$p.Id; started=[string]$p.StartTime.ToUniversalTime().Ticks; image=$Image }
    [IO.File]::WriteAllText($state,(ConvertTo-Json -InputObject @($script:records) -Compress),$Utf)
}
try {
    Launch $Php @('-S','127.0.0.1:8015','../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php') "$Root/backend/public" 'laravel'
    $frontend = "$Repo/frontend"
    if ($release -eq 'E1.3.1') { $frontend = "$Root/frontend-release-e131/frontend" }
    if ($release -eq 'E1.1' -and (Test-Path "$Root/frontend-release-e11/frontend/vite.config.ts")) {
        $frontend = "$Root/frontend-release-e11/frontend"
    }
    Launch $Node @('node_modules/vite/bin/vite.js','--configLoader','runner','--host','127.0.0.1','--port','5175','--strictPort') $frontend 'react'
    $until = (Get-Date).AddSeconds(30)
    do {
        $up = $false
        try {
            $api = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8015/sanctum/csrf-cookie' -Headers @{Accept='application/json'} -TimeoutSec 2
            $ui = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:5175/login' -TimeoutSec 2
            $up = $api.StatusCode -eq 204 -and $ui.StatusCode -eq 200
        } catch {}
        if (!$up) { Start-Sleep -Milliseconds 300 }
    } until ($up -or (Get-Date) -ge $until)
    if (!$up) { throw 'Laravel o React no respondió en loopback.' }
} catch {
    & "$PSScriptRoot/Stop.ps1"
    throw
}
Write-Host "Demostración $release en http://127.0.0.1:5175/login"
if (!$NoBrowser) {
    $chrome = "$env:ProgramFiles/Google/Chrome/Application/chrome.exe"
    if (!(Test-Path $chrome)) { throw 'Abre http://127.0.0.1:5175 en Chrome.' }
    $profile = '"'+(Join-Path $Root ("chrome-"+$release))+'"'
    Start-Process -FilePath $chrome -ArgumentList @("--user-data-dir=$profile",'--disable-background-networking','--disable-sync','--no-first-run','--no-proxy-server','"--host-resolver-rules=EXCLUDE 127.0.0.1, MAP * ~NOTFOUND"','http://127.0.0.1:5175/login')
}
