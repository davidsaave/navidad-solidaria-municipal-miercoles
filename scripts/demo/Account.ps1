param([ValidateRange(1,99)][int]$Account=1,[ValidateSet('List','Email','Password')][string]$Field='List')
. "$PSScriptRoot/Common.ps1"
$accounts = ReadProtected 'accounts.dpapi' | ConvertFrom-Json
if ((Test-Path "$Root/d55-state.json") -and !(Test-Path "$Root/d55-maintenance") -and (Test-Path "$Root/portal-accounts.dpapi")) {
    $staff = ReadProtected 'portal-accounts.dpapi' | ConvertFrom-Json
    if ($accounts.Count -ne 8 -or $staff.Count -ne 3) { throw 'El listado de cuentas D5.5 está incompleto.' }
    $accounts = @($accounts) + @($staff)
}
if ((Test-Path "$Root/e11-state.json") -and (Test-Path "$Root/e11-accounts.dpapi")) {
    $verified = ReadProtected 'e11-accounts.dpapi' | ConvertFrom-Json
    $accounts = @($verified)
}
if (Test-Path "$Root/e2-maintenance") { throw 'La actualización E2 está en mantenimiento.' }
if ($Field -eq 'List') {
    for ($i=0; $i -lt $accounts.Count; $i++) { Write-Host ("{0}. {1} · {2}" -f ($i+1),$accounts[$i].role,$accounts[$i].email) }
    return
}
if ($Account -gt $accounts.Count -or $Account -lt 1) { throw 'La cuenta solicitada no está disponible.' }
if ($Field -eq 'Password' -and (Read-Host 'Desactiva historial y sincronización del portapapeles. Escribe COPIAR') -cne 'COPIAR') { return }
$value = if ($Field -eq 'Email') { $accounts[$Account-1].email } else { $accounts[$Account-1].password }
Set-Clipboard -Value $value
Write-Host 'Dato copiado para el formulario local.'
if ($Field -eq 'Password') {
    try { Start-Sleep -Seconds 30 }
    finally { if ((Get-Clipboard -Raw) -ceq $value) { Set-Clipboard -Value '' } }
}
