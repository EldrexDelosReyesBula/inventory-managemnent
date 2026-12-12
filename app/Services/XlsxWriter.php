<?php

namespace App\Services;

/**
 * Minimal XLSX (Excel spreadsheet) writer using only core PHP.
 *
 * Builds a valid OOXML workbook and packs it with a small pure-PHP
 * ZIP writer (STORE method), so it works even where the zip
 * extension (ZipArchive) is unavailable.
 */
class XlsxWriter
{
    /** @var array<int, array{name:string, rows:array<int, array<int, string|int|float|null>>}> */
    private array $sheets = [];

    /** @param array<int, array<int, string|int|float|null>> $rows */
    public function addSheet(string $name, array $rows): self
    {
        $this->sheets[] = ['name' => $name, 'rows' => array_values($rows)];

        return $this;
    }

    public function build(): string
    {
        $files = [
            '[Content_Types].xml' => $this->contentTypes(),
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => $this->workbook(),
            'xl/_rels/workbook.xml.rels' => $this->workbookRels(),
        ];

        foreach ($this->sheets as $index => $sheet) {
            $files['xl/worksheets/sheet'.($index + 1).'.xml'] = $this->sheetXml($sheet['rows']);
        }

        return $this->zip($files);
    }

    private function contentTypes(): string
    {
        $overrides = '';
        foreach ($this->sheets as $index => $sheet) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" '
                .'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $index => $sheet) {
            $sheets .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets></workbook>';
    }

    private function workbookRels(): string
    {
        $rels = '';
        foreach ($this->sheets as $index => $sheet) {
            $rels .= '<Relationship Id="rId'.($index + 1)
                .'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                .'Target="worksheets/sheet'.($index + 1).'.xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels.'</Relationships>';
    }

    /** @param array<int, array<int, string|int|float|null>> $rows */
    private function sheetXml(array $rows): string
    {
        $columnCount = 0;
        $widths = [];
        foreach ($rows as $row) {
            $columnCount = max($columnCount, count($row));
            foreach ($row as $col => $value) {
                $length = is_string($value) ? mb_strlen($value) : strlen((string) ($value ?? ''));
                $widths[$col] = max($widths[$col] ?? 10, min(50, $length + 2));
            }
        }

        $cols = '';
        for ($i = 0; $i < $columnCount; $i++) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.($widths[$i] ?? 12).'" customWidth="1"/>';
        }

        $body = '';
        foreach ($rows as $r => $row) {
            $rowNumber = $r + 1;
            $cells = '';
            foreach ($row as $c => $value) {
                $ref = $this->cellRef($c, $rowNumber);
                if ($value === null || $value === '') {
                    $cells .= '<c r="'.$ref.'"/>';
                } elseif (is_int($value) || is_float($value)) {
                    $cells .= '<c r="'.$ref.'"><v>'.$value.'</v></c>';
                } else {
                    $cells .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'
                        .$this->escape((string) $value).'</t></is></c>';
                }
            }
            $body .= '<row r="'.$rowNumber.'">'.$cells.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($cols !== '' ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.$body.'</sheetData></worksheet>';
    }

    private function cellRef(int $column, int $row): string
    {
        $letters = '';
        $n = $column;
        do {
            $letters = chr(65 + ($n % 26)).$letters;
            $n = intdiv($n, 26) - 1;
        } while ($n >= 0);

        return $letters.$row;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Pack files into a ZIP archive (STORE method, UTF-8 names).
     *
     * @param  array<string, string>  $files  path => contents
     */
    private function zip(array $files): string
    {
        $locals = '';
        $centrals = '';
        $offset = 0;
        $now = time();
        $dosDate = (((int) date('Y') - 1980) << 9) | ((int) date('m') << 5) | (int) date('d');
        $dosTime = ((int) date('H') << 11) | ((int) date('i') << 5) | ((int) (date('s') / 2));

        foreach ($files as $name => $contents) {
            $crc = crc32($contents);
            $size = strlen($contents);
            $local = "PK\x03\x04"
                .pack('v', 20).pack('v', 0x0800).pack('v', 0).pack('v', $dosTime).pack('v', $dosDate)
                .pack('V', $crc).pack('V', $size).pack('V', $size)
                .pack('v', strlen($name)).pack('v', 0)
                .$name.$contents;

            $central = "PK\x01\x02"
                .pack('v', 20).pack('v', 20).pack('v', 0x0800).pack('v', 0).pack('v', $dosTime).pack('v', $dosDate)
                .pack('V', $crc).pack('V', $size).pack('V', $size)
                .pack('v', strlen($name)).pack('v', 0).pack('v', 0).pack('v', 0).pack('v', 0)
                .pack('V', 0).pack('V', $offset)
                .$name;

            $locals .= $local;
            $centrals .= $central;
            $offset += strlen($local);
        }

        return $locals.$centrals
            ."PK\x05\x06"
            .pack('v', 0).pack('v', 0).pack('v', count($files)).pack('v', count($files))
            .pack('V', strlen($centrals)).pack('V', $offset).pack('v', 0);
    }
}
