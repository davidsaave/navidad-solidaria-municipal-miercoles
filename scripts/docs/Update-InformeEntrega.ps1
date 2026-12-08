[CmdletBinding()]
param(
    # Informe generado por Build-InformeFinal.ps1, que este script completa en su lugar.
    [string]$Document,
    # Datos de portada que no se versionan (nombres y RUT de los integrantes).
    [string]$Portada
)

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
$delivery = Join-Path $root 'entrega-final\EntregaFinal_Saavedra_Castro_TIHI43'
if (-not $Document) { $Document = Join-Path $delivery '02_Informe_Final\Informe_Final.docx' }
if (-not $Portada) { $Portada = Join-Path $root 'entrega-final\portada.json' }
$evidence = Join-Path $root 'docs\evaluacion-final\evidencias'
$manual = Join-Path $evidence 'manual\capturas'
$tests = Join-Path $evidence 'informe\pruebas'
$diagrams = Join-Path $evidence 'modelo\png'
$cover = Get-Content -Raw -Encoding UTF8 $Portada | ConvertFrom-Json
$data = Get-Content -Raw -Encoding UTF8 (Join-Path $here 'informe-entrega.json') | ConvertFrom-Json

foreach ($figure in $data.modelo.figuras) {
    if (-not (Test-Path (Join-Path $diagrams $figure[0]))) { throw "Falta el diagrama $($figure[0]). Ejecute Build-ModeloDatos.ps1." }
}
foreach ($figure in @($data.pruebas) + @($data.manual | ForEach-Object { $_.figuras })) {
    $folder = if ($figure.captura -like 'P*') { $tests } else { $manual }
    if (-not (Test-Path (Join-Path $folder $figure.captura))) { throw "Falta la captura $($figure.captura)." }
}

