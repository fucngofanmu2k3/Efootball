<?php
session_start();
require_once 'config/db.php';
require_once __DIR__ . '/lib/supplier_brand.php';
require_once __DIR__ . '/lib/product_sizes.php';
require_once __DIR__ . '/lib/product_images.php';
require_once __DIR__ . '/lib/product_pricing.php';

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$managerId = (int)$_SESSION['user_id'];
$views = ['receive','catalog','suppliers','history'];
$view = in_array($_GET['view'] ?? '', $views, true) ? $_GET['view'] : 'receive';
if (empty($_SESSION['inventory_csrf'])) $_SESSION['inventory_csrf'] = bin2hex(random_bytes(32));
$nextUrl = 'inventory_manager.php?view=' . $view;
$message = $_SESSION['inventory_flash'] ?? '';
unset($_SESSION['inventory_flash']);
$error = '';

// Schema migration: safe to run repeatedly on existing installations.
$pdo->exec("CREATE TABLE IF NOT EXISTS user_permissions (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,permission_key VARCHAR(100) NOT NULL,granted_by INT DEFAULT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY unique_user_permission(user_id,permission_key),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(granted_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS suppliers (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150) NOT NULL,phone VARCHAR(30) NULL,email VARCHAR(100) NULL,address TEXT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS product_variants (id INT AUTO_INCREMENT PRIMARY KEY,product_id INT NOT NULL,size VARCHAR(50) NOT NULL,stud_type ENUM('TF','FG','AG','IC','NONE') NOT NULL,sku VARCHAR(100) NOT NULL UNIQUE,cost_price DECIMAL(12,0) NOT NULL DEFAULT 0,selling_price DECIMAL(12,0) NOT NULL,stock INT NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY unique_product_size_stud(product_id,size,stud_type),FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
try { $pdo->exec("ALTER TABLE product_variants ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1"); } catch (PDOException $ignored) {}
try { $pdo->exec("ALTER TABLE product_variants MODIFY COLUMN size VARCHAR(50) NOT NULL"); } catch (PDOException $ignored) {}
try { $pdo->exec("ALTER TABLE product_variants MODIFY COLUMN stud_type ENUM('TF','FG','AG','IC','NONE') NOT NULL"); } catch (PDOException $ignored) {}
try { $pdo->exec("ALTER TABLE products ADD COLUMN cover_image VARCHAR(255) NULL AFTER image"); } catch (PDOException $ignored) {}
try { $pdo->exec("ALTER TABLE products ADD COLUMN product_type ENUM('footwear','jersey','socks','bag','accessory') NOT NULL DEFAULT 'footwear' AFTER category_id"); } catch (PDOException $ignored) {}
try { $pdo->exec("ALTER TABLE products MODIFY COLUMN stud_type ENUM('TF','FG','AG','IC','NONE') NOT NULL DEFAULT 'TF'"); } catch (PDOException $ignored) {}
$pdo->exec("CREATE TABLE IF NOT EXISTS purchase_orders (id INT AUTO_INCREMENT PRIMARY KEY,supplier_id INT NOT NULL,reference_no VARCHAR(50) NOT NULL UNIQUE,total_cost DECIMAL(12,0) NOT NULL DEFAULT 0,created_by INT NOT NULL,received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(supplier_id) REFERENCES suppliers(id),FOREIGN KEY(created_by) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS purchase_order_items (id INT AUTO_INCREMENT PRIMARY KEY,purchase_order_id INT NOT NULL,variant_id INT NOT NULL,quantity INT NOT NULL,unit_cost DECIMAL(12,0) NOT NULL,FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,FOREIGN KEY(variant_id) REFERENCES product_variants(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS inventory_movements (id INT AUTO_INCREMENT PRIMARY KEY,variant_id INT NOT NULL,movement_type ENUM('purchase','sale','adjustment') NOT NULL,quantity_change INT NOT NULL,reference_type VARCHAR(50) NULL,reference_id INT NULL,note VARCHAR(255) NULL,created_by INT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$isAdmin = ($_SESSION['role'] ?? '') === 'admin';
$permissionStmt = $pdo->prepare("SELECT 1 FROM user_permissions WHERE user_id = ? AND permission_key = 'inventory.manage'");
$permissionStmt->execute([(int)$_SESSION['user_id']]);
$canManageInventory = $isAdmin || (bool)$permissionStmt->fetchColumn();
if (!$canManageInventory) { http_response_code(403); exit('You do not have permission to manage inventory.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if (!hash_equals($_SESSION['inventory_csrf'], (string)($_POST['csrf'] ?? ''))) throw new Exception('Your session has expired. Please reload the page and try again.');
        if ($action === 'add_supplier') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new Exception('Enter the supplier name.');
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO suppliers(name) VALUES(?)');
            $stmt->execute([$name]);
            $supplierId=(int)$pdo->lastInsertId();
            ensureSupplierBrand($pdo, $name, $supplierId);
            $pdo->commit();
            $message='Supplier and brand added. You can now receive stock.';
            $nextUrl='inventory_manager.php?supplier='.$supplierId;
        } elseif ($action === 'add_product') {
            $category=(int)($_POST['category_id']??0); $name=trim($_POST['name']??''); $price=(int)($_POST['selling_price']??0); $type=$_POST['product_type']??'footwear'; $stud=$_POST['stud_type']??'TF'; $size=trim($_POST['size']??''); $sku=strtoupper(trim($_POST['sku']??''));
            if ($sku === '') $sku='SP-'.strtoupper(bin2hex(random_bytes(5)));
            $types=['footwear','jersey','socks','bag','accessory'];
            if ($type !== 'footwear') $stud='NONE';
            if (!$category || !$name || !$size || !$sku || $price<=0 || !in_array($type,$types,true) || !in_array($stud,['TF','FG','AG','IC','NONE'],true)) throw new Exception('Check the product and variant information.');
            $paths=uploadProductImages($_FILES['product_images']??null,__DIR__.'/assets/images');
            $imagePath=$paths ? implode(',',$paths) : 'assets/images/Logo.png';
            $coverIndex=(int)($_POST['cover_image_index']??0);
            $coverImage=$paths[$coverIndex]??($paths ? reset($paths) : $imagePath);
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO products(category_id,product_type,name,price,image,cover_image,stud_type,sizes,description,badge,stock) VALUES(?,?,?,?,?,?,?,?,?,?,0)');
            $stmt->execute([$category,$type,$name,$price,$imagePath,$coverImage,$stud,$size,trim($_POST['description']??''),trim($_POST['badge']??'')]);
            $productId=(int)$pdo->lastInsertId();
            $stmt=$pdo->prepare('INSERT INTO product_variants(product_id,size,stud_type,sku,cost_price,selling_price,stock) VALUES(?,?,?,?,?,?,0)');
            $stmt->execute([$productId,$size,$stud,$sku,0,$price]);
            $newVariant=(int)$pdo->lastInsertId();
            $pdo->commit(); $message='Product created. Select a supplier and enter the quantity received below.';
            $nextUrl='inventory_manager.php?variant='.$newVariant;
        } elseif ($action === 'add_variant') {
            $productId=(int)($_POST['product_id']??0); $size=trim($_POST['size']??''); $stud=$_POST['stud_type']??'TF'; $sku=strtoupper(trim($_POST['sku']??'')); $selling=(int)($_POST['selling_price']??0);
            if ($sku === '') $sku='SP-'.strtoupper(bin2hex(random_bytes(5)));
            if (!$productId || !$size || !$sku || $selling<=0 || !in_array($stud,['TF','FG','AG','IC','NONE'],true)) throw new Exception('Select a product, variant, SKU, and selling price.');
            $exists=$pdo->prepare('SELECT id,product_type FROM products WHERE id=?'); $exists->execute([$productId]); $existingProduct=$exists->fetch(); if (!$existingProduct) throw new Exception('Product not found.');
            if ($existingProduct['product_type'] !== 'footwear') $stud='NONE';
            $stmt=$pdo->prepare('INSERT INTO product_variants(product_id,size,stud_type,sku,cost_price,selling_price,stock) VALUES(?,?,?,?,?,?,0)');
            $stmt->execute([$productId,$size,$stud,$sku,0,$selling]);
            $newVariant=(int)$pdo->lastInsertId();
            $sizesStmt=$pdo->prepare('SELECT DISTINCT size FROM product_variants WHERE product_id=?'); $sizesStmt->execute([$productId]);
            $pdo->prepare('UPDATE products SET sizes=? WHERE id=?')->execute([implode(',',sortProductSizes($sizesStmt->fetchAll(PDO::FETCH_COLUMN))),$productId]);
            $message='Size / variant added: '.$size.'. You can now receive stock.';
            $nextUrl='inventory_manager.php?variant='.$newVariant;
        } elseif ($action === 'delete_product') {
            $productId=(int)($_POST['product_id']??0);
            if (!$productId) throw new Exception('Product to delete was not found.');
            $history=$pdo->prepare('SELECT 1 FROM inventory_movements m JOIN product_variants v ON v.id=m.variant_id WHERE v.product_id=? LIMIT 1');
            $history->execute([$productId]);
            if ($history->fetchColumn()) throw new Exception('Products with inventory history cannot be deleted. Stop selling their sizes to preserve the history.');
            $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$productId]);
            $message='The product and all of its sizes have been deleted.';
        } elseif ($action === 'edit_product') {
            $productId=(int)($_POST['product_id']??0);
            $categoryId=(int)($_POST['category_id']??0);
            $name=trim($_POST['name']??'');
            $price=(int)($_POST['price']??0);
            $discountPercent=(int)($_POST['discount_percent']??0);
            $badge=trim($_POST['badge']??'');
            $description=trim($_POST['description']??'');
            if (!$productId || !$categoryId || !$name || $price<=0) throw new Exception('Enter a valid product name, brand, and display price.');
            if ($discountPercent < 0 || $discountPercent > 99) throw new Exception('The discount percentage must be between 0 and 99%.');
            $listedPrice=$price;
            $oldPrice=$discountPercent > 0 ? $price : null;
            $price=$discountPercent > 0 ? (int)round($price * (100 - $discountPercent) / 100) : $price;
            $category=$pdo->prepare('SELECT 1 FROM categories WHERE id=?');
            $category->execute([$categoryId]);
            if (!$category->fetchColumn()) throw new Exception('The selected brand does not exist.');
            $paths=uploadProductImages($_FILES['product_images']??null,__DIR__.'/assets/images');
            $pdo->beginTransaction();
            $currentProduct=$pdo->prepare('SELECT price,old_price FROM products WHERE id=? FOR UPDATE');
            $currentProduct->execute([$productId]);
            $currentPricing=$currentProduct->fetch();
            if (!$currentPricing) throw new Exception('Product not found.');
            $previousBase=(int)($currentPricing['old_price'] ?: $currentPricing['price']);
            if ($listedPrice !== $previousBase) {
                $pdo->prepare('UPDATE product_variants SET selling_price=? WHERE product_id=?')->execute([$listedPrice,$productId]);
            }
            if ($paths) {
                $coverIndex=(int)($_POST['cover_image_index']??0);
                $coverImage=$paths[$coverIndex]??reset($paths);
                $pdo->prepare('UPDATE products SET category_id=?, name=?, price=?, old_price=?, badge=?, description=?, image=?, cover_image=? WHERE id=?')->execute([$categoryId,$name,$price,$oldPrice?:null,$badge,$description,implode(',',$paths),$coverImage,$productId]);
                $message='Product details and images updated.';
            } else {
                $pdo->prepare('UPDATE products SET category_id=?, name=?, price=?, old_price=?, badge=?, description=? WHERE id=?')->execute([$categoryId,$name,$price,$oldPrice?:null,$badge,$description,$productId]);
                $message='Product details updated.';
            }
            $pdo->commit();
        } elseif ($action === 'delete_variant') {
            $variantId=(int)($_POST['variant_id']??0);
            if (!$variantId) throw new Exception('The size to delete was not found.');
            // Không xóa vật lý để bảo toàn phiếu nhập và lịch sử kho đã phát sinh.
            $pdo->prepare('UPDATE product_variants SET is_active=0 WHERE id=?')->execute([$variantId]);
            $message='This size is no longer for sale. Its inventory history has been retained.';
        } elseif ($action === 'edit_variant') {
            $variantId=(int)($_POST['variant_id']??0); $size=trim($_POST['size']??''); $sku=strtoupper(trim($_POST['sku']??'')); $selling=(int)($_POST['selling_price']??0);
            $productName=trim($_POST['product_name']??'');
            if (!preg_match('/^.{1,150}$/us',$productName)) throw new Exception('Product names must contain 1 to 150 characters.');
            if (!$variantId || !$size || !$sku || $selling<=0) throw new Exception('Enter the size, SKU, and selling price.');
            $pdo->beginTransaction();
            $variantProduct=$pdo->prepare('SELECT product_id FROM product_variants WHERE id=? AND is_active=1 FOR UPDATE');
            $variantProduct->execute([$variantId]);
            $productId=$variantProduct->fetchColumn();
            if (!$productId) throw new Exception('The size / variant to edit was not found.');
            $pdo->prepare('UPDATE product_variants SET size=?,sku=?,selling_price=? WHERE id=?')->execute([$size,$sku,$selling,$variantId]);
            $pdo->prepare('UPDATE products SET name=? WHERE id=?')->execute([$productName,$productId]);
            $pdo->commit();
            $message='Product name and size / variant details updated.';
        } elseif ($action === 'receive_stock') {
            $supplier=(int)($_POST['supplier_id']??0); $variant=(int)($_POST['variant_id']??0); $quantity=(int)($_POST['quantity']??0);
            if (!$supplier || !$variant || $quantity<=0) throw new Exception('Invalid receiving record information.');
            $pdo->beginTransaction();
            $check=$pdo->prepare('SELECT id,cost_price FROM product_variants WHERE id=? AND is_active=1 FOR UPDATE'); $check->execute([$variant]); $stockVariant=$check->fetch(); if (!$stockVariant) throw new Exception('The variant does not exist.');
            // Retain legacy cost data without asking the operator to enter a cost.
            $cost=(int)$stockVariant['cost_price'];
            $supplierCheck=$pdo->prepare('SELECT id FROM suppliers WHERE id=?'); $supplierCheck->execute([$supplier]);
            if (!$supplierCheck->fetchColumn()) throw new Exception('Supplier not found. Please select another supplier.');
            $ref='PN-'.date('YmdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
            $stmt=$pdo->prepare('INSERT INTO purchase_orders(supplier_id,reference_no,total_cost,created_by) VALUES(?,?,?,?)'); $stmt->execute([$supplier,$ref,$quantity*$cost,$managerId]); $po=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO purchase_order_items(purchase_order_id,variant_id,quantity,unit_cost) VALUES(?,?,?,?)')->execute([$po,$variant,$quantity,$cost]);
            $pdo->prepare('UPDATE product_variants SET stock=stock+? WHERE id=?')->execute([$quantity,$variant]);
            $pdo->prepare('INSERT INTO inventory_movements(variant_id,movement_type,quantity_change,reference_type,reference_id,note,created_by) VALUES(?,"purchase",?,"purchase_order",?,?,?)')->execute([$variant,$quantity,$po,'Receive stock '.$ref,$managerId]);
            $pdo->commit(); $message="Received $quantity items into stock ($ref).";
        }
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error=$e instanceof PDOException && $e->getCode()==='23000' ? 'This SKU already exists.' : $e->getMessage(); }
}

