/* ==========================================================================
   EFOOTBALL STORE – APPLICATION LOGIC
   Handles Products, Filters, Dynamic Cart, QuickView, Reviews, Canvas
   ========================================================================== */

// Dữ liệu products chỉ lấy từ Manager/Database; không hiển thị products mẫu.
let PRODUCTS_DATA = (typeof window.DB_PRODUCTS !== 'undefined' && Array.isArray(window.DB_PRODUCTS))
    ? window.DB_PRODUCTS
    : [];

// PRODUCT REVIEWS
let currentProductReviews = [];



const IS_GUEST = window.IS_GUEST === true;
const CART_STORAGE_KEY = window.CART_STORAGE_KEY || 'efootball_cart_guest';

// APP STATE
let cart = loadStoredCart();

let activeBrand = 'All';
let activeCategory = 'All';
let currentSort = 'default';
let modalSelectedSize = 41;
let modalSelectedQty = 1;
let selectedModalProduct = null;
let reviewRatingStar = 5;
let cartAddLocked = false;

function requireLogin(message = 'Please sign in to use this feature.') {
    if (!IS_GUEST) return false;
    showToast(message, 'info');
    window.setTimeout(() => { window.location.href = 'login.php'; }, 650);
    return true;
}

function loadStoredCart() {
    try {
        const saved = JSON.parse(localStorage.getItem(CART_STORAGE_KEY));
        if (!Array.isArray(saved)) return [];

        const merged = new Map();
        saved.forEach(item => {
            const product = PRODUCTS_DATA.find(entry => item && String(entry.id) === String(item.id));
            if (!product) return;
            const maxStock = availableStock(product, item.size);
            if (maxStock < 1) return;
            const key = product.id + ':' + item.size;
            const previous = merged.get(key);
            merged.set(key, { id:product.id, name:product.name, image:product.image, category:product.category,
                size:String(item.size), price:priceForSize(product,item.size).price,
                qty:Math.min(maxStock, (previous?.qty || 0) + Math.max(1, Number.parseInt(item.qty,10) || 1)) });
        });
        return [...merged.values()];
    } catch (_) {
        return [];
    }
}

function cartItemMatches(item, productId, size) {
    return String(item.id) === String(productId) && String(item.size) === String(size);
}

function availableStock(product, size) {
    const variants = Array.isArray(product?.variants) ? product.variants : [];
    const variant = variants.find(entry => String(entry.size) === String(size));
    return Math.max(0, Number.parseInt(variant ? variant.stock : (Array.isArray(product?.variants) ? 0 : product?.stock), 10) || 0);
}

function priceForSize(product, size) {
    const variant = product.variants?.find(entry => String(entry.size) === String(size));
    return {price:Number(variant?.price ?? product.price), oldPrice:variant ? variant.oldPrice : product.oldPrice};
}

function updateModalPricing() {
    if (!selectedModalProduct) return;
    const pricing = priceForSize(selectedModalProduct, modalSelectedSize);
    const discounted = Number(pricing.oldPrice) > pricing.price;
    document.getElementById('modal-price').textContent = formatVND(pricing.price);
    const oldPrice = document.getElementById('modal-old-price');
    if (oldPrice) { oldPrice.textContent = discounted ? formatVND(pricing.oldPrice) : ''; oldPrice.style.display = discounted ? '' : 'none'; }
    const discount = document.getElementById('modal-discount-pct');
    if (discount) { discount.textContent = discounted ? '-' + Math.round((1 - pricing.price / pricing.oldPrice) * 100) + '%' : ''; discount.style.display = discounted ? '' : 'none'; }
}

// HELPER: FORMAT CURRENCY
function formatVND(amount) {
    if (amount === undefined || amount === null || isNaN(amount)) return '0₫';
    return Number(amount).toLocaleString('en-GB') + '₫';
}

