<?php

require_once __DIR__ . '/ProductNormalizer.php';

class SheetNormalizer {
    public static function canonicalize(?string $sheetName): string {
        $sheetName = trim((string)$sheetName);
        if ($sheetName === '') {
            return '';
        }

        $normalized = strtolower($sheetName);
        $normalized = str_replace(['_', '-', '/', '\\'], ' ', $normalized);
        $normalized = preg_replace('/\s+/', ' ', (string)$normalized);
        $weight = ProductNormalizer::extractWeight($sheetName, $sheetName);

        if (str_contains($normalized, 'edible') || str_contains($normalized, 'gumm')) {
            return 'Edible 10 pack gummies';
        }

        if (str_contains($normalized, 'preroll') || str_contains($normalized, 'pre roll') || str_contains($normalized, 'pre-roll')) {
            return match ($weight) {
                '2.5g' => 'Preroll 2.5g',
                default => 'Preroll 1g',
            };
        }

        if (str_contains($normalized, 'vape') || str_contains($normalized, 'cart') || str_contains($normalized, 'cartridge')) {
            $prefix = (str_contains($normalized, 'non disposable') || str_contains($normalized, 'non-disposable'))
                ? 'Vapes Non-disposable '
                : 'Vapes Disposable ';
            return $prefix . ($weight ?: '1g');
        }

        if (str_contains($normalized, 'flower') || str_contains($normalized, 'bud') || str_contains($normalized, 'gram') || str_contains($normalized, 'ounce')) {
            return 'Flower ' . ($weight ?: '1g');
        }

        return $sheetName;
    }

    public static function equals(?string $left, ?string $right): bool {
        return self::canonicalize($left) === self::canonicalize($right);
    }
}
