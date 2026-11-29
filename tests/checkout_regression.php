<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/checkout_order.php';
require_once __DIR__ . '/../lib/password_reset.php';
require_once __DIR__ . '/../lib/payment_state.php';
set_error_handler(static function ($severity,$message,$file,$line) { throw new ErrorException($message,0,$severity,$file,$line); });
$checks=0;
function check(bool $condition,string $message): void { global $checks; if (!$condition) throw new RuntimeException($message); $checks++; }
function rejects(callable $action,string $message): void {
    try { $action(); } catch (RuntimeException $e) {
        if ($e instanceof PDOException) throw $e;
        check(true,$message); return;
    }
    throw new RuntimeException($message);
}
function liveSnapshot(PDO $pdo): array {
    return [
        $pdo->query('SELECT COUNT(*),COALESCE(SUM(stock),0) FROM product_variants')->fetch(PDO::FETCH_NUM),
        $pdo->query('SELECT COUNT(*),COALESCE(MAX(id),0) FROM orders')->fetch(PDO::FETCH_NUM),
        $pdo->query('SELECT COUNT(*),COALESCE(SUM(CRC32(password)),0) FROM users')->fetch(PDO::FETCH_NUM),
        $pdo->query('SELECT COUNT(*),COALESCE(MAX(id),0) FROM password_resets')->fetch(PDO::FETCH_NUM),
    ];
}
$before=liveSnapshot($pdo);
$tables=['users','products','product_variants','orders','order_items','order_status_history','user_vouchers','password_resets'];
try {
    // Connection-local temporary tables shadow production names; no live records are changed.
    $definitions=[];
    foreach ($tables as $table) {
        $ddl=$pdo->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_NUM)[1];
        $ddl=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl);
        $ddl=preg_replace('/^\\s*CONSTRAINT.*\\R/m','',$ddl);
        $definitions[]=preg_replace('/,\\s*\\)/',"\n)",$ddl);
    }
    foreach ($definitions as $ddl) $pdo->exec($ddl);
    $password=password_hash('Original123!',PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users(id,fullname,email,phone,password,role) VALUES(1,'Account owner','qa@example.invalid','0900000000',?,'customer')")->execute([$password]);
    $pdo->exec("INSERT INTO products(id,category_id,name,price,old_price,image,stud_type) VALUES(1,1,'QA shoe',550000,NULL,'assets/images/Logo.png','TF'),(2,1,'QA discount',570000,600000,'assets/images/Logo.png','TF')");
    $pdo->exec("INSERT INTO product_variants(id,product_id,size,stud_type,sku,selling_price,stock,is_active) VALUES(1,1,'39','TF','QA-39',650000,9,1),(2,1,'40','TF','QA-40',700000,10,0),(3,2,'41','TF','QA-41',600000,10,1),(4,1,'M','TF','QA-M',650000,9,1)");
    $data=['items'=>[['id'=>1,'size'=>'39','qty'=>6],['id'=>1,'size'=>'39','qty'=>6]],'customer'=>['fullname'=>'Different recipient','email'=>'receiver@example.invalid','phone'=>'0912345678','delivery'=>'ship','address'=>'10 Test','district'=>'Test district','city'=>'Test city','payment'=>'Banking'],'coupon'=>''];
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'Duplicate lines must not oversell');
    check((int)$pdo->query('SELECT stock FROM product_variants WHERE id=1')->fetchColumn()===9,'Rejected order must preserve stock');
    check((int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn()===0,'Rejected order must not persist');
    $data['items']=[['id'=>1,'size'=>'39','qty'=>2,'price'=>1],['id'=>1,'size'=>'39','qty'=>3,'price'=>1]];
    $result=placeStoreOrder($pdo,1,$data);
    check($result['total']===3250000,'Server must use variant price, not client or product price');
    check((int)$pdo->query('SELECT stock FROM product_variants WHERE id=1')->fetchColumn()===4,'Merged order deducts stock once');
    $line=$pdo->query('SELECT quantity,unit_price FROM order_items')->fetch();
    check((int)$line['quantity']===5 && (int)$line['unit_price']===650000,'Duplicate items must become a single order line');
    check((int)$pdo->query('SELECT COUNT(*) FROM order_items')->fetchColumn()===1,'One line per variant');
    $order=$pdo->query('SELECT * FROM orders')->fetch();
    check($order['recipient_name']==='Different recipient' && $order['recipient_email']==='receiver@example.invalid' && $order['recipient_phone']==='0912345678','Persist all receiver fields');
    check($pdo->query('SELECT fullname FROM users WHERE id=1')->fetchColumn()==='Account owner','Checkout must not overwrite account owner');
    check($order['shipping_address']==='10 Test, Test district, Test city','Persist shipping address');
    $data['items']=[['id'=>1,'size'=>'40','qty'=>1]];
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'Inactive sizes must not be purchasable');
    $data['items']=[['id'=>1,'size'=>'39','qty'=>1.5]];
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'Fractional quantity must be rejected');
    $data['items']=[['id'=>1,'size'=>'39','qty'=>-1]];
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'Negative quantity must be rejected');
    $data['items']=[['id'=>1,'size'=>'M','qty'=>6],['id'=>1,'size'=>'m','qty'=>6]];
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'Equivalent size spellings must not oversell');
    $data['items']=[['id'=>2,'size'=>'41','qty'=>1]];
    $data['customer']['delivery']='pickup';
    $data['customer']['payment']='COD';
    $result=placeStoreOrder($pdo,1,$data);
    check($result['total']===570000,'Existing product discount must apply consistently to variant price');
    check($pdo->query('SELECT shipping_address FROM orders ORDER BY id DESC LIMIT 1')->fetchColumn()==='Store pickup at FUCSPORTS','Pickup needs no shipping address');
    $pdo->exec("INSERT INTO user_vouchers(user_id,code,discount_type,discount_value) VALUES(1,'WELCOME10','percent',10)");
    $data['coupon']='WELCOME10';
    $result=placeStoreOrder($pdo,1,$data);
    check($result['total']===513000,'Voucher applies after the product discount');
    $stockBefore=$pdo->query('SELECT stock FROM product_variants WHERE id=3')->fetchColumn();
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'A voucher must not be reused');
    check($pdo->query('SELECT stock FROM product_variants WHERE id=3')->fetchColumn()===$stockBefore,'Invalid voucher must not deduct stock');
    $data['coupon']='INVALID'; $data['items']=[['id'=>1,'size'=>'39','qty'=>1]];
    rejects(fn()=>placeStoreOrder($pdo,1,$data),'Invalid coupon rejects the whole order');
    check((int)$pdo->query('SELECT stock FROM product_variants WHERE id=1')->fetchColumn()===4,'Rollback leaves stock unchanged');
    $pricing=productVariantPricing(['price'=>570000,'old_price'=>600000],['selling_price'=>700000]);
    check($pricing===['price'=>665000,'oldPrice'=>700000],'Discount applies to each size base price');
    check(productCataloguePricing(['price'=>550000,'old_price'=>null],[['selling_price'=>650000,'stock'=>0],['selling_price'=>700000,'stock'=>1]])['price']===700000,'Catalogue price uses available sizes');

    $base=['status'=>'pending','payment_method'=>'Banking','payment_status'=>'unpaid','total_amount'=>500000];
    check(orderPaymentView($base)['needsPayment'],'Unpaid banking order shows payment instructions');
    check(!orderPaymentView(array_merge($base,['payment_status'=>'paid']))['needsPayment'],'Paid order must not show QR');
    check(!orderPaymentView(array_merge($base,['status'=>'cancelled']))['needsPayment'],'Cancelled order must not show QR');
    check(!orderPaymentView(array_merge($base,['payment_method'=>'COD','payment_status'=>'deposit_paid']))['needsPayment'],'Confirmed deposit must not show QR');
    check(orderPaymentView(array_merge($base,['payment_method'=>'COD','payment_status'=>'deposit_unpaid','total_amount'=>50000]))['amount']===50000,'Deposit cannot exceed the total');
    check(!orderPaymentView(array_merge($base,['status'=>'shipped']))['needsPayment'],'Already shipped order must not request another transfer');

    $sentToken='';
    $mailer=static function($email,$name,$token) use (&$sentToken) { $sentToken=$token; return true; };
    check(requestPasswordReset($pdo,1,$mailer),'Reset request creates an expiring link');
    check($pdo->query('SELECT password FROM users WHERE id=1')->fetchColumn()===$password,'Reset request must preserve current password');
    check(strlen($sentToken)===64,'Reset token has sufficient entropy');
    check(!requestPasswordReset($pdo,1,$mailer),'Repeated requests are throttled');
    completePasswordReset($pdo,$sentToken,'NewPassword123!');
    check(password_verify('NewPassword123!',$pdo->query('SELECT password FROM users WHERE id=1')->fetchColumn()),'Only completing the link changes the password');
    rejects(fn()=>completePasswordReset($pdo,$sentToken,'AnotherPassword123!'),'A reset link may only be used once');
    $expired='expired-token';
    $pdo->prepare("INSERT INTO password_resets(user_id,token_hash,expires_at) VALUES(1,?,DATE_SUB(NOW(),INTERVAL 1 MINUTE))")->execute([hash('sha256',$expired)]);
    rejects(fn()=>completePasswordReset($pdo,$expired,'AnotherPassword123!'),'Expired reset link must fail');
    $pdo->exec('UPDATE password_resets SET created_at=DATE_SUB(NOW(),INTERVAL 2 MINUTE)');
    $hashBefore=$pdo->query('SELECT password FROM users WHERE id=1')->fetchColumn();
    check(!requestPasswordReset($pdo,1,static fn()=>false),'Mail failure must not create a usable request');
    check($pdo->query('SELECT password FROM users WHERE id=1')->fetchColumn()===$hashBefore,'Mail failure must preserve password');
    $pdo->exec('UPDATE users SET is_banned=1 WHERE id=1');
    check(!requestPasswordReset($pdo,1,$mailer),'Banned account cannot request reset');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach (array_reverse($tables) as $table) $pdo->exec("DROP TEMPORARY TABLE IF EXISTS $table");
}
check(liveSnapshot($pdo)===$before,'Live inventory, orders and accounts must remain unchanged');
echo "PASS: $checks checkout, pricing, recipient, payment and password reset checks. No email sent; live data unchanged.\n";
