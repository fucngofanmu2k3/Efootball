<?php
// Run once for suppliers created before brand synchronization was introduced.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config/db.php';
require __DIR__.'/../lib/supplier_brand.php';
try {
    $pdo->beginTransaction();
    foreach ($pdo->query('SELECT id,name FROM suppliers ORDER BY id')->fetchAll() as $supplier) {
        ensureSupplierBrand($pdo, $supplier['name'], (int)$supplier['id']);
    }
    $pdo->commit();
    echo "Supplier brands synchronized.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}

