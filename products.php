<?php
session_start();
require_once 'config/db.php';
require_once __DIR__ . '/lib/product_sizes.php';
require_once __DIR__ . '/lib/product_pricing.php';

$stud = strtoupper(trim((string)($_GET['stud'] ?? '')));
$brand = strtolower(trim((string)($_GET['brand'] ?? '')));
$type = (string)($_GET['type'] ?? 'footwear');
$typeTitles = ['footwear'=>'All football boots','jersey'=>'Football jerseys','socks'=>'Football socks','accessory'=>'Accessories','gear'=>'Football jerseys, socks & accessories'];
if (!isset($typeTitles[$type])) $type = 'footwear';
$validStuds = ['FG' => 'Firm-ground boots', 'TF' => 'Turf boots', 'IC' => 'Futsal shoes', 'AG' => 'Turf boots AG'];
if (!isset($validStuds[$stud])) $stud = '';
if ($type !== 'footwear') $stud = '';

$where = []; $params = [];
if ($type === 'gear') $where[] = "p.product_type IN ('jersey','socks','bag','accessory')";
elseif ($type === 'accessory') $where[] = "p.product_type IN ('bag','accessory')";
else { $where[] = 'p.product_type = ?'; $params[] = $type; }
if ($stud !== '') { $where[] = 'p.stud_type = ?'; $params[] = $stud; }
if ($brand !== '') { $where[] = 'LOWER(c.slug) = ?'; $params[] = $brand; }
$sql = 'SELECT p.*, c.name AS brand_name FROM products p LEFT JOIN categories c ON c.id = p.category_id';
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY p.id DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $products = $stmt->fetchAll();

$pageTitle = $stud ? $validStuds[$stud] : $typeTitles[$type];
if ($brand && $products) $pageTitle = ($type === 'footwear' ? 'Boots' : $typeTitles[$type]) . ' ' . $products[0]['brand_name'];
function productImage(array $product): string { $cover = trim((string)($product['cover_image'] ?? '')); if ($cover !== '') return $cover; return trim(explode(',', (string)($product['image'] ?? 'assets/images/Logo.png'))[0]) ?: 'assets/images/Logo.png'; }

