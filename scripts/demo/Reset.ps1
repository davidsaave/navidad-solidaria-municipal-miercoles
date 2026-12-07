param()
. "$PSScriptRoot/Common.ps1"
SetDemoEnv
if ((Test-Path "$Root/d55-state.json") -or (Test-Path "$Root/d55-maintenance")) { throw 'El respaldo original D5 no se puede restablecer sobre D5.5.' }
if ((Test-Path "$Root/processes.json") -or (InUse 8015) -or (InUse 5175)) { throw 'Detén los servicios D5 antes de restablecer.' }
$null = AssertFiles
$baseline = [IO.Path]::GetFullPath("$Root/baseline")
$prefix = $baseline+[IO.Path]::DirectorySeparatorChar
$manifest = ([IO.File]::ReadAllText("$baseline/manifest.json") | ConvertFrom-Json)
foreach($item in $manifest) {
    $path = [IO.Path]::GetFullPath((Join-Path $baseline $item.path))
    if (!$path.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase) -or (Get-FileHash -LiteralPath $path).Hash -ne $item.hash) { throw 'Respaldo base D5 inválido.' }
}
if (!($manifest | Where-Object path -eq 'database.dump')) { throw 'Falta el volcado en el manifiesto D5.' }
if ((Read-Host 'Esto reemplazará los datos de navidad_solidaria_demo. Escribe RESTABLECER D5') -cne 'RESTABLECER D5') { return }
StartDb
AssertDb
Fixture 'legacy-schema'
$parent = (Resolve-Path -LiteralPath "$Root/backend/storage/app").Path
$expected = [IO.Path]::GetFullPath("$Root/backend/storage/app")
if ($parent -ne $expected) { throw 'El volumen privado queda fuera de D5.' }
$stage = Join-Path $parent ('restore-'+[guid]::NewGuid())
$old = Join-Path $parent ('previous-'+[guid]::NewGuid())
$current = Join-Path $parent 'private'
if ((Resolve-Path -LiteralPath $current).Path -ne $current -or (Get-Item -LiteralPath $current).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'Ruta privada inesperada.' }
& robocopy.exe "$baseline/private" $stage /E /XJ /NFL /NDL /NJH /NJS /NP /R:0 /W:0 | Out-Null
if ($LASTEXITCODE -ge 8) { throw 'Falló la preparación de evidencias.' }
& "$Pg/pg_restore.exe" -h 127.0.0.1 -p 56455 -U $Role -d $Db --clean --if-exists --no-owner --no-acl --single-transaction --exit-on-error -w "$baseline/database.dump"
if ($LASTEXITCODE -ne 0) { throw 'La restauración SQL no se confirmó.' }
Move-Item -LiteralPath $current -Destination $old
try { Move-Item -LiteralPath $stage -Destination $current }
catch { throw "SQL fue restaurado. D5 debe permanecer cerrada hasta colocar las evidencias en $current desde $stage. El volumen anterior se conserva en $old." }
Fixture 'verify'
Write-Host 'D5 restablecida. El diario de consumo y las credenciales protegidas se conservaron.'
