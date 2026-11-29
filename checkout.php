<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require_once 'config/db.php';
require_once 'lib/product_pricing.php';
$checkoutCatalogue = [];
$catalogueRows = $pdo->query('SELECT p.id,p.name,p.price,p.old_price,p.image,p.cover_image,p.stud_type,v.size,v.stock,v.selling_price FROM products p JOIN product_variants v ON v.product_id=p.id AND v.stud_type=p.stud_type WHERE v.is_active=1')->fetchAll();
foreach ($catalogueRows as $row) {
    $checkoutCatalogue[(int)$row['id']][(string)$row['size']] = [
        'name'=>$row['name'], 'category'=>$row['stud_type'], 'stock'=>(int)$row['stock'],
        'image'=>trim($row['cover_image'] ?: explode(',', $row['image'] ?? '')[0]) ?: 'assets/images/Logo.png',
        'price'=>productVariantPricing($row, $row)['price'],
    ];
}

$user = ['fullname' => $_SESSION['fullname'] ?? '', 'email' => $_SESSION['email'] ?? '', 'phone' => ''];
try {
    $stmt = $pdo->prepare('SELECT fullname, email, phone FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch() ?: $user;
} catch (Throwable $e) {}
$cartKey = 'efootball_cart_user_' . (int) $_SESSION['user_id'];
$hasWelcomeVoucher = false;
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_vouchers (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, code VARCHAR(40) NOT NULL, discount_type ENUM('percent','fixed') NOT NULL, discount_value DECIMAL(12,0) NOT NULL, min_order_amount DECIMAL(12,0) NOT NULL DEFAULT 0, used_at TIMESTAMP NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY unique_user_voucher (user_id, code), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->prepare("INSERT IGNORE INTO user_vouchers (user_id, code, discount_type, discount_value) VALUES (?, 'WELCOME10', 'percent', 10)")->execute([(int) $_SESSION['user_id']]);
    $voucherStmt = $pdo->prepare("SELECT id FROM user_vouchers WHERE user_id = ? AND code = 'WELCOME10' AND used_at IS NULL LIMIT 1");
    $voucherStmt->execute([(int) $_SESSION['user_id']]);
    $hasWelcomeVoucher = (bool) $voucherStmt->fetch();
} catch (Throwable $e) {}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment | FUCSPORTS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root { --ink:#111827; --muted:#6b7280; --line:#e5e7eb; --panel:#f8fafc; --brand:#059669; --danger:#dc2626; }
        * { box-sizing:border-box; } body { margin:0; color:var(--ink); background:#fff; font-family:Outfit,system-ui,sans-serif; line-height:1.45; }
        .sr-only { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
        .checkout { display:grid; grid-template-columns:minmax(0,1.12fr) minmax(410px,.88fr); min-height:100vh; }
        .details { padding:clamp(32px,6vw,78px) clamp(20px,9vw,11vw); }
        .summary { padding:clamp(32px,6vw,76px) clamp(24px,6vw,7vw); background:var(--panel); border-left:1px solid var(--line); }
        .brand { display:inline-flex; align-items:center; gap:12px; color:var(--ink); font-weight:800; font-size:1.75rem; text-decoration:none; letter-spacing:-.04em; }
        .brand-mark { display:grid; place-items:center; width:48px; height:48px; border-radius:12px; background:#000; overflow:hidden; box-shadow:0 4px 12px rgba(15,23,42,.22); }
        .brand-mark img { width:100%; height:100%; object-fit:contain; }
        .steps { display:flex; gap:10px; margin:26px 0 18px; color:var(--muted); font-size:.93rem; } .steps span:first-child { color:#0284c7; } .steps i { color:#9ca3af; font-size:.7rem; align-self:center; }
        h1 { margin:0 0 24px; font-size:1.4rem; } h2 { margin:32px 0 14px; font-size:1.18rem; } .login-note { margin:0 0 18px; color:var(--muted); } a { color:#0284c7; }
        .grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; } .full { grid-column:1/-1; }
        label { display:block; position:relative; } label span { position:absolute; top:9px; left:15px; color:#9ca3af; font-size:.78rem; pointer-events:none; }
        input,select { width:100%; min-height:60px; padding:25px 14px 8px; border:1px solid #d1d5db; border-radius:8px; background:#fff; color:var(--ink); font:500 1rem inherit; outline:0; }
        select { padding-top:22px; } input:focus,select:focus { border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.13); }
        .delivery { overflow:hidden; border:1px solid #d1d5db; border-radius:9px; background:#fff; } .delivery-option { display:flex; align-items:center; gap:13px; min-height:70px; padding:18px 20px; border-bottom:1px solid var(--line); cursor:pointer; font-weight:500; } .delivery-option:last-child { border-bottom:0; } .delivery-option input { width:20px; min-height:20px; margin:0; accent-color:#0284c7; }
        .address-fields { padding:20px; background:#fafafa; border-bottom:1px solid var(--line); } .address-fields .grid { margin-top:12px; }
        .method { overflow:hidden; border:1px solid #d1d5db; border-radius:9px; background:#fff; } .payment-method + .payment-method { border-top:1px solid var(--line); } .payment-choice { display:flex; align-items:center; gap:14px; min-height:78px; padding:16px 20px; cursor:pointer; font-weight:500; } .payment-choice input { width:20px; min-height:20px; margin:0; accent-color:#0284c7; } .payment-choice .payment-icon { position:static; display:grid; flex:0 0 48px; place-items:center; width:48px; height:48px; border:1px solid #d1d5db; border-radius:7px; color:#0f766e; background:#fff; font-size:1.25rem; } .payment-choice strong { position:static; flex:1; } .payment-note { display:none; margin:0; padding:18px 28px 20px 82px; border-top:1px solid var(--line); color:#5b6470; background:#fafafa; font-size:.91rem; line-height:1.55; } .payment-method.selected .payment-note { display:block; } .payment-method.selected .payment-choice { background:#f0f9ff; } .payment-method.selected .payment-icon { border-color:#7dd3fc; }
        .submit { width:100%; min-height:54px; margin-top:26px; border:0; border-radius:9px; background:#111827; color:#fff; font:700 1rem inherit; cursor:pointer; transition:background .16s ease,transform .16s ease; } .submit:hover { background:#047857; } .submit:active { transform:scale(.99); } .submit:disabled { cursor:not-allowed; background:#9ca3af; } .submit:focus-visible,.back:focus-visible { outline:3px solid #38bdf8; outline-offset:3px; }
        .back { display:inline-flex; align-items:center; gap:8px; margin-top:18px; color:#475569; font-size:.92rem; text-decoration:none; }
        .summary-inner { max-width:570px; margin:auto; } .cart-row { display:grid; grid-template-columns:82px 1fr auto; gap:16px; align-items:center; padding:0 0 20px; border-bottom:1px solid var(--line); margin-bottom:22px; } .cart-row + .cart-row { margin-top:18px; }
        .product-image { position:relative; width:82px; height:82px; padding:5px; border-radius:9px; background:#fff; border:1px solid #e5e7eb; object-fit:contain; } .qty { position:absolute; top:-9px; right:-9px; display:grid; place-items:center; width:23px; height:23px; border-radius:50%; color:#fff; background:#6b7280; font-size:.76rem; }
        .product-name { margin:0 0 5px; font-size:.95rem; font-weight:600; text-transform:uppercase; } .product-meta { color:var(--muted); font-size:.84rem; } .price { white-space:nowrap; font-variant-numeric:tabular-nums; }
        .coupon { display:grid; grid-template-columns:1fr 136px; gap:12px; } .coupon input { min-height:52px; padding:12px 14px; } .coupon button { border:0; border-radius:7px; background:#d1d5db; color:#fff; font:600 1rem inherit; cursor:pointer; } .coupon button:hover { background:#9ca3af; } .coupon-feedback { grid-column:1/-1; min-height:20px; margin:0; color:#047857; font-size:.85rem; font-weight:600; } .coupon-feedback.error { color:#b91c1c; } .coupon-help { grid-column:1/-1; margin:0; color:#64748b; font-size:.82rem; } .discount-line { display:none; color:#047857; } .discount-line.show { display:flex; }
        .totals { padding-top:22px; } .line { display:flex; justify-content:space-between; gap:16px; padding:5px 0; color:#4b5563; } .grand { align-items:baseline; margin-top:18px; padding-top:20px; border-top:1px solid var(--line); color:var(--ink); } .grand strong { font-size:1.85rem; font-weight:500; font-variant-numeric:tabular-nums; } .grand small { margin-right:8px; color:#9ca3af; }
        .empty { padding:28px 0; color:var(--muted); text-align:center; } .notice { display:none; margin-top:16px; padding:13px 15px; border-radius:8px; background:#ecfdf5; color:#047857; font-weight:600; } .notice.show { display:block; }
        @media (max-width:900px) { .checkout { grid-template-columns:1fr; } .summary { border:0; border-top:1px solid var(--line); } .details { padding:32px 20px; } .summary { padding:32px 20px; } }
        @media (max-width:480px) { .grid { grid-template-columns:1fr; } .coupon { grid-template-columns:1fr; } .cart-row { grid-template-columns:64px 1fr; } .cart-row .price { grid-column:2; } .product-image { width:64px; height:64px; } .payment-note { padding:16px 18px; } }
    </style>
<script src="js/validation.js?v=20261130" defer></script></head>
<body>
<main class="checkout">
    <section class="details" aria-labelledby="delivery-title">
        <a class="brand" href="index.php"><span class="brand-mark"><img src="assets/images/Logo.png" alt=""></span>FUCSPORTS</a>
        <nav class="steps" aria-label="Checkout progress"><span>Cart</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i><strong>Delivery information</strong></nav>
        <h1 id="delivery-title">Delivery information</h1>
        <p class="login-note">You are placing this order as <a href="customer_dashboard.php"><?= htmlspecialchars($user['email']) ?></a></p>
        <form id="checkout-form" novalidate>
            <div class="grid">
                <label class="full"><span>Full name</span><input name="fullname" required value="<?= htmlspecialchars($user['fullname']) ?>" autocomplete="name"></label>
                <label><span>Email</span><input name="email" type="email" required value="<?= htmlspecialchars($user['email']) ?>" autocomplete="email"></label>
                <label><span>Phone number</span><input name="phone" type="tel" required pattern="^(0|\+84)[0-9]{9,10}$" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" autocomplete="tel"></label>
            </div>
            <h2>Delivery method</h2>
            <div class="delivery">
                <label class="delivery-option"><input type="radio" name="delivery" value="ship" checked><i class="fa-solid fa-truck" aria-hidden="true"></i> Home delivery</label>
                <div class="address-fields" id="address-fields">
                    <label><span>Address</span><input name="address" required placeholder="House number and street" autocomplete="street-address"></label>
                    <div class="grid"><label><span>Province / city</span><select name="city" required><option value="">Select a province / city</option><option>Ho Chi Minh City</option><option>Hanoi</option><option>Da Nang</option><option>Can Tho</option><option>Other</option></select></label><label><span>District</span><input name="district" required placeholder="District"></label></div>
                </div>
            </div>
            <h2>Payment method</h2>
            <div class="method" id="payment-methods">
                <article class="payment-method selected"><label class="payment-choice"><input type="radio" name="payment" value="COD" checked><span class="payment-icon"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i></span><strong>Cash on Delivery (COD)</strong></label><p class="payment-note">Scan the VietQR code to pay a deposit of <strong>100,000₫</strong> (up to the order total). The remaining balance is due on delivery.</p></article>
                <article class="payment-method"><label class="payment-choice"><input type="radio" name="payment" value="Banking"><span class="payment-icon"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span><strong>Scan VietQR / Bank transfer</strong></label><p class="payment-note">After placing your order, you will receive a VietQR code with the amount and transfer reference. Your order will be processed after FUCSPORTS confirms receipt of payment.</p></article>
            </div>
            <button class="submit" type="submit">Place Order <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
            <div class="notice" id="checkout-notice" role="status"></div>
            <a class="back" href="index.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to shopping</a>
        </form>
    </section>
    <aside class="summary" aria-labelledby="summary-title"><div class="summary-inner"><h2 id="summary-title" class="sr-only">Order summary</h2><div id="summary-items"></div><div class="coupon"><input id="coupon" aria-label="Discount code" placeholder="Discount code" autocomplete="off"><button type="button" id="coupon-button">Apply</button><p class="coupon-feedback" id="coupon-feedback" role="status"></p><p class="coupon-help"><?= $hasWelcomeVoucher ? 'Your code: WELCOME10 — 10% off your first order.' : 'Code WELCOME10 has already been used.' ?><br>Code GIAM100K — 100,000 VND off orders of at least 1,000,000 VND.</p></div><div class="totals"><div class="line"><span>Subtotal</span><span id="subtotal">0₫</span></div><div class="line discount-line" id="discount-line"><span>Discount</span><span id="discount">−0₫</span></div><div class="line"><span>Shipping</span><span id="shipping">—</span></div><div class="line grand"><span>Total</span><span><small>VND</small><strong id="total">0₫</strong></span></div></div></div></aside>
</main>
<script>
const cartKey = <?= json_encode($cartKey) ?>;
const currency = value => Number(value || 0).toLocaleString('en-GB') + '₫';
let cart = [];
try { const saved = JSON.parse(localStorage.getItem(cartKey)); cart = Array.isArray(saved) ? saved : []; } catch (_) { cart = []; }
const catalogue = <?=json_encode($checkoutCatalogue, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
let cartIssue = '';
const mergedCart = new Map();
cart.forEach(item => {
    if (!item || !Number.isInteger(Number(item.qty)) || Number(item.qty) < 1) { cartIssue = 'Your cart is invalid. Return to the store to review it.'; return; }
    const current = catalogue[item.id]?.[item.size];
    if (!current) { cartIssue = 'A product or size is no longer available. Return to the store to review your cart.'; return; }
    const key = item.id + ':' + item.size;
    const qty = (mergedCart.get(key)?.qty || 0) + Number(item.qty);
    if (qty > current.stock) cartIssue = 'Your cart quantity exceeds available stock. Return to the store to review it.';
    mergedCart.set(key, {...current, id:Number(item.id), size:String(item.size), qty});
});
cart = [...mergedCart.values()];
const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
if (cartIssue) {
    document.getElementById('checkout-notice').textContent = cartIssue;
    document.getElementById('checkout-notice').classList.add('show');
    document.querySelector('.submit').disabled = true;
} else if (cart.length) localStorage.setItem(cartKey, JSON.stringify(cart));
const summaryItems = document.getElementById('summary-items');
const subtotal = cart.reduce((sum, item) => sum + (Number(item.price) || 0) * (Number(item.qty) || 0), 0);
const hasWelcomeVoucher = <?= $hasWelcomeVoucher ? 'true' : 'false' ?>;
let appliedCoupon = '', discountAmount = 0;
if (!cart.length) { summaryItems.innerHTML = '<p class="empty">Your cart is empty. Return to choose products.</p>'; document.querySelector('.submit').disabled = true; }
else summaryItems.innerHTML = cart.map(item => `<article class="cart-row"><div style="position:relative"><img class="product-image" src="${escapeHtml(item.image)}" alt=""><span class="qty">${item.qty}</span></div><div><p class="product-name">${escapeHtml(item.name)}</p><span class="product-meta">Size ${escapeHtml(item.size)} · Stud Type ${escapeHtml(item.category)}</span></div><span class="price">${currency((Number(item.price)||0)*(Number(item.qty)||0))}</span></article>`).join('');
function updateTotals() { document.getElementById('subtotal').textContent = currency(subtotal); document.getElementById('discount').textContent = '−' + currency(discountAmount); document.getElementById('discount-line').classList.toggle('show', discountAmount > 0); document.getElementById('total').textContent = currency(Math.max(0, subtotal - discountAmount)); }
updateTotals();
const form = document.getElementById('checkout-form');
document.querySelectorAll('input[name="payment"]').forEach(input => input.addEventListener('change', () => document.querySelectorAll('.payment-method').forEach(method => method.classList.toggle('selected', method.contains(input) && input.checked))));
document.getElementById('coupon-button').addEventListener('click', () => { const code = document.getElementById('coupon').value.trim().toUpperCase(), feedback = document.getElementById('coupon-feedback'); feedback.className = 'coupon-feedback'; appliedCoupon = ''; discountAmount = 0; if (code === 'WELCOME10' && hasWelcomeVoucher) { appliedCoupon = code; discountAmount = Math.round(subtotal * .1); feedback.textContent = `WELCOME10 applied: saved ${currency(discountAmount)}.`; } else if (code === 'GIAM100K' && subtotal >= 1000000) { appliedCoupon = code; discountAmount = 100000; feedback.textContent = 'GIAM100K applied: saved 100,000 VND.'; } else { feedback.classList.add('error'); feedback.textContent = code === 'GIAM100K' ? 'This code requires an order of at least 1,000,000 VND.' : 'This code is invalid, already used, or expired.'; } updateTotals(); });
form.addEventListener('submit', async event => { event.preventDefault(); if (cartIssue || !cart.length || !form.reportValidity()) return; const button = form.querySelector('.submit'), notice = document.getElementById('checkout-notice'); button.disabled = true; button.textContent = 'Creating your order...'; const values = Object.fromEntries(new FormData(form)); try { const response = await fetch('api/place_order.php', { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({items:cart, customer:values, coupon:appliedCoupon}) }); const result = await response.json(); if (!result.ok) throw new Error(result.message); localStorage.removeItem(cartKey); window.location.href = `payment.php?order=${encodeURIComponent(result.orderId)}`; } catch (error) { notice.textContent = error.message || 'Unable to create your order. Please try again.'; notice.classList.add('show'); button.disabled = false; button.innerHTML = 'Place Order <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>'; } });
</script>
</body>
</html>
