[CmdletBinding()]
param(
    # Reutiliza esquema.json sin volver a migrar la base desechable.
    [switch]$SkipExport
)

# Genera el modelo de datos: exporta el catálogo de PostgreSQL tras aplicar las migraciones
# (Export-Esquema.ps1) y dibuja los diagramas entidad-relación con erd.mjs.
# Salidas: SVG y PNG en docs/evaluacion-final/evidencias/modelo y Modelo_de_datos.pdf en 01_Sistema.

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
$out = Join-Path $root 'docs\evaluacion-final\evidencias\modelo'
$schema = Join-Path $out 'esquema.json'
$pdf = Join-Path $root 'entrega-final\EntregaFinal_Saavedra_Castro_TIHI43\01_Sistema\Modelo_de_datos.pdf'
$chrome = @('C:\Program Files\Google\Chrome\Application\chrome.exe', 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe') | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $chrome) { throw 'No se encontró Chrome ni Edge.' }

if (-not $SkipExport) { & (Join-Path $here 'Export-Esquema.ps1') -Output $schema }
if (-not (Test-Path $schema)) { throw 'Falta esquema.json.' }
New-Item -ItemType Directory -Force (Split-Path -Parent $pdf) | Out-Null
& node (Join-Path $here 'erd.mjs') $schema $out $chrome $pdf | Out-Null
if ($LASTEXITCODE) { throw 'erd.mjs falló.' }
$summary = Get-Content -Raw -Encoding UTF8 (Join-Path $out 'diagramas.json') | ConvertFrom-Json
"Diagramas: $(@($summary.diagrams).Count) · Tablas: $($summary.counts.tables) · FK: $($summary.counts.fks) · Relaciones: $($summary.counts.relations)"
"PDF: $pdf ($([math]::Round((Get-Item $pdf).Length / 1KB)) KB)"
