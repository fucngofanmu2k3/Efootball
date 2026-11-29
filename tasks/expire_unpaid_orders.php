<?php
// Run from Windows Task Scheduler once per minute.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/order_expiry.php';
echo 'Cancelled ' . expireUnpaidBankingOrders($pdo, 15) . " unpaid order(s).\n";
