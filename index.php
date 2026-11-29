<?php 
session_start(); 

// Nếu tài khoản Admin đang đăng nhập truy cập trang chủ, tự động chuyển thẳng sang Admin Dashboard
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: admin_dashboard.php');
    exit;
}

require_once 'config/db.php';
require_once __DIR__ . '/lib/product_sizes.php';
require_once __DIR__ . '/lib/product_pricing.php';

// Helper lấy danh sách ảnh
function getAllImages($imgString) {
    if (empty($imgString)) return ['assets/images/Logo.png'];
    $parts = explode(',', $imgString);
    $res = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if (empty($p)) continue;

        // Giữ nguyên ảnh từ URL ngoài; với ảnh nội bộ, chỉ dùng tệp đang tồn tại.
        // Nhờ vậy products cũ có đường dẫn ảnh bị mất sẽ không tạo biểu tượng ảnh lỗi.
        $isRemoteImage = preg_match('#^(https?:)?//#i', $p) || str_starts_with($p, 'data:');
        if ($isRemoteImage || is_file(__DIR__ . '/' . ltrim($p, '/'))) {
            $res[] = $p;
        }
    }
    return !empty($res) ? $res : ['assets/images/Logo.png'];
}

// Lấy toàn bộ products thực tế từ Database
$dbProducts = [];
$variantsByProduct = [];
if (isset($pdo)) {
    try {
        $stmtP = $pdo->query("SELECT p.*, c.name as brand_name 
                              FROM products p 
                              LEFT JOIN categories c ON p.category_id = c.id 
                              ORDER BY p.id DESC");
        $dbProducts = $stmtP->fetchAll(PDO::FETCH_ASSOC);

        // Khi hệ thống kho biến thể đã được khởi tạo, chỉ lấy size in stock từ bảng này.
        $variantStmt = $pdo->query("SELECT v.product_id,v.size,v.stock,v.selling_price FROM product_variants v JOIN products p ON p.id=v.product_id AND p.stud_type=v.stud_type WHERE v.is_active=1 ORDER BY v.size");
        foreach ($variantStmt->fetchAll(PDO::FETCH_ASSOC) as $variant) {
            $variantsByProduct[(int)$variant['product_id']][] = $variant;
        }
    } catch (PDOException $e) {}
}

$formattedProducts = [];
foreach ($dbProducts as $p) {
    $images = getAllImages($p['image']);
    $coverImage = trim($p['cover_image'] ?? '');
    $coverIsUsable = $coverImage !== '' && (
        preg_match('#^(https?:)?//#i', $coverImage)
        || str_starts_with($coverImage, 'data:')
        || is_file(__DIR__ . '/' . ltrim($coverImage, '/'))
    );
    $mainImg = $coverIsUsable ? $coverImage : $images[0];
    $productVariants = $variantsByProduct[(int)$p['id']] ?? [];
    $displayPricing = productCataloguePricing($p, $productVariants);
    $stk = $productVariants ? array_sum(array_map(fn($v) => (int)$v['stock'], $productVariants)) : intval($p['stock'] ?? 0);
    
    $rawSizes = !empty($p['sizes']) ? $p['sizes'] : '';
    $sizesArray = $productVariants
        ? array_values(array_map(fn($v) => $v['size'], array_filter($productVariants, fn($v) => (int)$v['stock'] > 0)))
        : array_values(array_filter(array_map('trim', explode(',', $rawSizes))));

    $formattedProducts[] = [
        'id' => intval($p['id']),
        'name' => $p['name'],
        'brand' => $p['brand_name'] ?? 'Other',
        'productType' => $p['product_type'] ?? 'footwear',
        'category' => $p['stud_type'],
        'price' => $displayPricing['price'],
        'oldPrice' => $displayPricing['oldPrice'],
        'image' => $mainImg,
        'images' => $images,
        'badge' => trim($p['badge'] ?? ''),
        'stock' => $stk,
        'variants' => array_map(fn($v) => [
            'size' => (string)$v['size'],
            'stock' => (int)$v['stock'],
            ...productVariantPricing($p, $v),
        ], $productVariants),
        'description' => $p['description'] ?? '',
        'sizes' => sortProductSizes($sizesArray)
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <script>
        if (window.location.protocol === 'file:') {
            window.location.href = 'http://localhost/Efootball/index.php';
        }
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="EFootball Store - Authentic Nike, Adidas, Puma, and Mizuno football boots. FG, AG, IC, and TF footwear, free advice, nationwide delivery, and 7-day returns.">
    <meta name="keywords"
        content="football boots, futsal shoes, Nike Mercurial, Adidas Predator, FG AG IC TF, artificial turf">
    <title>EFootball Store | Authentic Football Boots – FG · AG · IC · TF</title>

    <!-- Preconnect & Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&family=Teko:wght@500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link rel="stylesheet" href="css/main.css?v=15">
    <link rel="stylesheet" href="css/compare.css?v=1">
<script src="js/validation.js?v=20261130" defer></script></head>

<body>

    <!-- ===================== PARTICLE CANVAS BG ===================== -->
    <canvas id="particle-canvas"></canvas>

    <!-- ===================== TOP ANNOUNCEMENT BAR ===================== -->
    <div class="top-bar" id="top-bar">
        <div class="top-bar-inner marquee-wrap">
            <div class="marquee-track">
                <span><i class="fas fa-shield-halved"></i> 100% Authentic Boots – 10× Money-Back Guarantee</span>
                <span><i class="fas fa-truck-fast"></i> Express delivery in Ho Chi Minh City and Hanoi</span>
                <span><i class="fas fa-rotate-left"></i> Free returns within 7 days</span>
                <span><i class="fas fa-headset"></i> Hotline: 0988.123.456 – 24/7 Advice</span>
                <span><i class="fas fa-tag"></i> Daily Flash Sale — Up to 40% Off</span>
                <span><i class="fas fa-shield-halved"></i> 100% Authentic Boots – 10× Money-Back Guarantee</span>
                <span><i class="fas fa-truck-fast"></i> Express delivery in Ho Chi Minh City and Hanoi</span>
                <span><i class="fas fa-rotate-left"></i> Free returns within 7 days</span>
                <span><i class="fas fa-headset"></i> Hotline: 0988.123.456 – 24/7 Advice</span>
                <span><i class="fas fa-tag"></i> Daily Flash Sale — Up to 40% Off</span>
            </div>
        </div>
        <button class="top-bar-close" id="close-topbar" aria-label="Close"><i class="fas fa-times"></i></button>
    </div>

    <!-- ===================== HEADER ===================== -->
    <header class="main-header" id="main-header">
        <!-- TIER 1: MAIN TOP HEADER -->
        <div class="header-top-bar">
            <div class="container">
                <div class="header-wrapper">

                    <!-- Logo -->
                    <a href="index.php" class="brand-logo" id="logo">
                        <div class="logo-icon-wrap">
                            <img src="assets/images/Logo.png" alt="Logo FUCSPORTS" class="site-logo-img">
                        </div>
                        <div class="logo-text">
                            <span class="logo-name">FUC<span class="logo-accent">SPORTS</span></span>
                        </div>
                    </a>

                    <!-- Thanh tìm kiếm products -->
                    <div class="header-search-wrap" id="search-wrap">
                        <div class="header-search">
                            <input type="text" id="search-input" placeholder="What are you looking for?" autocomplete="off" aria-label="Search products" oninput="filterHeaderSearch(this.value)">
                            <button class="search-btn" id="search-submit-btn" aria-label="Search"><i class="fas fa-search"></i></button>
                            <div class="search-results-dropdown" id="search-results-dropdown" role="listbox" aria-label="Product suggestions" aria-live="polite"></div>
                        </div>
                    </div>

                    <!-- Actions Right -->
                    <div class="header-actions">
                        <!-- Account Dropdown Menu -->
                        <div class="account-dropdown-wrapper">
                            <button class="action-btn account-action-btn" id="account-dropdown-toggle" aria-label="Account" aria-expanded="false">
                                <i class="fas fa-user-circle" style="<?= isset($_SESSION['user_id']) ? 'color: #00f0ff;' : '' ?>"></i>
                            </button>
                            <div class="account-dropdown-menu" id="account-dropdown-menu">
                                <?php if (isset($_SESSION['user_id'])): ?>
                                    <div style="padding: 12px 14px; border-bottom: 1px solid rgba(255,255,255,0.15); font-size: 0.85rem;">
                                        <div style="font-weight: 700; color: #00f0ff; font-size: 0.95rem;"><?= htmlspecialchars($_SESSION['fullname']) ?></div>
                                        <div style="font-size: 0.75rem; color: #a1a1aa; text-transform: uppercase; margin-top: 3px; font-weight: 600;">
                                            <i class="fas fa-shield"></i> Role: <?= htmlspecialchars($_SESSION['role']) ?>
                                        </div>
                                    </div>
                                    <?php if ($_SESSION['role'] === 'admin'): ?>
                                        <a href="admin_dashboard.php" class="account-menu-item"><i class="fas fa-user-shield" style="color:#00f0ff"></i> <span>Dashboard Admin</span></a>
                                        <a href="inventory_manager.php" class="account-menu-item"><i class="fas fa-warehouse" style="color:#00f0ff"></i> <span>Inventory Management</span></a>
                                        <a href="order_manager.php" class="account-menu-item"><i class="fas fa-money-check-dollar" style="color:#00f0ff"></i> <span>Confirm payment</span></a>
                                    <?php else: ?>
                                        <a href="customer_dashboard.php" class="account-menu-item"><i class="fas fa-user" style="color:#00f0ff"></i> <span>My Account</span></a>
                                        <?php if (in_array('inventory.manage', $_SESSION['permissions'] ?? [], true)): ?>
                                            <a href="inventory_manager.php" class="account-menu-item"><i class="fas fa-warehouse" style="color:#00f0ff"></i> <span>Inventory Management</span></a>
                                            <a href="order_manager.php" class="account-menu-item"><i class="fas fa-money-check-dollar" style="color:#00f0ff"></i> <span>Confirm payment</span></a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <a href="logout.php" class="account-menu-item" style="color: #ff4d4d;"><i class="fas fa-sign-out-alt"></i> <span>Sign out</span></a>
                                <?php else: ?>
                                    <a href="login.php" class="account-menu-item">
                                        <i class="fas fa-sign-in-alt"></i> <span>Sign in</span>
                                    </a>
                                    <a href="register.php" class="account-menu-item">
                                        <i class="fas fa-user-plus"></i> <span>Create account</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (isset($_SESSION['user_id'])): ?>
                            <!-- Các thao tác cá nhân chỉ hiển thị sau khi đăng nhập. -->
                            <button class="action-btn cart-action-btn" id="cart-btn" onclick="openCartDrawer()" aria-label="Cart">
                                <i class="fas fa-bag-shopping"></i>
                                <span class="badge-count" id="cart-badge-count">0</span>
                            </button>
                        <?php endif; ?>

                        <!-- Mobile Toggle -->
                        <button class="mobile-toggle" id="mobile-toggle" aria-label="Menu">
                            <span></span><span></span><span></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- TIER 2: HORIZONTAL NAVIGATION BAR -->
        <nav class="main-nav-bar" id="main-nav">
            <div class="container">
                <ul class="nav-menu">
                    <li><a href="index.php" class="nav-link active" id="nav-home">HOME</a></li>
                    <li class="nav-dropdown">
                        <a href="products.php" class="nav-link">FOOTBALL BOOTS <i class="fas fa-chevron-down nav-arrow"></i></a>
                        <div class="dropdown-vertical">
                            <a href="products.php" class="dropdown-v-item">ALL PRODUCTS</a>
                            <a href="products.php?stud=FG" class="dropdown-v-item">FIRM-GROUND BOOTS</a>
                            <a href="products.php?stud=TF" class="dropdown-v-item">ARTIFICIAL-TURF BOOTS</a>
                            <a href="products.php?stud=IC" class="dropdown-v-item">FUTSAL SHOES</a>
                        </div>
                    </li>
                    <li class="nav-dropdown">
                        <a href="products.php" class="nav-link">BRANDS <i class="fas fa-chevron-down nav-arrow"></i></a>
                        <div class="dropdown-vertical">
                            <a href="products.php?brand=nike" class="dropdown-v-item">NIKE <i class="fas fa-caret-right"></i></a>
                            <a href="products.php?brand=adidas" class="dropdown-v-item">ADIDAS <i class="fas fa-caret-right"></i></a>
                            <a href="products.php?brand=puma" class="dropdown-v-item">PUMA <i class="fas fa-caret-right"></i></a>
                            <a href="products.php?brand=mizuno" class="dropdown-v-item">MIZUNO <i class="fas fa-caret-right"></i></a>
                        </div>
                    </li>
                    <li class="nav-dropdown">
                        <a href="products.php?type=gear" class="nav-link">GEAR &amp; ACCESSORIES <i class="fas fa-chevron-down nav-arrow"></i></a>
                        <div class="dropdown-vertical" aria-label="Gear and accessories">
                            <a href="products.php?type=jersey" class="dropdown-v-item">FOOTBALL APPAREL</a>
                            <a href="products.php?type=socks" class="dropdown-v-item">SOCKS</a>
                            <a href="products.php?type=accessory" class="dropdown-v-item">ACCESSORIES</a>
                        </div>
                    </li>
                    <li><a href="forum.php" class="nav-link"><i class="fas fa-comments"></i> COMMUNITY FORUM</a></li>
                    <li><a href="#footer" class="nav-link">CONTACT</a></li>
                </ul>
            </div>
        </nav>

        <!-- Mobile Nav Overlay -->
        <div class="mobile-nav-overlay" id="mobile-nav">
            <ul class="mobile-nav-menu">
                <li><a href="index.php"><i class="fas fa-home"></i> HOME</a></li>
                <li><a href="products.php"><i class="fas fa-shoe-prints"></i> ALL PRODUCTS</a></li>
                <li><a href="products.php?type=jersey"><i class="fas fa-shirt" aria-hidden="true"></i> FOOTBALL APPAREL</a></li>
                <li><a href="products.php?type=socks"><i class="fas fa-socks" aria-hidden="true"></i> SOCKS</a></li>
                <li><a href="products.php?type=accessory"><i class="fas fa-bag-shopping" aria-hidden="true"></i> ACCESSORIES</a></li>
                <li><a href="#why-us"><i class="fas fa-users"></i> CUSTOMERS</a></li>
                <li><a href="#footer"><i class="fas fa-envelope"></i> CONTACT</a></li>
                <li class="mobile-auth-divider"></li>
                <li><a href="auth.php?tab=login"><i class="fas fa-sign-in-alt"></i> Sign In</a></li>
                <li><a href="auth.php?tab=register"><i class="fas fa-user-plus"></i> Create Account</a></li>
            </ul>
        </div>
    </header>

    <!-- ===================== HERO SECTION ===================== -->
    <section class="hero-section" id="hero">
        <div class="hero-bg-orbs">
            <div class="orb orb-1"></div>
            <div class="orb orb-2"></div>
            <div class="orb orb-3"></div>
        </div>
        <div class="container">
            <div class="hero-grid">
                <!-- Hero Visual -->
                <div class="hero-visual" data-aos="fade-up">
                    <div class="hero-brand-logos">
                        <div class="brand-logo-item">
                            <img src="assets/images/Nike_logo.png" alt="Logo Nike" class="hero-brand-img" id="hero-nike-img">
                        </div>
                        <div class="brand-logo-divider"></div>
                        <div class="brand-logo-item">
                            <img src="assets/images/Adidas_logo.png" alt="Logo Adidas" class="hero-brand-img" id="hero-adidas-img">
                        </div>
                        <div class="brand-logo-divider"></div>
                        <div class="brand-logo-item">
                            <img src="assets/images/Puma_logo.png" alt="Logo Puma" class="hero-brand-img" id="hero-puma-img">
                        </div>
                        <div class="brand-logo-divider"></div>
                        <div class="brand-logo-item">
                            <img src="assets/images/Mizuno_logo.png?v=2" alt="Logo Mizuno" class="hero-brand-img" id="hero-mizuno-img">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Scroll Indicator -->
        <div class="scroll-indicator">
            <div class="scroll-line"></div>
            <span>Scroll down</span>
        </div>
    </section>

    <!-- ===================== TRUST BADGES ===================== -->
    <section class="trust-section">
        <div class="container">
            <div class="trust-grid">
                <div class="trust-item">
                    <div class="trust-icon"><i class="fas fa-shield-halved"></i></div>
                    <div class="trust-info">
                        <strong>100% Authentic</strong>
                        <span>10× money-back guarantee</span>
                    </div>
                </div>
                <div class="trust-item">
                    <div class="trust-icon"><i class="fas fa-truck-fast"></i></div>
                    <div class="trust-info">
                        <strong>Express Delivery</strong>
                        <span>2 hours locally, 1–3 days nationwide</span>
                    </div>
                </div>
                <div class="trust-item">
                    <div class="trust-icon"><i class="fas fa-rotate-left"></i></div>
                    <div class="trust-info">
                        <strong>7-Day Returns</strong>
                        <span>Free, no questions asked</span>
                    </div>
                </div>
                <div class="trust-item">
                    <div class="trust-icon"><i class="fas fa-headset"></i></div>
                    <div class="trust-info">
                        <strong>24/7 Advice</strong>
                        <span>Online football boot specialists</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================== BRANDS SECTION ===================== -->
    <section class="section-block" id="brands-section">
        <div class="container">
            <div class="section-header">
                <div class="section-tag">Partners</div>
                <h2 class="section-title">World-Class <span class="gradient-text">Brands</span></h2>
                <p class="section-sub">We only carry authentic products from trusted global brands.</p>
            </div>
            <div class="brands-grid" id="brands-grid">
                <div class="brand-card active" data-brand="All" onclick="filterByBrand(this)" tabindex="0">
                    <div class="brand-logo-wrap"><i class="fas fa-layer-group"></i></div>
                    <div class="brand-info">
                        <strong>All</strong>
                        <span>100+ boot styles</span>
                    </div>
                    <div class="brand-check"><i class="fas fa-check"></i></div>
                </div>
                <div class="brand-card" data-brand="Nike" onclick="filterByBrand(this)" tabindex="0">
                    <div class="brand-logo-wrap"><img src="assets/images/Nike_logo.png" alt="Nike" class="brand-card-img"></div>
                    <div class="brand-check"><i class="fas fa-check"></i></div>
                </div>
                <div class="brand-card" data-brand="Adidas" onclick="filterByBrand(this)" tabindex="0">
                    <div class="brand-logo-wrap"><img src="assets/images/Adidas_logo.png" alt="Adidas" class="brand-card-img"></div>
                    <div class="brand-check"><i class="fas fa-check"></i></div>
                </div>
                <div class="brand-card" data-brand="Puma" onclick="filterByBrand(this)" tabindex="0">
                    <div class="brand-logo-wrap"><img src="assets/images/Puma_logo.png" alt="Puma" class="brand-card-img"></div>
                    <div class="brand-check"><i class="fas fa-check"></i></div>
                </div>
                <div class="brand-card" data-brand="Mizuno" onclick="filterByBrand(this)" tabindex="0">
                    <div class="brand-logo-wrap"><img src="assets/images/Mizuno_logo.png?v=2" alt="Mizuno" class="brand-card-img"></div>
                    <div class="brand-check"><i class="fas fa-check"></i></div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================== MAIN PRODUCTS CATALOG ===================== -->
    <section class="section-block products-section" id="products-section">
        <div class="container">
            <div class="section-header">
                <div class="section-tag"><i class="fas fa-shoe-prints"></i> COLLECTION</div>
                <h2 class="section-title">Authentic <span class="gradient-text">Football Boots</span></h2>
                <p class="section-sub">Every product is quality checked and guaranteed 100% authentic.</p>
            </div>

            <!-- FILTERS PANEL -->
            <div class="filters-panel">
                <!-- Stud Types Filter -->
                <div class="filter-group">
                    <div class="filter-group-label"><i class="fas fa-layer-group"></i> Stud type:</div>
                    <div class="filter-chips" id="stud-filter">
                        <button class="chip active" data-category="All">All</button>
                        <button class="chip" data-category="TF">TF (Artificial Turf)</button>
                        <button class="chip" data-category="FG">FG (Firm Ground)</button>
                        <button class="chip" data-category="IC">IC (Indoor Futsal)</button>
                    </div>
                </div>

                <!-- Sort By Filter -->
                <div class="filter-group">
                    <div class="filter-group-label"><i class="fas fa-arrow-down-short-wide"></i> Sort by:</div>
                    <div class="filter-chips" id="sort-filter">
                        <button class="chip active" data-sort="default">Default</button>
                        <button class="chip" data-sort="price-asc">Price: Low to High <i class="fas fa-arrow-up"></i></button>
                        <button class="chip" data-sort="price-desc">Price: High to Low <i class="fas fa-arrow-down"></i></button>
                    </div>
                </div>

                <!-- Filter Results Count & Reset -->
                <div class="filter-results-info">
                    <span id="filter-count">Showing <strong><?= count($formattedProducts) ?></strong> products</span>
                    <button class="reset-filters-btn" onclick="resetFilters()">
                        <i class="fas fa-rotate-left"></i> Reset filters
                    </button>
                </div>
            </div>

            <!-- PRODUCT GRID -->
            <div class="product-grid" id="product-grid">
                <!-- Products tải trực tiếp từ Database qua JS -->
            </div>
        </div>
    </section>



    <!-- ===================== SOLE TYPE EDUCATION ===================== -->
    <section class="section-block sole-guide-section" id="sole-guide">
        <div class="container">
            <div class="section-header">
                <div class="section-tag">Guide</div>
                <h2 class="section-title">Choose the Right <span class="gradient-text">Stud Type</span></h2>
                <p class="section-sub">The wrong stud type can cause injury. Check before you buy!</p>
            </div>
            <div class="sole-guide-grid">
                <div class="sole-card" data-type="FG">
                    <div class="sole-header">
                        <span class="sole-type-badge fg-big">FG</span>
                        <div class="sole-risk good"><i class="fas fa-check-circle"></i> High Safety</div>
                    </div>
                    <h3>Firm Ground</h3>
                    <p class="sole-desc">Designed for <strong>firm or slightly damp natural grass pitches</strong>. Moulded studs
                        are typically made of nylon or firm rubber.</p>
                    <div class="sole-suits">
                        <strong>Best for:</strong> Natural grass and professional training pitches
                    </div>
                    <div class="sole-avoid">
                        <strong>Avoid:</strong> Artificial turf and indoor courts
                    </div>
                </div>

                <div class="sole-card" data-type="IC">
                    <div class="sole-header">
                        <span class="sole-type-badge ic-big">IC</span>
                        <div class="sole-risk neutral"><i class="fas fa-circle-dot"></i> Specialist</div>
                    </div>
                    <h3>Indoor Court</h3>
                    <p class="sole-desc">Designed for <strong>indoor courts and wood or tile futsal floors</strong>. Non-marking flat
                        rubber sole.</p>
                    <div class="sole-suits">
                        <strong>Best for:</strong> Futsal, indoor courts, and parquet
                    </div>
                    <div class="sole-avoid">
                        <strong>Avoid:</strong> Outdoor and natural grass pitches
                    </div>
                </div>
                <div class="sole-card" data-type="TF">
                    <div class="sole-header">
                        <span class="sole-type-badge tf-big">TF</span>
                        <div class="sole-risk ok"><i class="fas fa-star"></i> Most Popular</div>
                    </div>
                    <h3>Turf / Astro Turf</h3>
                    <p class="sole-desc">Best suited to <strong>standard artificial turf</strong> in Vietnam. Multiple
                        small studs distribute pressure.</p>
                    <div class="sole-suits">
                        <strong>Best for:</strong> Standard artificial turf (5-, 7-, or 11-a-side)
                    </div>
                    <div class="sole-avoid">
                        <strong>Avoid:</strong> Firm ground, hard surfaces
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================== FOOTER ===================== -->
    <footer class="footer" id="footer">
        <div class="container">
            <div class="footer-grid">
                <!-- Col 1: Brand -->
                <div class="footer-col footer-brand-col">
                    <a href="index.php" class="brand-logo footer-logo">
                        <div class="logo-icon-wrap">
                            <img src="assets/images/Logo.png" alt="Logo FUCSPORTS" class="site-logo-img">
                        </div>
                        <div class="logo-text">
                            <span class="logo-name">FUC<span class="logo-accent">SPORTS</span></span>
                            <span class="logo-tagline">Football E-commerce Project</span>
                        </div>
                    </a>
                    <p>A football store for exploring products, choosing sizes,
                        ordering, and tracking purchases online.</p>
                    <div class="payment-methods">
                        <div class="payment-tag">VietQR</div>
                        <div class="payment-tag">COD</div>
                    </div>
                </div>

                <!-- Col 2: Products -->
                <div class="footer-col">
                    <h4>Product Categories</h4>
                    <ul class="footer-links">
                        <li><a href="products.php?stud=FG"><span class="stud-tag fg" style="font-size:0.65rem">FG</span> Firm-Ground
                                Boots</a></li>
                        <li><a href="products.php?stud=AG"><span class="stud-tag ag" style="font-size:0.65rem">AG</span> Artificial-Turf Boots</a></li>
                        <li><a href="products.php?stud=IC"><span class="stud-tag ic" style="font-size:0.65rem">IC</span> Futsal shoes /
                                Indoor</a></li>
                        <li><a href="products.php?stud=TF"><span class="stud-tag tf" style="font-size:0.65rem">TF</span> Turf
                                Boots</a></li>
                        <li><a href="products.php?brand=nike"><i class="fab fa-nike"></i> Nike Football</a></li>
                        <li><a href="products.php?brand=adidas"><i class="fas fa-cubes"></i> Adidas Football</a></li>
                        <li><a href="products.php?brand=puma"><i class="fas fa-paw"></i> Puma Football</a></li>
                        <li><a href="products.php?brand=mizuno"><i class="fas fa-globe"></i> Mizuno Football</a></li>
                    </ul>
                </div>

                <!-- Col 3: Support -->
                <div class="footer-col">
                    <h4>Customer Support</h4>
                    <ul class="footer-links">
                        <li><a href="#sole-guide"><i class="fas fa-ruler-combined"></i> Stud Type Guide</a>
                        </li>
                        <li><a href="products.php"><i class="fas fa-filter"></i> Filter by Stud Type</a></li>
                        <li><a href="login.php"><i class="fas fa-user"></i> Sign In / Create Account</a></li>
                        <li><a href="customer_dashboard.php"><i class="fas fa-truck"></i> Track Your Order</a></li>
                        <li><a href="checkout.php"><i class="fas fa-credit-card"></i> COD &amp; VietQR Payments</a></li>
                        <li><a href="forum.php"><i class="fas fa-comments"></i> Community Forum</a></li>
                    </ul>
                </div>

            </div>

            <!-- Footer Bottom -->
            <div class="footer-bottom">
                <p>© 2026 <strong>EFootball Store</strong>. Football boots e-commerce platform.</p>
            </div>
        </div>
    </footer>

    <?php if (isset($_SESSION['user_id'])): ?>
    <!-- ===================== CART DRAWER ===================== -->
    <div class="drawer-overlay" id="cart-overlay" onclick="closeCartDrawer()"></div>
    <aside class="cart-drawer" id="cart-drawer" aria-label="Cart">
        <div class="drawer-header">
            <h3><i class="fas fa-bag-shopping" style="color:var(--accent-neon)"></i> Cart</h3>
            <div class="drawer-header-right">
                <span class="cart-item-count" id="cart-item-count">0 products</span>
                <button class="drawer-close" onclick="closeCartDrawer()"><i class="fas fa-xmark"></i></button>
            </div>
        </div>
        <div class="cart-items-list" id="cart-items-list"></div>
        <div class="drawer-footer">
            <div class="cart-total-row">
                <span>Subtotal:</span>
                <span class="cart-total-price" id="cart-total-price">0 VND</span>
            </div>
            <div class="shipping-note"><i class="fas fa-truck-fast"></i> Free shipping on orders over 1,000,000₫</div>
            <button class="checkout-btn" onclick="goToCheckout()">
                <i class="fas fa-credit-card"></i> Proceed to Checkout
            </button>
            <button class="continue-shopping-btn" onclick="closeCartDrawer()">
                Continue Shopping
            </button>
        </div>
    </aside>
    <?php endif; ?>

    <!-- ===================== QUICK VIEW MODAL ===================== -->
    <div class="modal-overlay" id="quickview-modal">
        <div class="modal-card" id="modal-card">
            <button class="modal-close" type="button" aria-label="Close product details" onclick="closeQuickView()"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            <div class="modal-grid">
                <div class="modal-img-section">
                    <div class="modal-img-wrap">
                        <img src="" id="modal-img" alt="Football boots">
                    </div>
                    <div class="modal-gallery-thumbs" id="modal-gallery-thumbs" aria-label="Product images"></div>
                    <div class="modal-img-badge" id="modal-stud-badge">TF</div>
                    <section class="review-feed modal-review-feed" id="review-feed" aria-labelledby="modal-review-title">
                        <div class="feed-header">
                            <h3 id="modal-review-title"><i class="fas fa-star"></i> Product Reviews</h3>
                        </div>
                        <div class="reviews-list" id="reviews-list">
                            <div class="empty-reviews" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                                <i class="fas fa-comments-slash" style="font-size: 2.2rem; margin-bottom: 10px; opacity: 0.4;"></i>
                                <p style="font-size: 0.9rem; margin: 0;">No reviews yet. Be the first to share your experience!</p>
                            </div>
                        </div>
                        <?php if (isset($_SESSION['user_id'])): ?>
                        <div class="write-review-card modal-write-review">
                            <h4><i class="fas fa-pen-to-square"></i> Write a Review</h4>
                            <div class="star-picker" id="star-picker">
                                <i class="far fa-star" data-star="1" onclick="setReviewStar(1)"></i>
                                <i class="far fa-star" data-star="2" onclick="setReviewStar(2)"></i>
                                <i class="far fa-star" data-star="3" onclick="setReviewStar(3)"></i>
                                <i class="far fa-star" data-star="4" onclick="setReviewStar(4)"></i>
                                <i class="far fa-star" data-star="5" onclick="setReviewStar(5)"></i>
                            </div>
                            <textarea id="review-text" placeholder="Share your experience with this product..." class="review-textarea" rows="3"></textarea>
                            <button class="submit-review-btn" onclick="submitReview()"><i class="fas fa-paper-plane"></i> Submit Review</button>
                        </div>
                        <?php endif; ?>
                    </section>
                </div>
                <div class="modal-info-section">
                    <div class="modal-brand-row">
                        <span class="modal-brand" id="modal-brand">BRAND</span>
                        <button class="compare-star compare-star-detail" id="modal-compare-star" type="button" aria-pressed="false" aria-label="Select product to compare" title="Select product to compare"><i class="far fa-star" aria-hidden="true"></i><span>Compare</span></button>
                        <button class="compare-view" type="button" onclick="openProductComparison()" hidden>View comparison</button>
                    </div>
                    <h2 class="modal-title" id="modal-title">Product Name</h2>
                    <div class="modal-price-row">
                        <span class="modal-price" id="modal-price">0 VND</span>
                        <span class="modal-old-price" id="modal-old-price">0 VND</span>
                        <span class="modal-discount-pct" id="modal-discount-pct">-0%</span>
                    </div>
                    <p class="modal-desc" id="modal-desc">Description...</p>

                    <!-- Size Selector -->
                    <div class="modal-size-section">
                        <div class="size-label-row">
                            <span>Select your size (EU):</span>
                            <button class="size-guide-trigger" type="button" onclick="openSizeGuide()"><i class="fas fa-ruler-horizontal" aria-hidden="true"></i> Size guide</button>
                        </div>
                        <div class="sizes-grid" id="modal-sizes-grid"></div>
                        <div id="modal-size-status-hint" style="font-size: 0.82rem; color: var(--accent-cyan); margin-top: 6px; font-weight: 600;"></div>
                    </div>

                    <!-- Quantity -->
                    <div class="modal-qty-section">
                        <span>Quantity:</span>
                        <div class="qty-control-row">
                            <button class="qty-btn" type="button" aria-label="Decrease quantity" onclick="changeModalQty(-1)">−</button>
                            <span class="qty-val" id="modal-qty-val" aria-live="polite">1</span>
                            <button class="qty-btn" type="button" aria-label="Increase quantity" onclick="changeModalQty(1)">+</button>
                        </div>
                    </div>

                    <div class="modal-action-btns">
                        <?php if (isset($_SESSION['user_id'])): ?>
                        <button class="btn-glow" style="flex:1; justify-content:center"
                            onclick="addModalProductToCart()">
                            <i class="fas fa-bag-shopping"></i> Add to Cart
                        </button>
                        <?php else: ?>
                        <a class="btn-glow" style="flex:1; justify-content:center" href="login.php">
                            <i class="fas fa-right-to-bracket"></i> Sign In to Buy
                        </a>
                        <?php endif; ?>
                    </div>
                    <section class="modal-recommendations" id="modal-recommendations" aria-labelledby="recommendations-title" hidden>
                        <h3 id="recommendations-title">You may also like</h3>
                        <p>Discover more products you might like.</p>
                        <div class="modal-recommendations-grid" id="modal-recommendations-grid"></div>
                    </section>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay size-guide-modal" id="size-guide-modal" role="dialog" aria-modal="true" aria-label="Men's football boot size guide">
        <div class="size-guide-card">
            <button class="modal-close" type="button" aria-label="Close size guide" onclick="closeSizeGuide()"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            <h2>MEN'S FOOTBALL BOOT SIZE GUIDE</h2>
            <div class="size-guide-image-scroll"><img src="assets/images/football-boot-size-guide.png" alt="Men's football boot size guide for Nike, Adidas, Puma and Mizuno"></div>
        </div>
    </div>

    <!-- ===================== TOAST CONTAINER ===================== -->
    <div id="toast-container" aria-live="polite"></div>

    <!-- ===================== BACK TO TOP ===================== -->
    <button class="back-to-top" id="back-to-top" onclick="scrollToTop()" aria-label="Back to top">
        <i class="fas fa-chevron-up"></i>
    </button>

    <script>
        window.DB_PRODUCTS = <?= json_encode($formattedProducts, JSON_UNESCAPED_UNICODE) ?>;
        window.IS_GUEST = <?= isset($_SESSION['user_id']) ? 'false' : 'true' ?>;
        window.CART_STORAGE_KEY = <?= isset($_SESSION['user_id']) ? json_encode('efootball_cart_user_' . (int)$_SESSION['user_id']) : json_encode('efootball_cart_guest') ?>;
    </script>
    <script src="js/main.js?v=20261130-en"></script>
    <script src="js/compare.js?v=3"></script>


</body>

</html>
