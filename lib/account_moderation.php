<?php
function ensureAccountModerationColumns(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;
    $columns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('is_banned', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN is_banned TINYINT(1) NOT NULL DEFAULT 0');
    if (!in_array('ban_reason', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN ban_reason VARCHAR(255) NULL');
    if (!in_array('banned_at', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN banned_at DATETIME NULL');
    if (!in_array('banned_by', $columns, true)) $pdo->exec('ALTER TABLE users ADD COLUMN banned_by INT NULL');
    $ready = true;
}

function isAccountBanned(PDO $pdo, int $userId): bool {
    $check = $pdo->prepare('SELECT is_banned FROM users WHERE id = ?');
    $check->execute([$userId]);
    return (bool) $check->fetchColumn();
}
