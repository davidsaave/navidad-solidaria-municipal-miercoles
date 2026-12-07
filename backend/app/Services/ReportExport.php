<?php

namespace App\Services;

use XMLWriter;

class ReportExport
{
    public function csv(array $headers, iterable $rows): string
    {
        $file = fopen('php://temp', 'w+b');
        try {
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $headers, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($file, array_map($this->csvCell(...), $row), ',', '"', '');
            }
            rewind($file);

            return stream_get_contents($file);
        } finally {
            fclose($file);
        }
    }

    private function csvCell(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^(?:[\t\r\n]|[\p{Z}\p{C}]*[=+@\-])/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    public function xlsx(array $headers, iterable $rows): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('sheetData');
        $rowNumber = 1;
        $this->writeRow($xml, $headers, $rowNumber);
        foreach ($rows as $row) {
            $this->writeRow($xml, $row, ++$rowNumber);
        }
        $xml->endDocument();

        $parts = [];
        $parts['[Content_Types].xml'] = <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                  <Default Extension="xml" ContentType="application/xml"/>
                  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                </Types>
                XML;
        $parts['_rels/.rels'] = <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                </Relationships>
                XML;
        $parts['xl/workbook.xml'] = <<<'XML'
                <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                  <sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets>
                </workbook>
                XML;
        $parts['xl/_rels/workbook.xml.rels'] = <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                </Relationships>
                XML;
        $parts['xl/worksheets/sheet1.xml'] = $xml->outputMemory();

        return $this->zip($parts);
    }

    private function zip(array $parts): string
    {
        // The five ASCII-named parts fit in ZIP32. Excel rejects the headers produced by PharData.
        $files = '';
        $directory = '';
        foreach ($parts as $name => $contents) {
            $compressed = gzdeflate($contents);
            if ($compressed === false) {
                throw new \RuntimeException('No fue posible comprimir el archivo XLSX.');
            }
            $offset = strlen($files);
            // Version 2.0, no flags, DEFLATE, and a valid DOS date (1980-01-01).
            $fields = pack('vvvvvVVVv', 20, 0, 8, 0, 33, crc32($contents), strlen($compressed), strlen($contents), strlen($name));
            $files .= "PK\x03\x04".$fields.pack('v', 0).$name.$compressed;
            $directory .= "PK\x01\x02".pack('v', 20).$fields.pack('vvvvVV', 0, 0, 0, 0, 0, $offset).$name;
        }

        $count = count($parts);

        return $files.$directory."PK\x05\x06".pack('vvvvVVv', 0, 0, $count, $count, strlen($directory), strlen($files), 0);
    }

    public function writeRow(XMLWriter $xml, array $values, int $rowNumber, bool $header = false): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $rowNumber);
        $column = 'A';
        foreach ($values as $key => $value) {
            $xml->startElement('c');
            $xml->writeAttribute('r', $column.$rowNumber);
            if ($header) {
                $xml->writeAttribute('s', '1');
            } elseif ($value instanceof \DateTimeInterface) {
                $offset = (int) $value->format('Z');
                $serial = ($value->getTimestamp() + $offset) / 86400 + 25569;
                $xml->writeAttribute('s', $value->format('H:i:s') === '00:00:00' ? '2' : '3');
                $xml->writeElement('v', (string) $serial);
                $xml->endElement();
                $column = str_increment($column);

                continue;
            }
            if (is_int($value) || (is_string($key) && str_ends_with($key, '_clp')
                && preg_match('/^\d{1,15}$/D', (string) $value))) {
                $xml->writeElement('v', (string) $value);
            } else {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value));
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
            $column = str_increment($column);
        }
        $xml->endElement();
    }
}
