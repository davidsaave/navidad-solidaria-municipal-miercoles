param()
. "$PSScriptRoot/Common.ps1"
SetDemoEnv
if ((Test-Path "$Root/processes.json") -or (InUse 8015) -or (InUse 5175)) { throw 'Detén la aplicación D5 antes de capturar el respaldo base.' }
if (Test-Path "$Root/baseline") { throw 'El respaldo base ya existe.' }
StartDb
AssertDb
Fixture 'verify' | Out-Null
$baseline = "$Root/baseline"
New-Item -ItemType Directory -Path $baseline | Out-Null
& "$Pg/pg_dump.exe" -h 127.0.0.1 -p 56455 -U $Role -d $Db -Fc -w --exclude-table-data=sessions --exclude-table-data=password_reset_tokens -f "$baseline/database.dump"
if ($LASTEXITCODE -ne 0) { throw 'El volcado D5 no terminó.' }
& robocopy.exe "$Root/backend/storage/app/private" "$baseline/private" /E /XJ /NFL /NDL /NJH /NJS /NP /R:0 /W:0 | Out-Null
if ($LASTEXITCODE -ge 8) { throw 'No fue posible copiar los archivos privados D5.' }
$files = @(Get-ChildItem -LiteralPath $baseline -File -Recurse | ForEach-Object {
    @{ path=$_.FullName.Substring((Get-Item -LiteralPath $baseline).FullName.Length+1); hash=(Get-FileHash -LiteralPath $_.FullName).Hash }
})
[IO.File]::WriteAllText("$baseline/manifest.json",(ConvertTo-Json -InputObject $files -Compress),$Utf)
Write-Host 'Respaldo base D5 verificado. El diario institucional permanece fuera del respaldo.'
