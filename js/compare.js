/* Shared star-based comparison for the storefront and filtered catalogue. */
const COMPARE_PRODUCTS = Array.isArray(window.DB_PRODUCTS) ? window.DB_PRODUCTS : [];
const compareMoney = amount => Number(amount || 0).toLocaleString('en-GB') + '₫';
function notifyComparison(message, type = 'info') {
 if (typeof showToast === 'function') showToast(message, type);
 else window.alert(message);
}
const COMPARE_KEY = 'efootball_compare';
const COMPARE_LIMIT = 4;
let comparisonIds = [];
try {
 let saved = JSON.parse(localStorage.getItem(COMPARE_KEY));
 // Migrate selections from the retired catalogue comparison once.
 if (!Array.isArray(saved)) {
  const previous = JSON.parse(sessionStorage.getItem('cmp_products') || '[]');
  if (Array.isArray(previous)) saved = previous.map(p => Number(p.id));
 }
 if (Array.isArray(saved)) comparisonIds = [...new Set(saved.filter(id => COMPARE_PRODUCTS.some(p => p.id === id)))].slice(0, COMPARE_LIMIT);
 localStorage.setItem(COMPARE_KEY, JSON.stringify(comparisonIds));
 sessionStorage.removeItem('cmp_products');
} catch (_) { /* Comparison still works when browser storage is unavailable. */ }

function toggleCompare(productId) {
 if (!COMPARE_PRODUCTS.some(p => p.id === productId)) return;
 if (comparisonIds.includes(productId)) comparisonIds = comparisonIds.filter(id => id !== productId);
 else {
  if (comparisonIds.length >= COMPARE_LIMIT) { notifyComparison('Choose up to 4 products. Remove one to select another.', 'info'); return; }
  comparisonIds.push(productId);
 }
 try { localStorage.setItem(COMPARE_KEY, JSON.stringify(comparisonIds)); } catch (_) {}
 updateCompareUI();
}

function updateCompareUI() {
 document.querySelectorAll('[data-compare-id]').forEach(button => {
  const product = COMPARE_PRODUCTS.find(p => p.id === Number(button.dataset.compareId));
  const selected = comparisonIds.includes(Number(button.dataset.compareId));
  button.classList.toggle('is-selected', selected);
  button.setAttribute('aria-pressed', String(selected));
  const label = (selected ? 'Remove from comparison: ' : 'Select to compare: ') + (product?.name || 'product');
  button.setAttribute('aria-label', label);
  button.title = label;
  button.querySelector('i').className = (selected ? 'fas' : 'far') + ' fa-star';
  const text = button.querySelector('span');
  if (text) text.textContent = selected ? 'Selected for comparison' : 'Compare';
 });
 const tray = document.getElementById('compare-tray');
 if (!tray) return;
 tray.hidden = comparisonIds.length === 0;
 document.body.classList.toggle('has-comparison', comparisonIds.length > 0);
 document.getElementById('compare-count').textContent = comparisonIds.length + ' / ' + COMPARE_LIMIT + ' products selected';
 const items = document.getElementById('compare-selected');
 items.replaceChildren();
 comparisonIds.forEach(id => {
  const p = COMPARE_PRODUCTS.find(product => product.id === id);
  const button = document.createElement('button');
  button.type = 'button'; button.className = 'compare-chip';
  button.textContent = p.name + ' ×'; button.title = 'Remove ' + p.name;
  button.setAttribute('aria-label', 'Remove from comparison: ' + p.name);
  button.onclick = () => toggleCompare(id);
  items.appendChild(button);
 });
 document.getElementById('compare-open').disabled = comparisonIds.length < 2;
 document.querySelectorAll('.compare-view').forEach(button => {
  button.hidden = comparisonIds.length < 2;
  button.textContent = 'View comparison (' + comparisonIds.length + ')';
 });
}

