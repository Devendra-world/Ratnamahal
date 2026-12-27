/**
 * RatnaMahal — 360° Virtual Jewellery Showroom (Universal Compatibility Build)
 * - Loads Three.js 0.160.0 with automatic dual-CDN failover (jsDelivr -> unpkg) and NO rigid importmap requirement.
 * - Supports BOTH WebGL 2 and WebGL 1 so modern phones, tablets, laptops, and older GPUs all get the full 3D walk-through.
 * - Displays ONLY the store's real uploaded products and images from MySQL.
 * - Samples each product image's border color and seamlessly matches the showcase interior & close-up zoom stage.
 * - Syncs Add to Bag & Buy & Checkout live with the top-right website Bag badge via actions/cart-actions.php.
 */

const THREE_SOURCES = [
  new URL('./vendor/three.module.min.js?v=160', import.meta.url).href,
  'https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.module.min.js',
  'https://unpkg.com/three@0.160.0/build/three.module.min.js',
];

let THREE = null;

function importWithTimeout(url, timeoutMs = 8000) {
  return new Promise((resolve, reject) => {
    let settled = false;
    const timer = setTimeout(() => {
      if (settled) return;
      settled = true;
      reject(new Error(`Timeout loading ${url}`));
    }, timeoutMs);
    import(url).then(
      (mod) => {
        if (settled) return;
        settled = true;
        clearTimeout(timer);
        resolve(mod);
      },
      (err) => {
        if (settled) return;
        settled = true;
        clearTimeout(timer);
        reject(err);
      }
    );
  });
}

async function loadThreeEngine() {
  let lastErr = null;
  for (const url of THREE_SOURCES) {
    try {
      THREE = await importWithTimeout(url, 8000);
      return true;
    } catch (err) {
      lastErr = err;
    }
  }
  console.warn('3D Showroom engine failed to load from local/CDN sources:', lastErr);
  return false;
}

/**
 * Built-in warm jewellery boutique reflection scene (zero external addon / no importmap required).
 * Gives brushed gold, chandelier brass, marble, and glass rich warm highlights on every device.
 */
function buildBoutiqueReflectionEnv() {
  const envScene = new THREE.Scene();
  envScene.background = new THREE.Color(0xefe2cc);

  const panelGeo = new THREE.PlaneGeometry(10, 4);
  const warmTop = new THREE.Mesh(
    new THREE.PlaneGeometry(16, 16),
    new THREE.MeshBasicMaterial({ color: 0xfff5e0, side: THREE.DoubleSide })
  );
  warmTop.rotation.x = Math.PI / 2;
  warmTop.position.y = 6;
  envScene.add(warmTop);

  const floorBounce = new THREE.Mesh(
    new THREE.PlaneGeometry(16, 16),
    new THREE.MeshBasicMaterial({ color: 0x9b8064, side: THREE.DoubleSide })
  );
  floorBounce.rotation.x = -Math.PI / 2;
  floorBounce.position.y = -3;
  envScene.add(floorBounce);

  const lightStrips = [
    { x: 0, y: 2.5, z: -6, ry: 0, color: 0xffe4b3 },
    { x: 0, y: 2.5, z: 6, ry: Math.PI, color: 0xfff1d6 },
    { x: -6, y: 2.5, z: 0, ry: Math.PI / 2, color: 0xf7e3c1 },
    { x: 6, y: 2.5, z: 0, ry: -Math.PI / 2, color: 0xf7e3c1 },
  ];
  lightStrips.forEach((s) => {
    const m = new THREE.Mesh(panelGeo, new THREE.MeshBasicMaterial({ color: s.color }));
    m.position.set(s.x, s.y, s.z);
    m.rotation.y = s.ry;
    envScene.add(m);
  });

  return envScene;
}

const dataEl = document.getElementById('showroomData');
if (!dataEl) {
  throw new Error('Showroom payload element not found.');
}

const CONFIG = JSON.parse(dataEl.textContent || '{}');
const ITEMS = Array.isArray(CONFIG.items) ? CONFIG.items : [];

const stageEl = document.getElementById('srStage');
let canvasEl = document.getElementById('srCanvas');
const cssStageEl = document.getElementById('srCssStage');
const loaderEl = document.getElementById('srLoader');
const hintBarEl = document.getElementById('srHintBar');
const hoverTagEl = document.getElementById('srHoverTag');
const gridFallbackEl = document.getElementById('srGridFallback');
const webglNoticeEl = document.getElementById('srWebglNotice');
const viewToggleBtn = document.getElementById('srViewToggleBtn');
const backTo3dBtn = document.getElementById('srBackTo3dBtn');
const resetCamBtn = document.getElementById('srResetCamBtn');
const dockWrapEl = document.getElementById('srDockWrap');
const dockToggleBtn = document.getElementById('srDockToggle');
const dockToggleLabel = document.getElementById('srDockToggleLabel');
const toastEl = document.getElementById('srToast');

// Inspection modal DOM
const modalEl = document.getElementById('srInspectModal');
const modalBackdrop = document.getElementById('srModalBackdrop');
const modalClose = document.getElementById('srModalClose');
const modalViewer = document.getElementById('srModalViewer');
const zoomStage = document.getElementById('srZoomStage');
const modalImg = document.getElementById('srModalImg');
const zoomSlider = document.getElementById('srZoomSlider');
const zoomInBtn = document.getElementById('srZoomIn');
const zoomOutBtn = document.getElementById('srZoomOut');
const zoomResetBtn = document.getElementById('srZoomReset');
const zoomValEl = document.getElementById('srZoomVal');
const modalThumbs = document.getElementById('srModalThumbs');
const modalDivision = document.getElementById('srModalDivision');
const modalTitle = document.getElementById('srModalTitle');
const modalSku = document.getElementById('srModalSku');
const modalPrice = document.getElementById('srModalPrice');
const modalMrp = document.getElementById('srModalMrp');
const modalStock = document.getElementById('srModalStock');
const modalMeta = document.getElementById('srModalMeta');
const modalDesc = document.getElementById('srModalDesc');
const modalCartArea = document.getElementById('srModalCartArea');
const modalEnquireArea = document.getElementById('srModalEnquireArea');
const qtyMinusBtn = document.getElementById('srQtyMinus');
const qtyPlusBtn = document.getElementById('srQtyPlus');
const qtyInput = document.getElementById('srQtyInput');
const addToBagBtn = document.getElementById('srAddToBagBtn');
const checkoutBtn = document.getElementById('srCheckoutBtn');
const enquireBtn = document.getElementById('srEnquireBtn');
const whatsappBtn = document.getElementById('srWhatsappBtn');
const modalFeedback = document.getElementById('srModalFeedback');
const viewProductLink = document.getElementById('srViewProductLink');
const prevPieceBtn = document.getElementById('srPrevPiece');
const nextPieceBtn = document.getElementById('srNextPiece');
const pieceCounterEl = document.getElementById('srPieceCounter');

let activeInspectIndex = -1;
let webglActive = false;
let css3dActive = false;
let toastTimer = null;

// Cache sampled edge background colors per image URL so 3D vitrines, 2D grid, and zoom modal match identically
const bgColorCache = new Map();

function clamp(v, min, max) {
  return Math.max(min, Math.min(max, v));
}

function showToast(htmlText, duration = 4200) {
  if (!toastEl) return;
  toastEl.innerHTML = htmlText;
  toastEl.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => {
    toastEl.hidden = true;
  }, duration);
}

function updateSiteBagCount(count) {
  const safeCount = Math.max(0, parseInt(count, 10) || 0);
  document.querySelectorAll('.header-bag-btn .tabular, .mobile-drawer-badge').forEach((el) => {
    el.textContent = String(safeCount);
  });
  document.querySelectorAll('.header-bag-btn').forEach((btn) => {
    btn.setAttribute('aria-label', `Shopping Bag with ${safeCount} items`);
  });
}

function hideLoader() {
  if (loaderEl) loaderEl.classList.add('is-hidden');
}

function escapeText(str) {
  const d = document.createElement('div');
  d.textContent = str == null ? '' : String(str);
  return d.innerHTML;
}

/**
 * Sample the dominant/median border RGB color from a loaded product image.
 * Same-origin images under uploads/ and assets/ read cleanly with zero CORS taint.
 */
function sampleImageBackgroundColor(img) {
  const fallback = { r: 249, g: 245, b: 237, css: 'rgb(249, 245, 237)' };
  try {
    const sampleSize = 64;
    const c = document.createElement('canvas');
    c.width = sampleSize;
    c.height = sampleSize;
    const ctx = c.getContext('2d', { willReadFrequently: true });
    if (!ctx) return fallback;
    ctx.drawImage(img, 0, 0, sampleSize, sampleSize);
    const data = ctx.getImageData(0, 0, sampleSize, sampleSize).data;

    const rs = [];
    const gs = [];
    const bs = [];
    const band = 4;

    for (let y = 0; y < sampleSize; y++) {
      for (let x = 0; x < sampleSize; x++) {
        const onBorder = x < band || x >= sampleSize - band || y < band || y >= sampleSize - band;
        if (!onBorder) continue;
        const i = (y * sampleSize + x) * 4;
        if (data[i + 3] < 160) continue; // skip transparent edges
        rs.push(data[i]);
        gs.push(data[i + 1]);
        bs.push(data[i + 2]);
      }
    }

    if (rs.length < 12) return fallback;
    rs.sort((a, b) => a - b);
    gs.sort((a, b) => a - b);
    bs.sort((a, b) => a - b);
    const mid = Math.floor(rs.length / 2);
    const r = rs[mid];
    const g = gs[mid];
    const b = bs[mid];
    return { r, g, b, css: `rgb(${r}, ${g}, ${b})` };
  } catch {
    return fallback;
  }
}

function loadImageElement(src) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.decoding = 'async';
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error(`Failed to load ${src}`));
    img.src = src;
  });
}

async function resolveBgColorForSrc(src) {
  if (bgColorCache.has(src)) return bgColorCache.get(src);
  try {
    const img = await loadImageElement(src);
    const color = sampleImageBackgroundColor(img);
    bgColorCache.set(src, color);
    return color;
  } catch {
    const fb = { r: 249, g: 245, b: 237, css: 'rgb(249, 245, 237)' };
    bgColorCache.set(src, fb);
    return fb;
  }
}

