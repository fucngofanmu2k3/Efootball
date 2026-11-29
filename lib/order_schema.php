<?php
function ensureOrderRecipientColumns(PDO $pdo): void {
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders'")->fetchAll(PDO::FETCH_COLUMN);
    $missing = [];
    foreach (['recipient_name' => 'VARCHAR(150)', 'recipient_email' => 'VARCHAR(100)', 'recipient_phone' => 'VARCHAR(30)'] as $name => $type) {
        if (!in_array($name, $columns, true)) $missing[] = "ADD COLUMN $name $type NULL";
    }
    if ($missing) $pdo->exec('ALTER TABLE orders ' . implode(', ', $missing));
    $sizeLength = $pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order_items' AND COLUMN_NAME='size'")->fetchColumn();
    if ($sizeLength && (int)$sizeLength < 50) $pdo->exec('ALTER TABLE order_items MODIFY size VARCHAR(50) NOT NULL');
}
