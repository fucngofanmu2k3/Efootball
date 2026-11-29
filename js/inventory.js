(() => {
'use strict';
const inventoryQuery = document.getElementById('inventory-table-query');
if (inventoryQuery) {
 const rows = [...document.querySelectorAll('#inventory-stock-table [data-inventory-search]')];
 const clear = document.getElementById('inventory-search-clear');
 const empty = document.getElementById('inventory-search-empty');
 const count = document.getElementById('inventory-search-count');
 const normalise = text => text.toLocaleLowerCase('en-GB').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/\u0111/g,'d');
 const indexed = rows.map(row => ({row,text:normalise(row.dataset.inventorySearch)}));
 function filterInventory() {
  const terms = normalise(inventoryQuery.value).trim().split(/\s+/).filter(Boolean);
  let visible = 0;
  indexed.forEach(({row,text}) => {
   row.hidden = !terms.every(term => text.includes(term));
   if (!row.hidden) visible += 1;
  });
  clear.hidden = !inventoryQuery.value;
  empty.hidden = visible > 0 || rows.length === 0;
  count.textContent = 'Showing ' + visible + ' / ' + rows.length + ' sizes / variants.';
 }
 inventoryQuery.addEventListener('input',filterInventory);
 inventoryQuery.addEventListener('search',filterInventory);
 clear.addEventListener('click',() => { inventoryQuery.value=''; filterInventory(); inventoryQuery.focus(); });
 filterInventory();
}
document.querySelectorAll('input[name="product_images[]"]').forEach(input => {
 const preview = document.createElement('div');
 preview.className = 'image-choice-grid';
 preview.setAttribute('aria-label', 'Select a cover image');
 const status = document.createElement('small');
 status.className = 'help';
 status.setAttribute('role', 'status');
 input.insertAdjacentElement('afterend', preview);
 preview.insertAdjacentElement('afterend', status);
 let previewUrls = [];
 input.addEventListener('change', () => {
  previewUrls.forEach(url => URL.revokeObjectURL(url));
  previewUrls = [];
  preview.replaceChildren();
  status.textContent = '';
  input.setCustomValidity('');
  const files = [...(input.files || [])];
  const invalid = files.find(file => !['image/jpeg','image/png','image/webp','image/gif'].includes(file.type) || file.size > 5 * 1024 * 1024);
  if (invalid) {
   status.textContent = 'Image "' + invalid.name + '" is invalid. Choose JPG, PNG, WEBP, or GIF, up to 5 MB per image.';
   input.setCustomValidity(status.textContent);
   return;
  }
  files.forEach((file,index) => {
   const choice = document.createElement('label');
   choice.className = 'image-choice';
   const radio = document.createElement('input');
   radio.type = 'radio'; radio.name = 'cover_image_index'; radio.value = String(index); radio.checked = index === 0;
   radio.setAttribute('aria-label', 'Use image ' + (index+1) + ' as the cover image');
   const image = document.createElement('img');
   const url = URL.createObjectURL(file);
   previewUrls.push(url); image.src = url; image.alt = 'Image preview ' + (index+1);
   const label = document.createElement('span');
   label.textContent = index === 0 ? 'Cover image' : 'Use as cover image';
   radio.addEventListener('change', () => {
    preview.querySelectorAll('.image-choice').forEach(item => {
     item.querySelector('span').textContent = item.querySelector('input').checked ? 'Cover image' : 'Use as cover image';
    });
    status.textContent = 'Selected image ' + (index+1) + ' as the cover image.';
   });
   choice.append(radio,image,label); preview.appendChild(choice);
  });
  if (files.length) status.textContent = 'Selected ' + files.length + ' images. Click an image to choose the cover.';
 });
});
const form = document.getElementById('receive-form');
if (form) {
 const variant = document.getElementById('variant-id'), supplier = document.getElementById('supplier-id');
 const qty = document.getElementById('receive-qty');
 const search = document.getElementById('stock-search'), options = [...variant.options].filter(o => o.value);
 const dialog = document.getElementById('receipt-dialog');
 const text = (id, value) => { document.getElementById(id).textContent = value; };
 const normalise = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\u0111/g,'d').toLowerCase();
 function update() {
  const o = variant.selectedOptions[0], selected = !!o?.value, unit = o?.dataset.unit || 'products';
  const quantity = Math.max(0, Number(qty.value)||0), stock = Number(o?.dataset.stock)||0;
  text('summary-product', selected ? o.textContent : 'No product selected');
  text('summary-supplier', supplier.value ? supplier.selectedOptions[0].textContent : '—');
  text('summary-stock', selected ? stock.toLocaleString('en-GB')+' '+unit : '—');
  text('summary-quantity', quantity ? quantity.toLocaleString('en-GB')+' '+unit : '—');
  text('summary-after', selected ? (stock+quantity).toLocaleString('en-GB')+' '+unit : '—');
 }
 variant.addEventListener('change', update);
 for (const input of [supplier,qty]) input.addEventListener('input',update);
 search.addEventListener('input', () => {
  const query = normalise(search.value.trim());
  const selected = variant.value;
  variant.replaceChildren(new Option('Select a product and size / variant',''));
  const matching = options.filter(o=>normalise(o.textContent).includes(query));
  matching.forEach(o=>variant.appendChild(o));
  variant.value = matching.some(o=>o.value===selected) ? selected : '';
  text('search-count',matching.length ? matching.length+' matching sizes / variants.' : 'No products found. Try another name or add a product.');
  update();
 });
 update();
 form.addEventListener('submit',event=>{
  if (typeof dialog.showModal !== 'function') return;
  event.preventDefault();
  if (!form.reportValidity()) return;
  text('confirmation-text', variant.selectedOptions[0].textContent+'\nSupplier: '+supplier.selectedOptions[0].textContent+'\nQuantity: '+qty.value+' '+variant.selectedOptions[0].dataset.unit);
  dialog.showModal();
 });
 document.getElementById('cancel-receipt').addEventListener('click',()=>dialog.close());
 document.getElementById('confirm-receipt').addEventListener('click',event=>{
  event.currentTarget.disabled=true; event.currentTarget.textContent='Saving receipt…';
  HTMLFormElement.prototype.submit.call(form);
 });
}
const type=document.getElementById('product-type'), stud=document.getElementById('stud-field');
if(type && stud) {
 const examples={footwear:['Mercurial Vapor 16','42'],jersey:['Manchester City jersey','M or XL'],socks:['Nike Academy socks','39–42 or Standard'],bag:['Adidas boot bag','20L or Standard'],accessory:['Ankle support wrap','Black or Standard']};
 const update=()=>{stud.hidden=type.value!=='footwear';stud.querySelector('select').disabled=stud.hidden;
 document.getElementById('product-name').placeholder='Example: '+examples[type.value][0];
 document.getElementById('first-variant').placeholder='Example: '+examples[type.value][1];};
 type.addEventListener('change',update);update();
}
const types = window.inventoryProductTypes || {};
const variantForm=document.querySelector('[name="action"][value="add_variant"]')?.closest('form');
if(variantForm) {
 const product=variantForm.querySelector('[name="product_id"]'), stud=variantForm.querySelector('[name="stud_type"]');
 const update=()=>{const show=types[product.value]==='footwear';stud.parentElement.hidden=!show;stud.disabled=!show;};
 product.addEventListener('change',update);update();
}
document.getElementById('open-create')?.addEventListener('click',()=>{document.getElementById('new-product').open=true;});
if(location.hash==='#add-variant') {const details=document.getElementById('add-variant');if(details) details.open=true;}
document.querySelectorAll('form').forEach((f,i)=>{
 f.querySelectorAll('label').forEach((label,j)=>{
  if(label.htmlFor || label.querySelector('input,select,textarea')) return;
  const field=label.nextElementSibling;
  if(field?.matches('input,select,textarea')){field.id ||= 'field-'+i+'-'+j;label.htmlFor=field.id;}
 });
});
document.getElementById('form-error')?.focus();
})();