/* ============================================================================
   2D Fallback Grid Matching & View Toggle
   ============================================================================ */
function switchToGridView(showWebglWarning = false) {
  if (stageEl) stageEl.hidden = true;
  if (gridFallbackEl) gridFallbackEl.hidden = false;
  if (webglNoticeEl) webglNoticeEl.hidden = !showWebglWarning;
  document.querySelectorAll('[data-sr-bg-match="1"]').forEach((img) => {
    const applyMatch = () => {
      const col = sampleImageBackgroundColor(img);
      const wrap = img.closest('.sr-grid-card-img-btn');
      if (wrap) wrap.style.backgroundColor = col.css;
    };
    if (img.complete && img.naturalWidth > 0) applyMatch();
    else img.addEventListener('load', applyMatch, { once: true });
  });
}

function switchTo3dView() {
  if (!webglActive && !css3dActive) return;
  if (gridFallbackEl) gridFallbackEl.hidden = true;
  if (stageEl) stageEl.hidden = false;
  window.dispatchEvent(new Event('resize'));
}

if (viewToggleBtn) viewToggleBtn.addEventListener('click', () => switchToGridView(false));
if (backTo3dBtn) backTo3dBtn.addEventListener('click', switchTo3dView);

document.querySelectorAll('[data-sr-inspect]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const idx = parseInt(btn.getAttribute('data-sr-inspect') || '-1', 10);
    if (idx >= 0 && idx < ITEMS.length) openInspectModal(idx);
  });
});

if (dockToggleBtn && dockWrapEl && dockToggleLabel) {
  dockToggleBtn.addEventListener('click', () => {
    const collapsed = dockWrapEl.classList.toggle('is-collapsed');
    dockToggleBtn.setAttribute('aria-expanded', String(!collapsed));
    dockToggleLabel.textContent = collapsed ? 'Show Controls' : 'Hide Controls';
  });
}

/* ============================================================================
   Close-Up Inspection Modal + Smooth Zoom & Pan + Live Bag/Checkout
   ============================================================================ */
let zoomLevel = 1;
let panX = 0;
let panY = 0;
let isPanning = false;
let panStartX = 0;
let panStartY = 0;
let pinchStartDist = 0;
let pinchStartZoom = 1;

function applyZoomTransform() {
  const maxPanX = zoomLevel > 1 ? ((zoomLevel - 1) * zoomStage.clientWidth) / 2.1 : 0;
  const maxPanY = zoomLevel > 1 ? ((zoomLevel - 1) * zoomStage.clientHeight) / 2.1 : 0;
  panX = clamp(panX, -maxPanX, maxPanX);
  panY = clamp(panY, -maxPanY, maxPanY);
  modalImg.style.transform = `translate3d(${panX}px, ${panY}px, 0) scale(${zoomLevel})`;
  zoomSlider.value = String(zoomLevel);
  zoomValEl.textContent = `${zoomLevel.toFixed(1)}×`;
  zoomStage.classList.toggle('is-zoomed', zoomLevel > 1.01);
}

function setZoom(nextZoom) {
  zoomLevel = clamp(Math.round(nextZoom * 10) / 10, 1, 4);
  if (zoomLevel <= 1.01) {
    panX = 0;
    panY = 0;
  }
  applyZoomTransform();
}

function resetZoom() {
  zoomLevel = 1;
  panX = 0;
  panY = 0;
  applyZoomTransform();
}

zoomInBtn.addEventListener('click', () => setZoom(zoomLevel + 0.5));
zoomOutBtn.addEventListener('click', () => setZoom(zoomLevel - 0.5));
zoomResetBtn.addEventListener('click', resetZoom);
zoomSlider.addEventListener('input', () => setZoom(parseFloat(zoomSlider.value)));

zoomStage.addEventListener('wheel', (e) => {
  e.preventDefault();
  const delta = e.deltaY < 0 ? 0.25 : -0.25;
  setZoom(zoomLevel + delta);
}, { passive: false });

zoomStage.addEventListener('dblclick', () => {
  setZoom(zoomLevel > 1.2 ? 1 : 2.4);
});

zoomStage.addEventListener('pointerdown', (e) => {
  if (zoomLevel <= 1.01) return;
  isPanning = true;
  panStartX = e.clientX - panX;
  panStartY = e.clientY - panY;
  zoomStage.classList.add('is-panning');
  try { zoomStage.setPointerCapture(e.pointerId); } catch {}
});

zoomStage.addEventListener('pointermove', (e) => {
  if (!isPanning) return;
  panX = e.clientX - panStartX;
  panY = e.clientY - panStartY;
  applyZoomTransform();
});

const stopPan = () => {
  isPanning = false;
  zoomStage.classList.remove('is-panning');
};
zoomStage.addEventListener('pointerup', stopPan);
zoomStage.addEventListener('pointercancel', stopPan);

// Pinch-to-zoom on touch screens
zoomStage.addEventListener('touchstart', (e) => {
  if (e.touches.length === 2) {
    const dx = e.touches[0].clientX - e.touches[1].clientX;
    const dy = e.touches[0].clientY - e.touches[1].clientY;
    pinchStartDist = Math.hypot(dx, dy);
    pinchStartZoom = zoomLevel;
  }
}, { passive: true });

zoomStage.addEventListener('touchmove', (e) => {
  if (e.touches.length === 2 && pinchStartDist > 0) {
    e.preventDefault();
    const dx = e.touches[0].clientX - e.touches[1].clientX;
    const dy = e.touches[0].clientY - e.touches[1].clientY;
    const dist = Math.hypot(dx, dy);
    setZoom(pinchStartZoom * (dist / pinchStartDist));
  }
}, { passive: false });

function showModalFeedback(html, isOk) {
  modalFeedback.innerHTML = html;
  modalFeedback.className = `sr-modal-feedback ${isOk ? 'is-ok' : 'is-err'}`;
  modalFeedback.hidden = false;
}

function setActiveModalImage(src, alt) {
  resetZoom();
  modalImg.src = src;
  modalImg.alt = alt || '';
  resolveBgColorForSrc(src).then((col) => {
    modalViewer.style.backgroundColor = col.css;
    zoomStage.style.backgroundColor = col.css;
  });
}

function openInspectModal(index, from3d = false) {
  if (index < 0 || index >= ITEMS.length) return;
  activeInspectIndex = index;
  const item = ITEMS[index];

  modalFeedback.hidden = true;
  modalDivision.textContent = item.division_label;
  modalTitle.textContent = item.name;
  modalSku.textContent = `SKU: ${item.sku}${item.category_name ? ` · ${item.category_name}` : ''}`;
  modalPrice.textContent = item.price_formatted;

  if (item.mrp_formatted) {
    modalMrp.textContent = item.mrp_formatted;
    modalMrp.hidden = false;
  } else {
    modalMrp.hidden = true;
  }

  modalMeta.innerHTML = '';
  if (item.gold_purity) {
    const sp = document.createElement('span');
    sp.textContent = `Purity: ${item.gold_purity}`;
    modalMeta.appendChild(sp);
  }
  if (item.plating_type) {
    const sp = document.createElement('span');
    sp.textContent = `Finish: ${item.plating_type}`;
    modalMeta.appendChild(sp);
  }

  modalDesc.textContent = item.short_description || '';
  viewProductLink.href = item.product_url;
  pieceCounterEl.textContent = `${index + 1} / ${ITEMS.length}`;

  const gallery = Array.isArray(item.images) && item.images.length > 0
    ? item.images
    : [{ src: item.primary_image, alt: item.name }];
  setActiveModalImage(gallery[0].src, gallery[0].alt || item.name);

  if (gallery.length > 1) {
    modalThumbs.innerHTML = '';
    gallery.forEach((im, gi) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = `sr-modal-thumb ${gi === 0 ? 'is-active' : ''}`;
      btn.setAttribute('aria-label', `View photo ${gi + 1}`);
      const ti = document.createElement('img');
      ti.src = im.src;
      ti.alt = im.alt || item.name;
      btn.appendChild(ti);
      btn.addEventListener('click', () => {
        modalThumbs.querySelectorAll('.sr-modal-thumb').forEach((t) => t.classList.remove('is-active'));
        btn.classList.add('is-active');
        setActiveModalImage(im.src, im.alt || item.name);
      });
      modalThumbs.appendChild(btn);
    });
    modalThumbs.hidden = false;
  } else {
    modalThumbs.hidden = true;
  }

  if (item.is_real_gold) {
    modalStock.textContent = 'Made to Order · Custom Crafted';
    modalStock.className = 'sr-modal-stock';
    modalCartArea.hidden = true;
    modalEnquireArea.hidden = false;
    enquireBtn.href = item.enquiry_url;
    whatsappBtn.href = item.whatsapp_url;
  } else {
    const qty = Math.max(0, Number(item.stock_qty || 0));
    const inStock = qty > 0;
    modalStock.textContent = inStock ? `In Stock (${qty} available)` : 'Currently Out of Stock';
    modalStock.className = `sr-modal-stock ${inStock ? '' : 'is-out'}`;
    modalCartArea.hidden = false;
    modalEnquireArea.hidden = true;
    qtyInput.value = '1';
    qtyInput.max = String(Math.max(1, qty));
    addToBagBtn.disabled = !inStock;
    checkoutBtn.disabled = !inStock;
    addToBagBtn.textContent = inStock ? 'Add to Bag' : 'Out of Stock';
    checkoutBtn.textContent = 'Buy & Checkout';
  }

  modalEl.hidden = false;
  if (!from3d && typeof window.__srFocusDisplay === 'function') {
    window.__srFocusDisplay(index);
  }
}

function closeInspectModal() {
  modalEl.hidden = true;
  activeInspectIndex = -1;
}

modalClose.addEventListener('click', closeInspectModal);
modalBackdrop.addEventListener('click', closeInspectModal);

prevPieceBtn.addEventListener('click', () => {
  if (ITEMS.length === 0) return;
  const next = (activeInspectIndex - 1 + ITEMS.length) % ITEMS.length;
  openInspectModal(next, false);
});

nextPieceBtn.addEventListener('click', () => {
  if (ITEMS.length === 0) return;
  const next = (activeInspectIndex + 1) % ITEMS.length;
  openInspectModal(next, false);
});

