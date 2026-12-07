[CmdletBinding()]
param([int]$TimeoutSeconds = 240)

$root = Split-Path -Parent $PSScriptRoot
$builder = Join-Path $root 'scripts\docs\Build-InformeFinal.ps1'
$updater = Join-Path $root 'scripts\docs\Update-InformeEntrega.ps1'
$dir = Join-Path $root 'entrega-final\EntregaFinal_Saavedra_Castro_TIHI43\02_Informe_Final'
$docx = Join-Path $dir 'Informe_Final.docx'
$pdf = Join-Path $dir 'Informe_Final.pdf'

function Stop-Word {
    Get-Process WINWORD -ErrorAction SilentlyContinue | Stop-Process -Force
    Start-Sleep 2
    if (Test-Path -LiteralPath $dir) { Get-ChildItem -LiteralPath $dir -Force -Filter '~$*' | Remove-Item -Force }
}

function Invoke-Phase([string]$Name, [scriptblock]$Work, [object[]]$Arguments) {
    $job = Start-Job -ScriptBlock $Work -ArgumentList $Arguments
    $completed = Wait-Job $job -Timeout $TimeoutSeconds
    Receive-Job $job | ForEach-Object { Write-Host "$_" }
    if (-not $completed) { Write-Host "$Name no terminó en $TimeoutSeconds s." }
    $failed = -not $completed -or $job.State -eq 'Failed'
    Stop-Word
    Remove-Job $job -Force
    -not $failed
}

$start = Get-Date
Stop-Word
if (Test-Path -LiteralPath $pdf) { Remove-Item -LiteralPath $pdf -Force }

# Word queda inestable después de editar, así que el PDF se exporta en un proceso aparte.
$built = Invoke-Phase 'La generación del Word' { param($builder) & $builder *>&1 } @($builder)
# Segunda etapa: portada, pruebas, manual, bibliografía e índices de la entrega final.
if ($built) { $built = Invoke-Phase 'La actualización de la entrega' { param($updater) & $updater *>&1 } @($updater) }
if ($built) {
    [void](Invoke-Phase 'La exportación a PDF' {
        param($docx, $pdf)
        $word = New-Object -ComObject Word.Application
        $word.Visible = $false
        $word.DisplayAlerts = 0
        $doc = $word.Documents.Open($docx, $false, $true, $false)
        $doc.SaveAs2($pdf, 17)
        $doc.Close(0)
        'PDF exportado.'
    } @($docx, $pdf))
}

'Duración: ' + [int]((Get-Date) - $start).TotalSeconds + ' s'
Get-ChildItem -LiteralPath $dir -Force | ForEach-Object { '{0}  {1:N0} bytes  {2}' -f $_.Name, $_.Length, $_.LastWriteTime }
