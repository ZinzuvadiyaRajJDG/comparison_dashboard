<?php

require_once __DIR__ . '/ProductParser.php';
require_once __DIR__ . '/ProductMatcher.php';

class ComparisonEngine {
    public static function compare(array $baseProducts, array $competitorProducts, string $baseLabel, string $competitorLabel): array {
        $baseEntries = self::buildEntries($baseProducts);
        $competitorEntries = self::buildEntries($competitorProducts);
        $candidateMatches = [];

        foreach ($baseEntries as $baseIndex => $baseEntry) {
            foreach ($competitorEntries as $competitorIndex => $competitorEntry) {
                $comparison = ProductMatcher::compare($baseEntry['parsed'], $competitorEntry['parsed']);
                if ($comparison['score'] < 70) {
                    continue;
                }

                $candidateMatches[] = [
                    'base_index' => $baseIndex,
                    'competitor_index' => $competitorIndex,
                    'comparison' => $comparison,
                ];
            }
        }

        usort($candidateMatches, function ($a, $b) {
            return $b['comparison']['score'] <=> $a['comparison']['score'];
        });

        $matchedBase = [];
        $matchedCompetitors = [];
        $rows = [];
        $stats = [
            'matched' => 0,
            'possible_matches' => 0,
            'base_only' => 0,
            'competitor_only' => 0,
        ];

        foreach ($candidateMatches as $candidate) {
            $baseIndex = $candidate['base_index'];
            $competitorIndex = $candidate['competitor_index'];
            if (isset($matchedBase[$baseIndex]) || isset($matchedCompetitors[$competitorIndex])) {
                continue;
            }

            $matchedBase[$baseIndex] = true;
            $matchedCompetitors[$competitorIndex] = true;
            $comparison = $candidate['comparison'];
            $status = $comparison['status'];
            if ($status === 'Matched') {
                $stats['matched']++;
            } elseif ($status === 'Possible Match') {
                $stats['possible_matches']++;
            }

            $rows[] = self::buildRow(
                $baseEntries[$baseIndex]['product'],
                $baseEntries[$baseIndex]['parsed'],
                $competitorEntries[$competitorIndex]['product'],
                $competitorEntries[$competitorIndex]['parsed'],
                $comparison,
                $baseLabel,
                $competitorLabel
            );
        }

        foreach ($baseEntries as $index => $entry) {
            if (isset($matchedBase[$index])) {
                continue;
            }
            $stats['base_only']++;
            $rows[] = self::buildRow(
                $entry['product'],
                $entry['parsed'],
                null,
                null,
                ['status' => 'No Match', 'score' => 0.0, 'brand_score' => 0.0, 'weight_score' => 0.0, 'name_score' => 0.0],
                $baseLabel,
                $competitorLabel
            );
        }

        foreach ($competitorEntries as $index => $entry) {
            if (isset($matchedCompetitors[$index])) {
                continue;
            }
            $stats['competitor_only']++;
            $rows[] = self::buildRow(
                null,
                null,
                $entry['product'],
                $entry['parsed'],
                ['status' => 'No Match', 'score' => 0.0, 'brand_score' => 0.0, 'weight_score' => 0.0, 'name_score' => 0.0],
                $baseLabel,
                $competitorLabel
            );
        }

        usort($rows, function ($a, $b) {
            $scoreCompare = $b['match_score'] <=> $a['match_score'];
            if ($scoreCompare !== 0) {
                return $scoreCompare;
            }
            return strcasecmp($a['display_name'], $b['display_name']);
        });

        return [
            'rows' => $rows,
            'stats' => $stats,
        ];
    }

    private static function buildEntries(array $products): array {
        $entries = [];
        foreach ($products as $product) {
            $entries[] = [
                'product' => $product,
                'parsed' => ProductParser::parse($product),
            ];
        }
        return $entries;
    }

    private static function buildRow(
        ?array $baseProduct,
        ?array $baseParsed,
        ?array $competitorProduct,
        ?array $competitorParsed,
        array $comparison,
        string $baseLabel,
        string $competitorLabel
    ): array {
        $display = $baseProduct ?: $competitorProduct ?: [];
        $priceDiff = (
            $baseProduct &&
            $competitorProduct &&
            $baseProduct['price'] !== null &&
            $competitorProduct['price'] !== null
        ) ? ((float)$competitorProduct['price'] - (float)$baseProduct['price']) : null;

        return [
            'status' => $comparison['status'],
            'match_score' => (float)$comparison['score'],
            'base_product' => $baseProduct,
            'base_parsed' => $baseParsed,
            'competitor_product' => $competitorProduct,
            'competitor_parsed' => $competitorParsed,
            'display_name' => (string)($display['name'] ?? '-'),
            'price_diff' => $priceDiff,
            'thc' => $display['thc'] ?? '-',
            'strain_type' => $display['strain_type'] ?? '-',
            'row_class' => !$baseProduct && $competitorProduct ? 'competitor-only-row' : '',
            'missing_label' => $baseProduct ? ($competitorProduct ? '' : $competitorLabel . ' Only') : $baseLabel . ' Only',
        ];
    }
}