qtyMinusBtn.addEventListener('click', () => {
  const v = Math.max(1, (parseInt(qtyInput.value, 10) || 1) - 1);
  qtyInput.value = String(v);
});

qtyPlusBtn.addEventListener('click', () => {
  const max = parseInt(qtyInput.max || '99', 10) || 99;
  const v = Math.min(max, (parseInt(qtyInput.value, 10) || 1) + 1);
  qtyInput.value = String(v);
});

async function submitShowroomCart(goToCheckout) {
  if (activeInspectIndex < 0 || activeInspectIndex >= ITEMS.length) return;
  const item = ITEMS[activeInspectIndex];
  if (item.is_real_gold) return;

  const qty = Math.max(1, parseInt(qtyInput.value, 10) || 1);
  addToBagBtn.disabled = true;
  checkoutBtn.disabled = true;
  const prevAddText = addToBagBtn.textContent;
  const prevChkText = checkoutBtn.textContent;
  if (goToCheckout) checkoutBtn.textContent = 'Redirecting...';
  else addToBagBtn.textContent = 'Adding...';

  const body = new URLSearchParams();
  body.set('csrf_token', CONFIG.csrfToken || '');
  body.set('action', 'add');
  body.set('product_id', String(item.id));
  body.set('quantity', String(qty));
  if (goToCheckout) body.set('buy_now', '1');

  try {
    const res = await fetch(CONFIG.cartEndpoint || 'actions/cart-actions.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
      },
      body: body.toString(),
      credentials: 'same-origin',
    });
    const data = await res.json().catch(() => ({ ok: false, error: 'Could not update your shopping bag.' }));

    if (typeof data.item_count === 'number') {
      updateSiteBagCount(data.item_count);
    }

    if (!res.ok || !data.ok) {
      showModalFeedback(escapeText(data.error || 'Could not add item to bag.'), false);
      return;
    }

    if (goToCheckout) {
      window.location.href = data.redirect || CONFIG.checkoutUrl || 'checkout.php';
      return;
    }

    const msg = escapeText(data.message || `${item.name} added to your shopping bag.`);
    showModalFeedback(`${msg} <a href="${CONFIG.checkoutUrl || 'checkout.php'}">Checkout &rarr;</a>`, true);
    showToast(`${msg} <a href="${CONFIG.cartUrl || 'cart.php'}">View Bag</a>`);
  } catch {
    showModalFeedback('Network error while adding to bag. Please try again.', false);
  } finally {
    addToBagBtn.disabled = false;
    checkoutBtn.disabled = false;
    addToBagBtn.textContent = prevAddText;
    checkoutBtn.textContent = prevChkText;
  }
}

addToBagBtn.addEventListener('click', () => submitShowroomCart(false));
checkoutBtn.addEventListener('click', () => submitShowroomCart(true));

/* ============================================================================
   Three.js 360° Luxury Jewellery Showroom Scene (WebGL 2 + WebGL 1)
   ============================================================================ */
function detectSoftwareGl(gl) {
  try {
    const dbg = gl.getExtension('WEBGL_debug_renderer_info');
    if (!dbg) return false;
    const rendererStr = String(gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) || '');
    return /SwiftShader|llvmpipe|Software|Basic Render/i.test(rendererStr);
  } catch {
    return false;
  }
}

function replaceWithFreshCanvas(currentCanvas) {
  if (!currentCanvas || !currentCanvas.parentNode) return currentCanvas;
  const fresh = currentCanvas.cloneNode(false);
  currentCanvas.parentNode.replaceChild(fresh, currentCanvas);
  canvasEl = fresh;
  return fresh;
}

function createWebGLRenderer() {
  const attempts = [
    () => ({ antialias: true, powerPreference: 'default', failIfMajorPerformanceCaveat: false }),
    () => ({ antialias: false, powerPreference: 'default', failIfMajorPerformanceCaveat: false }),
    () => {
      const gl1 = canvasEl.getContext('webgl', { antialias: false, failIfMajorPerformanceCaveat: false })
        || canvasEl.getContext('experimental-webgl', { antialias: false, failIfMajorPerformanceCaveat: false });
      return gl1 ? { context: gl1, antialias: false } : null;
    },
  ];
  for (let i = 0; i < attempts.length; i++) {
    if (i > 0) replaceWithFreshCanvas(canvasEl);
    try {
      const opts = attempts[i]();
      if (!opts) continue;
      const r = new THREE.WebGLRenderer({ canvas: canvasEl, ...opts });
      if (r && r.getContext()) return r;
    } catch (err) {
      console.warn(`WebGL init attempt ${i + 1} failed:`, err);
    }
  }
  return null;
}

function createMarbleFloorTexture() {
  const size = 512;
  const c = document.createElement('canvas');
  c.width = size;
  c.height = size;
  const ctx = c.getContext('2d');
  ctx.fillStyle = '#efe7d8';
  ctx.fillRect(0, 0, size, size);

  const half = size / 2;
  ctx.fillStyle = '#e8dfd0';
  ctx.fillRect(0, 0, half, half);
  ctx.fillRect(half, half, half, half);

  ctx.strokeStyle = 'rgba(176, 152, 118, 0.22)';
  ctx.lineWidth = 1.6;
  for (let v = 0; v < 22; v++) {
    ctx.beginPath();
    let sx = (v * 73) % size;
    let sy = (v * 41) % size;
    ctx.moveTo(sx, sy);
    for (let s = 0; s < 5; s++) {
      sx += 26 + ((v + s) % 4) * 14;
      sy += (s % 2 === 0 ? 18 : -14) + ((v * 3) % 10);
      ctx.lineTo(sx, sy);
    }
    ctx.stroke();
  }

  ctx.strokeStyle = 'rgba(196, 156, 74, 0.32)';
  ctx.lineWidth = 2;
  ctx.strokeRect(1, 1, half - 2, half - 2);
  ctx.strokeRect(half + 1, 1, half - 2, half - 2);
  ctx.strokeRect(1, half + 1, half - 2, half - 2);
  ctx.strokeRect(half + 1, half + 1, half - 2, half - 2);

  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.wrapS = THREE.RepeatWrapping;
  tex.wrapT = THREE.RepeatWrapping;
  tex.repeat.set(9, 9);
  return tex;
}

function createSignTexture(title, subtitle) {
  const c = document.createElement('canvas');
  c.width = 1024;
  c.height = 256;
  const ctx = c.getContext('2d');

  const grad = ctx.createLinearGradient(0, 0, 1024, 256);
  grad.addColorStop(0, '#360712');
  grad.addColorStop(0.5, '#591021');
  grad.addColorStop(1, '#360712');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 1024, 256);

  ctx.strokeStyle = '#dbaf4e';
  ctx.lineWidth = 6;
  ctx.strokeRect(16, 16, 992, 224);
  ctx.strokeStyle = 'rgba(252, 230, 164, 0.45)';
  ctx.lineWidth = 2;
  ctx.strokeRect(28, 28, 968, 200);

  ctx.fillStyle = '#fce6a4';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.font = '700 66px "Cormorant Garamond", Georgia, serif';
  ctx.fillText(title, 512, 106);

  ctx.fillStyle = '#f5e6c5';
  ctx.font = '600 26px "Plus Jakarta Sans", Arial, sans-serif';
  ctx.fillText(subtitle, 512, 178);

  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

function createPlaqueTexture(item, bgRgb) {
  const c = document.createElement('canvas');
  c.width = 512;
  c.height = 112;
  const ctx = c.getContext('2d');

  ctx.fillStyle = '#2d0810';
  ctx.fillRect(0, 0, 512, 112);
  ctx.strokeStyle = '#dbaf4e';
  ctx.lineWidth = 4;
  ctx.strokeRect(5, 5, 502, 102);

  ctx.fillStyle = bgRgb ? bgRgb.css : '#f9f5ed';
  ctx.fillRect(16, 18, 6, 76);

  const cleanName = item.name.length > 28 ? `${item.name.slice(0, 26)}…` : item.name;
  ctx.fillStyle = '#fff8ea';
  ctx.textAlign = 'left';
  ctx.font = '600 28px "Cormorant Garamond", Georgia, serif';
  ctx.fillText(cleanName, 36, 46);

  ctx.fillStyle = '#fce6a4';
  ctx.font = '700 24px "Plus Jakarta Sans", Arial, sans-serif';
  ctx.fillText(item.price_formatted, 36, 84);

  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

function createMatchedDisplayCanvas(img, bgRgb) {
  const size = 512;
  const c = document.createElement('canvas');
  c.width = size;
  c.height = size;
  const ctx = c.getContext('2d');

  ctx.fillStyle = bgRgb.css;
  ctx.fillRect(0, 0, size, size);

  const pad = 28;
  const maxW = size - pad * 2;
  const maxH = size - pad * 2;
  const ratio = Math.min(maxW / img.naturalWidth, maxH / img.naturalHeight);
  const dw = img.naturalWidth * ratio;
  const dh = img.naturalHeight * ratio;
  const dx = (size - dw) / 2;
  const dy = (size - dh) / 2;

  ctx.drawImage(img, dx, dy, dw, dh);

  const grad = ctx.createRadialGradient(size / 2, size / 2, size * 0.36, size / 2, size / 2, size * 0.56);
  grad.addColorStop(0, `rgba(${bgRgb.r}, ${bgRgb.g}, ${bgRgb.b}, 0)`);
  grad.addColorStop(1, `rgba(${bgRgb.r}, ${bgRgb.g}, ${bgRgb.b}, 0.96)`);
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, size, size);

  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.needsUpdate = true;
  return tex;
}

