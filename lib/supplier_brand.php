<?php
// Categories are the source used by product brand selectors and storefront filters.
function ensureSupplierBrand(PDO $pdo, string $name, int $supplierId): int
{
    $name = trim($name);
    if (!preg_match('/^.{1,50}$/us', $name)) {
        throw new RuntimeException('Supplier / brand names must contain 1 to 50 characters.');
    }
    $find = $pdo->prepare('SELECT id FROM categories WHERE name = ? ORDER BY id LIMIT 1');
    $find->execute([$name]);
    $brandId = $find->fetchColumn();
    if (!$brandId) {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $slug = trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $ascii ?: '')), '-');
        $slug = substr($slug ?: 'brand', 0, 35);
        $check = $pdo->prepare('SELECT id FROM categories WHERE slug = ?');
        $check->execute([$slug]);
        if ($check->fetchColumn()) $slug .= '-supplier-'.$supplierId;
        $pdo->prepare('INSERT INTO categories(name,slug) VALUES(?,?)')->execute([$name,$slug]);
        $brandId = (int)$pdo->lastInsertId();
    }
    return (int)$brandId;
}