// This is deliberately available on window so the header search keeps working
// even if another optional storefront widget fails during initialization.
function filterHeaderSearch(value) {
    const searchDropdown = document.getElementById('search-results-dropdown');
    const q = String(value || '').toLowerCase().trim();
    if (!searchDropdown) return;
    if (!q) {
        searchDropdown.classList.remove('active');
        searchDropdown.innerHTML = '';
        return;
    }

    const matches = PRODUCTS_DATA.filter(product =>
        String(product.name || '').toLowerCase().includes(q) ||
        String(product.brand || '').toLowerCase().includes(q) ||
        String(product.category || '').toLowerCase().includes(q)
    ).slice(0, 6);

    searchDropdown.innerHTML = matches.length
        ? matches.map(product => `
            <button type="button" class="search-result-item" role="option" onclick="openQuickView(${product.id})">
                <img src="${product.image}" class="search-result-img" alt="${product.name}">
                <span class="search-result-info"><span class="search-result-name">${product.name}</span><span class="search-result-price">${formatVND(product.price)}</span></span>
            </button>`).join('')
        : '<div class="search-empty">No matching products found.</div>';
    searchDropdown.classList.add('active');
}

// INITIALIZE APP
document.addEventListener('DOMContentLoaded', () => {
    // Keep checkout-critical controls available even if a nonessential visual
    // widget fails to initialize later on this page.
    updateCartUI();
    setupCartActions();

    initParticles();
    renderProducts();
    renderReviews();
    setupEventListeners();
    const requestedProduct = Number(new URLSearchParams(window.location.search).get('product'));
    if (PRODUCTS_DATA.some(product => product.id === requestedProduct)) openQuickView(requestedProduct);
});

// PARTICLE BACKGROUND CANVAS
function initParticles() {
    const canvas = document.getElementById('particle-canvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    let width = canvas.width = window.innerWidth;
    let height = canvas.height = window.innerHeight;

    window.addEventListener('resize', () => {
        width = canvas.width = window.innerWidth;
        height = canvas.height = window.innerHeight;
    });

    const particles = Array.from({ length: 40 }, () => ({
        x: Math.random() * width,
        y: Math.random() * height,
        r: Math.random() * 2 + 1,
        dx: (Math.random() - 0.5) * 0.5,
        dy: (Math.random() - 0.5) * 0.5,
        alpha: Math.random() * 0.5 + 0.2
    }));

    function draw() {
        ctx.clearRect(0, 0, width, height);
        particles.forEach(p => {
            p.x += p.dx;
            p.y += p.dy;

            if (p.x < 0) p.x = width;
            if (p.x > width) p.x = 0;
            if (p.y < 0) p.y = height;
            if (p.y > height) p.y = 0;

            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = `rgba(17, 24, 39, ${p.alpha * 0.35})`;
            ctx.fill();
        });
        requestAnimationFrame(draw);
    }
    draw();
}

// SETUP EVENT LISTENERS
function setupEventListeners() {
    // Topbar Close
    const closeTopbarBtn = document.getElementById('close-topbar');
    if (closeTopbarBtn) {
        closeTopbarBtn.addEventListener('click', () => {
            const topbar = document.getElementById('top-bar');
            if (topbar) topbar.style.display = 'none';
        });
    }

    // Header Sticky & Scroll to top
    window.addEventListener('scroll', () => {
        const header = document.getElementById('main-header');
        const backToTop = document.getElementById('back-to-top');
        if (window.scrollY > 100) {
            header?.classList.add('scrolled');
            backToTop?.classList.add('visible');
        } else {
            header?.classList.remove('scrolled');
            backToTop?.classList.remove('visible');
        }
    });

    // Mobile Menu Toggle
    const mobileToggle = document.getElementById('mobile-toggle');
    const mobileNav = document.getElementById('mobile-nav');
    if (mobileToggle && mobileNav) {
        mobileToggle.addEventListener('click', () => {
            mobileToggle.classList.toggle('active');
            mobileNav.classList.toggle('active');
        });
    }

    // Let shoppers dismiss the quick-view by clicking the backdrop, while
    // preserving every interaction inside the product card.
    const quickViewModal = document.getElementById('quickview-modal');
    if (quickViewModal) {
        quickViewModal.addEventListener('click', event => {
            if (event.target === quickViewModal) closeQuickView();
        });
    }

    // Account Dropdown Toggle
    const accountToggle = document.getElementById('account-dropdown-toggle');
    const accountWrapper = document.querySelector('.account-dropdown-wrapper');
    if (accountToggle && accountWrapper) {
        accountToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            accountWrapper.classList.toggle('active');
        });
        document.addEventListener('click', (e) => {
            if (!accountWrapper.contains(e.target)) {
                accountWrapper.classList.remove('active');
            }
        });
    }


    // Search Input Real-time Filtering
    const searchInput = document.getElementById('search-input');
    const searchDropdown = document.getElementById('search-results-dropdown');
    if (searchInput && searchDropdown) {
        document.addEventListener('click', (e) => {
            if (!searchInput.contains(e.target) && !searchDropdown.contains(e.target)) {
                searchDropdown.classList.remove('active');
            }
        });
    }

    // Category Stud Chips Filter
    const studChips = document.querySelectorAll('#stud-filter .chip');
    studChips.forEach(chip => {
        chip.addEventListener('click', () => {
            studChips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            activeCategory = chip.dataset.category;
            renderProducts();
        });
    });

    // Sort Chips Filter
    const sortChips = document.querySelectorAll('#sort-filter .chip');
    sortChips.forEach(chip => {
        chip.addEventListener('click', () => {
            sortChips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            currentSort = chip.dataset.sort;
            renderProducts();
        });
    });

}



