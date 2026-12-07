param()
. "$PSScriptRoot/Common.ps1"
if (Test-Path $Root) { throw 'D5 ya existe. El inicializador no altera entornos existentes.' }
foreach ($port in @(56455,8015,5175)) { if (InUse $port) { throw "Puerto ocupado: $port." } }
New-Item -ItemType Directory -Path $Root | Out-Null
$owner = [Security.Principal.WindowsIdentity]::GetCurrent().User
$acl = [Security.AccessControl.DirectorySecurity]::new()
$acl.SetOwner($owner)
$acl.SetAccessRuleProtection($true,$false)
$rule = [Security.AccessControl.FileSystemAccessRule]::new($owner,'FullControl','ContainerInherit, ObjectInherit','None','Allow')
$acl.AddAccessRule($rule)
Set-Acl -LiteralPath $Root -AclObject $acl
$secrets = @{ app='base64:'+(NewSecret); database=NewSecret; personal=NewSecret; delivery=NewSecret }
SaveProtected 'runtime.dpapi' ($secrets | ConvertTo-Json -Compress)
$pw = Join-Path $Root 'init.tmp'
try {
    [IO.File]::WriteAllText($pw,$secrets.database,$Utf)
    & "$Pg/initdb.exe" -D "$Root/data" -U $Role --auth=scram-sha-256 "--pwfile=$pw" --encoding=UTF8 --no-locale | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Falló initdb D5.' }
} finally { if (Test-Path $pw) { Remove-Item -LiteralPath $pw } }
[IO.File]::WriteAllText("$Root/cluster.id",(ClusterId),$Utf)
SetDemoEnv
StartDb
AssertDb 'postgres'
& "$Pg/createdb.exe" -w -h 127.0.0.1 -p 56455 -U $Role $Db
if ($LASTEXITCODE -ne 0) { throw 'Falló createdb D5.' }
AssertDb
foreach ($dir in @('app','bootstrap','config','database','routes','vendor','resources','public')) {
    if (!(Test-Path "$Repo/backend/$dir")) { continue }
    & robocopy.exe "$Repo/backend/$dir" "$Root/backend/$dir" /E /XJ /NFL /NDL /NJH /NJS /NP /R:0 /W:0 | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copia incompleta: $dir." }
}
foreach ($f in @('artisan','composer.json','composer.lock')) { Copy-Item -LiteralPath "$Repo/backend/$f" -Destination "$Root/backend" }
foreach ($f in @('config.php','events.php','routes-v7.php')) { if(Test-Path "$Root/backend/bootstrap/cache/$f"){Remove-Item -LiteralPath "$Root/backend/bootstrap/cache/$f"} }
New-Item -ItemType Directory -Force "$Root/backend/bootstrap/cache","$Root/backend/storage/framework/views","$Root/backend/storage/framework/sessions","$Root/backend/storage/logs" | Out-Null
$raw = Fixture 'initialize'
$list = $raw | ConvertFrom-Json
if ($list.Count -ne 8) { throw 'Preparación de cuentas incompleta.' }
SaveProtected 'accounts.dpapi' $raw
$list = $null
$raw = $null
Fixture 'verify'
Write-Host "D5 inicializada en $Root."
