[CmdletBinding()]
param(
    [int]$Port = 8000,
    [string]$Frontend = 'http://127.0.0.1:5173',
    [switch]$Baseline,
    [switch]$Foreground
)

. (Join-Path $PSScriptRoot 'Environment.ps1') -Port $Port -Frontend $Frontend -Baseline:$Baseline
Remove-Item Env:MEASURE_PASSWORD -ErrorAction SilentlyContinue
$backend = Join-Path $ProjectRoot 'backend'

$phpArgs = @('-d', 'extension=gd')
if (-not $Baseline) {
    $phpArgs += @('-d', 'zend_extension=opcache', '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=2')
}
$phpArgs += @('-S', "127.0.0.1:$Port", '-t', 'public', 'public/index.php')

Write-Host ("Laravel en http://127.0.0.1:{0} | base {1} | sesiones {2} | cache {3} | conexion persistente {4}" -f $Port, $env:DB_HOST, $env:SESSION_DRIVER, $env:CACHE_STORE, $env:DB_PERSISTENT)

try {
    if ($Foreground) {
        Push-Location $backend
        try { & php @phpArgs } finally { Pop-Location }
    } else {
        $logs = Join-Path $Vault 'runtime-logs'
        New-Item -ItemType Directory -Force $logs | Out-Null
        $process = Start-Process php -ArgumentList $phpArgs -WorkingDirectory $backend -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput (Join-Path $logs "php-$Port.out") -RedirectStandardError (Join-Path $logs "php-$Port.err")
        Write-Host "Proceso PHP $($process.Id)"
    }
} finally {
    Clear-AcademicSecrets
}