// FILTER BY BRAND FROM BRANDS SECTION
function filterByBrand(cardElement) {
    document.querySelectorAll('.brand-card').forEach(c => c.classList.remove('active'));
    cardElement.classList.add('active');
    activeBrand = cardElement.dataset.brand;
    renderProducts();

    // Scroll smoothly to catalog
    const catalog = document.getElementById('products-section');
    if (catalog) {
        catalog.scrollIntoView({ behavior: 'smooth' });
    }
}

// RENDER MAIN CATALOG PRODUCTS
function renderProducts() {
    const grid = document.getElementById('product-grid');
    const countEl = document.getElementById('filter-count');
    if (!grid) return;

    let filtered = PRODUCTS_DATA.filter(item => {
        const matchType = (item.productType || 'footwear') === 'footwear';
        const matchBrand = (activeBrand === 'All' || item.brand.toLowerCase() === activeBrand.toLowerCase());
        const matchCat = (activeCategory === 'All' || item.category.toUpperCase() === activeCategory.toUpperCase());
        return matchType && matchBrand && matchCat;
    });

    // Sorting
    if (currentSort === 'price-asc') {
        filtered.sort((a, b) => a.price - b.price);
    } else if (currentSort === 'price-desc') {
        filtered.sort((a, b) => b.price - a.price);
    }

    if (countEl) countEl.innerHTML = `Showing <strong>${filtered.length}</strong> products`;

    if (filtered.length === 0) {
        grid.innerHTML = `
            <div style="grid-column: 1/-1; text-align: center; padding: 60px 20px; color: var(--text-muted);">
                <i class="fas fa-search" style="font-size: 3rem; margin-bottom: 15px; color: var(--border);"></i>
                <p>No products match the selected filters.</p>
            </div>
        `;
        return;
    }

    grid.innerHTML = filtered.map(item => {
        let p1 = Number(item.price) || 0;
        let p2 = Number(item.oldPrice) || 0;
        
        let hasDiscount = (p2 > 0 && p1 > 0 && p2 !== p1);
        let originalPrice = hasDiscount ? Math.max(p1, p2) : null;
        let currentPrice = hasDiscount ? Math.min(p1, p2) : p1;
        let badgeText = item.badge ? item.badge.trim() : '';

        return `
            <div class="product-card" onclick="openQuickView(${item.id})">
                ${badgeText ? `<span class="card-badge-tag">${badgeText}</span>` : ''}
                <button class="compare-star compare-star-card" type="button" data-compare-id="${item.id}" aria-pressed="false" aria-label="Select product to compare" title="Select product to compare" onclick="event.stopPropagation(); toggleCompare(${item.id});"><i class="far fa-star" aria-hidden="true"></i></button>

                <div class="card-img-box">
                    <img src="${item.image}" alt="${item.name}" loading="lazy">
                </div>

                <h3 class="card-name" title="${item.name}">${item.name}</h3>

                <div class="card-price-row">
                    ${originalPrice ? `<span class="card-old-price">${formatVND(originalPrice)}</span>` : ''}
                    <span class="card-price">${formatVND(currentPrice)}</span>
                </div>
            </div>
        `;
    }).join('');
    if (typeof updateCompareUI === 'function') updateCompareUI();
}

// RESET FILTERS
function resetFilters() {
    activeBrand = 'All';
    activeCategory = 'All';
    currentSort = 'default';

    document.querySelectorAll('.brand-card').forEach(c => c.classList.remove('active'));
    document.querySelector('.brand-card[data-brand="All"]')?.classList.add('active');

    document.querySelectorAll('#stud-filter .chip').forEach(c => c.classList.remove('active'));
    document.querySelector('#stud-filter .chip[data-category="All"]')?.classList.add('active');

    document.querySelectorAll('#sort-filter .chip').forEach(c => c.classList.remove('active'));
    document.querySelector('#sort-filter .chip[data-sort="default"]')?.classList.add('active');

    renderProducts();
    showToast('All filters have been reset', 'info');
}