// Load the full catalogue so comparison selections survive brand/stud filters.
$comparisonRows = $pdo->query('SELECT p.*,c.name brand_name FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.id DESC')->fetchAll();
$comparisonVariants = [];
foreach ($pdo->query('SELECT v.product_id,v.size,v.stock,v.selling_price FROM product_variants v JOIN products p ON p.id=v.product_id AND p.stud_type=v.stud_type WHERE v.is_active=1 ORDER BY v.size')->fetchAll() as $variant) {
    $comparisonVariants[(int)$variant['product_id']][] = $variant;
}
$comparisonProducts = array_map(static function ($product) use ($comparisonVariants) {
    $variants = $comparisonVariants[(int)$product['id']] ?? [];
    return [
        'id'=>(int)$product['id'],'name'=>$product['name'],'brand'=>$product['brand_name']??'Other',
        'price'=>productCataloguePricing($product, $variants)['price'],'image'=>productImage($product),'category'=>$product['stud_type'],
        'description'=>$product['description']??'',
        'sizes'=>sortProductSizes(array_values(array_map(static fn($v)=>(string)$v['size'],array_filter($variants,static fn($v)=>(int)$v['stock']>0))))
    ];
}, $comparisonRows);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=htmlspecialchars($pageTitle)?> | FUCSPORTS</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"><style>
:root{--ink:#111827;--muted:#64748b;--line:#e2e8f0;--dark:#111827;--cyan:#00bcd4}*{box-sizing:border-box}body{margin:0;background:#f8fafc;color:var(--ink);font-family:Outfit,system-ui,sans-serif}.top{background:var(--dark);color:#fff}.bar{max-width:1200px;margin:auto;min-height:70px;padding:0 20px;display:flex;align-items:center;justify-content:space-between;gap:24px}.logo{display:flex;align-items:center;gap:10px;font-weight:800;color:#fff;text-decoration:none;letter-spacing:.04em}.logo img{width:44px;height:44px;object-fit:contain;border-radius:11px;background:#000;box-shadow:0 3px 10px #0008}.logo span{color:var(--cyan)}.back{color:#dbeafe;text-decoration:none;font-weight:700}.hero{padding:54px 20px 28px;text-align:center;background:#fff;border-bottom:1px solid var(--line)}.crumb{color:var(--muted);font-size:.9rem}.crumb a{color:#0369a1;text-decoration:none}.hero h1{font-size:clamp(2rem,5vw,3rem);margin:12px 0 8px}.hero p{margin:0;color:var(--muted)}.filters{max-width:1200px;margin:24px auto;padding:0 20px;display:flex;flex-wrap:wrap;justify-content:center;gap:10px}.chip{border:1px solid #cbd5e1;background:#fff;color:#334155;border-radius:999px;padding:10px 15px;font-weight:700;text-decoration:none}.chip:hover,.chip.active{background:#111827;color:#fff;border-color:#111827}.grid{max-width:1200px;margin:0 auto 60px;padding:0 20px;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px}.card{display:block;color:inherit;text-decoration:none;border:1px solid var(--line);border-radius:14px;overflow:hidden;background:#fff;transition:transform .18s,box-shadow .18s;position:relative}.card:hover{transform:translateY(-3px);box-shadow:0 10px 25px #0f172a15}.image{width:100%;aspect-ratio:1/1;object-fit:contain;padding:12px;background:#fff}.body{padding:16px}.brand{font-size:.78rem;color:#0284c7;font-weight:800;text-transform:uppercase}.name{margin:7px 0 12px;font-size:1rem;min-height:48px}.price{font-size:1.12rem;font-weight:800;color:#047857}.old{margin-left:6px;color:#94a3b8;text-decoration:line-through;font-size:.85rem}.empty{grid-column:1/-1;text-align:center;padding:60px 20px;color:var(--muted)}@media(max-width:900px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.bar{min-height:60px;padding:0 16px}.logo img{width:38px;height:38px}.grid{grid-template-columns:1fr;padding:0 16px}.filters{justify-content:flex-start;padding:0 16px}.hero{padding:38px 16px 22px}}
</style><link rel="stylesheet" href="css/compare.css?v=1"><script src="js/validation.js?v=20261130" defer></script></head><body><header class="top"><div class="bar"><a class="logo" href="index.php"><img src="assets/images/Logo.png" alt="">FUC<span>SPORTS</span></a><a class="back" href="index.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Home</a></div></header><main><section class="hero"><div class="crumb"><a href="index.php">Home</a> / Products</div><h1><?=htmlspecialchars($pageTitle)?></h1><p><?=count($products)?> matching products</p></section><?php if($type === 'footwear'): ?><nav class="filters" aria-label="Filter products"><a class="chip <?=(!$stud && !$brand)?'active':''?>" href="products.php">All</a><a class="chip <?=$stud==='FG'?'active':''?>" href="products.php?stud=FG">Firm ground (FG)</a><a class="chip <?=$stud==='TF'?'active':''?>" href="products.php?stud=TF">Artificial turf (TF)</a><a class="chip <?=$stud==='IC'?'active':''?>" href="products.php?stud=IC">Futsal (IC)</a><a class="chip <?=$brand==='nike'?'active':''?>" href="products.php?brand=nike">Nike</a><a class="chip <?=$brand==='adidas'?'active':''?>" href="products.php?brand=adidas">Adidas</a><a class="chip <?=$brand==='puma'?'active':''?>" href="products.php?brand=puma">Puma</a><a class="chip <?=$brand==='mizuno'?'active':''?>" href="products.php?brand=mizuno">Mizuno</a></nav><?php else: ?>
<nav class="filters" aria-label="Filter products">
<?php foreach(['gear'=>'All','jersey'=>'Football jerseys','socks'=>'Socks','accessory'=>'Accessories'] as $filterType=>$filterLabel): ?>
<a class="chip <?=$type===$filterType?'active':''?>" href="products.php?type=<?=$filterType?>" <?=$type===$filterType?'aria-current="page"':''?>><?=htmlspecialchars($filterLabel)?></a>
<?php endforeach ?>
</nav><?php endif ?><section class="grid"><?php foreach($products as $product): $pricing=productCataloguePricing($product,$comparisonVariants[(int)$product['id']]??[]); $price=$pricing['price']; $old=$pricing['oldPrice']; ?>
<div class="card">
  <a href="index.php?product=<?=(int)$product['id']?>#products-section"><img class="image" src="<?=htmlspecialchars(productImage($product))?>" alt="<?=htmlspecialchars($product['name'])?>"></a>
  <div class="body">
    <div class="brand"><?=htmlspecialchars($product['brand_name']??'FUCSPORTS')?></div>
    <h2 class="name"><?=htmlspecialchars($product['name'])?></h2>
    <div class="price"><?=number_format($price,0,'.',',')?> ₫<?php if($old>$price):?><span class="old"><?=number_format($old,0,'.',',')?> ₫</span><?php endif?></div>
  </div>
  <button class="compare-star compare-star-card" type="button" data-compare-id="<?=$product['id']?>" aria-label="Select product to compare" aria-pressed="false" title="Select product to compare" onclick="toggleCompare(<?=$product['id']?>)"><i class="far fa-star" aria-hidden="true"></i></button>
</div>
<?php endforeach; if(!$products):?><div class="empty"><i class="fa-solid fa-shoe-prints" style="font-size:2rem"></i><p>No products in this category yet.</p></div><?php endif;?>
</section>


<script>window.DB_PRODUCTS = <?=json_encode($comparisonProducts, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?>;</script>
<script src="js/compare.js?v=3"></script>
</main></body></html>
