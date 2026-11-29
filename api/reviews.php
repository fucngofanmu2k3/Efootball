<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/db.php';
session_start();

if (!isset($pdo)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to connect to the database']);
    exit;
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        user_id INT NOT NULL,
        rating TINYINT NOT NULL,
        comment TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_reviews_product_created (product_id, created_at),
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $exception) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to load review data']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
    if (!$productId) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid product']);
        exit;
    }

    $statement = $pdo->prepare('SELECT r.id, r.rating, r.comment, r.created_at, u.fullname FROM reviews r INNER JOIN users u ON u.id = r.user_id WHERE r.product_id = ? ORDER BY r.created_at DESC, r.id DESC');
    $statement->execute([$productId]);
    echo json_encode(['success' => true, 'data' => $statement->fetchAll()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Please sign in to submit a review']);
        exit;
    }

    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $productId = filter_var($payload['product_id'] ?? null, FILTER_VALIDATE_INT);
    $rating = filter_var($payload['rating'] ?? null, FILTER_VALIDATE_INT);
    $comment = trim((string)($payload['comment'] ?? ''));

    if (!$productId || !$rating || $rating < 1 || $rating > 5 || $comment === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid review information']);
        exit;
    }

    $productCheck = $pdo->prepare('SELECT id FROM products WHERE id = ?');
    $productCheck->execute([$productId]);
    if (!$productCheck->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Product not found']);
        exit;
    }

    $statement = $pdo->prepare('INSERT INTO reviews (product_id, user_id, rating, comment) VALUES (?, ?, ?, ?)');
    $statement->execute([$productId, (int)$_SESSION['user_id'], $rating, $comment]);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not supported']);
