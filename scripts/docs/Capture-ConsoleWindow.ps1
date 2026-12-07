[CmdletBinding()]
param(
    # Comando que se ejecuta dentro de una ventana de consola clásica (conhost).
    [Parameter(Mandatory)][string]$Command,
    # Archivo PNG de salida.
    [Parameter(Mandatory)][string]$Output,
    # Texto que indica que el comando terminó; se busca en el registro de la ventana.
    [string]$DoneMarker = '__FIN_CAPTURA__',
    [string]$Title = 'Navidad Solidaria Municipal',
    [int]$Columns = 118,
    [int]$Rows = 42,
    [int]$TimeoutSeconds = 600
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
Add-Type @'
using System;
using System.Runtime.InteropServices;
public static class NsmWindow {
    [StructLayout(LayoutKind.Sequential)] public struct RECT { public int Left, Top, Right, Bottom; }
    [DllImport("user32.dll")] public static extern bool GetWindowRect(IntPtr hWnd, out RECT rect);
    [DllImport("user32.dll")] public static extern bool PrintWindow(IntPtr hWnd, IntPtr hdc, uint flags);
    [DllImport("user32.dll")] public static extern IntPtr FindWindow(string className, string title);
    [DllImport("dwmapi.dll")] public static extern int DwmGetWindowAttribute(IntPtr hWnd, int attribute, out RECT rect, int size);
}
'@

$log = Join-Path ([IO.Path]::GetTempPath()) ('nsm-consola-' + [Guid]::NewGuid().ToString('N') + '.log')
$runner = Join-Path ([IO.Path]::GetTempPath()) ('nsm-consola-' + [Guid]::NewGuid().ToString('N') + '.ps1')
$uniqueTitle = $Title
# El script interno fija el tamaño de la ventana, ejecuta el comando y deja una marca al terminar.
@"
`$Host.UI.RawUI.WindowTitle = '$uniqueTitle'
try { `$Host.UI.RawUI.BufferSize = New-Object Management.Automation.Host.Size($Columns, 3000) } catch {}
try { `$Host.UI.RawUI.WindowSize = New-Object Management.Automation.Host.Size($Columns, $Rows) } catch {}
`$Host.UI.RawUI.BackgroundColor = 'Black'; `$Host.UI.RawUI.ForegroundColor = 'Gray'; Clear-Host
Start-Transcript -Path '$log' -Force | Out-Null
$Command
Write-Host ''
Stop-Transcript | Out-Null
Add-Content -Path '$log' -Value '$DoneMarker'
"@ | Set-Content -Path $runner -Encoding UTF8

$process = Start-Process conhost.exe -ArgumentList @('powershell.exe', '-NoLogo', '-NoExit', '-ExecutionPolicy', 'Bypass', '-File', "`"$runner`"") -PassThru
try {
    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    while ((Get-Date) -lt $deadline) {
        if ((Test-Path $log) -and (Select-String -Path $log -SimpleMatch $DoneMarker -Quiet)) { break }
        Start-Sleep -Milliseconds 500
    }
    if (-not ((Test-Path $log) -and (Select-String -Path $log -SimpleMatch $DoneMarker -Quiet))) { throw 'El comando no terminó dentro del tiempo límite.' }
    Start-Sleep -Milliseconds 800
    $shell = Get-CimInstance Win32_Process -Filter "ParentProcessId=$($process.Id)" | Select-Object -First 1
    $handle = if ($shell) { (Get-Process -Id $shell.ProcessId).MainWindowHandle } else { [IntPtr]::Zero }
    if ($handle -eq [IntPtr]::Zero) { throw 'No se encontró la ventana de consola.' }
    $rect = New-Object NsmWindow+RECT
    [void][NsmWindow]::GetWindowRect($handle, [ref]$rect)
    $width = $rect.Right - $rect.Left
    $height = $rect.Bottom - $rect.Top
    $bitmap = New-Object Drawing.Bitmap $width, $height
    $graphics = [Drawing.Graphics]::FromImage($bitmap)
    $hdc = $graphics.GetHdc()
    # 2 = PW_RENDERFULLCONTENT: captura la ventana aunque esté tapada por otra.
    [void][NsmWindow]::PrintWindow($handle, $hdc, 2)
    $graphics.ReleaseHdc($hdc)
    $graphics.Dispose()
    # Recorta el borde invisible que Windows 10/11 agrega alrededor de la ventana.
    $frame = New-Object NsmWindow+RECT
    if ([NsmWindow]::DwmGetWindowAttribute($handle, 9, [ref]$frame, 16) -eq 0) {
        $crop = New-Object Drawing.Rectangle ($frame.Left - $rect.Left), ($frame.Top - $rect.Top), ($frame.Right - $frame.Left), ($frame.Bottom - $frame.Top)
        $trimmed = $bitmap.Clone($crop, $bitmap.PixelFormat)
        $bitmap.Dispose()
        $bitmap = $trimmed
    }
    New-Item -ItemType Directory -Force (Split-Path -Parent $Output) | Out-Null
    $bitmap.Save($Output, [Drawing.Imaging.ImageFormat]::Png)
    $bitmap.Dispose()
    Get-Content $log -Encoding UTF8 | Where-Object { $_ -ne $DoneMarker }
} finally {
    if ($process -and -not $process.HasExited) { & taskkill /PID $process.Id /T /F | Out-Null }
    Remove-Item $runner, $log -ErrorAction SilentlyContinue
}
