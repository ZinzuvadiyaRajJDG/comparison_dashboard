<?php

require_once __DIR__ . '/ProductNormalizer.php';

class ProductParser {
    public static function parse(array $product): array {
        $weight = ProductNormalizer::extractWeight($product['name'] ?? '', $product['sheet_name'] ?? '');
        $normalizedName = ProductNormalizer::cleanProductName($product['name'] ?? '', $product['sheet_name'] ?? '');

        return [
            'brand' => trim((string)($product['brand'] ?? '')) !== '' ? trim((string)$product['brand']) : null,
            'brand_normalized' => ProductNormalizer::normalizeBrand($product['brand'] ?? ''),
            'weight' => $weight,
            'base_name' => $normalizedName !== '' ? ucwords($normalizedName) : null,
            'normalized_name' => $normalizedName,
            'product_type' => ProductNormalizer::extractProductType(
                $product['name'] ?? '',
                $product['sheet_name'] ?? '',
                $product['strain_type'] ?? ''
            ),
        ];
    }
}