function buildChandelier(isWebGL2) {
  const g = new THREE.Group();
  const goldMat = new THREE.MeshStandardMaterial({
    color: 0xd9af52,
    metalness: 0.9,
    roughness: 0.24,
  });
  const bulbMat = new THREE.MeshStandardMaterial({
    color: 0xfff3d1,
    emissive: 0xffd584,
    emissiveIntensity: 1.6,
    roughness: 0.2,
  });
  const crystalMat = isWebGL2
    ? new THREE.MeshPhysicalMaterial({
        color: 0xfff9f0,
        roughness: 0.08,
        metalness: 0.05,
        transparent: true,
        opacity: 0.72,
        depthWrite: false,
      })
    : new THREE.MeshStandardMaterial({
        color: 0xfff9f0,
        roughness: 0.12,
        metalness: 0.15,
        transparent: true,
        opacity: 0.7,
        depthWrite: false,
      });

  const rod = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 1.35, 12), goldMat);
  rod.position.y = 0.68;
  g.add(rod);

  const canopy = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.14, 0.12, 20), goldMat);
  canopy.position.y = 1.32;
  g.add(canopy);

  const tiers = [
    { r: 1.15, y: 0.0, count: 14 },
    { r: 0.68, y: -0.38, count: 10 },
  ];
  tiers.forEach((tier) => {
    const ring = new THREE.Mesh(new THREE.TorusGeometry(tier.r, 0.04, 12, 48), goldMat);
    ring.rotation.x = Math.PI / 2;
    ring.position.y = tier.y;
    g.add(ring);

    for (let i = 0; i < tier.count; i++) {
      const a = (i / tier.count) * Math.PI * 2;
      const x = Math.cos(a) * tier.r;
      const z = Math.sin(a) * tier.r;

      const bulb = new THREE.Mesh(new THREE.SphereGeometry(0.045, 10, 10), bulbMat);
      bulb.position.set(x, tier.y + 0.06, z);
      g.add(bulb);

      const drop = new THREE.Mesh(new THREE.OctahedronGeometry(0.06, 0), crystalMat);
      drop.scale.set(0.7, 1.65, 0.7);
      drop.position.set(x, tier.y - 0.13, z);
      g.add(drop);
    }
  });

  const finial = new THREE.Mesh(new THREE.OctahedronGeometry(0.11, 0), crystalMat);
  finial.scale.set(0.85, 1.4, 0.85);
  finial.position.y = -0.62;
  g.add(finial);

  return g;
}

function getDisplaySlots() {
  const slots = [];
  const wallZs = [-5.2, -1.7, 1.8, 5.3];

  wallZs.forEach((z) => {
    slots.push({ x: -7.1, z, rotY: Math.PI / 2, standDist: 2.35, kind: 'wall' });
  });
  wallZs.forEach((z) => {
    slots.push({ x: 7.1, z, rotY: -Math.PI / 2, standDist: 2.35, kind: 'wall' });
  });
  slots.push({ x: 0, z: -1.45, rotY: Math.PI, standDist: 2.2, kind: 'island' });
  slots.push({ x: 0, z: 1.45, rotY: 0, standDist: 2.2, kind: 'island' });
  slots.push({ x: -1.55, z: 0, rotY: -Math.PI / 2, standDist: 2.25, kind: 'island' });
  slots.push({ x: 1.55, z: 0, rotY: Math.PI / 2, standDist: 2.25, kind: 'island' });

  return slots;
}

