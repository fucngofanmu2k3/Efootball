<?php
session_start();
require_once 'config/db.php';
require_once 'lib/account_moderation.php';
require_once 'lib/password_reset.php';
ensureAccountModerationColumns($pdo);
ensurePasswordResetTable($pdo);
$rawToken = $_GET['token'] ?? $_POST['token'] ?? '';
$token = is_string($rawToken) ? $rawToken : '';
$error = ''; $success = '';
$query = $pdo->prepare('SELECT id,user_id FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() LIMIT 1');
$query->execute([hash('sha256',$token)]); $reset = $query->fetch();
if (!$reset) $error = 'This password reset link is invalid or has expired.';
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    if (!hash_equals($password,$confirmation)) $error = 'Password confirmation does not match.';
    else {
        try {
            completePasswordReset($pdo,$token,$password);
            $success = 'Your password has been reset. You can sign in now.';
        } catch (Throwable $e) {
            $error = $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Unable to reset your password. Please try again.';
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reset password | FUCSPORTS</title><style>body{font-family:Arial;background:#f2f3f5;margin:0;display:grid;place-items:center;min-height:100vh}.card{width:min(420px,calc(100% - 32px));background:#fff;padding:30px;border-radius:16px;box-shadow:0 8px 30px #0001}h1{margin-top:0;font-size:24px}input,button{box-sizing:border-box;width:100%;padding:12px;border-radius:8px;font-size:16px}input{border:1px solid #cbd5e1;margin:10px 0 16px}button{border:0;background:#0284c7;color:#fff;font-weight:700}.msg{padding:12px;border-radius:8px;line-height:1.4}.err{background:#fee2e2;color:#991b1b}.ok{background:#dcfce7;color:#166534}a{color:#0369a1}</style><script src="js/validation.js?v=20261130" defer></script></head><body><main class="card"><h1>Reset password</h1><?php if($success):?><p class="msg ok"><?=htmlspecialchars($success)?></p><p><a href="login.php">Sign in</a></p><?php elseif(!$reset):?><p class="msg err"><?=htmlspecialchars($error)?></p><p><a href="forgot_password.php">Request a new link</a></p><?php else:?><?php if($error):?><p class="msg err"><?=htmlspecialchars($error)?></p><?php endif;?><form method="post"><input type="hidden" name="token" value="<?=htmlspecialchars($token)?>"><label>New password</label><input type="password" name="password" minlength="8" maxlength="72" required><label>Confirm new password</label><input type="password" name="confirm_password" minlength="8" maxlength="72" required><button>Reset password</button></form><?php endif;?></main></body></html>
