<?php
/** Cancel các đơn chuyển khoản chưa thanh toán sau thời gian quy định và hoàn kho. */
function ensureOrderExpirySchema(PDO $pdo): void {
    try { $pdo->exec("ALTER TABLE orders MODIFY status ENUM('pending','processing','packing','shipped','delivered','cancelled') DEFAULT 'pending'"); } catch (PDOException $ignored) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_status_history (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, status VARCHAR(30) NOT NULL, changed_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE, FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function expireUnpaidBankingOrders(PDO $pdo, int $minutes = 15): int {
    ensureOrderExpirySchema($pdo);
    $minutes = max(1, $minutes);
    $expiredStmt = $pdo->prepare("SELECT id FROM orders WHERE payment_method = 'Banking' AND payment_status = 'unpaid' AND status = 'pending' AND created_at <= DATE_SUB(NOW(), INTERVAL $minutes MINUTE)");
    $expiredStmt->execute();
    $orderIds = $expiredStmt->fetchAll(PDO::FETCH_COLUMN);
    $cancelled = 0;
    foreach ($orderIds as $orderId) {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND payment_method = 'Banking' AND payment_status = 'unpaid' AND status = 'pending' AND created_at <= DATE_SUB(NOW(), INTERVAL $minutes MINUTE) FOR UPDATE");
            $lock->execute([(int)$orderId]);
            if (!$lock->fetchColumn()) { $pdo->rollBack(); continue; }
            $items = $pdo->prepare('SELECT variant_id, quantity FROM order_items WHERE order_id = ? FOR UPDATE');
            $items->execute([(int)$orderId]);
            foreach ($items->fetchAll() as $item) {
                if ($item['variant_id'] !== null) $pdo->prepare('UPDATE product_variants SET stock = stock + ? WHERE id = ?')->execute([(int)$item['quantity'], (int)$item['variant_id']]);
            }
            $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([(int)$orderId]);
            $pdo->prepare("INSERT INTO order_status_history (order_id, status) VALUES (?, 'cancelled')")->execute([(int)$orderId]);
            $pdo->commit(); $cancelled++;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); }
    }
    return $cancelled;
}
