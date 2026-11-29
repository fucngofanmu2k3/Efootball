<?php
// Read-only UI fixture: no database connection and no inventory writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../lib/product_pricing.php';
$_SESSION=['inventory_csrf'=>'preview-token'];
$_GET=[]; $_POST=[];
$message=''; $error='';
$categories=[['id'=>1,'name'=>'Nike']];
$suppliers=[['id'=>1,'name'=>'Sports supplier','phone'=>'','email'=>'','address'=>'']];
$products=[['id'=>1,'name'=>'Home jersey','category_id'=>1,'product_type'=>'jersey','price'=>250000,'old_price'=>null,'badge'=>'','description'=>'','brand'=>'Nike']];
$variants=[['id'=>1,'product_id'=>1,'product_name'=>'Home jersey','product_type'=>'jersey','brand'=>'Nike','size'=>'L','stud_type'=>'NONE','sku'=>'AO-HOME-L','stock'=>5,'cost_price'=>150000,'selling_price'=>250000],['id'=>2,'product_id'=>1,'product_name'=>'Home jersey','product_type'=>'jersey','brand'=>'Nike','size'=>'M','stud_type'=>'NONE','sku'=>'AO-HOME-M','stock'=>2,'cost_price'=>140000,'selling_price'=>250000]];
$stats=['products'=>1,'stock'=>7,'low'=>1]; $movements=[];
foreach ($variants as &$variant) { $variant['price']=250000; $variant['old_price']=null; }
unset($variant);
$view=$argv[1]??'receive';
ob_start(); require __DIR__.'/../lib/inventory_view.php'; $html=ob_get_clean();
if (($argv[2]??'')==='preview') { echo str_replace('<head>','<head><base href="http://localhost/Efootball/">',$html); exit; }
$doc=new DOMDocument(); libxml_use_internal_errors(true); $doc->loadHTML('<?xml encoding="UTF-8">'.$html); $xpath=new DOMXPath($doc);
foreach($xpath->query('//form') as $form) {
 if(!$xpath->query('.//input[@name="csrf"]',$form)->length) throw new Exception('Missing CSRF token');
}
if($view==='receive') {
 if($xpath->query('//form')->length!==1) throw new Exception('Quick receive must show a single form');
 foreach(['variant-id','receive-qty','supplier-id','receipt-dialog'] as $id) if(!$doc->getElementById($id)) throw new Exception('Missing '.$id);
}
if ($xpath->query('//input[@name="cost_price" or @name="unit_cost"]')->length) throw new Exception('Cost input must not appear in the simplified workflow');
echo $view.": render OK; forms protected\n";

