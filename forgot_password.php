<?php
session_start();
require_once 'config/db.php';
require_once 'lib/account_moderation.php';
require_once 'lib/password_reset.php';
ensureAccountModerationColumns($pdo);
ensurePasswordResetTable($pdo);
$notice = '';
if (empty($_SESSION['reset_request_csrf'])) $_SESSION['reset_request_csrf'] = bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $csrf = $_POST['csrf'] ?? null;
    if (is_string($csrf) && hash_equals($_SESSION['reset_request_csrf'], $csrf) && filter_var($email,FILTER_VALIDATE_EMAIL)) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email=? AND COALESCE(is_banned,0)=0 LIMIT 1');
            $stmt->execute([$email]);
            if ($userId = $stmt->fetchColumn()) requestPasswordReset($pdo, (int)$userId);
        } catch (Throwable $e) {
            error_log('Password reset request failed.');
        }
    }
    $notice = 'If the email address is eligible, you will receive a password reset link valid for 30 minutes. Your current password will remain unchanged until you set a new one.';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Forgot password | FUCSPORTS</title><style>body{font-family:Arial;background:#f2f3f5;margin:0;display:grid;place-items:center;min-height:100vh}.card{width:min(420px,calc(100% - 32px));background:#fff;padding:30px;border-radius:16px;box-shadow:0 8px 30px #0001}h1{margin-top:0;font-size:24px}input,button{box-sizing:border-box;width:100%;padding:12px;border-radius:8px;font-size:16px}input{border:1px solid #cbd5e1;margin:10px 0 16px}button{border:0;background:#0284c7;color:#fff;font-weight:700}.note{background:#dcfce7;color:#166534;padding:12px;border-radius:8px;line-height:1.4}a{color:#0369a1}</style><script src="js/validation.js?v=20261130" defer></script></head><body><main class="card"><h1>Forgot password</h1><?php if($notice):?><p class="note"><?=htmlspecialchars($notice)?></p><?php else:?><p>Enter your registered email to receive a password reset link.</p><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['reset_request_csrf'],ENT_QUOTES,'UTF-8')?>"><label>Email</label><input type="email" name="email" required autofocus><button>Send reset link</button></form><?php endif;?><p><a href="login.php">Back to sign in</a></p></main></body></html>
