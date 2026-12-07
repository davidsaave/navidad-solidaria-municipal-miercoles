[CmdletBinding()]
param(
    # Carpeta donde quedan las capturas de consola de las pruebas del informe.
    [string]$Output,
    # Ejecuta solo las pruebas cuyo identificador se indique (por ejemplo, P1, P7).
    [string[]]$Only,
    # Solo recorta el espacio vacío de las capturas existentes, sin ejecutar pruebas.
    [switch]$CropOnly
)

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
if (-not $Output) { $Output = Join-Path $root 'docs\evaluacion-final\evidencias\informe\pruebas' }
New-Item -ItemType Directory -Force $Output | Out-Null

Add-Type -AssemblyName System.Drawing
# Recorta las filas vacías bajo la última línea con texto de la consola.
function Remove-EmptyBottom([string]$File) {
    $bitmap = [Drawing.Bitmap]::FromFile($File)
    $last = 0
    for ($y = $bitmap.Height - 4; $y -gt 40 -and -not $last; $y -= 2) {
        for ($x = 6; $x -lt $bitmap.Width - 30; $x += 3) {
            if ($bitmap.GetPixel($x, $y).GetBrightness() -gt 0.35) { $last = $y; break }
        }
    }
    $height = [Math]::Min($bitmap.Height, $last + 18)
    if ($height -ge $bitmap.Height - 4) { $bitmap.Dispose(); return }
    $cropped = $bitmap.Clone((New-Object Drawing.Rectangle 0, 0, $bitmap.Width, $height), $bitmap.PixelFormat)
    $bitmap.Dispose()
    $cropped.Save($File, [Drawing.Imaging.ImageFormat]::Png)
    $cropped.Dispose()
}
if ($CropOnly) {
    Get-ChildItem $Output -Filter 'P*.png' | ForEach-Object { Remove-EmptyBottom $_.FullName; $_.Name }
    return
}
# Cada prueba se ejecuta en una ventana de consola real. Las rutas personales se reemplazan antes de mostrarse.
$mask = '| ForEach-Object { ("$_" -replace [regex]::Escape($env:USERPROFILE), ''~'') -replace ''[A-Z]:\\Users\\[^\\ ]+'', ''~'' }'
$tests = @(
    @{ Id = 'P1'; Title = 'Autenticación y cuentas desactivadas'; Filter = 'test_inactive_user_cannot_log_in|test_deliverer_account_is_active_on_creation_and_deactivation_blocks_it|test_deactivation_blocks_access_and_reactivation_by_an_administrator_restores_it' }
    @{ Id = 'P2'; Title = 'Autorización por rol'; Filter = 'test_guest_and_delivery_role_cannot_read_or_write_inventory|test_coordinator_cannot_assign_roles_or_manage_users|test_user_cannot_assign_roles_to_themselves|test_creation_preserves_role_grants_and_rejects_privilege_escalation' }
    @{ Id = 'P3'; Title = 'Validación de RUT, edad y apoderado'; Filter = 'test_invalid_rut_age_and_missing_guardian_are_rejected_atomically|test_child_rut_is_validated_encrypted_and_searchable_by_hmac|test_guardian_rut_is_required_encrypted_and_searchable_and_history_is_not_reopened' }
    @{ Id = 'P4'; Title = 'Entrega con RUT, firma y QR'; Filter = 'test_guardian_delivery_requires_matching_rut_and_signature_and_supports_two_user_reversal|test_pickup_qr_uses_the_same_delivery_workflow_as_manual_lookup|test_assignment_routes_validate_age_point_duplicates_and_stock' }
    @{ Id = 'P5'; Title = 'Concurrencia en PostgreSQL'; Filter = 'test_qr_and_manual_candidates_compete_for_a_single_guardian_delivery|test_concurrent_duplicate_assignment_keeps_one_reservation_even_when_stock_remains|test_concurrent_registrations_for_one_child_generate_one_registration' }
    @{ Id = 'P6'; Title = 'Solicitudes de rechazo del Encargado'; Filter = 'RegistrationRejectionTest' }
    @{ Id = 'P7'; Title = 'Batería completa del backend'; Filter = '' }
    @{ Id = 'P8'; Title = 'Recorrido de punta a punta en Chrome'; Script = 'Run-E2E.ps1' }
)

foreach ($test in $tests) {
    if ($Only -and $Only -notcontains $test.Id) { continue }
    $script = if ($test.Script) { $test.Script } else { 'Run-DisposableTests.ps1' }
    $shown = if ($test.Script) { 'scripts\test\' + $test.Script } elseif ($test.Filter) { "scripts\test\Run-DisposableTests.ps1 -TestDox -Filter '$($test.Filter)'" } else { 'scripts\test\Run-DisposableTests.ps1' }
    $arguments = if ($test.Script) { "-Output '$([IO.Path]::GetTempPath())nsm-e2e-informe'" } elseif ($test.Filter) { "-TestDox -Filter '$($test.Filter)'" } else { '' }
    $command = @"
function prompt { 'PS> ' }
[Console]::OutputEncoding = New-Object Text.UTF8Encoding `$false
`$OutputEncoding = [Console]::OutputEncoding
Set-Location '$root'
Write-Host '$($test.Id) · $($test.Title)' -ForegroundColor Yellow
Write-Host "PS> $shown" -ForegroundColor Cyan
& powershell -NoProfile -ExecutionPolicy Bypass -File '$root\scripts\test\$script' $arguments 2>&1 $mask | Where-Object { `$_ -notmatch '^(Configuration|Runtime):' }
Write-Host ('Código de salida: ' + `$LASTEXITCODE) -ForegroundColor Green
"@
    $file = Join-Path $Output ($test.Id + '.png')
    $rows = if ($test.Filter -or $test.Script) { 40 } else { 30 }
    $log = & (Join-Path $here 'Capture-ConsoleWindow.ps1') -Command $command -Output $file -Title ("Pruebas " + $test.Id) -Rows $rows -Columns 132
    Remove-EmptyBottom $file
    $summary = @($log | Where-Object { $_ -match '^(OK \(|Tests:|FAILURES|ERRORS|Comprobaciones|Código de salida)' })
    [pscustomobject]@{ Prueba = $test.Id; Captura = $file; Resumen = ($summary -join ' / ') }
}
