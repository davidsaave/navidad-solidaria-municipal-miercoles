[CmdletBinding()]
param(
    [string]$Base = 'http://127.0.0.1:8000',
    [string]$Origin = 'http://127.0.0.1:5173',
    [int]$Rounds = 3,
    [string]$Output,
    [switch]$Profile,
    [switch]$Baseline,
    [switch]$VerboseQueries
)

. (Join-Path $PSScriptRoot 'Environment.ps1') -Frontend $Origin -Baseline:$Baseline
try {
    if ($Profile) {
        $phpArgs = @('-d', 'extension=gd', (Join-Path $PSScriptRoot 'profile.php'))
        if ($VerboseQueries) { $phpArgs += '-v' }
        & php @phpArgs
    } else {
        $env:MEASURE_BASE = $Base
        $env:MEASURE_ORIGIN = $Origin
        $env:MEASURE_ROUNDS = $Rounds
        $env:MEASURE_OUTPUT = $Output
        node (Join-Path $PSScriptRoot 'measure.mjs')
    }
    if ($LASTEXITCODE -ne 0) { throw "La medicion termino con codigo $LASTEXITCODE." }
} finally {
    Clear-AcademicSecrets
}
