<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use XMLWriter;
use ZipArchive;

final class MunicipalWorkbook
{
    public function snapshot(callable $work): mixed
    {
        return DB::transaction(function () use ($work) {
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
                DB::statement("SET LOCAL statement_timeout = '30s'");
            }

            return $work();
        });
    }

    public function download(string $filename, callable $generate, ?callable $failure = null): StreamedResponse
    {
        $root = storage_path('app/private');
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new RuntimeException('No fue posible preparar la exportación.');
        }
        $lock = fopen($root.'/municipal-workbook.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('No fue posible preparar la exportación.');
        }

        $file = null;
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw ValidationException::withMessages(['export' => 'Hay otra exportación en curso. Intenta de nuevo en unos segundos.']);
            }
            $file = tmpfile();
            if ($file === false) {
                throw new RuntimeException('No fue posible crear el archivo temporal de exportación.');
            }
            $workspace = $root.'/municipal-workbook-staging';
            if (! is_dir($workspace) && ! mkdir($workspace, 0700) && ! is_dir($workspace)) {
                throw new RuntimeException('No fue posible preparar los archivos privados del libro.');
            }
            foreach (glob($workspace.'/*') ?: [] as $previous) {
                if ((is_file($previous) || is_link($previous)) && ! unlink($previous)) {
                    throw new RuntimeException('No fue posible limpiar una generación interrumpida.');
                }
            }
            $archive = tempnam($workspace, 'nsm-xlsx-');
            if ($archive === false) {
                throw new RuntimeException('No fue posible preparar el contenedor XLSX.');
            }
            try {
                $generate($archive);
                $read = fopen($archive, 'rb');
                if ($read === false) {
                    throw new RuntimeException('No fue posible leer el archivo generado.');
                }
                try {
                    if (stream_copy_to_stream($read, $file) !== filesize($archive)) {
                        throw new RuntimeException('No fue posible completar el archivo temporal.');
                    }
                } finally {
                    fclose($read);
                }
            } finally {
                unlink($archive);
            }
            rewind($file);
            $size = fstat($file)['size'];

            return response()->streamDownload(static function () use ($file): void {
                try {
                    fpassthru($file);
                } finally {
                    fclose($file);
                }
            }, $filename, [
                'Content-Length' => (string) $size,
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Throwable $error) {
            if (is_resource($file)) {
                fclose($file);
            }
            if ($failure !== null) {
                $failure();
            }
            throw $error;
        } finally {
            fclose($lock);
        }
    }

    public function write(string $path, array $sheets, ReportExport $cells): int
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No fue posible abrir el archivo XLSX.');
        }

        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $workbook = '<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets>';
        $relations = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        $deadline = hrtime(true) + 90_000_000_000;
        $resources = [];
        $total = 0;
        try {
            $id = 0;
            foreach ($sheets as $name => [$headers, $rows]) {
                $id++;
                $sheetPath = tempnam(dirname($path), 'sheet-');
                if ($sheetPath === false) {
                    throw new RuntimeException('No fue posible preparar una hoja.');
                }
                $resources[] = $sheetPath;
                $xml = new XMLWriter;
                if (! $xml->openUri($sheetPath)) {
                    throw new RuntimeException('No fue posible escribir una hoja.');
                }
                $xml->startDocument('1.0', 'UTF-8');
                $xml->startElementNs(null, 'worksheet', $ns);
                $xml->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
                $xml->writeRaw('<cols><col min="1" max="'.count($headers).'" width="22" customWidth="1"/></cols>');
                $xml->startElement('sheetData');
                $number = 1;
                $cells->writeRow($xml, $headers, $number, header: true);
                foreach ($rows as $row) {
                    if (hrtime(true) > $deadline) {
                        throw ValidationException::withMessages(['export' => 'La exportación excedió el tiempo de generación. Divide la selección por periodos.']);
                    }
                    if ($number >= 1048576) {
                        throw ValidationException::withMessages(['export' => 'La hoja supera el máximo de Excel. Divide la selección por periodos.']);
                    }
                    $cells->writeRow($xml, $row, ++$number);
                }
                $xml->endElement();
                $last = 'A';
                for ($column = 1; $column < count($headers); $column++) {
                    $last = str_increment($last);
                }
                $xml->writeRaw('<autoFilter ref="A1:'.$last.$number.'"/>');
                $xml->endDocument();
                $xml->flush();
                unset($xml);
                $part = 'worksheets/sheet'.$id.'.xml';
                if (! $zip->addFile($sheetPath, 'xl/'.$part)) {
                    throw new RuntimeException('No fue posible incorporar una hoja.');
                }
                $workbook .= '<sheet name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
                $relations .= '<Relationship Id="rId'.$id.'" Type="'.$rel.'/worksheet" Target="'.$part.'"/>';
                $types .= '<Override PartName="/xl/'.$part.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $total += $number - 1;
            }

            $types .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
            $relations .= '<Relationship Id="rIdStyle" Type="'.$rel.'/styles" Target="styles.xml"/>';
            $zip->addFromString('xl/styles.xml', '<styleSheet xmlns="'.$ns.'">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
                .'<cellXfs count="4"><xf/><xf fontId="1" applyFont="1"/><xf numFmtId="14" applyNumberFormat="1"/><xf numFmtId="22" applyNumberFormat="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
            $zip->addFromString('[Content_Types].xml', $types.'</Types>');
            $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', $workbook.'</sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', $relations.'</Relationships>');
            if (! $zip->close()) {
                throw new RuntimeException('No fue posible completar el archivo XLSX.');
            }

            return $total;
        } finally {
            if ($zip->status === ZipArchive::ER_OK && isset($zip->filename) && $zip->filename !== '') {
                unset($zip);
            }
            unset($xml);
            foreach ($resources as $sheet) {
                unlink($sheet);
            }
        }
    }
}
