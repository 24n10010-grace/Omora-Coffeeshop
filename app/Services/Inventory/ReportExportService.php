<?php

namespace App\Services\Inventory;

use ZipArchive;

class ReportExportService
{
    /**
     * Build a valid .xlsx binary string containing the variance report.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function buildVarianceXlsx(array $rows, string $outletName, string $periode): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'omora_xlsx_');
        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::OVERWRITE);

        $headers = [
            'SKU', 'Nama Material', 'Tipe', 'Satuan', 'Begin Stock', 'Receive',
            'Trf In', 'Trf Out', 'Waste', 'Usage', 'Std. End Stock',
            'PI Count', 'Variance', '% Variance', 'Status', 'DOI (Hari)',
        ];

        $sheetRows = [];
        $sheetRows[] = ['LAPORAN ANALISIS INVENTORY VARIANCE - ' . $outletName];
        $sheetRows[] = ['Periode: ' . $periode];
        $sheetRows[] = $headers;

        foreach ($rows as $row) {
            $sheetRows[] = [
                $row['sku'],
                $row['nama_item'],
                $row['tipe_material'],
                $row['satuan'],
                $row['begin_stock'],
                $row['receive'],
                $row['trf_in'],
                $row['trf_out'],
                $row['waste'],
                $row['usage'],
                $row['std_end_stock'],
                $row['pi_count'],
                $row['variance'],
                $row['persen_variance'],
                $row['status'],
                $row['doi_hari'],
            ];
        }

        $xmlRows = '';
        foreach ($sheetRows as $rIdx => $cells) {
            $rowNumber = $rIdx + 1;
            $xmlRows .= "<row r=\"{$rowNumber}\">";
            foreach ($cells as $cIdx => $value) {
                $colRef = $this->columnLetter($cIdx) . $rowNumber;
                if (is_int($value) || is_float($value)) {
                    $xmlRows .= "<c r=\"{$colRef}\"><v>{$value}</v></c>";
                } else {
                    $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xmlRows .= "<c r=\"{$colRef}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
                }
            }
            $xmlRows .= '</row>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $xmlRows . '</sheetData>'
            . '</worksheet>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Variance" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = file_get_contents($tmpPath);
        @unlink($tmpPath);

        return $binary === false ? '' : $binary;
    }

    /**
     * Build a minimal valid PDF 1.4 binary string containing the variance report table.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function buildVariancePdf(array $rows, string $outletName, string $periode): string
    {
        $clean = fn (string $text): string => str_replace(['–', '—', '’', '‘', '“', '”'], ['-', '-', "'", "'", '"', '"'], $text);

        $headerLines = [
            'LAPORAN INVENTORY VARIANCE - INVENKOPI OMORA',
            'Outlet : ' . $clean($outletName) . ' | Periode : ' . $clean($periode),
            str_repeat('-', 92),
            sprintf('%-8s %-24s %8s %8s %8s %8s %8s %-11s', 'SKU', 'Material', 'Std.End', 'PI', 'Var', '%Var', 'DOI', 'Status'),
            str_repeat('-', 92),
        ];

        $dataLines = [];
        foreach ($rows as $r) {
            $name = mb_substr($clean((string) $r['nama_item']), 0, 23);
            $dataLines[] = sprintf(
                '%-8s %-24s %8.1f %8.1f %8.1f %7.2f%% %7.1f %-11s',
                $r['sku'],
                $name,
                $r['std_end_stock'],
                $r['pi_count'],
                $r['variance'],
                $r['persen_variance'],
                $r['doi_hari'],
                $r['status']
            );
        }

        $chunks = $dataLines === [] ? [[]] : array_chunk($dataLines, 45);
        $objects = [];
        $pageObjectIds = [];
        $nextObjId = 4; // 1: Catalog, 2: Pages, 3: Font

        foreach ($chunks as $chunk) {
            $pageLines = array_merge($headerLines, $chunk);
            $streamLines = ['BT', '/F1 9 Tf', '40 780 Td', '13 TL'];
            foreach ($pageLines as $idx => $line) {
                $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $line);
                $safeLine = $ascii !== false ? $ascii : $line;
                $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $safeLine);
                $streamLines[] = $idx === 0 ? "({$escaped}) Tj" : "T* ({$escaped}) Tj";
            }
            $streamLines[] = 'ET';
            $stream = implode("\n", $streamLines);

            $pageObjId = $nextObjId++;
            $contentObjId = $nextObjId++;
            $pageObjectIds[] = $pageObjId;

            $objects[$pageObjId] = "{$pageObjId} 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents {$contentObjId} 0 R /Resources << /Font << /F1 3 0 R >> >> >>\nendobj\n";
            $objects[$contentObjId] = "{$contentObjId} 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n";
        }

        $kids = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjectIds));
        $objects[1] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[2] = "2 0 obj\n<< /Type /Pages /Kids [{$kids}] /Count " . count($pageObjectIds) . " >>\nendobj\n";
        $objects[3] = "3 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>\nendobj\n";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $body;
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $id => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(($index % 26) + 65) . $letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }
}