// CART MANAGEMENT
function addToCart(productId, size = 41, qty = 1) {
    if (requireLogin('Please sign in to add products to your cart.')) return;
    if (cartAddLocked) return;
    cartAddLocked = true;
    window.setTimeout(() => { cartAddLocked = false; }, 400);
    const product = PRODUCTS_DATA.find(p => String(p.id) === String(productId));
    if (!product) return;

    const stock = availableStock(product, size);
    if (stock < 1) {
        showToast('This size is out of stock.', 'error');
        return;
    }

    const requestedQty = Math.max(1, Number.parseInt(qty, 10) || 1);
    const existingIndex = cart.findIndex(item => cartItemMatches(item, productId, size));
    if (existingIndex > -1) {
        const nextQty = Math.min(stock, cart[existingIndex].qty + requestedQty);
        cart[existingIndex].qty = nextQty;
    } else {
        cart.push({
            id: product.id,
            name: product.name,
            price: priceForSize(product, size).price,
            image: product.image,
            category: product.category,
            size: size,
            qty: Math.min(stock, requestedQty)
        });
    }

    saveCart();
    updateCartUI();
    const reachedLimit = cart.find(item => cartItemMatches(item, productId, size))?.qty >= stock;
    showToast(reachedLimit
        ? `Added <strong>${product.name}</strong>. Your cart has reached the available stock limit (${stock} pairs).`
        : `Added <strong>${product.name}</strong> (Size ${size}) to your cart!`, 'success');
    openCartDrawer();
}

function updateCartQty(productId, size, change) {
    const itemIndex = cart.findIndex(item => cartItemMatches(item, productId, size));
    if (itemIndex > -1) {
        const product = PRODUCTS_DATA.find(entry => String(entry.id) === String(productId));
        const stock = availableStock(product, size);
        const nextQty = cart[itemIndex].qty + Number(change);
        if (stock < 1 || nextQty <= 0) {
            cart.splice(itemIndex, 1);
        } else if (nextQty > stock) {
            cart[itemIndex].qty = stock;
            showToast(`Size ${size} has only ${stock} pairs left in stock.`, 'info');
        } else {
            cart[itemIndex].qty = nextQty;
        }
    }
    saveCart();
    updateCartUI();
}

function removeFromCart(productId, size) {
    cart = cart.filter(item => !cartItemMatches(item, productId, size));
    saveCart();
    updateCartUI();
    showToast('Product removed from your cart', 'warning');
}

function saveCart() {
    localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(cart));
}

function updateCartUI() {
    const cartList = document.getElementById('cart-items-list');
    const badgeCount = document.getElementById('cart-badge-count');
    const itemCountEl = document.getElementById('cart-item-count');
    const totalPriceEl = document.getElementById('cart-total-price');

    const totalQty = cart.reduce((sum, i) => sum + i.qty, 0);
    const totalPrice = cart.reduce((sum, i) => sum + (i.price * i.qty), 0);

    if (badgeCount) badgeCount.textContent = totalQty;
    if (itemCountEl) itemCountEl.textContent = `${totalQty} products`;
    if (totalPriceEl) totalPriceEl.textContent = formatVND(totalPrice);

    if (!cartList) return;

    if (cart.length === 0) {
        cartList.innerHTML = `
            <div class="empty-cart">
                <i class="fas fa-bag-shopping"></i>
                <strong>Your cart is empty</strong>
                <span>Find the football boots that suit you.</span>
            </div>
        `;
        return;
    }

    cartList.innerHTML = cart.map(item => `
        <div class="cart-item">
            <img src="${item.image}" alt="${item.name}" class="cart-item-img">
            <div class="cart-item-info">
                <div class="cart-item-name">${item.name}</div>
                <div class="cart-item-meta">Size: ${item.size} | Stud Type ${item.category}</div>
                <div class="cart-item-price">${formatVND(item.price)}</div>
                <div class="qty-row">
                    <button type="button" class="qty-btn" data-cart-action="decrease" data-product-id="${item.id}" data-size="${encodeURIComponent(item.size)}" aria-label="Decrease quantity">−</button>
                    <span class="qty-num">${item.qty}</span>
                    <button type="button" class="qty-btn" data-cart-action="increase" data-product-id="${item.id}" data-size="${encodeURIComponent(item.size)}" aria-label="Increase quantity">+</button>
                </div>
            </div>
            <button type="button" class="cart-remove" data-cart-action="remove" data-product-id="${item.id}" data-size="${encodeURIComponent(item.size)}" aria-label="Remove product ${item.name}" title="Remove product">
                <i class="fas fa-trash-can"></i>
            </button>
        </div>
    `).join('');
}

