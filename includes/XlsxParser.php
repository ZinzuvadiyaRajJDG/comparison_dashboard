<?php
// includes/XlsxParser.php

class XlsxParser {

    // Column name patterns → clean field names
    private const COL_MAP = [
        'product_url'    => ['href'],
        'image_url'      => ['src'],
        'name'           => ['name'],
        'brand'          => ['brand'],
        'strain_type'    => ['strain-type', 'strain_type'],
        'thc'            => ['potencyitem-sc-tkwt4j-0', 'potencyitem'],   // first potency = THC
        'terpenes'       => ['potencyitem-sc-tkwt4j-0 (2)', '(2)'],       // second = TERPS
        'cbd'            => ['potencyitem-sc-tkwt4j-0 (3)', '(3)'],       // third = CBD
        'price'          => ['price'],
        'original_price' => ['originalprice', 'original'],
        'discount'       => ['discount'],
        'badge'          => ['badge'],
        'special_offer'  => ['truncatedtext', 'special-offer'],
    ];

    /**
     * Parse an XLSX file and return [sheet_name => [rows]]
     */
    public static function parse(string $filePath): array {
        // Use PhpSpreadsheet if available, otherwise fall back to python
        if (class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            return self::parseWithPhpSpreadsheet($filePath);
        }
        return self::parseWithPython($filePath);
    }

    private static function parseWithPhpSpreadsheet(string $filePath): array {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
        $result = [];

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $sheetName = $sheet->getTitle();
            $rows = $sheet->toArray(null, true, true, false);

            if (empty($rows)) continue;

            $headers = array_map('strval', $rows[0]);
            $colMapping = self::buildColumnMapping($headers);
            $data = [];

            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                if (self::isEmptyRow($row)) continue;
                $data[] = self::mapRow($row, $colMapping);
            }

            $result[$sheetName] = $data;
        }

        return $result;
    }

    /**
     * Fallback: use Python/pandas to parse (outputs JSON to stdout)
     */
    private static function parseWithPython(string $filePath): array {
        $script = <<<'PYTHON'
import pandas as pd, json, sys, re

path = sys.argv[1]
xl = pd.ExcelFile(path)
result = {}

for sheet in xl.sheet_names:
    df = pd.read_excel(path, sheet_name=sheet, dtype=str)
    df = df.where(pd.notnull(df), None)
    rows = df.to_dict(orient='records')
    result[sheet] = rows

print(json.dumps(result, ensure_ascii=False))
PYTHON;

        $scriptFile = sys_get_temp_dir() . '/xlsx_parse_' . uniqid() . '.py';
        file_put_contents($scriptFile, $script);
        $escaped = escapeshellarg($filePath);
        $output = shell_exec("python3 $scriptFile $escaped 2>/dev/null");
        unlink($scriptFile);

        $raw = json_decode($output, true);
        if (!$raw) return [];

        $result = [];
        foreach ($raw as $sheetName => $rows) {
            $headers = array_keys($rows[0] ?? []);
            $colMapping = self::buildColumnMapping($headers);
            $cleanRows = [];
            foreach ($rows as $row) {
                if (self::isEmptyRowAssoc($row)) continue;
                $cleanRows[] = self::mapRowAssoc($row, $colMapping);
            }
            $result[$sheetName] = $cleanRows;
        }

        return $result;
    }

    /**
     * Build a mapping from column index/key to field name
     */
    public static function buildColumnMapping(array $headers): array {
        $mapping = [];
        $potencyCount = 0;

        foreach ($headers as $idx => $header) {
            $lower = strtolower($header ?? '');
            $field = null;

            if (str_contains($lower, 'href')) {
                $field = 'product_url';
            } elseif (str_contains($lower, 'src') || str_contains($lower, 'image')) {
                $field = 'image_url';
            } elseif ($lower === 'name') {
                $field = 'name';
            } elseif (str_contains($lower, 'brand')) {
                $field = 'brand';
            } elseif (str_contains($lower, 'strain')) {
                $field = 'strain_type';
            } elseif (str_contains($lower, 'potency') || str_contains($lower, 'potencyitem')) {
                // Map potency columns in order: THC, TERPS, CBD
                if ($potencyCount === 0) $field = 'thc';
                elseif ($potencyCount === 1) $field = 'terpenes';
                elseif ($potencyCount === 2) $field = 'cbd';
                $potencyCount++;
            } elseif ($lower === 'price') {
                $field = 'price';
            } elseif (str_contains($lower, 'originalprice') || str_contains($lower, 'original')) {
                $field = 'original_price';
            } elseif (str_contains($lower, 'discount')) {
                $field = 'discount';
            } elseif (str_contains($lower, 'badge')) {
                $field = 'badge';
            } elseif (str_contains($lower, 'truncatedtext') || str_contains($lower, 'special')) {
                $field = 'special_offer';
            }

            if ($field) {
                $mapping[$idx] = $field;
            }
        }

        return $mapping;
    }

    private static function mapRow(array $row, array $colMapping): array {
        $out = self::emptyProduct();
        foreach ($colMapping as $idx => $field) {
            $val = trim((string)($row[$idx] ?? ''));
            if ($val !== '' && $val !== 'nan' && $val !== 'None') {
                $out[$field] = self::cleanValue($field, $val);
            }
        }
        return $out;
    }

    private static function mapRowAssoc(array $row, array $colMapping): array {
        $out = self::emptyProduct();
        $keys = array_keys($row);
        foreach ($colMapping as $idx => $field) {
            $key = $keys[$idx] ?? null;
            if ($key === null) continue;
            $val = trim((string)($row[$key] ?? ''));
            if ($val !== '' && $val !== 'nan' && $val !== 'None' && $val !== 'null') {
                $out[$field] = self::cleanValue($field, $val);
            }
        }
        return $out;
    }

    private static function cleanValue(string $field, string $val): mixed {
        if (in_array($field, ['price', 'original_price'])) {
            // Strip $, commas
            $clean = preg_replace('/[^0-9.]/', '', $val);
            return $clean !== '' ? (float)$clean : null;
        }
        return $val;
    }

    private static function emptyProduct(): array {
        return [
            'product_url'    => null,
            'image_url'      => null,
            'name'           => null,
            'brand'          => null,
            'strain_type'    => null,
            'thc'            => null,
            'terpenes'       => null,
            'cbd'            => null,
            'price'          => null,
            'original_price' => null,
            'discount'       => null,
            'badge'          => null,
            'special_offer'  => null,
        ];
    }

    private static function isEmptyRow(array $row): bool {
        foreach ($row as $val) {
            if ($val !== null && trim((string)$val) !== '') return false;
        }
        return true;
    }

    private static function isEmptyRowAssoc(array $row): bool {
        foreach ($row as $val) {
            if ($val !== null && trim((string)$val) !== '' && $val !== 'nan') return false;
        }
        return true;
    }
}