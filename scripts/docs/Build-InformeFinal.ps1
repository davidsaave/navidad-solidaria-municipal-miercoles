[CmdletBinding()]
param(
    [string]$Source = (Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) 'docs\evaluacion-final\Revision_E3.8.3\revision\Informe_Borrador.docx'),
    [string]$Destination = (Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) 'entrega-final\EntregaFinal_Saavedra_Castro_TIHI43\02_Informe_Final')
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$shots = Join-Path $root 'docs\evaluacion-final\evidencias\e2e\capturas'
New-Item -ItemType Directory -Force $Destination | Out-Null
$docx = Join-Path $Destination 'Informe_Final.docx'

$preexisting = @(Get-Process WINWORD -ErrorAction SilentlyContinue | ForEach-Object Id)
$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0
try {
    Copy-Item -LiteralPath $Source -Destination $docx -Force
    $doc = $word.Documents.Open($docx, $false, $false, $false)
    Write-Host 'Documento abierto.'

    $bodyStart = $null
    for ($i = 1; $i -le 160; $i++) {
        $p = $doc.Paragraphs.Item($i)
        if ($p.Range.Text.Trim() -eq '3. Introducción' -and $p.Style.NameLocal -match '1$') { $bodyStart = $p.Range.Start; break }
    }
    if ($null -eq $bodyStart) { throw 'No se encontró el inicio del cuerpo.' }

    function Find-Paragraph([string]$Text, [int]$From = $bodyStart, [int]$To = $doc.Content.End) {
        $range = $doc.Range($From, $To)
        $find = $range.Find
        $find.ClearFormatting()
        $find.MatchCase = $true
        if (-not $find.Execute($Text)) { throw "No se encontró: $Text" }
        $range.Paragraphs.Item(1)
    }
    function Set-ParagraphText($Paragraph, [string]$Text) {
        $range = $Paragraph.Range
        [void]$range.MoveEnd(1, -1)
        $range.Text = $Text
    }
    function Update-AllText([string]$Old, [string]$New) {
        $range = $doc.Content
        $find = $range.Find
        $find.ClearFormatting()
        $find.Replacement.ClearFormatting()
        [void]$find.Execute($Old, $true, $false, $false, $false, $false, $true, 0, $false, $New, 2)
    }
    function Add-ParagraphAfter($Anchor, [string]$Text, $FormatFrom) {
        $range = $Anchor.Range
        $range.InsertParagraphAfter()
        $paragraph = $range.Paragraphs.Last
        if ($FormatFrom) {
            $paragraph.Style = $FormatFrom.Style
            $paragraph.Range.ParagraphFormat = $FormatFrom.Range.ParagraphFormat
        }
        Set-ParagraphText $paragraph $Text
        if ($FormatFrom) {
            $paragraph.Range.Font.Bold = $FormatFrom.Range.Font.Bold
            $paragraph.Range.Font.Size = $FormatFrom.Range.Font.Size
            $paragraph.Range.Font.Name = $FormatFrom.Range.Font.Name
        }
        $paragraph
    }
    function Update-Figure([int]$Number, [string]$Image, [string]$Caption) {
        $captionParagraph = Find-Paragraph "Figura $Number."
        $old = $captionParagraph.Range.Text.Trim()
        $imageParagraph = $captionParagraph.Previous(1)
        if ($imageParagraph.Range.InlineShapes.Count -ne 1) { throw "La figura $Number no tiene una imagen única." }
        $width = $imageParagraph.Range.InlineShapes.Item(1).Width
        Set-ParagraphText $imageParagraph ''
        $target = $imageParagraph.Range
        [void]$target.MoveEnd(1, -1)
        $picture = $doc.InlineShapes.AddPicture((Join-Path $shots $Image), $false, $true, $target)
        $picture.LockAspectRatio = -1
        $picture.Width = $width
        if ($picture.Height -gt 480) { $picture.Height = 480 }
        Update-AllText $old "Figura $Number. $Caption"
    }

    $anchor = Find-Paragraph 'Se comprobó la exportación de las 13.500 inscripciones'
    $subtitle = Find-Paragraph 'Corrección de seguridad y regresión'
    $tableCaption = Find-Paragraph 'Tabla 2. Casos representativos de prueba'
    $p = Add-ParagraphAfter $anchor 'Rendimiento y cierre funcional' $subtitle
    $p = Add-ParagraphAfter $p 'La lentitud observada con la base en Supabase se midió antes de modificar el sistema. El servidor de desarrollo se encontraba en Chile y la base en la región us-east-1 de AWS, con una latencia de red cercana a 140 ms por viaje. Cada consulta usaba sentencias preparadas del controlador pdo_pgsql, que requieren tres viajes, y cada solicitud abría una conexión TLS nueva. Las sesiones y la caché también se guardaban en la base remota, por lo que el inicio de sesión ejecutaba 34 consultas.' $anchor
    $p = Add-ParagraphAfter $p 'Se desactivó la preparación de sentencias en el servidor mediante PDO::PGSQL_ATTR_DISABLE_PREPARES, se habilitó una conexión persistente configurable y se trasladaron las sesiones y la caché a archivos en el entorno local. En React se agregaron una caché de catálogos que se invalida tras cualquier modificación, búsquedas con espera de 350 ms, verificación de sesión cada 60 s y un resumen de Inicio que se obtiene con una sola consulta SQL. Cada página distingue los estados de carga, error con opción de reintento y ausencia de datos. No se desactivaron TLS, CSRF, autenticación ni permisos.' $anchor
    $p = Add-ParagraphAfter $p 'Tabla 3. Tiempo por pantalla con PostgreSQL en Supabase' $tableCaption
    $placeholder = Add-ParagraphAfter $p 'TABLA3' $anchor
    $p = Add-ParagraphAfter $placeholder 'Los valores son medianas de tres rondas con el servidor de desarrollo de PHP, que atiende una solicitud a la vez, por lo que cada pantalla suma sus llamadas en serie. Para producción se recomienda ubicar el servicio de Render en la región de Virginia, la misma de la base, para reducir la latencia de cada consulta.' $anchor
    $p = Add-ParagraphAfter $p 'La regresión final en el clúster PostgreSQL desechable aprobó 162 pruebas y 2.275 aserciones, incluidas las pruebas de concurrencia. Se agregaron pruebas para la creación de cuentas habilitadas, la asociación de una organización al Encargado, la reactivación por el Administrador, el bloqueo del cambio de estado de la propia cuenta y el resumen de Inicio.' $anchor
    $p = Add-ParagraphAfter $p 'Un recorrido automatizado en Chrome, sobre una base desechable con datos sintéticos, aprobó 68 comprobaciones. Verificó el menú agrupado, las dieciocho pantallas del Administrador en escritorio y en móvil sin desplazamiento horizontal (incluidas Roles y permisos, Auditoría y Proyección de compras), la creación de un Encargado con su organización, un Entregador y otro Administrador, el cambio obligatorio de la contraseña inicial antes de continuar, el rechazo de funciones ajenas a cada rol, la persistencia de la sesión al recargar, la desactivación con rechazo del acceso y la reactivación.' $anchor

    $rows = @(
        @('Pantalla o acción', 'Antes', 'Después'),
        @('Sesión (/api/me)', '5.241 ms', '921 ms'),
        @('Campañas', '5.417 ms', '1.051 ms'),
        @('Territorios y puntos', '11.475 ms', '2.410 ms'),
        @('Organizaciones', '5.561 ms', '1.199 ms'),
        @('Inscripciones', '25.109 ms', '5.673 ms'),
        @('Validación municipal', '23.138 ms', '5.118 ms'),
        @('Abastecimiento', '11.658 ms', '2.420 ms'),
        @('Asignaciones', '8.642 ms', '2.241 ms'),
        @('Entregas', '17.475 ms', '3.782 ms'),
        @('Usuarios', '17.926 ms', '3.901 ms'),
        @('Reportes', '8.720 ms', '1.541 ms'),
        @('Inicio de sesión', '15.510 ms', '2.872 ms')
    )
    Set-ParagraphText $placeholder ''
    $table = $doc.Tables.Add($placeholder.Range, $rows.Count, 3)
    try { $table.Style = $doc.Tables.Item(2).Style } catch { $table.Borders.Enable = $true }
    $table.Range.Style = 'TableText'
    for ($r = 0; $r -lt $rows.Count; $r++) {
        for ($c = 0; $c -lt 3; $c++) { $table.Cell($r + 1, $c + 1).Range.Text = $rows[$r][$c] }
    }
    $table.Rows.Item(1).Range.Font.Bold = -1
    $table.Rows.Item(1).HeadingFormat = -1

    Set-ParagraphText (Find-Paragraph '1. Ingrese con una cuenta administrativa') '1. Ingrese con una cuenta administrativa. Inicio muestra seis indicadores de la campaña seleccionada: beneficiarios inscritos, inscripciones validadas, regalos disponibles, asignados, entregados y entregas pendientes. El menú se organiza en Resumen, Gestión de campaña, Inventario, Distribución, Administración e Informes.'
    Set-ParagraphText (Find-Paragraph '6. En Planificación') '6. En Reportes, elija la pestaña Estadísticas, Planificación, Rendición o Exportación. Aplique los filtros y descargue el archivo Excel o CSV para comparar inscripciones, entregas y saldos.'
    Set-ParagraphText (Find-Paragraph '7. En Usuarios') '7. En Usuarios, seleccione Crear usuario, ingrese nombre, correo y contraseña inicial con su confirmación, y elija el rol: Administrador, Encargado, Entregador o uno creado en Roles y permisos. Para un rol con alcance por organización (como Encargado) debe elegir la junta de vecinos u organización, y para uno con alcance por punto (como Entregador), el punto de entrega. La cuenta queda habilitada al guardar y la persona debe cambiar la contraseña en su primer ingreso; Restablecer contraseña asigna una temporal con la misma exigencia. Use Desactivar para bloquear el acceso y Activar para restablecerlo. El sistema no permite cambiar el estado de la propia cuenta.'
    Set-ParagraphText (Find-Paragraph '8. En Auditoría') '8. Use Editar para modificar nombre, correo, rol, organización o punto de una cuenta. Para retirar una cuenta, elija Eliminar y confirme. Se conservan sus registros históricos.'
    Update-AllText 'Abra la ficha para editarla o registrar su aprobación.' 'Abra Editar para modificarla.'
    Update-AllText 'El código de Documents se instaló' 'El código del proyecto se instaló'

    Set-ParagraphText (Find-Paragraph 'Integrantes y RUT pendientes de confirmación' 0 $bodyStart) 'Integrantes: David Saavedra y Franco Castro'
    Set-ParagraphText (Find-Paragraph 'Fecha por confirmar' 0 $bodyStart) 'Fecha de entrega: miércoles 9 de diciembre de 2026'
    (Find-Paragraph 'Grupo por confirmar' 0 $bodyStart).Range.Delete() | Out-Null

    Update-Figure 31 '11-usuarios-escritorio.png' 'Usuarios: listado y alta con rol, organización o punto'
    Update-Figure 33 '01-inicio-dashboard-escritorio.png' 'Inicio con los seis indicadores de la campaña'
    Update-Figure 34 '12-reportes-estadisticas-escritorio.png' 'Reportes: estadísticas por campaña'
    Update-Figure 35 '15-reportes-exportacion-escritorio.png' 'Reportes: exportación en CSV y Excel'
    Update-Figure 48 '13-reportes-planificacion-escritorio.png' 'Reportes: planificación de regalos'
    Update-Figure 49 '14-reportes-rendicion-escritorio.png' 'Reportes: rendición municipal'
    Update-Figure 51 '11-usuarios-movil.png' 'Usuarios en un teléfono móvil'
    Update-Figure 57 '16-usuario-creado-escritorio.png' 'Alta de usuario habilitada al guardar'
    Update-Figure 59 '17-usuario-desactivado-escritorio.png' 'Desactivación de una cuenta desde el listado'
    Update-Figure 63 '31-entregador-desactivado-escritorio.png' 'Inicio de sesión rechazado para una cuenta desactivada'

    Write-Host 'Secciones 4.4 y 4.5 actualizadas.'
    $conclusion = Find-Paragraph 'Las pruebas sintéticas permiten demostrar el flujo'
    [void](Add-ParagraphAfter $conclusion 'En el cierre se identificó y corrigió la causa principal de la lentitud con Supabase: la cantidad de viajes de red por consulta y por solicitud. Con la misma base remota, las pantallas medidas pasaron a responder entre cuatro y seis veces más rápido. La gestión de usuarios se simplificó: las cuentas quedan habilitadas al crearlas, y el Administrador puede desactivarlas y reactivarlas, sin cambiar el estado de su propia cuenta.' $conclusion)

    $meta = Find-Paragraph 'Meta Platforms. (s. f.). Quick start.'
    [void](Add-ParagraphAfter $meta 'PHP Group. (s. f.). PostgreSQL PDO driver (PDO_PGSQL). PHP manual. https://www.php.net/manual/en/ref.pdo-pgsql.php' $meta)
    $postgres = Find-Paragraph 'PostgreSQL Global Development Group. (s. f.). Constraints.'
    [void](Add-ParagraphAfter $postgres 'Supabase. (s. f.). Connect to your database. https://supabase.com/docs/guides/database/connecting-to-postgres' $postgres)

    $indexTable = Find-Paragraph 'Tabla 2. Casos representativos de prueba' 0 $bodyStart
    [void](Add-ParagraphAfter $indexTable "Tabla 3. Tiempo por pantalla con PostgreSQL en Supabase`t0" $indexTable)

    for ($i = 1; $i -le 160; $i++) {
        $p = $doc.Paragraphs.Item($i)
        if ($p.Range.Text.Trim() -eq '3. Introducción' -and $p.Style.NameLocal -match '1$') { $bodyStart = $p.Range.Start; break }
    }
    function Find-TargetPage([string]$Text, [bool]$Prefix) {
        $range = $doc.Range($bodyStart, $doc.Content.End)
        $find = $range.Find
        $find.ClearFormatting()
        $find.MatchCase = $true
        $find.Wrap = 0
        while ($find.Execute($Text)) {
            $paragraph = $range.Paragraphs.Item(1)
            if ($range.Start -eq $paragraph.Range.Start -and ($Prefix -or $paragraph.Range.Text.Trim() -eq $Text)) {
                return $range.Information(3)
            }
            $range.Collapse(0)
        }
        $null
    }

    Write-Host 'Calculando páginas del índice.'
    $doc.Repaginate()
    $entries = @()
    foreach ($paragraph in $doc.Range(0, $bodyStart).Paragraphs) {
        $text = $paragraph.Range.Text.TrimEnd("`r", "`n")
        if ($text -match '^(.+)\t(\d+)$') { $entries += [pscustomobject]@{ Start = $paragraph.Range.Start; Label = $Matches[1] } }
    }
    $missing = @()
    $updated = 0
    foreach ($entry in $entries) {
        $page = if ($entry.Label -match '^(Figura|Tabla) \d+\.') { Find-TargetPage $Matches[0] $true } else { Find-TargetPage $entry.Label.Trim() $false }
        $entry | Add-Member Page $page
        if ($null -eq $page) { $missing += $entry.Label }
    }
    [array]::Reverse($entries)
    foreach ($entry in $entries | Where-Object { $null -ne $_.Page }) {
        Set-ParagraphText $doc.Range($entry.Start, $entry.Start).Paragraphs.Item(1) ($entry.Label + "`t" + $entry.Page)
        $updated++
    }
    $doc.Repaginate()
    "Entradas de índice actualizadas: $updated"
    if ($missing.Count) { 'Entradas sin destino: ' + ($missing -join ' | ') }

    $doc.Save()
    Write-Host "Páginas: $($doc.ComputeStatistics(2)) · Imágenes: $($doc.InlineShapes.Count) · Tablas: $($doc.Tables.Count)"
    $doc.Close(0)
    Write-Host 'Documento cerrado.'
} catch {
    Write-Host ("Error en la línea {0}: {1}" -f $_.InvocationInfo.ScriptLineNumber, $_.Exception.Message)
    throw
} finally {
    # Tras editar, Word queda colgado al salir; el documento ya está guardado y cerrado, así que se termina el proceso.
    [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word)
    $word = $null
    Get-Process WINWORD -ErrorAction SilentlyContinue | Where-Object { $preexisting -notcontains $_.Id } | Stop-Process -Force
}