function setupCartActions() {
    const cartList = document.getElementById('cart-items-list');
    if (!cartList) return;

    cartList.addEventListener('click', event => {
        const button = event.target.closest('[data-cart-action]');
        if (!button) return;

        event.preventDefault();
        event.stopPropagation();
        const productId = button.dataset.productId;
        const size = decodeURIComponent(button.dataset.size || '');

        if (button.dataset.cartAction === 'remove') {
            removeFromCart(productId, size);
        } else {
            updateCartQty(productId, size, button.dataset.cartAction === 'increase' ? 1 : -1);
        }
    });
}

function openCartDrawer() {
    if (requireLogin('Please sign in to view your cart.')) return;
    document.getElementById('cart-drawer')?.classList.add('open');
    document.getElementById('cart-overlay')?.classList.add('open');
    document.body.classList.add('cart-is-open');
    document.getElementById('cart-items-list')?.scrollTo({ top: 0, behavior: 'auto' });
}

function closeCartDrawer() {
    document.getElementById('cart-drawer')?.classList.remove('open');
    document.getElementById('cart-overlay')?.classList.remove('open');
    document.body.classList.remove('cart-is-open');
}

function goToCheckout() {
    if (requireLogin('Please sign in to check out.')) return;
    if (cart.length === 0) {
        showToast('Your cart is empty. Please choose a product first.', 'error');
        return;
    }
    window.location.href = 'checkout.php';
}

// QUICK VIEW MODAL
function getRecommendedProducts(product, catalogue = PRODUCTS_DATA, limit = 4) {
    const type = product.productType || 'footwear';
    const sameType = candidate => (candidate.productType || 'footwear') === type;
    const sameStud = candidate => type === 'footwear' && sameType(candidate) && candidate.category === product.category;
    const sameBrand = candidate => candidate.brand === product.brand;
    const priceDistance = candidate => Math.abs(Number(candidate.price) - Number(product.price));
    return catalogue.filter(candidate => String(candidate.id) !== String(product.id)
        && Number(candidate.stock) > 0 && Array.isArray(candidate.sizes) && candidate.sizes.length > 0)
        .sort((a,b) => Number(sameType(b)) - Number(sameType(a))
            || Number(sameStud(b)) - Number(sameStud(a))
            || Number(sameBrand(b)) - Number(sameBrand(a))
            || priceDistance(a) - priceDistance(b)
            || Number(b.id) - Number(a.id))
        .slice(0,limit);
}

function renderProductRecommendations(product) {
    const section = document.getElementById('modal-recommendations');
    const grid = document.getElementById('modal-recommendations-grid');
    if (!section || !grid) return;
    const recommendations = getRecommendedProducts(product);
    grid.replaceChildren();
    section.hidden = recommendations.length === 0;
    recommendations.forEach(item => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'recommendation-card';
        button.setAttribute('aria-label','View product: ' + item.name);
        const image = document.createElement('img');
        image.src = item.image; image.alt = item.name; image.loading = 'lazy';
        const brand = document.createElement('span'); brand.className = 'recommendation-brand'; brand.textContent = item.brand;
        const name = document.createElement('strong'); name.textContent = item.name;
        const price = document.createElement('span'); price.className = 'recommendation-price'; price.textContent = formatVND(item.price);
        const reason = document.createElement('span'); reason.className = 'recommendation-reason';
        reason.textContent = (item.productType || 'footwear') === (product.productType || 'footwear')
            ? (item.brand === product.brand ? 'Same brand' : 'Similar products') : 'Discover more';
        button.append(image,brand,name,price,reason);
        button.addEventListener('click', () => {
            openQuickView(item.id);
            document.getElementById('modal-card').scrollTo({top:0,behavior:'instant'});
            const title = document.getElementById('modal-title');
            title.tabIndex = -1;
            title.focus({preventScroll:true});
        });
        grid.appendChild(button);
    });
}