function createVitrineGroup(item, index, slot, sharedMats, maxAniso) {
  const group = new THREE.Group();
  group.position.set(slot.x, 0, slot.z);
  group.rotation.y = slot.rotY;

  const isWall = slot.kind === 'wall';
  const baseW = isWall ? 1.85 : 1.45;
  const baseD = isWall ? 1.05 : 1.05;
  const plinthH = 1.08;
  const caseH = 1.42;

  const foot = new THREE.Mesh(new THREE.BoxGeometry(baseW + 0.14, 0.12, baseD + 0.14), sharedMats.gold);
  foot.position.y = 0.06;
  foot.receiveShadow = true;
  group.add(foot);

  const plinth = new THREE.Mesh(new THREE.BoxGeometry(baseW, plinthH - 0.12, baseD), sharedMats.burgundyLacquer);
  plinth.position.y = 0.12 + (plinthH - 0.12) / 2;
  plinth.castShadow = true;
  plinth.receiveShadow = true;
  group.add(plinth);

  const collar = new THREE.Mesh(new THREE.BoxGeometry(baseW + 0.08, 0.07, baseD + 0.08), sharedMats.gold);
  collar.position.y = plinthH + 0.035;
  group.add(collar);

  const interiorMat = new THREE.MeshStandardMaterial({
    color: 0xf6f0e4,
    roughness: 0.72,
    metalness: 0.02,
  });

  const deck = new THREE.Mesh(new THREE.BoxGeometry(baseW - 0.06, 0.06, baseD - 0.06), interiorMat);
  deck.position.y = plinthH + 0.1;
  group.add(deck);

  const backPanel = new THREE.Mesh(new THREE.BoxGeometry(baseW - 0.1, caseH - 0.12, 0.08), interiorMat);
  backPanel.position.set(0, plinthH + 0.1 + caseH / 2, -baseD / 2 + 0.12);
  group.add(backPanel);

  // Subtle decorative velvet bust silhouette stand inside the vitrine
  const dummyMat = new THREE.MeshStandardMaterial({ color: item.is_real_gold ? 0x4b0d1b : 0x3b1a23, roughness: 0.88 });
  const standStem = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.03, 0.28, 12), sharedMats.gold);
  standStem.position.set(baseW * 0.34, plinthH + 0.26, -0.2);
  group.add(standStem);
  const standFoot = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.11, 0.03, 14), sharedMats.gold);
  standFoot.position.set(baseW * 0.34, plinthH + 0.145, -0.2);
  group.add(standFoot);
  const bustTop = new THREE.Mesh(new THREE.ConeGeometry(0.11, 0.24, 16), dummyMat);
  bustTop.rotation.z = Math.PI;
  bustTop.position.set(baseW * 0.34, plinthH + 0.45, -0.2);
  group.add(bustTop);

  // Jewellery Image Display Frame (filled seamlessly with sampled photo background color)
  const artW = isWall ? 1.06 : 0.96;
  const artH = isWall ? 1.06 : 0.96;
  const frameOuter = new THREE.Mesh(
    new THREE.BoxGeometry(artW + 0.07, artH + 0.07, 0.045),
    sharedMats.gold
  );
  frameOuter.position.set(0, plinthH + 0.16 + artH / 2, 0.04);
  frameOuter.rotation.x = -0.07;
  group.add(frameOuter);

  const photoMat = new THREE.MeshStandardMaterial({
    color: 0xffffff,
    roughness: 0.45,
    metalness: 0.02,
    emissive: 0xffffff,
    emissiveIntensity: 0.16,
  });
  const photoPlane = new THREE.Mesh(new THREE.PlaneGeometry(artW, artH), photoMat);
  photoPlane.position.set(0, plinthH + 0.16 + artH / 2, 0.068);
  photoPlane.rotation.x = -0.07;
  photoPlane.userData = { showroomIndex: index };
  group.add(photoPlane);

  const ledBar = new THREE.Mesh(
    new THREE.BoxGeometry(baseW - 0.18, 0.035, 0.08),
    sharedMats.ledWarm
  );
  ledBar.position.set(0, plinthH + caseH + 0.02, 0.1);
  group.add(ledBar);

  const cap = new THREE.Mesh(new THREE.BoxGeometry(baseW + 0.06, 0.08, baseD + 0.06), sharedMats.gold);
  cap.position.y = plinthH + caseH + 0.08;
  group.add(cap);

  const glassHood = new THREE.Mesh(
    new THREE.BoxGeometry(baseW - 0.02, caseH, baseD - 0.02),
    sharedMats.glass
  );
  glassHood.position.y = plinthH + 0.08 + caseH / 2;
  glassHood.renderOrder = 4;
  group.add(glassHood);

  const mGeo = new THREE.BoxGeometry(0.028, caseH, 0.028);
  [[-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(([sx, sz]) => {
    const m = new THREE.Mesh(mGeo, sharedMats.gold);
    m.position.set(sx * (baseW / 2 - 0.02), plinthH + 0.08 + caseH / 2, sz * (baseD / 2 - 0.02));
    group.add(m);
  });

  const plaqueMat = new THREE.MeshStandardMaterial({
    map: createPlaqueTexture(item, null),
    roughness: 0.35,
    metalness: 0.15,
  });
  const plaque = new THREE.Mesh(new THREE.PlaneGeometry(baseW * 0.78, 0.28), plaqueMat);
  plaque.position.set(0, 0.72, baseD / 2 + 0.012);
  plaque.userData = { showroomIndex: index };
  group.add(plaque);

  const hitMesh = new THREE.Mesh(
    new THREE.BoxGeometry(baseW, plinthH + caseH, baseD),
    new THREE.MeshBasicMaterial({ visible: false })
  );
  hitMesh.position.y = (plinthH + caseH) / 2;
  hitMesh.userData = { showroomIndex: index };
  group.add(hitMesh);

  loadImageElement(item.primary_image)
    .then((img) => {
      const rgb = sampleImageBackgroundColor(img);
      bgColorCache.set(item.primary_image, rgb);

      const tex = createMatchedDisplayCanvas(img, rgb);
      tex.anisotropy = Math.min(8, maxAniso || 1);
      photoMat.map = tex;
      photoMat.emissiveMap = tex;
      photoMat.needsUpdate = true;

      interiorMat.color.setRGB(rgb.r / 255, rgb.g / 255, rgb.b / 255);
      interiorMat.needsUpdate = true;

      if (plaqueMat.map) plaqueMat.map.dispose();
      plaqueMat.map = createPlaqueTexture(item, rgb);
      plaqueMat.needsUpdate = true;

      if (typeof window.__srRequestRender === 'function') window.__srRequestRender();
    })
    .catch(() => {
      // keep clean ivory interior if an image fails to load
    });

  const forward = new THREE.Vector3(0, 0, 1).applyAxisAngle(new THREE.Vector3(0, 1, 0), slot.rotY);
  const focusCamPos = new THREE.Vector3(
    slot.x + forward.x * slot.standDist,
    1.76,
    slot.z + forward.z * slot.standDist
  );
  const lookAtPos = new THREE.Vector3(slot.x, plinthH + 0.16 + artH / 2, slot.z);

  return { group, hitMesh, focusCamPos, lookAtPos, item, index };
}

function initShowroom3D() {
  if (!canvasEl || !stageEl || !THREE) return false;

  const renderer = createWebGLRenderer();
  if (!renderer) return false;

  const gl = renderer.getContext();
  if (!gl) return false;

  const isWebGL2 = Boolean(renderer.capabilities && renderer.capabilities.isWebGL2);
  const isSoftwareGl = detectSoftwareGl(gl);
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, isSoftwareGl ? 1 : 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.06;
  renderer.shadowMap.enabled = !isSoftwareGl && isWebGL2;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;

  const maxAniso = renderer.capabilities && renderer.capabilities.getMaxAnisotropy
    ? renderer.capabilities.getMaxAnisotropy()
    : 1;

  // Declare loop & input state BEFORE any listener, resize, or helper calls requestRender()
  let rafId = null;
  let lastTs = performance.now();
  let sceneReady = false;
  let walkRingFade = 0;
  let walkRing = null;
  const keys = new Set();
  const dpadState = { forward: false, back: false, left: false, right: false };

  const scene = new THREE.Scene();
  scene.background = new THREE.Color(0xefe6d8);
  scene.fog = new THREE.FogExp2(0xefe6d8, 0.017);

  if (isWebGL2 && !isSoftwareGl) {
    try {
      const pmrem = new THREE.PMREMGenerator(renderer);
      const envScene = buildBoutiqueReflectionEnv();
      scene.environment = pmrem.fromScene(envScene, 0.04).texture;
      envScene.traverse((obj) => {
        if (obj.geometry) obj.geometry.dispose();
        if (obj.material) obj.material.dispose();
      });
      pmrem.dispose();
    } catch {
      // Non-fatal: direct showroom lights still illuminate everything cleanly
    }
  }

  const camera = new THREE.PerspectiveCamera(58, 16 / 9, 0.12, 80);

  const camState = {
    x: 0,
    z: 6.9,
    y: 1.66,
    yaw: 0,
    pitch: -0.02,
    targetX: 0,
    targetZ: 6.9,
    targetYaw: 0,
    targetPitch: -0.02,
  };

  function applyCameraPose() {
    camera.position.set(camState.x, camState.y, camState.z);
    camera.rotation.order = 'YXZ';
    camera.rotation.y = camState.yaw;
    camera.rotation.x = camState.pitch;
  }

  function clampInsideShowroom(x, z) {
    let nx = clamp(x, -5.65, 5.65);
    let nz = clamp(z, -6.9, 7.6);
    const islandHalfX = 2.25;
    const islandHalfZ = 2.15;
    if (Math.abs(nx) < islandHalfX && Math.abs(nz) < islandHalfZ) {
      const dx = islandHalfX - Math.abs(nx);
      const dz = islandHalfZ - Math.abs(nz);
      if (dx < dz) nx = nx >= 0 ? islandHalfX : -islandHalfX;
      else nz = nz >= 0 ? islandHalfZ : -islandHalfZ;
    }
    return { x: nx, z: nz };
  }

  const hemi = new THREE.HemisphereLight(0xfff6e8, 0x8f7965, isWebGL2 ? 0.92 : 1.15);
  scene.add(hemi);

  const keyLight = new THREE.DirectionalLight(0xfff1d6, isWebGL2 ? 0.85 : 1.0);
  keyLight.position.set(4, 9, 6);
  if (!isSoftwareGl && isWebGL2) {
    keyLight.castShadow = true;
    keyLight.shadow.mapSize.set(1024, 1024);
    keyLight.shadow.camera.near = 1;
    keyLight.shadow.camera.far = 28;
    keyLight.shadow.camera.left = -10;
    keyLight.shadow.camera.right = 10;
    keyLight.shadow.camera.top = 10;
    keyLight.shadow.camera.bottom = -10;
    keyLight.shadow.bias = -0.0005;
  }
  scene.add(keyLight);

  const chandelierLight = new THREE.PointLight(0xffdca0, 14, 24, 1.5);
  chandelierLight.position.set(0, 4.1, 0);
  scene.add(chandelierLight);

  const backWash = new THREE.PointLight(0xffe6bd, 9, 16, 1.6);
  backWash.position.set(0, 3.6, -5.8);
  scene.add(backWash);

  const sharedMats = {
    gold: new THREE.MeshStandardMaterial({ color: 0xd4a648, metalness: isWebGL2 ? 0.86 : 0.65, roughness: 0.28 }),
    burgundyLacquer: new THREE.MeshStandardMaterial({ color: 0x4b0d1b, roughness: 0.34, metalness: 0.14 }),
    burgundyVelvet: new THREE.MeshStandardMaterial({ color: 0x561020, roughness: 0.88, metalness: 0.04 }),
    wallIvory: new THREE.MeshStandardMaterial({ color: 0xf4ede0, roughness: 0.78, metalness: 0.02 }),
    ceiling: new THREE.MeshStandardMaterial({ color: 0xfaf5eb, roughness: 0.86, metalness: 0.0 }),
    ledWarm: new THREE.MeshStandardMaterial({
      color: 0xfff8e6,
      emissive: 0xffdea1,
      emissiveIntensity: 1.5,
      roughness: 0.25,
    }),
    glass: isWebGL2
      ? new THREE.MeshPhysicalMaterial({
          color: 0xffffff,
          roughness: 0.08,
          metalness: 0.04,
          transparent: true,
          opacity: 0.16,
          clearcoat: 1.0,
          clearcoatRoughness: 0.06,
          depthWrite: false,
          side: THREE.DoubleSide,
        })
      : new THREE.MeshStandardMaterial({
          color: 0xffffff,
          roughness: 0.1,
          metalness: 0.08,
          transparent: true,
          opacity: 0.14,
          depthWrite: false,
          side: THREE.DoubleSide,
        }),
  };

  const roomW = 16.4;
  const roomD = 17.6;
  const wallH = 5.4;

  const marbleTex = createMarbleFloorTexture();
  marbleTex.anisotropy = Math.min(8, maxAniso || 1);
  const floorMat = new THREE.MeshStandardMaterial({
    map: marbleTex,
    roughness: 0.22,
    metalness: 0.06,
  });
  const floorMesh = new THREE.Mesh(new THREE.PlaneGeometry(roomW, roomD), floorMat);
  floorMesh.rotation.x = -Math.PI / 2;
  floorMesh.receiveShadow = true;
  scene.add(floorMesh);

  const medallion = new THREE.Mesh(new THREE.RingGeometry(2.6, 2.74, 64), sharedMats.gold);
  medallion.rotation.x = -Math.PI / 2;
  medallion.position.y = 0.006;
  scene.add(medallion);

  const outerMedallion = new THREE.Mesh(new THREE.RingGeometry(4.0, 4.06, 64), sharedMats.gold);
  outerMedallion.rotation.x = -Math.PI / 2;
  outerMedallion.position.y = 0.005;
  scene.add(outerMedallion);

  walkRing = new THREE.Mesh(
    new THREE.RingGeometry(0.18, 0.25, 32),
    new THREE.MeshBasicMaterial({ color: 0xc89b3c, side: THREE.DoubleSide, transparent: true, opacity: 0 })
  );
  walkRing.rotation.x = -Math.PI / 2;
  walkRing.position.y = 0.015;
  scene.add(walkRing);

  const wallConfigs = [
    { x: 0, z: -roomD / 2, w: roomW, ry: 0 },
    { x: 0, z: roomD / 2, w: roomW, ry: Math.PI },
    { x: -roomW / 2, z: 0, w: roomD, ry: Math.PI / 2 },
    { x: roomW / 2, z: 0, w: roomD, ry: -Math.PI / 2 },
  ];
  wallConfigs.forEach((wc) => {
    const wg = new THREE.Group();
    wg.position.set(wc.x, 0, wc.z);
    wg.rotation.y = wc.ry;

    const wall = new THREE.Mesh(new THREE.BoxGeometry(wc.w, wallH, 0.2), sharedMats.wallIvory);
    wall.position.y = wallH / 2;
    wall.receiveShadow = true;
    wg.add(wall);

    const wainscot = new THREE.Mesh(new THREE.BoxGeometry(wc.w - 0.1, 0.92, 0.26), sharedMats.burgundyVelvet);
    wainscot.position.y = 0.46;
    wg.add(wainscot);

    const dado = new THREE.Mesh(new THREE.BoxGeometry(wc.w, 0.07, 0.3), sharedMats.gold);
    dado.position.y = 0.94;
    wg.add(dado);

    const cornice = new THREE.Mesh(new THREE.BoxGeometry(wc.w, 0.14, 0.38), sharedMats.gold);
    cornice.position.y = wallH - 0.14;
    wg.add(cornice);

    const pilasterCount = 5;
    for (let i = 0; i < pilasterCount; i++) {
      const px = -wc.w / 2 + 0.6 + (i * (wc.w - 1.2)) / (pilasterCount - 1);
      const pil = new THREE.Mesh(new THREE.BoxGeometry(0.32, wallH, 0.28), sharedMats.wallIvory);
      pil.position.set(px, wallH / 2, 0.05);
      wg.add(pil);
      const cap = new THREE.Mesh(new THREE.BoxGeometry(0.38, 0.12, 0.34), sharedMats.gold);
      cap.position.set(px, wallH - 0.25, 0.06);
      wg.add(cap);
    }

    scene.add(wg);
  });

  const signTex = createSignTexture(
    (CONFIG.brandName || 'RATNAMAHAL').toUpperCase(),
    (CONFIG.salonTitle || 'Grand Royal Showroom').toUpperCase()
  );
  signTex.anisotropy = Math.min(8, maxAniso || 1);
  const signMat = new THREE.MeshStandardMaterial({
    map: signTex,
    roughness: 0.32,
    metalness: 0.15,
    emissive: 0xffffff,
    emissiveMap: signTex,
    emissiveIntensity: 0.2,
  });
  const signBoard = new THREE.Mesh(new THREE.BoxGeometry(5.8, 1.45, 0.12), signMat);
  signBoard.position.set(0, 3.25, -roomD / 2 + 0.2);
  scene.add(signBoard);

  const ceilingMesh = new THREE.Mesh(new THREE.PlaneGeometry(roomW, roomD), sharedMats.ceiling);
  ceilingMesh.rotation.x = Math.PI / 2;
  ceilingMesh.position.y = wallH;
  scene.add(ceilingMesh);

  const coveRing = new THREE.Mesh(new THREE.TorusGeometry(3.2, 0.06, 10, 64), sharedMats.ledWarm);
  coveRing.rotation.x = Math.PI / 2;
  coveRing.position.y = wallH - 0.08;
  scene.add(coveRing);

  const chandelier = buildChandelier(isWebGL2);
  chandelier.position.set(0, 4.02, 0);
  scene.add(chandelier);

  const islandCore = new THREE.Mesh(new THREE.BoxGeometry(1.75, 2.75, 1.75), sharedMats.burgundyVelvet);
  islandCore.position.set(0, 1.375, 0);
  islandCore.receiveShadow = true;
  scene.add(islandCore);
  const islandGoldBase = new THREE.Mesh(new THREE.BoxGeometry(1.9, 0.16, 1.9), sharedMats.gold);
  islandGoldBase.position.set(0, 0.08, 0);
  scene.add(islandGoldBase);
  const islandGoldTop = new THREE.Mesh(new THREE.BoxGeometry(1.95, 0.14, 1.95), sharedMats.gold);
  islandGoldTop.position.set(0, 2.78, 0);
  scene.add(islandGoldTop);

  const slots = getDisplaySlots();
  const displays = [];
  const hitMeshes = [];

  ITEMS.slice(0, slots.length).forEach((item, idx) => {
    const d = createVitrineGroup(item, idx, slots[idx], sharedMats, maxAniso);
    scene.add(d.group);
    displays.push(d);
    hitMeshes.push(d.hitMesh);
  });

  window.__srFocusDisplay = (index) => {
    const d = displays[index];
    if (!d) return;
    const clamped = clampInsideShowroom(d.focusCamPos.x, d.focusCamPos.z);
    camState.targetX = clamped.x;
    camState.targetZ = clamped.z;
    const dx = d.lookAtPos.x - clamped.x;
    const dz = d.lookAtPos.z - clamped.z;
    camState.targetYaw = Math.atan2(-dx, -dz);
    const dist = Math.hypot(dx, dz) || 1;
    camState.targetPitch = clamp(Math.atan2(d.lookAtPos.y - camState.y, dist), -0.45, 0.45);
    requestRender();
  };

  const zones = {
    entrance: { x: 0, z: 6.9, yaw: 0, pitch: -0.02 },
    island: { x: 0, z: 4.15, yaw: 0, pitch: -0.03 },
    left: { x: -4.2, z: 0.2, yaw: Math.PI / 2, pitch: -0.02 },
    right: { x: 4.2, z: 0.2, yaw: -Math.PI / 2, pitch: -0.02 },
    back: { x: 0, z: -5.6, yaw: Math.PI, pitch: -0.04 },
  };

  function jumpToZone(key) {
    const z = zones[key] || zones.entrance;
    camState.targetX = z.x;
    camState.targetZ = z.z;
    camState.targetYaw = z.yaw;
    camState.targetPitch = z.pitch;
    document.querySelectorAll('[data-sr-zone]').forEach((b) => {
      b.classList.toggle('is-active', b.getAttribute('data-sr-zone') === key);
    });
    requestRender();
  }

  document.querySelectorAll('[data-sr-zone]').forEach((btn) => {
    btn.addEventListener('click', () => jumpToZone(btn.getAttribute('data-sr-zone') || 'entrance'));
  });
  if (resetCamBtn) resetCamBtn.addEventListener('click', () => jumpToZone('entrance'));

  function requestRender() {
    if (!sceneReady || rafId !== null) return;
    lastTs = performance.now();
    rafId = requestAnimationFrame(tick);
  }
  window.__srRequestRender = requestRender;

  function handleResize() {
    const w = Math.max(1, stageEl.clientWidth);
    const h = Math.max(1, stageEl.clientHeight);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    renderer.setSize(w, h, false);
    requestRender();
  }
  window.addEventListener('resize', handleResize);
  if (typeof ResizeObserver === 'function') {
    const ro = new ResizeObserver(handleResize);
    ro.observe(stageEl);
  }
  handleResize();

  const raycaster = new THREE.Raycaster();
  const pointerNdc = new THREE.Vector2();
  let isDragging = false;
  let dragMoved = false;
  let downX = 0;
  let downY = 0;
  let lastX = 0;
  let lastY = 0;
  let lastHoverCheck = 0;

  function dismissHint() {
    if (hintBarEl && !hintBarEl.classList.contains('is-hidden')) {
      hintBarEl.classList.add('is-hidden');
    }
  }

  function updatePointerNdc(e) {
    const rect = canvasEl.getBoundingClientRect();
    pointerNdc.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
    pointerNdc.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
  }

  canvasEl.addEventListener('pointerdown', (e) => {
    isDragging = true;
    dragMoved = false;
    downX = e.clientX;
    downY = e.clientY;
    lastX = e.clientX;
    lastY = e.clientY;
    try { canvasEl.setPointerCapture(e.pointerId); } catch {}
    dismissHint();
  });

  canvasEl.addEventListener('pointermove', (e) => {
    if (isDragging) {
      const dx = e.clientX - lastX;
      const dy = e.clientY - lastY;
      lastX = e.clientX;
      lastY = e.clientY;
      if (Math.hypot(e.clientX - downX, e.clientY - downY) > 6) {
        dragMoved = true;
      }
      const sensitivity = 0.0042;
      camState.targetYaw += dx * sensitivity;
      camState.targetPitch = clamp(camState.targetPitch + dy * sensitivity, -0.58, 0.58);
      requestRender();
      if (hoverTagEl) hoverTagEl.hidden = true;
      return;
    }

    const now = performance.now();
    if (now - lastHoverCheck < 55 || !modalEl.hidden) return;
    lastHoverCheck = now;
    updatePointerNdc(e);
    raycaster.setFromCamera(pointerNdc, camera);
    const hits = raycaster.intersectObjects(hitMeshes, false);
    if (hits.length > 0 && hoverTagEl) {
      const idx = hits[0].object.userData.showroomIndex;
      const item = ITEMS[idx];
      if (item) {
        canvasEl.style.cursor = 'pointer';
        const rect = stageEl.getBoundingClientRect();
        hoverTagEl.innerHTML = `<strong>${escapeText(item.name)}</strong>${escapeText(item.price_formatted)} · Click to zoom`;
        hoverTagEl.style.left = `${clamp(e.clientX - rect.left, 90, rect.width - 90)}px`;
        hoverTagEl.style.top = `${clamp(e.clientY - rect.top, 55, rect.height - 80)}px`;
        hoverTagEl.hidden = false;
        return;
      }
    }
    canvasEl.style.cursor = 'grab';
    if (hoverTagEl) hoverTagEl.hidden = true;
  });

  canvasEl.addEventListener('pointerup', (e) => {
    const wasClick = isDragging && !dragMoved;
    isDragging = false;
    if (!wasClick) return;

    updatePointerNdc(e);
    raycaster.setFromCamera(pointerNdc, camera);

    const vitHits = raycaster.intersectObjects(hitMeshes, false);
    if (vitHits.length > 0) {
      const idx = vitHits[0].object.userData.showroomIndex;
      if (typeof idx === 'number' && idx >= 0 && idx < ITEMS.length) {
        window.__srFocusDisplay(idx);
        openInspectModal(idx, true);
        return;
      }
    }

    const floorHits = raycaster.intersectObject(floorMesh, false);
    if (floorHits.length > 0) {
      const p = floorHits[0].point;
      const next = clampInsideShowroom(p.x, p.z);
      camState.targetX = next.x;
      camState.targetZ = next.z;
      walkRing.position.set(next.x, 0.015, next.z);
      walkRingFade = 1.0;
      requestRender();
    }
  });

  canvasEl.addEventListener('pointercancel', () => { isDragging = false; });

  canvasEl.addEventListener('wheel', (e) => {
    if (!modalEl.hidden) return;
    e.preventDefault();
    dismissHint();
    const dir = e.deltaY < 0 ? 1 : -1;
    const step = 0.72 * dir;
    const next = clampInsideShowroom(
      camState.targetX - Math.sin(camState.targetYaw) * step,
      camState.targetZ - Math.cos(camState.targetYaw) * step
    );
    camState.targetX = next.x;
    camState.targetZ = next.z;
    requestRender();
  }, { passive: false });

  window.addEventListener('keydown', (e) => {
    if (e.target && /^(INPUT|TEXTAREA|SELECT)$/i.test(e.target.tagName)) return;
    if (e.key === 'Escape' && !modalEl.hidden) {
      closeInspectModal();
      return;
    }
    if ((e.key === 'h' || e.key === 'H') && modalEl.hidden && dockToggleBtn) {
      dockToggleBtn.click();
      return;
    }
    keys.add(e.code);
    requestRender();
  });
  window.addEventListener('keyup', (e) => keys.delete(e.code));

  document.querySelectorAll('[data-sr-move]').forEach((btn) => {
    const dir = btn.getAttribute('data-sr-move');
    const start = () => { dpadState[dir] = true; dismissHint(); requestRender(); };
    const stop = () => { dpadState[dir] = false; };
    btn.addEventListener('pointerdown', start);
    btn.addEventListener('pointerup', stop);
    btn.addEventListener('pointerleave', stop);
    btn.addEventListener('pointercancel', stop);
  });

  canvasEl.addEventListener('webglcontextlost', (e) => {
    e.preventDefault();
    console.warn('WebGL context lost — switching to CSS 3D showroom.');
    webglActive = false;
    if (!initShowroomCSS3D()) {
      switchToGridView(true);
    }
  });

  function tick(ts) {
    rafId = null;
    const dt = Math.min(0.05, Math.max(0.001, (ts - lastTs) / 1000));
    lastTs = ts;

    let moving = false;
    if (modalEl.hidden) {
      const walkSpeed = 3.8 * dt;
      const turnSpeed = 1.65 * dt;
      let moveF = 0;
      let moveS = 0;

      if (keys.has('KeyW') || keys.has('ArrowUp') || dpadState.forward) moveF += 1;
      if (keys.has('KeyS') || keys.has('ArrowDown') || dpadState.back) moveF -= 1;
      if (keys.has('KeyA') || dpadState.left) moveS -= 1;
      if (keys.has('KeyD') || dpadState.right) moveS += 1;
      if (keys.has('ArrowLeft') || keys.has('KeyQ')) { camState.targetYaw += turnSpeed; moving = true; }
      if (keys.has('ArrowRight') || keys.has('KeyE')) { camState.targetYaw -= turnSpeed; moving = true; }

      if (moveF !== 0 || moveS !== 0) {
        const fx = -Math.sin(camState.targetYaw);
        const fz = -Math.cos(camState.targetYaw);
        const rx = Math.cos(camState.targetYaw);
        const rz = -Math.sin(camState.targetYaw);
        const next = clampInsideShowroom(
          camState.targetX + (fx * moveF + rx * moveS) * walkSpeed,
          camState.targetZ + (fz * moveF + rz * moveS) * walkSpeed
        );
        camState.targetX = next.x;
        camState.targetZ = next.z;
        moving = true;
        dismissHint();
      }
    }

    const damp = 1 - Math.exp(-8.5 * dt);
    const dx = camState.targetX - camState.x;
    const dz = camState.targetZ - camState.z;
    const dyaw = camState.targetYaw - camState.yaw;
    const dpitch = camState.targetPitch - camState.pitch;

    camState.x += dx * damp;
    camState.z += dz * damp;
    camState.yaw += dyaw * damp;
    camState.pitch += dpitch * damp;

    if (walkRing && walkRingFade > 0.01) {
      walkRingFade = Math.max(0, walkRingFade - dt * 1.4);
      walkRing.material.opacity = walkRingFade * 0.72;
      const sc = 1 + (1 - walkRingFade) * 0.9;
      walkRing.scale.set(sc, sc, 1);
      moving = true;
    }

    applyCameraPose();
    renderer.render(scene, camera);

    const unsettled = Math.abs(dx) > 0.004 || Math.abs(dz) > 0.004 || Math.abs(dyaw) > 0.001 || Math.abs(dpitch) > 0.001;
    if (moving || unsettled) {
      requestRender();
    }
  }

  sceneReady = true;
  if (cssStageEl) cssStageEl.hidden = true;
  canvasEl.hidden = false;
  applyCameraPose();
  renderer.render(scene, camera);
  requestRender();
  webglActive = true;
  css3dActive = false;
  return true;
}

/* ============================================================================
   Universal CSS 3D 360° Virtual Showroom Engine (Zero WebGL Required)
   Runs smoothly when WebGL is disabled, blocked, or loses context.
   ============================================================================ */
function initShowroomCSS3D() {
  if (!cssStageEl || !stageEl) return false;
  if (canvasEl) canvasEl.hidden = true;
  cssStageEl.hidden = false;
  cssStageEl.innerHTML = '';

  const world = document.createElement('div');
  world.className = 'sr-css-world';
  cssStageEl.appendChild(world);

  const roomW = 1400;
  const roomD = 1560;
  const floorY = 170;
  const ceilY = -310;
  const wallH = floorY - ceilY;
  const wallMidY = (floorY + ceilY) / 2;

  function makeFace(cls, w, h, transformCss) {
    const el = document.createElement('div');
    el.className = `sr-css-face ${cls}`;
    el.style.width = `${w}px`;
    el.style.height = `${h}px`;
    el.style.marginLeft = `${-w / 2}px`;
    el.style.marginTop = `${-h / 2}px`;
    el.style.transform = transformCss;
    return el;
  }

  // Marble Floor + Gold Medallions
  const floor = makeFace('sr-css-floor', roomW, roomD, `translate3d(0px, ${floorY}px, 0px) rotateX(90deg)`);
  const innerRing = document.createElement('div');
  innerRing.className = 'sr-css-floor-ring';
  innerRing.style.width = '500px';
  innerRing.style.height = '500px';
  floor.appendChild(innerRing);
  const outerRing = document.createElement('div');
  outerRing.className = 'sr-css-floor-ring is-outer';
  outerRing.style.width = '760px';
  outerRing.style.height = '760px';
  floor.appendChild(outerRing);
  world.appendChild(floor);

  // Cream Ceiling + Warm Golden Cove Ring
  const ceil = makeFace('sr-css-ceiling', roomW, roomD, `translate3d(0px, ${ceilY}px, 0px) rotateX(-90deg)`);
  const cove = document.createElement('div');
  cove.className = 'sr-css-cove';
  ceil.appendChild(cove);
  world.appendChild(ceil);

  // Four Architectural Walls with Pilasters
  const wallDefs = [
    { w: roomW, t: `translate3d(0px, ${wallMidY}px, ${-roomD / 2}px) rotateY(0deg)` },
    { w: roomW, t: `translate3d(0px, ${wallMidY}px, ${roomD / 2}px) rotateY(180deg)` },
    { w: roomD, t: `translate3d(${-roomW / 2}px, ${wallMidY}px, 0px) rotateY(90deg)` },
    { w: roomD, t: `translate3d(${roomW / 2}px, ${wallMidY}px, 0px) rotateY(-90deg)` },
  ];
  wallDefs.forEach((wd) => {
    const wall = makeFace('sr-css-wall', wd.w, wallH, wd.t);
    const pRow = document.createElement('div');
    pRow.className = 'sr-css-pilaster-row';
    for (let i = 0; i < 5; i++) {
      const pil = document.createElement('div');
      pil.className = 'sr-css-pilaster';
      pRow.appendChild(pil);
    }
    wall.appendChild(pRow);
    world.appendChild(wall);
  });

  // Back-Wall Royal Signboard
  const sign = document.createElement('div');
  sign.className = 'sr-css-face sr-css-sign';
  sign.style.transform = `translate3d(0px, -135px, ${-roomD / 2 + 18}px) rotateY(0deg)`;
  const sbBrand = document.createElement('div');
  sbBrand.className = 'sr-css-sign-brand';
  sbBrand.textContent = (CONFIG.brandName || 'RATNAMAHAL').toUpperCase();
  const sbSub = document.createElement('div');
  sbSub.className = 'sr-css-sign-sub';
  sbSub.textContent = (CONFIG.salonTitle || 'Grand Royal Showroom').toUpperCase();
  sign.appendChild(sbBrand);
  sign.appendChild(sbSub);
  world.appendChild(sign);

  // Overhead Gold Chandelier Tiers
  [
    { d: 230, y: -210 },
    { d: 145, y: -175 },
  ].forEach((tier) => {
    const ring = document.createElement('div');
    ring.className = 'sr-css-chand-ring';
    ring.style.width = `${tier.d}px`;
    ring.style.height = `${tier.d}px`;
    ring.style.marginLeft = `${-tier.d / 2}px`;
    ring.style.marginTop = `${-tier.d / 2}px`;
    ring.style.transform = `translate3d(0px, ${tier.y}px, 0px) rotateX(90deg)`;
    world.appendChild(ring);
  });
  const glow = document.createElement('div');
  glow.className = 'sr-css-chand-glow';
  glow.style.transform = 'translate3d(0px, -195px, 0px)';
  world.appendChild(glow);

  // Center Royal Burgundy Velvet Display Island
  const isW = 190;
  const isH = 260;
  const isY = floorY - isH / 2;
  [
    `translate3d(0px, ${isY}px, ${isW / 2}px) rotateY(0deg)`,
    `translate3d(0px, ${isY}px, ${-isW / 2}px) rotateY(180deg)`,
    `translate3d(${isW / 2}px, ${isY}px, 0px) rotateY(90deg)`,
    `translate3d(${-isW / 2}px, ${isY}px, 0px) rotateY(-90deg)`,
  ].forEach((tf) => {
    world.appendChild(makeFace('sr-css-island-face', isW, isH, tf));
  });
  world.appendChild(makeFace('sr-css-island-cap', isW + 8, isW + 8, `translate3d(0px, ${floorY - isH}px, 0px) rotateX(90deg)`));

  // Real Jewellery Vitrines arranged 360° around Left Wall, Right Wall & Center Island
  const cssSlots = [
    { x: -640, z: -480, ry: 90, standDist: 280 },
    { x: -640, z: -160, ry: 90, standDist: 280 },
    { x: -640, z: 160, ry: 90, standDist: 280 },
    { x: -640, z: 480, ry: 90, standDist: 280 },
    { x: 640, z: -480, ry: -90, standDist: 280 },
    { x: 640, z: -160, ry: -90, standDist: 280 },
    { x: 640, z: 160, ry: -90, standDist: 280 },
    { x: 640, z: 480, ry: -90, standDist: 280 },
    { x: 0, z: -135, ry: 180, standDist: 270 },
    { x: 0, z: 135, ry: 0, standDist: 270 },
    { x: -135, z: 0, ry: -90, standDist: 270 },
    { x: 135, z: 0, ry: 90, standDist: 270 },
  ];

  const cssDisplays = [];
  ITEMS.slice(0, cssSlots.length).forEach((item, idx) => {
    const slot = cssSlots[idx];
    const holder = document.createElement('div');
    holder.className = 'sr-css-el sr-css-vitrine';
    holder.setAttribute('role', 'button');
    holder.setAttribute('tabindex', '0');
    holder.setAttribute('aria-label', `Inspect ${item.name}`);
    holder.style.transform = `translate3d(${slot.x}px, 24px, ${slot.z}px) rotateY(${slot.ry}deg)`;

    const body = document.createElement('div');
    body.className = 'sr-css-vitrine-body';

    const led = document.createElement('div');
    led.className = 'sr-css-vitrine-led';
    body.appendChild(led);

    const glass = document.createElement('div');
    glass.className = 'sr-css-vitrine-glass';
    const img = document.createElement('img');
    img.src = item.primary_image;
    img.alt = item.name;
    img.decoding = 'async';
    img.draggable = false;
    glass.appendChild(img);
    body.appendChild(glass);

    resolveBgColorForSrc(item.primary_image).then((col) => {
      glass.style.backgroundColor = col.css;
    });

    const plinth = document.createElement('div');
    plinth.className = 'sr-css-vitrine-plinth';
    const nameEl = document.createElement('div');
    nameEl.className = 'sr-css-vitrine-name';
    nameEl.textContent = item.name;
    const priceEl = document.createElement('div');
    priceEl.className = 'sr-css-vitrine-price tabular';
    priceEl.textContent = item.price_formatted;
    const ctaEl = document.createElement('div');
    ctaEl.className = 'sr-css-vitrine-cta';
    ctaEl.textContent = 'Click to Zoom';
    plinth.appendChild(nameEl);
    plinth.appendChild(priceEl);
    plinth.appendChild(ctaEl);
    body.appendChild(plinth);

    holder.appendChild(body);
    world.appendChild(holder);

    const openPiece = (ev) => {
      if (dragMoved) return;
      ev.stopPropagation();
      focusCssDisplay(idx);
      openInspectModal(idx, true);
    };
    holder.addEventListener('click', openPiece);
    holder.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        focusCssDisplay(idx);
        openInspectModal(idx, true);
      }
    });

    const rad = (slot.ry * Math.PI) / 180;
    const fx = Math.sin(rad);
    const fz = Math.cos(rad);
    cssDisplays.push({
      item,
      slot,
      fx: slot.x + fx * slot.standDist,
      fz: slot.z + fz * slot.standDist,
      lookX: slot.x,
      lookZ: slot.z,
    });
  });

  const cam = {
    x: 0,
    z: 590,
    yaw: 0,
    pitch: -0.02,
    targetX: 0,
    targetZ: 590,
    targetYaw: 0,
    targetPitch: -0.02,
  };

  let perspectivePx = 620;
  let rafId = null;
  let lastTs = performance.now();
  const keys = new Set();
  const dpadState = { forward: false, back: false, left: false, right: false };

  function clampCssRoom(x, z) {
    let nx = clamp(x, -510, 510);
    let nz = clamp(z, -600, 640);
    if (Math.abs(nx) < 165 && Math.abs(nz) < 165) {
      const dx = 165 - Math.abs(nx);
      const dz = 165 - Math.abs(nz);
      if (dx < dz) nx = nx >= 0 ? 165 : -165;
      else nz = nz >= 0 ? 165 : -165;
    }
    return { x: nx, z: nz };
  }

  function applyPose() {
    cssStageEl.style.perspective = `${perspectivePx}px`;
    world.style.transform =
      `translateZ(${perspectivePx}px) rotateX(${cam.pitch.toFixed(4)}rad) rotateY(${(-cam.yaw).toFixed(4)}rad) translate3d(${(-cam.x).toFixed(1)}px, 0px, ${(-cam.z).toFixed(1)}px)`;
  }

  function requestCssRender() {
    if (rafId !== null) return;
    lastTs = performance.now();
    rafId = requestAnimationFrame(cssTick);
  }

  function cssTick(ts) {
    rafId = null;
    const dt = Math.min(0.05, Math.max(0.001, (ts - lastTs) / 1000));
    lastTs = ts;
    let moving = false;

    if (modalEl.hidden) {
      const walkSpeed = 320 * dt;
      const turnSpeed = 1.65 * dt;
      let moveF = 0;
      let moveS = 0;
      if (keys.has('KeyW') || keys.has('ArrowUp') || dpadState.forward) moveF += 1;
      if (keys.has('KeyS') || keys.has('ArrowDown') || dpadState.back) moveF -= 1;
      if (keys.has('KeyA') || dpadState.left) moveS -= 1;
      if (keys.has('KeyD') || dpadState.right) moveS += 1;
      if (keys.has('ArrowLeft') || keys.has('KeyQ')) { cam.targetYaw += turnSpeed; moving = true; }
      if (keys.has('ArrowRight') || keys.has('KeyE')) { cam.targetYaw -= turnSpeed; moving = true; }
      if (moveF !== 0 || moveS !== 0) {
        const fx = -Math.sin(cam.targetYaw);
        const fz = -Math.cos(cam.targetYaw);
        const rx = Math.cos(cam.targetYaw);
        const rz = -Math.sin(cam.targetYaw);
        const next = clampCssRoom(
          cam.targetX + (fx * moveF + rx * moveS) * walkSpeed,
          cam.targetZ + (fz * moveF + rz * moveS) * walkSpeed
        );
        cam.targetX = next.x;
        cam.targetZ = next.z;
        moving = true;
        if (hintBarEl) hintBarEl.classList.add('is-hidden');
      }
    }

    const damp = 1 - Math.exp(-8.5 * dt);
    const dx = cam.targetX - cam.x;
    const dz = cam.targetZ - cam.z;
    const dyaw = cam.targetYaw - cam.yaw;
    const dpitch = cam.targetPitch - cam.pitch;
    cam.x += dx * damp;
    cam.z += dz * damp;
    cam.yaw += dyaw * damp;
    cam.pitch += dpitch * damp;
    applyPose();

    if (moving || Math.abs(dx) > 0.4 || Math.abs(dz) > 0.4 || Math.abs(dyaw) > 0.001 || Math.abs(dpitch) > 0.001) {
      requestCssRender();
    }
  }

  function focusCssDisplay(index) {
    const d = cssDisplays[index];
    if (!d) return;
    const next = clampCssRoom(d.fx, d.fz);
    cam.targetX = next.x;
    cam.targetZ = next.z;
    cam.targetYaw = Math.atan2(-(d.lookX - next.x), -(d.lookZ - next.z));
    cam.targetPitch = -0.02;
    requestCssRender();
  }
  window.__srFocusDisplay = focusCssDisplay;

  const cssZones = {
    entrance: { x: 0, z: 590, yaw: 0, pitch: -0.02 },
    island: { x: 0, z: 360, yaw: 0, pitch: -0.02 },
    left: { x: -350, z: 0, yaw: Math.PI / 2, pitch: -0.02 },
    right: { x: 350, z: 0, yaw: -Math.PI / 2, pitch: -0.02 },
    back: { x: 0, z: -480, yaw: Math.PI, pitch: -0.03 },
  };
  function jumpCssZone(key) {
    const z = cssZones[key] || cssZones.entrance;
    cam.targetX = z.x;
    cam.targetZ = z.z;
    cam.targetYaw = z.yaw;
    cam.targetPitch = z.pitch;
    document.querySelectorAll('[data-sr-zone]').forEach((b) => {
      b.classList.toggle('is-active', b.getAttribute('data-sr-zone') === key);
    });
    requestCssRender();
  }
  document.querySelectorAll('[data-sr-zone]').forEach((btn) => {
    btn.addEventListener('click', () => jumpCssZone(btn.getAttribute('data-sr-zone') || 'entrance'));
  });
  if (resetCamBtn) resetCamBtn.addEventListener('click', () => jumpCssZone('entrance'));

  let isDragging = false;
  let dragMoved = false;
  let downX = 0;
  let downY = 0;
  let lastX = 0;
  let lastY = 0;

  cssStageEl.addEventListener('pointerdown', (e) => {
    isDragging = true;
    dragMoved = false;
    downX = e.clientX;
    downY = e.clientY;
    lastX = e.clientX;
    lastY = e.clientY;
    if (hintBarEl) hintBarEl.classList.add('is-hidden');
  });
  window.addEventListener('pointermove', (e) => {
    if (!isDragging) return;
    const dx = e.clientX - lastX;
    const dy = e.clientY - lastY;
    lastX = e.clientX;
    lastY = e.clientY;
    if (Math.hypot(e.clientX - downX, e.clientY - downY) > 6) dragMoved = true;
    cam.targetYaw += dx * 0.0046;
    cam.targetPitch = clamp(cam.targetPitch + dy * 0.0038, -0.45, 0.45);
    requestCssRender();
  });
  window.addEventListener('pointerup', () => { isDragging = false; });
  window.addEventListener('pointercancel', () => { isDragging = false; });

  cssStageEl.addEventListener('wheel', (e) => {
    if (!modalEl.hidden) return;
    e.preventDefault();
    const step = e.deltaY < 0 ? 75 : -75;
    const next = clampCssRoom(
      cam.targetX - Math.sin(cam.targetYaw) * step,
      cam.targetZ - Math.cos(cam.targetYaw) * step
    );
    cam.targetX = next.x;
    cam.targetZ = next.z;
    requestCssRender();
  }, { passive: false });

  window.addEventListener('keydown', (e) => {
    if (e.target && /^(INPUT|TEXTAREA|SELECT)$/i.test(e.target.tagName)) return;
    if (e.key === 'Escape' && !modalEl.hidden) { closeInspectModal(); return; }
    if ((e.key === 'h' || e.key === 'H') && modalEl.hidden && dockToggleBtn) { dockToggleBtn.click(); return; }
    keys.add(e.code);
    requestCssRender();
  });
  window.addEventListener('keyup', (e) => keys.delete(e.code));

  document.querySelectorAll('[data-sr-move]').forEach((btn) => {
    const dir = btn.getAttribute('data-sr-move');
    const start = () => { dpadState[dir] = true; if (hintBarEl) hintBarEl.classList.add('is-hidden'); requestCssRender(); };
    const stop = () => { dpadState[dir] = false; };
    btn.addEventListener('pointerdown', start);
    btn.addEventListener('pointerup', stop);
    btn.addEventListener('pointerleave', stop);
    btn.addEventListener('pointercancel', stop);
  });

  function updateSize() {
    const w = Math.max(320, stageEl.clientWidth || window.innerWidth);
    perspectivePx = Math.round(clamp(w * 0.68, 420, 780));
    applyPose();
  }
  window.addEventListener('resize', updateSize);
  updateSize();
  css3dActive = true;
  webglActive = false;
  requestCssRender();
  return true;
}

// Boot Showroom: Local/CDN Three.js WebGL 3D -> Hardware-Free CSS 3D 360° -> 2D Grid
(async function bootShowroom() {
  try {
    const loaded = await loadThreeEngine();
    if (loaded) {
      const ok = initShowroom3D();
      if (ok) {
        console.info('RatnaMahal 360° Showroom active engine: Three.js WebGL');
        return;
      }
    }
    console.info('WebGL unavailable — launching universal CSS 3D 360° showroom.');
    if (!initShowroomCSS3D()) {
      switchToGridView(true);
    }
  } catch (err) {
    console.warn('WebGL showroom init failed, launching CSS 3D showroom:', err);
    try {
      if (!initShowroomCSS3D()) {
        switchToGridView(true);
      }
    } catch (cssErr) {
      console.warn('CSS 3D showroom init failed:', cssErr);
      switchToGridView(true);
    }
  } finally {
    setTimeout(hideLoader, 160);
  }
})();
