<?php

require_once __DIR__ . '/ProductNormalizer.php';

class ProductMatcher {
    public static function compare(array $baseParsed, array $competitorParsed): array {
        $typeCompatible = self::productTypeCompatible($baseParsed, $competitorParsed);
        $brandScore = self::brandScore($baseParsed, $competitorParsed);
        $weightScore = self::weightScore($baseParsed, $competitorParsed);
        $nameScore = self::nameScore($baseParsed, $competitorParsed);
        $totalScore = round($brandScore + $weightScore + $nameScore, 1);

        if (!$typeCompatible) {
            $status = 'No Match';
            $totalScore = min($totalScore, 69.9);
        } elseif ($totalScore >= 85) {
            $status = 'Matched';
        } elseif ($totalScore >= 70) {
            $status = 'Possible Match';
        } else {
            $status = 'No Match';
        }

        return [
            'brand_score' => $brandScore,
            'weight_score' => $weightScore,
            'name_score' => $nameScore,
            'score' => $totalScore,
            'status' => $status,
            'type_compatible' => $typeCompatible,
        ];
    }

    private static function productTypeCompatible(array $baseParsed, array $competitorParsed): bool {
        $leftType = $baseParsed['product_type'] ?? null;
        $rightType = $competitorParsed['product_type'] ?? null;
        if (!$leftType || !$rightType) {
            return true;
        }

        $leftFamily = ProductNormalizer::productTypeFamily($leftType);
        $rightFamily = ProductNormalizer::productTypeFamily($rightType);
        if ($leftFamily !== $rightFamily) {
            return false;
        }

        if ($leftFamily === 'flower' && $leftType !== $rightType) {
            return false;
        }

        return true;
    }

    private static function brandScore(array $baseParsed, array $competitorParsed): float {
        $left = $baseParsed['brand_normalized'] ?? '';
        $right = $competitorParsed['brand_normalized'] ?? '';
        if ($left === '' || $right === '') {
            return 20.0;
        }

        return $left === $right ? 40.0 : 0.0;
    }

    private static function weightScore(array $baseParsed, array $competitorParsed): float {
        $left = $baseParsed['weight'] ?? null;
        $right = $competitorParsed['weight'] ?? null;
        if (!$left || !$right) {
            return 8.0;
        }

        return $left === $right ? 20.0 : 0.0;
    }

    private static function nameScore(array $baseParsed, array $competitorParsed): float {
        $left = $baseParsed['normalized_name'] ?? '';
        $right = $competitorParsed['normalized_name'] ?? '';
        if ($left === '' || $right === '') {
            return 0.0;
        }

        similar_text($left, $right, $similarPercent);

        $maxLength = max(strlen($left), strlen($right));
        $levenshteinPercent = $maxLength > 0
            ? max(0, (1 - (levenshtein($left, $right) / $maxLength)) * 100)
            : 0;

        $tokenPercent = ProductNormalizer::tokenSimilarity($left, $right);
        $weighted = ($similarPercent * 0.45) + ($levenshteinPercent * 0.35) + ($tokenPercent * 0.20);

        return round(($weighted / 100) * 40, 1);
    }
}
