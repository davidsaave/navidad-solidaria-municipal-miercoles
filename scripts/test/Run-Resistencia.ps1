# Prueba de resistencia contra el despliegue: abre las sesiones a razón de 5 por minuto
# (límite de inicio de sesión por cuenta) y luego las mantiene navegando el tiempo indicado.
# Solo consulta pantallas; no crea ni modifica datos.
param(
    [string]$Base = 'https://navidad-solidaria-municipal.onrender.com',
    [string]$Email = 'nsm-admin-e53@example.test',
    [int]$Sessions = 50,
    [int]$Minutes = 30
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSCommandPath)
$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$output = Join-Path $root "docs\evaluacion-final\evidencias\rendimiento\resistencia-$Sessions-sesiones-$Minutes-min-$stamp.json"

$secure = Read-Host "Contraseña de $Email" -AsSecureString
$env:NSM_PASSWORD = [Net.NetworkCredential]::new('', $secure).Password
$env:NSM_BASE = $Base
$env:NSM_EMAIL = $Email
$env:NSM_SESSIONS = "$Sessions"
$env:NSM_MINUTES = "$Minutes"
$env:NSM_OUTPUT = $output
try {
    $ramp = [math]::Ceiling(($Sessions - 1) * 12.5 / 60)
    Write-Host "Duración estimada: $ramp min abriendo sesiones + $Minutes min sostenidos."
    & node (Join-Path $PSScriptRoot 'resistencia.mjs')
} finally {
    foreach ($name in 'NSM_PASSWORD', 'NSM_BASE', 'NSM_EMAIL', 'NSM_SESSIONS', 'NSM_MINUTES', 'NSM_OUTPUT') {
        Remove-Item "Env:$name" -ErrorAction SilentlyContinue
    }
}
