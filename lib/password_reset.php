<?php
function ensurePasswordResetTable(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS password_resets (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME NOT NULL, used_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
function sendPasswordResetEmail(string $email, string $name, string $token): bool {
    $config = require __DIR__ . '/../config/email.php';
    if (empty($config['smtp_password']) || str_contains($config['from_email'], 'YOUR_GMAIL_ADDRESS')) return false;
    $url = rtrim($config['app_url'], '/') . '/reset_password.php?token=' . rawurlencode($token);
    $subject = 'Reset password FUCSPORTS';
    $body = "Hello {$name},\n\nYou requested a password reset. Open the following link within 30 minutes:\n{$url}\n\nIf you did not request this, please ignore this email.";
    return sendSmtpTextEmail($email, $subject, $body, $config);
}

// The mailer can be replaced in regression tests; no password changes happen here.
function requestPasswordReset(PDO $pdo, int $userId, ?callable $mailer = null): bool {
    $mailer ??= 'sendPasswordResetEmail';
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id,fullname,email FROM users WHERE id=? AND COALESCE(is_banned,0)=0 FOR UPDATE');
        $stmt->execute([$userId]); $user = $stmt->fetch();
        if (!$user) { $pdo->rollBack(); return false; }
        $recent = $pdo->prepare('SELECT 1 FROM password_resets WHERE user_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 60 SECOND) LIMIT 1');
        $recent->execute([$userId]);
        if ($recent->fetchColumn()) { $pdo->rollBack(); return false; }
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO password_resets(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))')->execute([$userId,hash('sha256',$token)]);
        $id = (int)$pdo->lastInsertId();
        if (!$mailer($user['email'], $user['fullname'], $token)) { $pdo->rollBack(); return false; }
        $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND id<>? AND used_at IS NULL')->execute([$userId,$id]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function completePasswordReset(PDO $pdo, string $token, string $password): void {
    if (strlen($password) < 8 || strlen($password) > 72) throw new RuntimeException('Your new password must contain 8 to 72 characters.');
    $hash = hash('sha256', $token);
    $stmt = $pdo->prepare('SELECT user_id FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW()');
    $stmt->execute([$hash]); $userId = $stmt->fetchColumn();
    if (!$userId) throw new RuntimeException('This password reset link is invalid or has expired.');
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id=? AND COALESCE(is_banned,0)=0 FOR UPDATE');
        $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('This password reset link is invalid or has expired.');
        $stmt = $pdo->prepare('SELECT id FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE');
        $stmt->execute([$hash]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('This password reset link is invalid or has expired.');
        $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$userId]);
        $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function sendWelcomeEmail(string $email, string $name): bool {
    $config = require __DIR__ . '/../config/email.php';
    if (empty($config['smtp_password']) || str_contains($config['from_email'], 'YOUR_GMAIL_ADDRESS')) return false;
    $subject = 'Your FUCSPORTS account is ready';
    $body = "Hello {$name},\n\nYour FUCSPORTS account has been created with this email address. Sign in to shop, track orders, and join the forum.\n\nThank you for choosing FUCSPORTS!";
    return sendSmtpTextEmail($email, $subject, $body, $config);
}

function sendSmtpTextEmail(string $email, string $subject, string $body, array $config): bool {
    if (empty($config['smtp_password'])) return false;
    $socket = @stream_socket_client('ssl://' . $config['smtp_host'] . ':' . $config['smtp_port'], $code, $message, 15);
    if (!$socket) return false;
    stream_set_timeout($socket, 15);
    $read = static function () use ($socket): string { $response = ''; do { $line = fgets($socket, 515); if ($line === false) break; $response .= $line; } while (isset($line[3]) && $line[3] === '-'); return $response; };
    $send = static function (string $command) use ($socket, $read): bool { fwrite($socket, $command . "\r\n"); $reply = $read(); return preg_match('/^[23]/', $reply) === 1; };
    $ok = preg_match('/^2/', $read()) === 1 && $send('EHLO fucsports.local') && $send('AUTH LOGIN') && $send(base64_encode($config['smtp_username'])) && $send(base64_encode(str_replace(' ', '', $config['smtp_password']))) && $send('MAIL FROM:<' . $config['from_email'] . '>') && $send('RCPT TO:<' . $email . '>');
    if ($ok) { fwrite($socket, "DATA\r\n"); $ok = preg_match('/^3/', $read()) === 1; if ($ok) { fwrite($socket, 'From: ' . $config['from_name'] . ' <' . $config['from_email'] . ">\r\nTo: <{$email}>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $body . "\r\n.\r\n"); $ok = preg_match('/^2/', $read()) === 1; } }
    @fwrite($socket, "QUIT\r\n"); fclose($socket); return $ok;
}
