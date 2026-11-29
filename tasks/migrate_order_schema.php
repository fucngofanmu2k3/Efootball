<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/order_schema.php';
ensureOrderRecipientColumns($pdo);
echo "Order recipient schema is ready.\n";
