param()
. "$PSScriptRoot/Common.ps1"
SetDemoEnv
$null = AssertFiles
$state = "$Root/processes.json"
if (Test-Path $state) {
    foreach ($entry in ([IO.File]::ReadAllText($state) | ConvertFrom-Json)) {
        if ($entry.image -notin @($Php,$Node)) { throw 'Ejecutable ajeno a D5.' }
        $p = Get-Process -Id $entry.pid -ErrorAction SilentlyContinue
        if (!$p) { continue }
        if ($p.Path -ne $entry.image -or $p.StartTime.ToUniversalTime().Ticks -ne [long]$entry.started) { throw 'PID ajeno a la sesión D5.' }
        Stop-Process -InputObject $p
        if (!$p.WaitForExit(10000)) { throw 'Un proceso D5 no se detuvo.' }
    }
    Remove-Item -LiteralPath $state
}
if (InUse 56455) {
    AssertDb
    & "$Pg/pg_ctl.exe" -D "$Root/data" -w -m fast stop | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'PostgreSQL D5 no se detuvo.' }
}
Write-Host 'Servicios de demostración detenidos. Los datos se conservan.'
