<?php

namespace App\Modules\Reporting\Application;

use RuntimeException;
use ZipArchive;

final class ReportExports
{
    private static function text($value): string
    {
        return $value === null ? '' : (string) $value;
    }

    public static function csvCell($v): string
    {
        $s = self::text($v);

        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $s) ? "'".$s : $s;
    }

    private function dataRows(array $r): iterable
    {
        yield array_merge(['Generated UTC', 'Site ID', 'From', 'To', 'Vendor filter'], array_values($r['columns']));
        foreach ($r['rows'] as $row) {
            $f = $r['filters'];
            $vals = [$r['generated_at'], $f['site_id'] ?? '', $f['from'] ?? '', $f['to'] ?? '', $f['vendor_id'] ?? ''];
            foreach (array_keys($r['columns']) as $c) {
                $vals[] = self::text($row[$c] ?? null);
            }yield $vals;
        }
    }

    public function csv(array $r)
    {
        return response()->streamDownload(function () use ($r) {
            $f = fopen('php://output', 'w');
            foreach ($this->dataRows($r) as $row) {
                fputcsv($f, array_map([self::class, 'csvCell'], $row), ',', '"', '');
            }fclose($f);
        }, 'mis-'.$r['code'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function xml($v): string
    {
        $s = self::text($v);
        $s = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function column(int $i): string
    {
        $s = '';
        while ($i > 0) {
            $i--;
            $s = chr(65 + $i % 26).$s;
            $i = intdiv($i, 26);
        }

        return $s;
    }

    private function sheet(iterable $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        $n = 0;
        foreach ($rows as $row) {
            $n++;
            $xml .= '<row r="'.$n.'">';
            $i = 0;
            foreach ($row as $v) {
                $i++;
                $xml .= '<c r="'.$this->column($i).$n.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml($v).'</t></is></c>';
            }$xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    public function xlsxFile(array $r): string
    {
        $path = tempnam(sys_get_temp_dir(), 'jw-mis-');
        if ($path === false) {
            throw new RuntimeException('Export unavailable.');
        }
        $z = new ZipArchive;
        $opened = false;
        try {
            if ($z->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Spreadsheet unavailable.');
            }$opened = true;
            $summary = [[$r['title']], ['Generated UTC', $r['generated_at']], ['Definition', $r['note']]];
            foreach ($r['filters'] as $k => $v) {
                $summary[] = [$k, $v];
            }foreach ($r['metrics'] as $k => $v) {
                $summary[] = [$k, $v];
            }
            $parts = [
                '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Summary" sheetId="1" r:id="rId1"/><sheet name="Data" sheetId="2" r:id="rId2"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml' => $this->sheet($summary), 'xl/worksheets/sheet2.xml' => $this->sheet($this->dataRows($r)),
            ];
            foreach ($parts as $n => $v) {
                if (! $z->addFromString($n, $v)) {
                    throw new RuntimeException('Spreadsheet write failed.');
                }
            }if (! $z->close()) {
                throw new RuntimeException('Spreadsheet close failed.');
            }$opened = false;

            return $path;
        } catch (\Throwable $e) {
            if ($opened) {
                try {
                    $z->close();
                } catch (\Throwable) {
                }
            }@unlink($path);
            throw $e;
        }
    }

    private function ascii($v): string
    {
        $s = str_replace(["\r", "\n", "\t"], ' ', self::text($v));
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : false;

        return preg_replace('/[^\x20-\x7E]/', '?', $ascii !== false ? $ascii : $s) ?? '';
    }

    private function literal(string $s): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    public function pdfBytes(array $r): string
    {
        // Dependency-free, paginated ASCII management report. Text-only, not a statutory document.
        $lines = [];
        $append = function ($text) use (&$lines) {
            foreach (explode("\n", wordwrap($this->ascii($text), 100, "\n", true)) as $v) {
                $lines[] = $v;
            }
        };
        $append('Generated UTC: '.$r['generated_at']);
        foreach ($r['filters'] as $k => $v) {
            $append($k.': '.$v);
        }$append('Definition: '.$r['note']);
        $append('SUMMARY');
        foreach ($r['metrics'] as $k => $v) {
            $append($k.': '.$v);
        }$lines[] = '';
        foreach ($r['rows'] as $index => $row) {
            $append('RECORD '.($index + 1));
            foreach ($r['columns'] as $k => $label) {
                $append($label.': '.self::text($row[$k] ?? null));
            }$lines[] = '';
        }
        if (! $r['rows']) {
            $append('No rows in the selected scope.');
        }
        $chunks = array_chunk($lines, 56);
        $count = count($chunks);
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>'];
        $kids = [];
        foreach ($chunks as $i => $chunk) {
            $page = 4 + $i * 2;
            $content = $page + 1;
            $kids[] = $page.' 0 R';
            $title = substr($this->ascii($r['title']), 0, 78);
            $stream = 'BT /F1 10 Tf 42 800 Td ('.$this->literal($title).' - page '.($i + 1).' / '.$count.") Tj ET\nBT /F1 8 Tf 42 778 Td 12 TL\n";
            foreach ($chunk as $l) {
                $stream .= '('.$this->literal($l).") Tj T*\n";
            }$stream .= "ET\n";
            $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$content.' 0 R >>';
            $objects[$content] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $objects[2] = '<< /Type /Pages /Count '.$count.' /Kids ['.implode(' ', $kids).'] >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $o) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$o."\nendobj\n";
        }$xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 ".$size."\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        return $pdf."trailer\n<< /Size ".$size." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    public function download(array $r, string $format)
    {
        if ($format === 'csv') {
            return $this->csv($r);
        }
        if ($format === 'xlsx') {
            return response()->download($this->xlsxFile($r), 'mis-'.$r['code'].'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store'])->deleteFileAfterSend(true);
        }
        abort_unless($format === 'pdf', 404);

        return response($this->pdfBytes($r), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="mis-'.$r['code'].'.pdf"', 'Cache-Control' => 'no-store']);
    }
}
