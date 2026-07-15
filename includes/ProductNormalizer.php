<?php

class ProductNormalizer {
    private const IGNORED_PHRASES = [
        'whole buds',
        'whole bud',
        'top shelf',
        'live resin',
        'pre roll',
        'pre rolls',
        'pre-roll',
        'pre-rolls',
        'half gram',
        'one gram',
        'half ounce',
        'ground flower',
    ];

    private const IGNORED_WORDS = [
        'premium',
        'indoor',
        'flower',
        'dime',
        'disposable',
        'cart',
        'cartridge',
        'vape',
        'rosin',
        'infused',
        'pack',
        'hybrid',
        'indica',
        'sativa',
        'buds',
        'bud',
        'whole',
        'gram',
        'grams',
    ];

    private const PRODUCT_TYPE_KEYWORDS = [
        'ground-flower' => ['ground flower', 'ground', 'shake', 'milled', 'smalls', 'popcorn'],
        'flower' => ['flower', 'whole bud', 'whole buds', 'whole flower', 'premium flower', 'buds', 'bud'],
        'vape' => ['vape', 'cart', 'cartridge', 'disposable', 'pod'],
        'pre-roll' => ['pre roll', 'pre-roll', 'preroll', 'joint'],
        'edible' => ['gummy', 'gummies', 'edible', 'chocolate', 'mint', 'chew'],
        'concentrate' => ['live resin', 'rosin', 'wax', 'shatter', 'badder', 'concentrate'],
    ];

    private const WEIGHT_PATTERNS = [
        '/\bhalf\s+gram\b/i' => '0.5g',
        '/\bone\s+gram\b/i' => '1g',
        '/\bquarter\s*(ounce|oz)?\b/i' => '7g',
        '/\beighth\b/i' => '3.5g',
        '/\bhalf\s+ounce\b/i' => '14g',
        '/\bounce\b/i' => '28g',
        '/\b1\/8\s*(ounce|oz)?\b/i' => '3.5g',
        '/\b1\/4\s*(ounce|oz)?\b/i' => '7g',
        '/\b1\/2\s*(ounce|oz)?\b/i' => '14g',
        '/\b0?\.5\s*(gram|grams|g)\b/i' => '0.5g',
        '/\b1(?:\.0+)?\s*(gram|grams|g)\b/i' => '1g',
        '/\b2(?:\.0+)?\s*(gram|grams|g)\b/i' => '2g',
        '/\b3\.5\s*(gram|grams|g)\b/i' => '3.5g',
        '/\b7(?:\.0+)?\s*(gram|grams|g)\b/i' => '7g',
        '/\b14(?:\.0+)?\s*(gram|grams|g)\b/i' => '14g',
        '/\b28(?:\.0+)?\s*(gram|grams|g)\b/i' => '28g',
        '/\b0?\.5\s*oz\b/i' => '14g',
        '/\b1\s*oz\b/i' => '28g',
    ];

    public static function normalizeBrand(?string $brand): string {
        return self::normalizeText($brand);
    }

    public static function normalizeText(?string $value): string {
        $value = strtolower(trim((string)$value));
        $value = str_replace(['"', "'", '`'], ' ', $value);
        $value = preg_replace('/[^a-z0-9\.]+/', ' ', $value);
        $value = preg_replace('/\s+/', ' ', (string)$value);
        return trim((string)$value);
    }

    public static function extractWeight(?string $name, ?string $sheetName = null): ?string {
        $haystacks = [(string)$name, (string)$sheetName];
        foreach ($haystacks as $haystack) {
            foreach (self::WEIGHT_PATTERNS as $pattern => $normalized) {
                if ($haystack !== '' && preg_match($pattern, $haystack)) {
                    return $normalized;
                }
            }
        }

        return null;
    }

    public static function extractProductType(?string $name, ?string $sheetName = null, ?string $strainType = null): ?string {
        $haystack = strtolower(trim(implode(' ', array_filter([(string)$sheetName, (string)$name, (string)$strainType]))));
        if ($haystack === '') {
            return null;
        }

        foreach (self::PRODUCT_TYPE_KEYWORDS as $type => $keywords) {
            foreach ($keywords as $keyword) {
                if (strpos($haystack, $keyword) !== false) {
                    return $type;
                }
            }
        }

        return null;
    }

    public static function cleanProductName(?string $name, ?string $sheetName = null): string {
        $value = self::normalizeText($name);
        if ($value === '') {
            return '';
        }

        foreach (self::WEIGHT_PATTERNS as $pattern => $normalized) {
            $value = preg_replace($pattern, ' ', $value);
            $value = str_replace($normalized, ' ', $value);
        }

        foreach (self::IGNORED_PHRASES as $phrase) {
            $value = str_replace($phrase, ' ', $value);
        }

        foreach (self::PRODUCT_TYPE_KEYWORDS as $keywords) {
            foreach ($keywords as $keyword) {
                $value = str_replace($keyword, ' ', $value);
            }
        }

        $tokens = preg_split('/\s+/', $value) ?: [];
        $tokens = array_values(array_filter($tokens, function ($token) {
            return $token !== '' && !in_array($token, self::IGNORED_WORDS, true);
        }));

        $cleaned = trim(implode(' ', $tokens));
        if ($cleaned === '' && $sheetName !== null) {
            return self::normalizeText($sheetName);
        }

        return $cleaned;
    }

    public static function tokenSimilarity(string $left, string $right): float {
        $leftTokens = array_values(array_unique(array_filter(explode(' ', $left))));
        $rightTokens = array_values(array_unique(array_filter(explode(' ', $right))));
        if (!$leftTokens || !$rightTokens) {
            return 0.0;
        }

        $shared = array_intersect($leftTokens, $rightTokens);
        $denominator = max(count($leftTokens), count($rightTokens));
        return $denominator > 0 ? (count($shared) / $denominator) * 100 : 0.0;
    }

    public static function productTypeFamily(?string $productType): ?string {
        return match ($productType) {
            'flower', 'ground-flower' => 'flower',
            default => $productType,
        };
    }
}