function openProductComparison() {
 const products = comparisonIds.map(id => COMPARE_PRODUCTS.find(p => p.id === id)).filter(Boolean);
 if (products.length < 2) { notifyComparison('Select at least 2 stars to compare products.', 'info'); return; }
 const table = document.getElementById('compare-table');
 table.replaceChildren();
 const head = table.createTHead(), heading = head.insertRow();
 const first = document.createElement('th'); first.scope = 'col'; first.textContent = 'Product'; heading.appendChild(first);
 products.forEach(p => {
  const th = document.createElement('th'); th.scope = 'col';
  const image = document.createElement('img'); image.src = p.image; image.alt = p.name; image.width = 180; image.height = 140;
  const name = document.createElement('strong'); name.textContent = p.name;
  th.append(image, name); heading.appendChild(th);
 });
 const body = table.createTBody();
 const rows = [
  ['Brand', p => p.brand],
  ['Price', p => compareMoney(p.price)],
  ['Stud type', p => p.category === 'NONE' ? 'Not applicable' : p.category],
  ['Available sizes', p => p.sizes?.length ? p.sizes.join(', ') : 'Out of stock'],
  ['Description', p => p.description || 'No description yet.']
 ];
 rows.forEach(([label, value]) => {
  const row = body.insertRow(), th = document.createElement('th'); th.scope = 'row'; th.textContent = label; row.appendChild(th);
  products.forEach(p => { row.insertCell().textContent = value(p); });
 });
 const dialog = document.getElementById('compare-dialog');
 if (!dialog.open) dialog.showModal();
}

function initComparison() {
 const tray = document.createElement('aside');
 tray.id = 'compare-tray'; tray.className = 'compare-tray'; tray.hidden = true; tray.setAttribute('aria-label', 'Selected products to compare');
 tray.innerHTML = '<div class="compare-tray-heading"><strong id="compare-count" role="status" aria-live="polite"></strong><span>Select 2–4 stars to compare</span></div><div id="compare-selected"></div><button type="button" id="compare-open">Compare selected</button><button type="button" id="compare-clear" aria-label="Clear comparison">Clear</button>';
 document.body.appendChild(tray);
 const dialog = document.createElement('dialog');
 dialog.id = 'compare-dialog'; dialog.setAttribute('aria-labelledby', 'compare-title');
 dialog.innerHTML = '<header class="compare-dialog-header"><div><h2 id="compare-title">Compare products</h2><p>Compare the products selected with a star.</p></div><button type="button" id="compare-close" aria-label="Close comparison">×</button></header><div class="compare-table-scroll" tabindex="0" role="region" aria-label="Product comparison table"><table id="compare-table"></table></div>';
 document.body.appendChild(dialog);
 document.getElementById('compare-open').onclick = openProductComparison;
 document.getElementById('compare-clear').onclick = () => {
  comparisonIds = [];
  try { localStorage.removeItem(COMPARE_KEY); } catch (_) {}
  updateCompareUI();
 };
 document.getElementById('compare-close').onclick = () => dialog.close();
 dialog.addEventListener('click', event => { if (event.target === dialog && (event.clientX < dialog.getBoundingClientRect().left || event.clientX > dialog.getBoundingClientRect().right || event.clientY < dialog.getBoundingClientRect().top || event.clientY > dialog.getBoundingClientRect().bottom)) dialog.close(); });
 updateCompareUI();
 // Support bookmarks from the retired standalone comparison page.
 const requested = new URLSearchParams(location.search).get('compare');
 if (requested) {
  comparisonIds = [...new Set(requested.split(',').map(Number))].filter(id => COMPARE_PRODUCTS.some(p => p.id === id)).slice(0, COMPARE_LIMIT);
  try { localStorage.setItem(COMPARE_KEY, JSON.stringify(comparisonIds)); } catch (_) {}
  updateCompareUI();
  if (comparisonIds.length >= 2) openProductComparison();
 }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initComparison);
else initComparison();

