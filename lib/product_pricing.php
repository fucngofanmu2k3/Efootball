<?php
// Variant prices are the base prices. The product discount applies to every size.
function productVariantPricing(array $product, ?array $variant = null): array {
    $base = max(0, (int)($variant['selling_price'] ?? (($product['old_price'] ?? 0) ?: $product['price'])));
    $listed = (int)($product['old_price'] ?? 0);
    $current = max(0, (int)$product['price']);
    $price = $listed > $current && $listed > 0
        ? (int)round($base * $current / $listed) : $base;
    return ['price' => $price, 'oldPrice' => $base > $price ? $base : null];
}
function productCataloguePricing(array $product, array $variants): array {
    $available = array_values(array_filter($variants, static fn($v) => (int)$v['stock'] > 0));
    $prices = array_map(static fn($v) => productVariantPricing($product, $v), $available ?: $variants);
    usort($prices, static fn($a, $b) => $a['price'] <=> $b['price']);
    return $prices[0] ?? productVariantPricing($product);
}
