<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok'=>false,'message'=>'Please sign in to place an order.']);
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/order_schema.php';
require_once __DIR__ . '/../lib/checkout_order.php';
try {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) throw new RuntimeException('Invalid cart.');
    // DDL in MySQL performs an implicit commit, so initialise support tables
    // before opening the transaction that creates the order and deducts stock.
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_vouchers (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, code VARCHAR(40) NOT NULL, discount_type ENUM('percent','fixed') NOT NULL, discount_value DECIMAL(12,0) NOT NULL, min_order_amount DECIMAL(12,0) NOT NULL DEFAULT 0, used_at TIMESTAMP NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY unique_user_voucher (user_id, code), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec('CREATE TABLE IF NOT EXISTS order_items (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, product_id INT NOT NULL, variant_id INT NULL, product_name VARCHAR(150) NOT NULL, size VARCHAR(50) NOT NULL, quantity INT NOT NULL, unit_price DECIMAL(12,0) NOT NULL, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE, FOREIGN KEY (product_id) REFERENCES products(id), FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $paymentColumn = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'payment_status'")->fetchColumn();
    if (!$paymentColumn) $pdo->exec("ALTER TABLE orders ADD COLUMN payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid' AFTER payment_method");
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_status_history (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, status VARCHAR(30) NOT NULL, changed_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE, FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    ensureOrderRecipientColumns($pdo);
    echo json_encode(placeStoreOrder($pdo, (int)$_SESSION['user_id'], $data), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    echo json_encode(['ok'=>false,'message'=>$e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Unable to create your order. Please try again.']);
}
