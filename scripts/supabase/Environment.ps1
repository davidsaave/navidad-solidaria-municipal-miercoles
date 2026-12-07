param(
    [int]$Port = 8000,
    [string]$Frontend = 'http://127.0.0.1:5173',
    [switch]$Baseline
)

$ErrorActionPreference = 'Stop'
$script:ProjectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$script:Vault = Join-Path $ProjectRoot 'backend\storage\app\private\e53-8b03b18fc03e4163b393e1e73b412935'
$script:SecretNames = @('APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY', 'DB_PASSWORD', 'SUPABASE_STORAGE_KEY', 'MEASURE_PASSWORD')

foreach ($required in 'academic-secrets.clixml', 'runtime-password.clixml', 'prod-ca-2021.crt') {
    if (-not (Test-Path -LiteralPath (Join-Path $Vault $required))) {
        throw "Falta el archivo protegido $required."
    }
}

function ConvertFrom-Protected([Security.SecureString]$Value) {
    [Net.NetworkCredential]::new('', $Value).Password
}

$secrets = Import-Clixml (Join-Path $Vault 'academic-secrets.clixml')
$env:APP_KEY = ConvertFrom-Protected $secrets.APP_KEY
$env:PERSONAL_DATA_HMAC_KEY = ConvertFrom-Protected $secrets.PERSONAL_DATA_HMAC_KEY
$env:DELIVERY_AUTHORIZATION_HMAC_KEY = ConvertFrom-Protected $secrets.DELIVERY_AUTHORIZATION_HMAC_KEY
$env:DB_PASSWORD = ConvertFrom-Protected (Import-Clixml (Join-Path $Vault 'runtime-password.clixml'))
$env:MEASURE_EMAIL = 'nsm-admin-e53@example.test'
$env:MEASURE_PASSWORD = ConvertFrom-Protected $secrets.E53_ADMIN_PASSWORD

$storageKey = Join-Path $Vault 'supabase-storage-e6.dpapi'
if (Test-Path -LiteralPath $storageKey) {
    $env:SUPABASE_STORAGE_KEY = ConvertFrom-Protected (ConvertTo-SecureString (Get-Content -LiteralPath $storageKey -Raw).Trim())
    $env:DELIVERY_EVIDENCE_DRIVER = 'supabase'
    $env:SUPABASE_STORAGE_URL = 'https://tsomaylcaqawyoyvpnuh.supabase.co'
}

$env:APP_NAME = 'Navidad Solidaria Municipal'
$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_URL = "http://127.0.0.1:$Port"
$env:FRONTEND_URL = $Frontend
$env:CORS_ALLOWED_ORIGINS = $Frontend
$env:SANCTUM_STATEFUL_DOMAINS = ([Uri]$Frontend).Authority
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = 'aws-0-us-east-1.pooler.supabase.com'
$env:DB_PORT = '5432'
$env:DB_DATABASE = 'postgres'
$env:DB_USERNAME = 'nsm_academica_runtime.tsomaylcaqawyoyvpnuh'
$env:DB_SSLMODE = 'verify-full'
$env:PGSSLROOTCERT = Join-Path $Vault 'prod-ca-2021.crt'
$env:LOG_LEVEL = 'warning'
$env:MAIL_MAILER = 'log'
$env:QUEUE_CONNECTION = 'sync'

if ($Baseline) {
    $env:SESSION_DRIVER = 'database'
    $env:CACHE_STORE = 'database'
    $env:DB_PERSISTENT = 'false'
    $env:DB_DISABLE_PREPARES = 'false'
} else {
    $env:SESSION_DRIVER = 'file'
    $env:CACHE_STORE = 'file'
    $env:DB_PERSISTENT = 'true'
    $env:DB_DISABLE_PREPARES = 'true'
}

function Clear-AcademicSecrets {
    foreach ($name in $script:SecretNames) {
        Remove-Item "Env:$name" -ErrorAction SilentlyContinue
    }
}
