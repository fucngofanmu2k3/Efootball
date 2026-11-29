<?php
require_once __DIR__ . '/product_pricing.php';

function placeStoreOrder(PDO $pdo, int $userId, array $data): array {
    $items = $data['items'] ?? null;
    $customer = $data['customer'] ?? null;
    if (!is_array($items) || !$items || count($items) > 200 || !is_array($customer)) {
        throw new RuntimeException('Invalid cart.');
    }
    foreach (['fullname','email','phone','address','district','city','delivery','payment'] as $key) {
        if (isset($customer[$key]) && !is_string($customer[$key])) throw new RuntimeException('Invalid delivery information.');
        $customer[$key] = trim($customer[$key] ?? '');
    }
    if ($customer['fullname'] === '' || mb_strlen($customer['fullname']) > 150 ||
        strlen($customer['email']) > 100 || !filter_var($customer['email'], FILTER_VALIDATE_EMAIL) ||
        !preg_match('/^(0|\\+84)[0-9]{9,10}$/', $customer['phone'])) {
        throw new RuntimeException('Please check the recipient name, email address, and phone number.');
    }
    $pickup = $customer['delivery'] === 'pickup';
    if (!$pickup && (!$customer['address'] || !$customer['district'] || !$customer['city'])) {
        throw new RuntimeException('Please enter the complete delivery address.');
    }
    $address = $pickup ? 'Store pickup at FUCSPORTS' : implode(', ', [$customer['address'], $customer['district'], $customer['city']]);
    $coupon = is_string($data['coupon'] ?? '') ? strtoupper(trim($data['coupon'] ?? '')) : '';
    $grouped = [];
    foreach ($items as $item) {
        if (!is_array($item) || !is_scalar($item['size'] ?? null)) throw new RuntimeException('Invalid cart.');
        $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1]]);
        $qty = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1, 'max_range'=>100000]]);
        $size = trim((string)$item['size']);
        if (!$id || !$qty || $size === '' || mb_strlen($size) > 50) throw new RuntimeException('Invalid cart.');
        $key = $id . ':' . $size;
        if (!isset($grouped[$key])) $grouped[$key] = ['id'=>$id, 'size'=>$size, 'quantity'=>0];
        $grouped[$key]['quantity'] += $qty;
    }
    // Consistent lock order reduces deadlocks between simultaneous checkouts.
    ksort($grouped, SORT_NATURAL);
    $pdo->beginTransaction();
    try {
        $resolved = []; $total = 0;
        $productStmt = $pdo->prepare('SELECT id,name,price,old_price,stud_type FROM products WHERE id=? FOR UPDATE');
        $variantStmt = $pdo->prepare('SELECT id,stock,selling_price FROM product_variants WHERE product_id=? AND size=? AND stud_type=? AND is_active=1 FOR UPDATE');
        foreach ($grouped as $item) {
            $productStmt->execute([$item['id']]); $product = $productStmt->fetch();
            if (!$product) throw new RuntimeException('This product is no longer available.');
            $variantStmt->execute([$item['id'], $item['size'], $product['stud_type']]); $variant = $variantStmt->fetch();
            if (!$variant) throw new RuntimeException('Size ' . $item['size'] . ' is no longer available.');
            // Merge by the database id as well: case-insensitive size spellings can resolve to one variant.
            $variantId = (int)$variant['id'];
            if (!isset($resolved[$variantId])) {
                $resolved[$variantId] = ['product'=>$product, 'variant'=>$variant, 'size'=>$item['size'], 'quantity'=>0, 'price'=>productVariantPricing($product, $variant)['price']];
            }
            $resolved[$variantId]['quantity'] += $item['quantity'];
        }
        foreach ($resolved as $line) {
            if ($line['quantity'] > (int)$line['variant']['stock']) throw new RuntimeException('Product size ' . $line['size'] . ' does not have enough stock.');
            $total += $line['price'] * $line['quantity'];
        }
        $discount = 0;
        if ($coupon === 'GIAM100K') {
            if ($total < 1000000) throw new RuntimeException('Code GIAM100K requires an order of at least 1,000,000 VND.');
            $discount = 100000;
        } elseif ($coupon === 'WELCOME10') {
            $stmt = $pdo->prepare("SELECT id,discount_value FROM user_vouchers WHERE user_id=? AND code='WELCOME10' AND used_at IS NULL FOR UPDATE");
            $stmt->execute([$userId]); $voucher = $stmt->fetch();
            if (!$voucher) throw new RuntimeException('Code WELCOME10 is no longer valid.');
            $discount = (int)round($total * (float)$voucher['discount_value'] / 100);
        } elseif ($coupon !== '') throw new RuntimeException('Invalid discount code.');
        $finalTotal = max(0, $total - $discount);
        $paymentMethod = in_array($customer['payment'], ['COD','Banking'], true) ? $customer['payment'] : 'COD';
        $paymentStatus = $finalTotal === 0 ? 'paid' : ($paymentMethod === 'COD' ? 'deposit_unpaid' : 'unpaid');
        $stmt = $pdo->prepare('INSERT INTO orders(user_id,total_amount,shipping_address,payment_method,payment_status,recipient_name,recipient_email,recipient_phone) VALUES(?,?,?,?,?,?,?,?)');
        $stmt->execute([$userId,$finalTotal,$address,$paymentMethod,$paymentStatus,$customer['fullname'],$customer['email'],$customer['phone']]);
        $orderId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO order_status_history(order_id,status,changed_by) VALUES(?,?,?)')->execute([$orderId,'pending',$userId]);
        $itemStmt = $pdo->prepare('INSERT INTO order_items(order_id,product_id,variant_id,product_name,size,quantity,unit_price) VALUES(?,?,?,?,?,?,?)');
        $stockStmt = $pdo->prepare('UPDATE product_variants SET stock=stock-? WHERE id=? AND is_active=1 AND stock>=?');
        foreach ($resolved as $line) {
            $stockStmt->execute([$line['quantity'],$line['variant']['id'],$line['quantity']]);
            if ($stockStmt->rowCount() !== 1) throw new RuntimeException('Stock has changed. Please review your cart.');
            $itemStmt->execute([$orderId,$line['product']['id'],$line['variant']['id'],$line['product']['name'],$line['size'],$line['quantity'],$line['price']]);
        }
        if ($coupon === 'WELCOME10') $pdo->prepare('UPDATE user_vouchers SET used_at=NOW() WHERE id=? AND used_at IS NULL')->execute([$voucher['id']]);
        $pdo->commit();
        return ['ok'=>true,'orderId'=>$orderId,'paymentMethod'=>$paymentMethod,'discount'=>$discount,'total'=>$finalTotal];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