// Post/Redirect/Get: tải lại trang sau một thao tác thành công sẽ không gửi lại
// biểu mẫu, nên không thể cộng tồn kho hoặc tạo thêm phiếu nhập lần nữa.
if ($message !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['inventory_flash'] = $message;
    header('Location: '.$nextUrl, true, 303);
    exit;
}

if ($view === 'receive' || $view === 'suppliers') {
    $suppliers = $pdo->query('SELECT id,name FROM suppliers ORDER BY name')->fetchAll();
}

if ($view === 'receive' || $view === 'catalog') {
    $variants = $pdo->query('SELECT v.id,v.product_id,v.size,v.stud_type,v.sku,v.selling_price,v.stock,
                                    p.name product_name,p.product_type,p.price,p.old_price,c.name brand
                             FROM product_variants v
                             JOIN products p ON p.id=v.product_id
                             LEFT JOIN categories c ON c.id=p.category_id
                             WHERE v.is_active=1 ORDER BY p.name,v.stud_type,v.size')->fetchAll();
    usort($variants, static fn($a,$b) => strnatcasecmp($a['product_name'],$b['product_name']) ?: ($a['product_id'] <=> $b['product_id']) ?: strcmp($a['stud_type'],$b['stud_type']) ?: compareProductSizes($a['size'],$b['size']));
}

if ($view === 'catalog') {
    $categories = $pdo->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
    $products = $pdo->query('SELECT p.id,p.name,p.category_id,p.product_type,p.price,p.old_price,p.badge,p.description,c.name brand
                             FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.name')->fetchAll();
    $stats = $pdo->query('SELECT COUNT(DISTINCT product_id) products,COALESCE(SUM(stock),0) stock,SUM(stock BETWEEN 1 AND 2) low
                          FROM product_variants WHERE is_active=1')->fetch();
}

if ($view === 'history') {
    $movements = $pdo->query('SELECT m.created_at,m.movement_type,m.quantity_change,m.note,v.sku,p.name product_name
                              FROM inventory_movements m JOIN product_variants v ON v.id=m.variant_id
                              JOIN products p ON p.id=v.product_id ORDER BY m.id DESC LIMIT 10')->fetchAll();
}
?>
<?php require __DIR__ . '/lib/inventory_view.php'; ?>
