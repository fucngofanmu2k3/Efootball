<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/db.php';
require_once 'lib/order_expiry.php';
require_once 'lib/payment_state.php';
expireUnpaidBankingOrders($pdo, 15);
$orderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$orderId) {
    http_response_code(400);
    exit('Invalid order ID.');
}

$stmt = $pdo->prepare('SELECT id, total_amount, status, payment_method, payment_status FROM orders WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([$orderId, (int) $_SESSION['user_id']]);
$order = $stmt->fetch();
if (!$order || !in_array($order['payment_method'], ['Banking', 'COD'], true)) {
    http_response_code(404);
    exit('No order was found for payment.');
}

$payment = require 'config/payment.php';
$isConfigured = $payment['bank_id'] !== '' && $payment['account_no'] !== '' && $payment['account_name'] !== '';
$isCodDeposit = $order['payment_method'] === 'COD';
$paymentView = orderPaymentView($order);
$paymentAmount = $paymentView['amount'];
$transferNote = ($isCodDeposit ? 'COC' : 'FUC') . $order['id'];
$qrUrl = $isConfigured && $paymentView['needsPayment']
    ? 'https://img.vietqr.io/image/' . rawurlencode($payment['bank_id']) . '-' . rawurlencode($payment['account_no']) . '-compact2.png?amount=' . $paymentAmount . '&addInfo=' . rawurlencode($transferNote) . '&accountName=' . rawurlencode($payment['account_name'])
    : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order payment #<?= (int) $order['id'] ?> | FUCSPORTS</title>
    <style>
        body{margin:0;background:#f1f5f9;color:#0f172a;font-family:system-ui,-apple-system,sans-serif}.card{width:min(560px,calc(100% - 32px));margin:48px auto;padding:32px;border-radius:16px;background:#fff;box-shadow:0 18px 45px #0f172a18;text-align:center}.site-brand{display:inline-flex;align-items:center;gap:10px;margin:0 0 24px;color:#111827;text-decoration:none;font-size:1.35rem;font-weight:900}.site-brand img{width:46px;height:46px;border-radius:11px;background:#000;object-fit:contain}h1{font-size:1.45rem;margin:0 0 8px}.muted{color:#64748b;line-height:1.55}.amount{font-size:2rem;font-weight:800;color:#047857;margin:22px 0}.qr{width:min(320px,100%);border:1px solid #e2e8f0;border-radius:12px}.details{text-align:left;background:#f8fafc;border-radius:10px;padding:16px;margin:22px 0;line-height:1.8}.details b{float:right}.note{padding:14px;border-radius:10px;background:#eff6ff;color:#1d4ed8;line-height:1.5}.error{background:#fef2f2;color:#b91c1c}a{display:inline-block;margin-top:22px;color:#0369a1}
    </style>
<script src="js/validation.js?v=20261130" defer></script></head>
<body><main class="card"><a class="site-brand" href="index.php"><img src="assets/images/Logo.png" alt="">FUCSPORTS</a>
    <h1><?=htmlspecialchars($paymentView['title'])?></h1>
    <p class="muted">Order #<?= (int)$order['id'] ?> · <?=htmlspecialchars($paymentView['message'])?></p>
    <p class="amount"><?= number_format($paymentAmount, 0, '.', ',') ?> ₫</p>
    <?php if (!$paymentView['needsPayment']): ?>
        <p class="note">You can track this order from your account.</p>
    <?php elseif ($isConfigured): ?>
        <img class="qr" src="<?= htmlspecialchars($qrUrl, ENT_QUOTES, 'UTF-8') ?>" alt="VietQR code <?= $isCodDeposit ? 'COD deposit' : 'order payment' ?>">
        <div class="details">Bank <b><?= htmlspecialchars($payment['bank_id']) ?></b><br>Account number <b><?= htmlspecialchars($payment['account_no']) ?></b><br>Account holder <b><?= htmlspecialchars($payment['account_name']) ?></b><br>Reference <b><?= htmlspecialchars($transferNote) ?></b></div>
        <p class="note"><?= $isCodDeposit ? 'This is a deposit of ' . number_format($paymentAmount,0,'.',',') . ' VND. The remaining balance is due on delivery. Your order will be processed after the store confirms the deposit.' : 'Open your banking app, scan the QR code, and check the amount and transfer reference. Pay within 15 minutes of placing the order; otherwise, it will be cancelled automatically.' ?></p>
    <?php else: ?>
        <p class="note error">The store has not configured its payment account. Please contact FUCSPORTS for assistance.</p>
    <?php endif; ?>
    <a href="customer_dashboard.php">Track your order</a>
</main></body></html>