function openQuickView(productId) {
    const product = PRODUCTS_DATA.find(p => p.id === productId);
    if (!product) return;

    selectedModalProduct = product;
    const compareStar = document.getElementById('modal-compare-star');
    if (compareStar) {
        compareStar.dataset.compareId = String(product.id);
        compareStar.onclick = () => toggleCompare(product.id);
        if (typeof updateCompareUI === 'function') updateCompareUI();
    }
    modalSelectedSize = product.sizes[0] || 41;
    modalSelectedQty = 1;
    loadReviews(product.id);

    document.getElementById('modal-img').src = product.image;
    document.getElementById('modal-brand').textContent = product.brand;
    document.getElementById('modal-title').textContent = product.name;
    document.getElementById('modal-desc').textContent = product.description;
    document.getElementById('modal-stud-badge').textContent = product.category;

    // Multi-Image Gallery Thumbnails (7 - 10 photos)
    const thumbsContainer = document.getElementById('modal-gallery-thumbs');
    if (thumbsContainer) {
        thumbsContainer.innerHTML = '';
        const allImages = (product.images && product.images.length > 0) ? product.images : [product.image];
        if (allImages.length > 1) {
            allImages.forEach((imgUrl, idx) => {
                const thumb = document.createElement('img');
                thumb.src = imgUrl;
                thumb.alt = `View ${idx + 1}`;
                thumb.className = `modal-thumb ${idx === 0 ? 'is-active' : ''}`;
                thumb.onclick = () => {
                    document.getElementById('modal-img').src = imgUrl;
                    thumbsContainer.querySelectorAll('img').forEach(t => t.classList.remove('is-active'));
                    thumb.classList.add('is-active');
                };
                thumbsContainer.appendChild(thumb);
            });
            thumbsContainer.style.display = 'flex';
        } else {
            thumbsContainer.style.display = 'none';
        }
    }

    // Sizes
    const prodSizes = (product.sizes && product.sizes.length > 0) ? product.sizes : [];
    modalSelectedSize = prodSizes[0] || null;
    updateModalPricing();

    const sizesGrid = document.getElementById('modal-sizes-grid');
    const sizeHint = document.getElementById('modal-size-status-hint');
    if (sizesGrid) {
        sizesGrid.innerHTML = prodSizes.length ? prodSizes.map(sz => `
            <div class="size-pill ${String(sz) === String(modalSelectedSize) ? 'selected' : ''}" onclick="selectModalSize('${sz}', this)">
                ${sz}
            </div>
        `).join('') : '<span style="color:var(--text-muted)">All sizes are currently out of stock.</span>';
    }
    if (sizeHint) {
        sizeHint.innerHTML = modalSelectedSize ? `<i class="fas fa-check-circle"></i> Selected: <strong>Size ${modalSelectedSize}</strong>` : '<i class="fas fa-circle-xmark"></i> No sizes are currently in stock';
    }

    document.getElementById('modal-qty-val').textContent = modalSelectedQty;

    renderProductRecommendations(product);
    document.getElementById('quickview-modal').classList.add('open');
}

function selectModalSize(size, pillEl) {
    modalSelectedSize = size;
    updateModalPricing();
    modalSelectedQty = 1;
    document.getElementById('modal-qty-val').textContent = modalSelectedQty;
    document.querySelectorAll('#modal-sizes-grid .size-pill').forEach(p => p.classList.remove('selected'));
    if (pillEl) pillEl.classList.add('selected');
    const sizeHint = document.getElementById('modal-size-status-hint');
    if (sizeHint) {
        sizeHint.innerHTML = `<i class="fas fa-check-circle"></i> Selected: <strong>Size ${modalSelectedSize}</strong>`;
    }
}

function changeModalQty(delta) {
    modalSelectedQty = Math.max(1, Math.min(availableStock(selectedModalProduct, modalSelectedSize), modalSelectedQty + delta));
    document.getElementById('modal-qty-val').textContent = modalSelectedQty;
}

function addModalProductToCart() {
    if (requireLogin('Please sign in to add products to your cart.')) return;
    if (selectedModalProduct && modalSelectedSize) {
        addToCart(selectedModalProduct.id, modalSelectedSize, modalSelectedQty);
        closeQuickView();
    } else {
        showToast('No sizes are currently available for this product.', 'error');
    }
}