$preexisting = @(Get-Process WINWORD -ErrorAction SilentlyContinue | ForEach-Object Id)
$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0
try {
    $doc = $word.Documents.Open($Document, $false, $false, $false)
    Write-Host 'Documento abierto.'
    $contentWidth = $doc.PageSetup.PageWidth - $doc.PageSetup.LeftMargin - $doc.PageSetup.RightMargin
    $maxHeight = 600

    function Find-Paragraph([string]$Text, [int]$From = 0, [switch]$Exact) {
        $range = $doc.Range($From, $doc.Content.End)
        $find = $range.Find
        $find.ClearFormatting()
        $find.MatchCase = $true
        $find.Wrap = 0
        while ($find.Execute($Text)) {
            $paragraph = $range.Paragraphs.Item(1)
            if (-not $Exact -or $paragraph.Range.Text.Trim() -eq $Text) { return $paragraph }
            $range.Collapse(0)
        }
        throw "No se encontró: $Text"
    }
    function Find-Heading([string]$Text) {
        $range = $doc.Content
        $find = $range.Find
        $find.ClearFormatting()
        $find.MatchCase = $true
        $find.Wrap = 0
        while ($find.Execute($Text)) {
            $paragraph = $range.Paragraphs.Item(1)
            if ($paragraph.Range.Text.Trim() -eq $Text -and $paragraph.Style.NameLocal -match '^(Título|Heading) [123]$') { return $paragraph }
            $range.Collapse(0)
        }
        throw "No se encontró el título: $Text"
    }
    function Set-ParagraphText($Paragraph, [string]$Text) {
        $range = $Paragraph.Range
        [void]$range.MoveEnd(1, -1)
        $range.Text = $Text
    }

    # Plantillas de formato tomadas del propio documento antes de modificarlo.
    $bodyFormat = (Find-Paragraph 'Navidad Solidaria Municipal apoya').Format.Duplicate
    $captionTemplate = Find-Paragraph 'Figura 13.' (Find-Heading '4.3 Códigos importantes del sistema').Range.Start
    $captionFormat = $captionTemplate.Format.Duplicate
    $imageFormat = $captionTemplate.Previous(1).Format.Duplicate
    $tableCaptionFormat = (Find-Paragraph 'Tabla 1.' (Find-Heading '4.4 Pruebas de sistema').Range.Start).Format.Duplicate
    $indexTemplate = Find-Paragraph '4.2 Script de base de datos^t'
    $indexFormat = $indexTemplate.Format.Duplicate

    # Inserción secuencial: cada bloque se agrega después del cursor y pasa a ser el nuevo cursor.
    $script:cursor = $null
    $script:reuse = $null
    function Add-Block([string]$Text, [string]$Style = 'Normal', $Format = $bodyFormat) {
        $afterTable = [bool]$script:reuse
        if ($script:reuse) {
            $paragraph = $script:reuse
            $script:reuse = $null
        } else {
            $end = $script:cursor.Range.End
            $script:cursor.Range.InsertParagraphAfter()
            $paragraph = $doc.Range($end, $end).Paragraphs.Item(1)
        }
        $paragraph.Reset()
        $paragraph.Style = $Style
        if ($Format) { $paragraph.Format = $Format }
        $paragraph.Range.Font.Reset()
        if ($afterTable) { $paragraph.SpaceBefore = 10 }
        Set-ParagraphText $paragraph $Text
        $script:cursor = $paragraph
        $paragraph
    }
    function Add-Figure([string]$File, [string]$Caption, [double]$MaxWidth = $contentWidth, [double]$MaxHeight = $maxHeight, [switch]$NewPage, [switch]$Fill) {
        $paragraph = Add-Block '' 'Normal' $imageFormat
        $target = $paragraph.Range
        [void]$target.MoveEnd(1, -1)
        $picture = $doc.InlineShapes.AddPicture($File, $false, $true, $target)
        $picture.LockAspectRatio = -1
        # Word ajusta la imagen a la columna vertical al insertarla; -Fill la amplía al máximo indicado.
        if ($Fill) { $picture.Width = $MaxWidth }
        if ($picture.Width -gt $MaxWidth) { $picture.Width = $MaxWidth }
        if ($picture.Height -gt $MaxHeight) { $picture.Height = $MaxHeight }
        $paragraph.KeepWithNext = -1
        if ($NewPage) { $paragraph.Format.PageBreakBefore = -1 }
        [void](Add-Block $Caption 'Descripción' $captionFormat)
        $script:lastFigure = $paragraph
    }
    # Salto de sección (página siguiente) después del cursor. El párrafo vacío que queda
    # al inicio de la nueva sección se reutiliza como siguiente bloque.
    function Add-SectionBreak {
        $paragraph = Add-Block '' 'Normal'
        $start = $paragraph.Range.Start
        $doc.Range($start, $start).InsertBreak(2)
        $next = $doc.Range($start + 1, $start + 1).Paragraphs.Item(1)
        $script:cursor = $next
        $script:reuse = $next
    }
    function Add-Table([string[]]$Header, [object[]]$Rows, [double[]]$Widths) {
        $placeholder = Add-Block '' 'Normal'
        $after = Add-Block '' 'Normal'
        $table = $doc.Tables.Add($placeholder.Range, $Rows.Count + 1, $Header.Count)
        $table.Range.Style = 'TableText'
        $table.Borders.Enable = $true
        $table.AllowAutoFit = $false
        for ($c = 1; $c -le $Header.Count; $c++) {
            $table.Cell(1, $c).Range.Text = $Header[$c - 1]
            if ($Widths) { $table.Columns.Item($c).PreferredWidthType = 3; $table.Columns.Item($c).PreferredWidth = $contentWidth * $Widths[$c - 1] }
        }
        $table.Rows.Item(1).Range.Font.Bold = $true
        $table.Rows.Item(1).Shading.BackgroundPatternColor = 15132390
        $table.Rows.Item(1).HeadingFormat = -1
        for ($r = 0; $r -lt $Rows.Count; $r++) {
            for ($c = 0; $c -lt $Header.Count; $c++) { $table.Cell($r + 2, $c + 1).Range.Text = [string]$Rows[$r][$c] }
        }
        $script:cursor = $after
        $script:reuse = $after
    }
    function Clear-Section($Heading, $NextHeading) {
        $doc.Range($Heading.Range.End, $NextHeading.Range.Start).Delete() | Out-Null
    }

    # 1. Portada
    $bodyStart = (Find-Heading '3. Introducción').Range.Start
    Set-ParagraphText (Find-Paragraph 'Proyecto Integrado TIHI43' 0) 'Proyecto Integrado (TIHI43)'
    Set-ParagraphText (Find-Paragraph 'Docente Helton Smith Bustos Sáez' 0) 'Docente: Helton Smith Bustos Sáez'
    Set-ParagraphText (Find-Paragraph 'Sección D-IEI-N4-P2-C1' 0) 'Sección: D-IEI-N4-P2-C1'
    Set-ParagraphText (Find-Paragraph 'Fecha de entrega:' 0) ('Fecha de entrega: ' + $cover.fecha)
    $members = Find-Paragraph 'Integrantes:' 0
    Set-ParagraphText $members ('Integrantes:' + (($cover.integrantes | ForEach-Object { [char]11 + $_.nombre + ' · RUT ' + $_.rut }) -join ''))

    # Diseño de la portada: logo arriba, datos centrados y título destacado.
    $coverHeading = $doc.Paragraphs.Item(1)
    $logo = $doc.InlineShapes.Item(1).Range.Paragraphs.Item(1)
    if ($logo.Range.Start -gt $coverHeading.Next(1).Range.Start) {
        $at = $doc.Range($coverHeading.Next(1).Range.Start, $coverHeading.Next(1).Range.Start)
        $at.FormattedText = $logo.Range.FormattedText
        $doc.InlineShapes.Item(2).Range.Paragraphs.Item(1).Range.Delete() | Out-Null
    }
    # Logo institucional: si portada.json indica un archivo (fuera de Git), reemplaza la
    # imagen de la plantilla conservando su posición.
    $logoWidth = 200
    if ($cover.logo) {
        $logoFile = if ([IO.Path]::IsPathRooted($cover.logo)) { $cover.logo } else { Join-Path (Split-Path -Parent $Portada) $cover.logo }
        if (-not (Test-Path $logoFile)) { throw "No se encontró el logo: $logoFile" }
        $template = $doc.InlineShapes.Item(1)
        $at = $template.Range.Duplicate
        $template.Delete()
        [void]$doc.InlineShapes.AddPicture($logoFile, $false, $true, $at)
        $logoWidth = 180
    }
    $doc.InlineShapes.Item(1).LockAspectRatio = -1
    $doc.InlineShapes.Item(1).Width = $logoWidth
    $coverEnd = (Find-Heading '2. Índice').Range.Start
    foreach ($paragraph in $doc.Range($coverHeading.Next(1).Range.Start, $coverEnd).Paragraphs) {
        $text = $paragraph.Range.Text.Trim()
        $paragraph.Alignment = 1
        $paragraph.Range.Font.Size = 13
        $paragraph.SpaceAfter = 8
        switch -Regex ($text) {
            '^Navidad Solidaria Municipal$' { $paragraph.Range.Font.Size = 28; $paragraph.Range.Font.Bold = $true; $paragraph.SpaceBefore = 70; $paragraph.SpaceAfter = 4 }
            '^Proyecto Integrado' { $paragraph.Range.Font.Size = 16; $paragraph.SpaceAfter = 70 }
            '^INACAP' { $paragraph.SpaceBefore = 6 }
            '^Integrantes:' { $paragraph.SpaceBefore = 24; $paragraph.SpaceAfter = 24 }
        }
    }
    Write-Host 'Portada actualizada.'

    # 2. Títulos con el nombre exacto de la pauta
    Set-ParagraphText (Find-Heading '4.1 Modelo de datos') '4.1 Modelo de datos (relacional o físico)'
    Set-ParagraphText (Find-Heading '4.4 Pruebas de sistema') '4.4 Pruebas de sistema (mínimo 4 pruebas)'

    # Reescribe un capítulo completo con subtítulos numerados (Título 2), párrafos, listas,
    # tablas y espacios reservados resaltados para que el equipo los complete.
    function Write-Chapter($Heading, $NextHeading, $Sections) {
        Clear-Section $Heading $NextHeading
        $script:cursor = $Heading
        foreach ($section in $Sections) {
            [void](Add-Block $section.titulo 'Título 2' $null)
            foreach ($text in @($section.parrafos)) { if ($text) { [void](Add-Block $text) } }
            foreach ($text in @($section.lista)) {
                if (-not $text) { continue }
                $item = Add-Block $text
                $item.LeftIndent = 22
                $item.FirstLineIndent = -22
            }
            if ($section.usar_tecnologias) { [void](Add-Block $data.introduccion) }
            if ($section.tabla) {
                [void](Add-Block $section.tabla.titulo 'Descripción' $tableCaptionFormat)
                Add-Table $section.tabla.encabezado @($section.tabla.filas | ForEach-Object { , @($_) }) $section.tabla.anchos
            }
            foreach ($text in @($section.cierre)) { if ($text) { [void](Add-Block $text) } }
            foreach ($text in @($section.reservado)) {
                if (-not $text) { continue }
                $mark = Add-Block $text
                $mark.Range.HighlightColorIndex = 7
                $mark.Range.Font.Bold = $true
            }
        }
        # El capítulo siguiente empieza en página nueva.
        $NextHeading.Format.PageBreakBefore = -1
    }

    # 3. Introducción: contexto, objetivos y alcance
    Write-Chapter (Find-Heading '3. Introducción') (Find-Heading '4. Desarrollo') $data.introduccion_secciones
    Write-Host 'Introducción actualizada.'

    # 3b. Modelo de datos: diagramas entidad-relación, cardinalidad y normalización
    $model = Find-Heading '4.1 Modelo de datos (relacional o físico)'
    Clear-Section $model (Find-Heading '4.2 Script de base de datos')
    $script:cursor = $model
    foreach ($text in $data.modelo.parrafos) { [void](Add-Block $text) }
    # Los diagramas van en una sección horizontal, uno por página.
    Add-SectionBreak
    $setup = $doc.PageSetup
    $landscapeWidth = $setup.PageHeight - $setup.LeftMargin - $setup.RightMargin
    $landscapeHeight = $setup.PageWidth - $setup.TopMargin - $setup.BottomMargin - 70
    $first = $null
    foreach ($figure in $data.modelo.figuras) {
        Add-Figure (Join-Path $diagrams $figure[0]) $figure[1] $landscapeWidth $landscapeHeight -NewPage:([bool]$first) -Fill
        if (-not $first) { $first = $script:lastFigure }
    }
    Add-SectionBreak
    $first.Range.Sections.Item(1).PageSetup.Orientation = 1
    foreach ($part in $data.modelo.cardinalidad, $data.modelo.normalizacion) {
        [void](Add-Block $part.titulo 'Título 3' $null)
        foreach ($text in $part.parrafos) { [void](Add-Block $text) }
        [void](Add-Block $part.tabla 'Descripción' $tableCaptionFormat)
        if ($part.filas[0].Count -eq 4) { $header = @('Relación', 'Cardinalidad', 'Regla en la base de datos', 'Significado'); $widths = @(0.24, 0.17, 0.29, 0.30) }
        else { $header = @('Forma normal', 'Qué exige', 'Cómo se cumple en el modelo'); $widths = @(0.12, 0.28, 0.60) }
        Add-Table $header @($part.filas | ForEach-Object { , @($_) }) $widths
        foreach ($text in $part.cierre) { [void](Add-Block $text) }
    }
    # Si la sección siguiente empieza con un párrafo vacío, se elimina.
    $after = $script:cursor.Next(1)
    if ($after -and $after.Range.Text.Trim() -eq '' -and $after.Range.InlineShapes.Count -eq 0 -and $after.Range.Tables.Count -eq 0) { $after.Range.Delete() | Out-Null }
    Write-Host 'Sección 4.1 actualizada.'

    # 4. Script de base de datos
    $sql = Find-Heading '4.2 Script de base de datos'
    Clear-Section $sql (Find-Heading '4.3 Códigos importantes del sistema')
    $script:cursor = $sql
    foreach ($text in $data.script.parrafos) { [void](Add-Block $text) }
    Add-Figure (Join-Path $evidence 'informe\42-script-bd-psql.png') $data.script.figura
    Write-Host 'Sección 4.2 actualizada.'

    # 5. Pruebas de sistema
    $testsHeading = Find-Heading '4.4 Pruebas de sistema (mínimo 4 pruebas)'
    Clear-Section $testsHeading (Find-Heading '4.5 Manual de usuario')
    $script:cursor = $testsHeading
    foreach ($text in $data.pruebas_intro) { [void](Add-Block $text) }
    [void](Add-Block 'Tabla 1. Pruebas de sistema ejecutadas' 'Descripción' $tableCaptionFormat)
    $rows = @($data.pruebas | ForEach-Object { , @($_.id, $_.herramienta, $_.caso, $_.entrada, $_.esperado, $_.obtenido, $_.evidencia) })
    Add-Table @('N°', 'Herramienta', 'Caso', 'Entrada', 'Resultado esperado', 'Resultado obtenido', 'Evidencia') $rows @(0.06, 0.13, 0.15, 0.18, 0.18, 0.18, 0.12)
    foreach ($test in $data.pruebas) {
        [void](Add-Block ($test.id + '. ' + $test.titulo) 'Título 3' $null)
        [void](Add-Block $test.detalle)
        Add-Figure (Join-Path $tests $test.captura) $test.figura
    }
    [void](Add-Block $data.rendimiento.titulo 'Título 3' $null)
    foreach ($text in $data.rendimiento.parrafos) { [void](Add-Block $text) }
    [void](Add-Block 'Tabla 2. Tiempo por pantalla con PostgreSQL en Supabase' 'Descripción' $tableCaptionFormat)
    Add-Table @('Pantalla o acción', 'Antes', 'Después') @($data.rendimiento.filas | ForEach-Object { , @($_[0], $_[1], $_[2]) }) @(0.5, 0.25, 0.25)
    [void](Add-Block $data.rendimiento.cierre)
    if ($data.resistencia) {
        # Prueba de resistencia: sesiones simultáneas sostenidas en el tiempo.
        [void](Add-Block $data.resistencia.titulo 'Título 3' $null)
        foreach ($text in $data.resistencia.parrafos) { [void](Add-Block $text) }
        [void](Add-Block $data.resistencia.tabla 'Descripción' $tableCaptionFormat)
        Add-Table @('Medida', 'Resultado') @($data.resistencia.filas | ForEach-Object { , @($_[0], $_[1]) }) @(0.6, 0.4)
        foreach ($text in @($data.resistencia.cierre)) { [void](Add-Block $text) }
    }
    Write-Host 'Sección 4.4 actualizada.'

    # 6. Manual de usuario
    $manualHeading = Find-Heading '4.5 Manual de usuario'
    Clear-Section $manualHeading (Find-Heading '5. Conclusión')
    $script:cursor = $manualHeading
    foreach ($text in $data.manual_intro) { [void](Add-Block $text) }
    foreach ($part in $data.manual) {
        [void](Add-Block $part.titulo 'Título 3' $null)
        for ($i = 0; $i -lt $part.pasos.Count; $i++) {
            [void](Add-Block $part.pasos[$i])
            foreach ($figure in $part.figuras | Where-Object { $_.paso -eq $i + 1 }) { Add-Figure (Join-Path $manual $figure.captura) $figure.figura }
        }
    }
    Write-Host 'Sección 4.5 actualizada.'

    # 7. Conclusión y bibliografía
    Write-Chapter (Find-Heading '5. Conclusión') (Find-Heading '6. Bibliografía') $data.conclusion_secciones
    Write-Host 'Conclusión actualizada.'
    $bibliography = Find-Heading '6. Bibliografía'
    $doc.Range($bibliography.Range.End, $doc.Content.End).Delete() | Out-Null
    $script:cursor = $bibliography
    $trailing = $bibliography.Next(1)
    if ($trailing -and $trailing.Range.Text.Trim() -eq '') { $script:reuse = $trailing }
    foreach ($entry in $data.bibliografia) {
        $edition = if ($entry.edicion) { ' (' + $entry.edicion + ')' } else { '' }
        $paragraph = Add-Block (($entry.autor + ' (' + $entry.fecha + '). ' + $entry.titulo + $edition + '. ' + $(if ($entry.sitio) { $entry.sitio + '. ' } else { '' }) + $entry.url).TrimEnd())
        $paragraph.LeftIndent = 36
        $paragraph.FirstLineIndent = -36
        $paragraph.Alignment = 0
        $title = $paragraph.Range.Duplicate
        $title.SetRange($paragraph.Range.Start + $entry.autor.Length + $entry.fecha.Length + 5, $paragraph.Range.Start + $entry.autor.Length + $entry.fecha.Length + 5 + $entry.titulo.Length)
        $title.Font.Italic = $true
    }
    foreach ($pair in $data.reemplazos) {
        $range = $doc.Content
        $find = $range.Find
        $find.ClearFormatting()
        $find.Replacement.ClearFormatting()
        [void]$find.Execute($pair[0], $true, $false, $false, $false, $false, $true, 0, $false, $pair[1], 2)
    }
    Write-Host 'Bibliografía actualizada.'

    # 8. Numeración correlativa: las figuras y tablas se numeran según su orden en el
    # documento y cada mención en el texto pasa al número nuevo.
    $maps = @{ Figura = @{}; Tabla = @{} }
    $counters = @{ Figura = 0; Tabla = 0 }
    foreach ($paragraph in $doc.Range((Find-Heading '3. Introducción').Range.Start, $doc.Content.End).Paragraphs) {
        if ($paragraph.Style.NameLocal -ne 'Descripción') { continue }
        if ($paragraph.Range.Text -match '^(Figura|Tabla) (\d+)\.') {
            $kind = $Matches[1]; $old = [int]$Matches[2]
            if ($maps[$kind].ContainsKey($old)) { throw "Número repetido: $kind $old" }
            $counters[$kind]++
            $maps[$kind][$old] = $counters[$kind]
        }
    }
    foreach ($kind in 'Figura', 'Tabla') {
        $range = $doc.Content
        $find = $range.Find
        $find.ClearFormatting()
        $find.MatchWildcards = $true
        $find.Wrap = 0
        # "@" (uno o más) no depende del idioma de Word, a diferencia de {1,}.
        $find.Text = $kind + ' [0-9]@'
        while ($find.Execute()) {
            while ($doc.Range($range.End, $range.End + 1).Text -match '^\d$') { [void]$range.MoveEnd(1, 1) }
            $old = [int]($range.Text -replace '\D', '')
            if ($maps[$kind].ContainsKey($old)) { $range.Text = "$kind $($maps[$kind][$old])" }
            $range.Collapse(0)
        }
    }
    Write-Host "Numeración: $($counters.Figura) figuras y $($counters.Tabla) tablas."

    # 9. Índices: contenido, tablas y figuras con su página
    $indexHeading = Find-Heading '2. Índice'
    $doc.Range($indexHeading.Range.End, (Find-Heading '3. Introducción').Range.Start).Delete() | Out-Null
    $bodyStart = (Find-Heading '3. Introducción').Range.Start
    $headings = @()
    $captions = @()
    foreach ($paragraph in $doc.Range(0, $doc.Content.End).Paragraphs) {
        $text = $paragraph.Range.Text.Trim()
        $style = $paragraph.Style.NameLocal
        if ($text -eq '1. Portada' -or $style -match '^(Título|Heading) [12]$') { $headings += $text }
        elseif ($style -eq 'Descripción' -and $text -match '^Tabla \d+\.') { $captions += [pscustomobject]@{ Kind = 'Tabla'; Text = $text } }
        elseif ($style -eq 'Descripción' -and $text -match '^Figura \d+\.') { $captions += [pscustomobject]@{ Kind = 'Figura'; Text = $text } }
    }
    $script:cursor = $indexHeading
    $entries = @()
    [void](Add-Block 'Contenido' 'Título 3' $null)
    foreach ($text in $headings) { $entries += Add-Block ($text + "`t0") 'Normal' $indexFormat }
    [void](Add-Block 'Índice de tablas' 'Título 3' $null)
    foreach ($caption in $captions | Where-Object Kind -eq 'Tabla') { $entries += Add-Block ($caption.Text + "`t0") 'Normal' $indexFormat }
    $figuresTitle = Add-Block 'Índice de figuras' 'Título 3' $null
    $figuresTitle.Format.PageBreakBefore = -1
    foreach ($caption in $captions | Where-Object Kind -eq 'Figura') { $entries += Add-Block ($caption.Text + "`t0") 'Normal' $indexFormat }
    $closing = Add-Block '' 'Normal'
    $closing.Range.Delete() | Out-Null

    $doc.Repaginate()
    $bodyStart = (Find-Heading '3. Introducción').Range.Start
    $pages = @{}
    foreach ($paragraph in $doc.Range($bodyStart, $doc.Content.End).Paragraphs) {
        $text = $paragraph.Range.Text.Trim()
        if ($text -and -not $pages.ContainsKey($text) -and ($paragraph.Style.NameLocal -match '^(Título|Heading) [12]$' -or $paragraph.Style.NameLocal -eq 'Descripción')) {
            $pages[$text] = $paragraph.Range.Information(3)
        }
    }
    $pages['1. Portada'] = 1
    $pages['2. Índice'] = $indexHeading.Range.Information(3)
    $missing = @()
    foreach ($entry in $entries) {
        $label = $entry.Range.Text.TrimEnd("`r", "`n") -replace "`t0$", ''
        if ($pages.ContainsKey($label)) { Set-ParagraphText $entry ($label + "`t" + $pages[$label]) } else { $missing += $label }
    }
    if ($missing.Count) { throw 'Entradas de índice sin destino: ' + ($missing -join ' | ') }
    $doc.Repaginate()
    Write-Host "Índice: $($headings.Count) títulos, $(@($captions | Where-Object Kind -eq 'Tabla').Count) tablas, $(@($captions | Where-Object Kind -eq 'Figura').Count) figuras."

    $doc.Save()
    Write-Host "Páginas: $($doc.ComputeStatistics(2)) · Imágenes: $($doc.InlineShapes.Count) · Tablas: $($doc.Tables.Count)"
    $doc.Close(0)
    Write-Host 'Documento cerrado.'
} catch {
    Write-Host ("Error en la línea {0}: {1}" -f $_.InvocationInfo.ScriptLineNumber, $_.Exception.Message)
    throw
} finally {
    [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word)
    $word = $null
    Get-Process WINWORD -ErrorAction SilentlyContinue | Where-Object { $preexisting -notcontains $_.Id } | Stop-Process -Force
}
