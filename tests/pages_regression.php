<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
require_once 'config/db.php';
set_error_handler(static function($severity,$message,$file,$line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message,0,$severity,$file,$line);
});
$checks=0;
function verifyPage(bool $ok,string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
function verifyEnglishPage(string $html,string $page): void {
    $document=new DOMDocument();
    libxml_use_internal_errors(true);
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
    libxml_clear_errors();
    $xpath=new DOMXPath($document);
    verifyPage($document->documentElement->getAttribute('lang')==='en',$page.' must declare English');
    $nodes=$xpath->query('//text()[not(ancestor::script) and not(ancestor::style)] | //@placeholder | //@title | //@aria-label | //@alt | //@onsubmit');
    foreach ($nodes as $node) {
        if (preg_match('/[ĂăÂâĐđÊêÔôƠơƯưẠ-ỹÀÁÃÈÉÌÍÒÓÕÙÚÝàáãèéìíòóõùúý]/u',$node->nodeValue)) {
            throw new RuntimeException($page.' contains untranslated interface text: '.$node->nodeValue);
        }
    }
    verifyPage(true,$page.' must contain English interface text only');
}
function verifyInlineScripts(string $html): void {
    preg_match_all('/<script\\b[^>]*>(.*?)<\\/script>/si',$html,$matches);
    foreach ($matches[1] as $script) {
        if (trim($script)==='') continue;
        $path=sys_get_temp_dir().'/efootball-js-'.bin2hex(random_bytes(8)).'.js';
        try {
            file_put_contents($path,$script);
            $process=proc_open(['node','--check',$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if (!is_resource($process)) throw new RuntimeException('Cannot check inline script');
            fclose($pipes[0]); $output=stream_get_contents($pipes[1]); fclose($pipes[1]);
            $error=stream_get_contents($pipes[2]); fclose($pipes[2]);
            if (proc_close($process)!==0) throw new RuntimeException('Inline script syntax failed: '.$error.$output);
        } finally { if (is_file($path)) unlink($path); }
    }
}
function renderFixturePage(string $page,array $get=[],array $post=[],string $role='customer'): string {
    global $pdo;
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    session_start();
    $_SESSION=$role==='guest'?[]:['user_id'=>1,'role'=>$role,'fullname'=>'QA customer','email'=>'qa@example.invalid','admin_csrf'=>'qa-admin-token','order_csrf'=>'qa-order-token'];
    session_write_close();
    $_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
    $_SERVER['SCRIPT_NAME']='/Efootball/'.$page;
    $_GET=$get; $_POST=$post;
    http_response_code(200);
    ob_start();
    try { include $page; $html=ob_get_contents(); verifyInlineScripts($html); verifyEnglishPage($html,$page); return $html; }
    finally { ob_end_clean(); if (session_status()===PHP_SESSION_ACTIVE) session_write_close(); }
}
$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$definitions=[];
foreach ($tables as $table) {
    $ddl=$pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $ddl=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl);
    $ddl=preg_replace('/^\\s*CONSTRAINT.*\\R/m','',$ddl);
    $definitions[]=preg_replace('/,\\s*\\)/',"\n)",$ddl);
}
session_save_path(sys_get_temp_dir());
session_id('efootball-qa-'.bin2hex(random_bytes(10)));
try {
    // Every table is connection-local, including those used by automatic expiry and admin actions.
    foreach ($definitions as $ddl) $pdo->exec($ddl);
    $pdo->exec("INSERT INTO users(id,fullname,email,phone,password,role) VALUES(1,'QA customer','qa@example.invalid','0900000000','unused','customer')");
    $pdo->exec("INSERT INTO categories(id,name,slug) VALUES(1,'QA brand','qa-brand')");
    $pdo->exec("INSERT INTO products(id,category_id,name,price,old_price,image,cover_image,stud_type) VALUES(1,1,'QA product',570000,600000,'assets/images/Logo.png','assets/images/Logo.png','TF')");
    $pdo->exec("INSERT INTO product_variants(id,product_id,size,stud_type,sku,selling_price,stock,is_active) VALUES(1,1,'39','TF','QA-39',600000,10,1),(2,1,'40','TF','QA-40',700000,10,1)");
    $pdo->exec("INSERT INTO user_permissions(user_id,permission_key) VALUES(1,'inventory.manage')");
    $pdo->exec("INSERT INTO orders(id,user_id,total_amount,payment_method,payment_status,status,shipping_address,recipient_name,recipient_email,recipient_phone) VALUES(1,1,570000,'Banking','paid','processing','Test','QA receiver','receiver@example.invalid','0912345678')");

    $html=renderFixturePage('index.php');
    verifyPage(str_contains($html,'"price":570000') && str_contains($html,'"price":665000'),'Storefront must expose effective prices per size');
    $html=renderFixturePage('products.php');
    verifyPage(str_contains($html,'570,000') && str_contains($html,'600,000'),'Catalogue must show the same price and discount');
    $html=renderFixturePage('checkout.php');
    verifyPage(str_contains($html,'"price":570000') && str_contains($html,'"price":665000'),'Checkout must reload prices from the database');
    $html=renderFixturePage('inventory_manager.php',['view'=>'catalog']);
    verifyPage(str_contains($html,'665,000'),'Inventory table must show effective selling price');
    verifyPage(str_contains($html,'data-discount="5"') && str_contains($html,'value="600000"'),'Product editor must preserve current list price and discount');
    $html=renderFixturePage('order_manager.php');
    verifyPage(str_contains($html,'QA receiver') && str_contains($html,'receiver@example.invalid') && str_contains($html,'0912345678'),'Manager must show the receiver, not the account owner');
    $html=renderFixturePage('payment.php',['order'=>'1']);
    verifyPage(str_contains($html,'Paid') && !str_contains($html,'<img class="qr"'),'Paid page must hide payment QR');
    $pdo->exec("UPDATE orders SET payment_method='COD',payment_status='deposit_paid' WHERE id=1");
    $html=renderFixturePage('payment.php',['order'=>'1']);
    verifyPage(str_contains($html,'COD deposit received') && str_contains($html,'470,000') && !str_contains($html,'<img class="qr"'),'Confirmed COD deposit must show the remaining amount without QR');
    $pdo->exec("UPDATE orders SET status='cancelled',payment_status='deposit_unpaid' WHERE id=1");
    $html=renderFixturePage('payment.php',['order'=>'1']);
    verifyPage(str_contains($html,'Order cancelled') && !str_contains($html,'<img class="qr"'),'Cancelled payment page must hide QR');
    $pdo->exec("UPDATE orders SET status='shipped',payment_method='COD',payment_status='deposit_paid' WHERE id=1");
    renderFixturePage('order_manager.php',[],['csrf'=>'qa-order-token','order_id'=>'1','action'=>'advance_status']);
    $state=$pdo->query('SELECT status,payment_status FROM orders WHERE id=1')->fetch();
    verifyPage($state['status']==='delivered' && $state['payment_status']==='paid','Delivered COD order must be marked fully paid');
    $html=renderFixturePage('payment.php',['order'=>'1']);
    verifyPage(str_contains($html,'Paid') && !str_contains($html,'<img class="qr"'),'Delivered COD order must not request another deposit');
    $pdo->exec("UPDATE orders SET status='pending',payment_method='Banking',payment_status='unpaid' WHERE id=1");
    renderFixturePage('order_manager.php',[],['csrf'=>'qa-order-token','order_id'=>'1','action'=>'advance_status']);
    verifyPage($pdo->query('SELECT status FROM orders WHERE id=1')->fetchColumn()==='pending','Unpaid banking order cannot advance');
    renderFixturePage('order_manager.php',[],['csrf'=>'qa-order-token','order_id'=>'1','action'=>'confirm_payment']);
    $state=$pdo->query('SELECT status,payment_status FROM orders WHERE id=1')->fetch();
    verifyPage($state['status']==='processing' && $state['payment_status']==='paid','Bank payment confirmation must advance the order');
    $html=renderFixturePage('forgot_password.php');
    verifyPage(str_contains($html,'Send reset link') && !str_contains($html,'temporary password'),'Forgot password must request a link');

    $post=['action'=>'add_customer','fullname'=>'QA added','email'=>'added@example.invalid','phone'=>'0900000001','password'=>'Test12345!'];
    foreach ([null,'wrong-token',['invalid-array']] as $token) {
        $attempt=$post; if ($token!==null) $attempt['csrf']=$token;
        $html=renderFixturePage('admin_dashboard.php',[],$attempt,'admin');
        verifyPage(http_response_code()===403,'Admin rejects missing, invalid and array CSRF tokens');
        verifyPage((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===1,'Rejected admin action must not mutate accounts');
    }
    $post['csrf']='qa-admin-token';
    $html=renderFixturePage('admin_dashboard.php',[],$post,'admin');
    verifyPage(http_response_code()===200 && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===2,'Valid admin token must allow the intended action');
    foreach (['receive','suppliers','history'] as $view) renderFixturePage('inventory_manager.php',['view'=>$view]);
    renderFixturePage('customer_dashboard.php');
    renderFixturePage('my_posts.php');
    $pdo->exec("INSERT INTO forum_topics(id,user_id,title,content,views) VALUES(1,1,'QA discussion','An English discussion about football boots.',0)");
    $pdo->exec("INSERT INTO forum_comments(topic_id,user_id,comment) VALUES(1,1,'An English comment.')");
    renderFixturePage('forum.php');
    renderFixturePage('forum.php',[],[],'guest');
    renderFixturePage('my_posts.php');
    renderFixturePage('reset_password.php',['token'=>'invalid-token']);
    renderFixturePage('login.php',[],[],'guest');
    renderFixturePage('register.php',[],[],'guest');
    $html=renderFixturePage('login.php',[],['_test'=>'empty-form'],'guest');
    verifyPage(str_contains($html,'Please enter both email and password.'),'Sign-in errors must be English');
    $html=renderFixturePage('register.php',[],['_test'=>'empty-form'],'guest');
    verifyPage(str_contains($html,'Please complete all required fields.'),'Registration errors must be English');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach (array_reverse($tables) as $table) $pdo->exec("DROP TEMPORARY TABLE IF EXISTS `$table`");
    if (session_status()!==PHP_SESSION_ACTIVE) session_start();
    $_SESSION=[]; session_destroy();
}
echo "PASS: $checks rendered page and admin action checks using isolated tables and a temporary session.\n";