function closeQuickView() {
    document.getElementById('quickview-modal').classList.remove('open');
}

function openSizeGuide() {
    document.getElementById('size-guide-modal').classList.add('open');
}

function closeSizeGuide() {
    document.getElementById('size-guide-modal').classList.remove('open');
}

// REVIEWS & QA
function renderReviews() {
    const list = document.getElementById('reviews-list');
    if (!list) return;
    if (currentProductReviews.length === 0) {
        list.innerHTML = `
            <div class="empty-reviews" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                <i class="fas fa-comments-slash" style="font-size: 2.2rem; margin-bottom: 10px; opacity: 0.4;"></i>
                <p style="font-size: 0.9rem; margin: 0;">No reviews yet. Be the first to share your experience!</p>
            </div>
        `;
        return;
    }
    list.innerHTML = currentProductReviews.map(r => `
        <div class="review-item">
            <div class="review-header">
                <div class="review-avatar" style="background:#0f766e">${escapeHtml((r.fullname || 'K').charAt(0).toUpperCase())}</div>
                <div class="review-meta">
                    <div class="review-name">${escapeHtml(r.fullname || 'Customer')}</div>
                </div>
                <div class="review-stars">
                    ${Array.from({ length: 5 }, (_, index) => `<i class="${index < Number(r.rating) ? 'fas' : 'far'} fa-star"></i>`).join('')}
                </div>
            </div>
            <p class="review-text">${escapeHtml(r.comment)}</p>
            <div class="review-footer">
                <span>${formatReviewDate(r.created_at)}</span>
            </div>
        </div>
    `).join('');
}

function loadReviews(productId) {
    const list = document.getElementById('reviews-list');
    if (list) list.innerHTML = '<div class="empty-reviews" style="text-align:center;padding:22px;color:var(--text-muted)"><i class="fas fa-spinner fa-spin"></i> Loading reviews...</div>';

    fetch(`api/reviews.php?product_id=${encodeURIComponent(productId)}`)
        .then(response => response.json())
        .then(result => {
            if (!selectedModalProduct || String(selectedModalProduct.id) !== String(productId)) return;
            currentProductReviews = result.success && Array.isArray(result.data) ? result.data : [];
            renderReviews();
        })
        .catch(() => {
            if (!selectedModalProduct || String(selectedModalProduct.id) !== String(productId)) return;
            currentProductReviews = [];
            renderReviews();
        });
}

function formatReviewDate(value) {
    if (!value) return '';
    const date = new Date(value.replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString('en-GB');
}

function setReviewStar(n) {
    reviewRatingStar = n;
    const stars = document.querySelectorAll('#star-picker i');
    stars.forEach((s, idx) => {
        if (idx < n) {
            s.className = 'fas fa-star active';
        } else {
            s.className = 'far fa-star';
        }
    });
}

function submitReview() {
    if (requireLogin('Please sign in to submit a review.')) return;
    const text = document.getElementById('review-text').value.trim();

    if (!selectedModalProduct) {
        showToast('Please select a product before submitting a review.', 'error');
        return;
    }
    if (!text) {
        showToast('Please enter your review.', 'error');
        return;
    }

    const submitButton = document.querySelector('#review-feed .submit-review-btn');
    if (submitButton) {
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
    }
    fetch('api/reviews.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ product_id: selectedModalProduct.id, rating: reviewRatingStar, comment: text })
    })
        .then(response => response.json())
        .then(result => {
            if (!result.success) throw new Error(result.error || 'Unable to submit your review');
            document.getElementById('review-text').value = '';
            showToast('Thank you for reviewing this product!', 'success');
            loadReviews(selectedModalProduct.id);
        })
        .catch(error => showToast(error.message || 'Unable to submit your review. Please try again.', 'error'))
        .finally(() => {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.innerHTML = '<i class="fas fa-paper-plane"></i> Submit Review';
            }
        });
}

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}


function scrollToTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function showToast(msg, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const icons = {
        success: 'fa-circle-check',
        error: 'fa-circle-xmark',
        warning: 'fa-triangle-exclamation',
        info: 'fa-circle-info'
    };

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <i class="fas ${icons[type] || 'fa-circle-check'}"></i>
        <span>${msg}</span>
    `;

    container.appendChild(toast);

    setTimeout(() => {
        toast.style.animation = 'toastSlideIn 0.3s reverse';
        setTimeout(() => toast.remove(), 300);
    }, 3200);
}
