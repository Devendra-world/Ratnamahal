// RatnaMahal Cart & Checkout Helpers (Single-Delegated, Loop-Free Quantity Control)
document.addEventListener('DOMContentLoaded', () => {
  // 1. Shopping Bag Quantity Controls (Delegated once — never re-registered, never recursive)
  const cartContainer = document.getElementById('cartItemsContainer');
  if (cartContainer && cartContainer.dataset.qtyBound !== '1') {
    cartContainer.dataset.qtyBound = '1';
    const inFlightItems = new Set();

    const setRowControlsState = (form, qty, maxStock, busy) => {
      const minusBtn = form.querySelector('[data-qty-minus]');
      const plusBtn = form.querySelector('[data-qty-plus]');
      const input = form.querySelector('[data-qty-input]');
      const safeMax = Math.max(0, maxStock);

      if (input) {
        input.value = String(qty);
        input.max = String(Math.max(1, safeMax));
        input.dataset.committedQty = String(qty);
        input.disabled = busy || safeMax <= 0;
      }
      if (minusBtn) {
        minusBtn.disabled = busy || safeMax <= 0 || qty <= 1;
      }
      if (plusBtn) {
        plusBtn.disabled = busy || safeMax <= 0 || qty >= safeMax;
      }
      form.dataset.maxStock = String(safeMax);
    };

    const setFeedback = (itemId, text, isError) => {
      const fb = cartContainer.querySelector(`[data-qty-feedback="${itemId}"]`);
      if (!fb) return;
      fb.textContent = text || '';
      fb.classList.toggle('is-error', Boolean(isError && text));
      fb.classList.toggle('is-ok', Boolean(!isError && text));
    };

    const syncOrderSummaryUI = (data) => {
      if (!data) return;
      if (typeof data.item_count === 'number') {
        document.querySelectorAll('.header-bag-btn .tabular, .mobile-drawer-badge').forEach((el) => {
          el.textContent = String(data.item_count);
        });
      }
      const sum = data.summary;
      if (!sum) return;

      const setTxt = (id, val) => {
        const el = document.getElementById(id);
        if (el && typeof val === 'string') el.textContent = val;
      };
      setTxt('cartSubtotal', sum.subtotal_formatted);
      setTxt('cartTaxTotal', sum.tax_formatted);
      setTxt('cartShippingCharge', sum.shipping_formatted);
      setTxt('cartGrandTotal', sum.grand_total_formatted);

      const discRow = document.getElementById('cartDiscountRow');
      if (discRow) {
        if (Number(sum.discount) > 0) {
          discRow.style.display = 'flex';
          setTxt('cartDiscountLabel', sum.coupon_code ? `Privilege Discount (${sum.coupon_code})` : 'Privilege Discount');
          setTxt('cartDiscountValue', `-${sum.discount_formatted}`);
        } else {
          discRow.style.display = 'none';
        }
      }

      const couponNotice = document.getElementById('cartCouponNotice');
      if (couponNotice) {
        if (sum.coupon_notice) {
          couponNotice.textContent = sum.coupon_notice;
          couponNotice.style.display = 'block';
        } else {
          couponNotice.style.display = 'none';
        }
      }

      const stockBanner = document.getElementById('cartStockBanner');
      const disabledBtn = document.getElementById('cartCheckoutDisabledBtn');
      const linkBtn = document.getElementById('cartCheckoutLinkBtn');
      const hasIssue = Boolean(sum.has_stock_issue);
      if (stockBanner) stockBanner.style.display = hasIssue ? 'block' : 'none';
      if (disabledBtn) disabledBtn.style.display = hasIssue ? 'inline-flex' : 'none';
      if (linkBtn) linkBtn.style.display = hasIssue ? 'none' : 'inline-flex';
    };

    const submitQuantityUpdate = async (form, targetQty) => {
      const itemId = form.dataset.itemId;
      const input = form.querySelector('[data-qty-input]');
      if (!itemId || !input || inFlightItems.has(itemId)) {
        return;
      }

      const maxStock = parseInt(form.dataset.maxStock || '0', 10);
      const committedQty = parseInt(input.dataset.committedQty || input.value || '1', 10) || 1;
      const parsedTarget = parseInt(String(targetQty), 10);

      if (Number.isNaN(parsedTarget) || parsedTarget < 1) {
        setRowControlsState(form, committedQty, maxStock, false);
        setFeedback(itemId, 'Minimum quantity is 1.', true);
        return;
      }

      if (maxStock > 0 && parsedTarget > maxStock) {
        if (committedQty === maxStock) {
          setRowControlsState(form, maxStock, maxStock, false);
          setFeedback(itemId, `Maximum available stock is ${maxStock}.`, true);
          return;
        }
      }

      if (parsedTarget === committedQty) {
        setRowControlsState(form, committedQty, maxStock, false);
        return;
      }

      inFlightItems.add(itemId);
      setRowControlsState(form, parsedTarget, maxStock, true);
      setFeedback(itemId, '', false);

      try {
        const body = new FormData(form);
        body.set('quantity', String(parsedTarget));

        const res = await fetch(form.getAttribute('action') || 'actions/cart-actions.php', {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
          },
          body,
          credentials: 'same-origin',
        });

        const data = await res.json();

        if (data.removed) {
          window.location.reload();
          return;
        }

        const serverQty = typeof data.item_qty === 'number' ? data.item_qty : committedQty;
        const serverStock = typeof data.item_stock === 'number' ? data.item_stock : maxStock;

        setRowControlsState(form, serverQty, serverStock, false);

        if (data.line_total_formatted) {
          const lineEl = cartContainer.querySelector(`[data-line-total="${itemId}"]`);
          if (lineEl) lineEl.textContent = data.line_total_formatted;
        }

        const stockLbl = cartContainer.querySelector(`[data-item-stock-label="${itemId}"]`);
        if (stockLbl && serverStock > 0) {
          stockLbl.textContent = `In stock (${serverStock} available)`;
        }

        syncOrderSummaryUI(data);

        if (!res.ok || data.ok === false) {
          setFeedback(itemId, data.error || data.message || 'Unable to update quantity.', true);
        } else {
          setFeedback(itemId, '', false);
        }
      } catch (_err) {
        setRowControlsState(form, committedQty, maxStock, false);
        setFeedback(itemId, 'Could not update quantity. Please retry.', true);
      } finally {
        inFlightItems.delete(itemId);
      }
    };

    // Single delegated click handler for - and + stepper buttons
    cartContainer.addEventListener('click', (e) => {
      const minusBtn = e.target.closest('[data-qty-minus]');
      const plusBtn = e.target.closest('[data-qty-plus]');
      if (!minusBtn && !plusBtn) return;

      e.preventDefault();
      const form = e.target.closest('[data-qty-form]');
      if (!form) return;

      const input = form.querySelector('[data-qty-input]');
      if (!input) return;

      const current = parseInt(input.dataset.committedQty || input.value || '1', 10) || 1;
      const maxStock = parseInt(form.dataset.maxStock || '0', 10);
      const next = plusBtn ? current + 1 : Math.max(1, current - 1);

      if (minusBtn && current <= 1) {
        setRowControlsState(form, 1, maxStock, false);
        return;
      }
      if (plusBtn && maxStock > 0 && current >= maxStock) {
        setRowControlsState(form, current, maxStock, false);
        setFeedback(form.dataset.itemId, `Only ${maxStock} piece(s) available in stock.`, true);
        return;
      }

      submitQuantityUpdate(form, next);
    });

    // Single delegated change handler for manual numeric entry (never fires recursively)
    cartContainer.addEventListener('change', (e) => {
      const input = e.target.closest('[data-qty-input]');
      if (!input) return;
      const form = input.closest('[data-qty-form]');
      if (!form) return;
      submitQuantityUpdate(form, input.value);
    });

    // Prevent Enter key in quantity input from firing duplicate full-page submit while AJAX handles it
    cartContainer.addEventListener('submit', (e) => {
      const form = e.target.closest('[data-qty-form]');
      if (!form) return;
      e.preventDefault();
      const input = form.querySelector('[data-qty-input]');
      if (input) submitQuantityUpdate(form, input.value);
    });
  }

  // 2. Payment method toggle at checkout
  const radios = document.querySelectorAll('input[name="payment_method"]');
  const bankBox = document.getElementById('bankUpiDetailsBox');
  const utrInput = document.getElementById('transactionReferenceInput');

  const syncPaymentUI = () => {
    const selected = document.querySelector('input[name="payment_method"]:checked');
    if (!selected || !bankBox) return;
    if (selected.value === 'bank_upi') {
      bankBox.style.display = 'block';
      if (utrInput) utrInput.setAttribute('required', 'required');
    } else {
      bankBox.style.display = 'none';
      if (utrInput) utrInput.removeAttribute('required');
    }
  };
  radios.forEach((r) => r.addEventListener('change', syncPaymentUI));
  syncPaymentUI();

  // 3. Saved address quick-fill on checkout
  const addrSelect = document.getElementById('savedAddressSelect');
  if (addrSelect) {
    addrSelect.addEventListener('change', () => {
      const opt = addrSelect.options[addrSelect.selectedIndex];
      if (!opt) return;
      const setVal = (id, attr) => {
        const el = document.getElementById(id);
        if (el) el.value = opt.getAttribute(attr) || '';
      };
      setVal('chkCustomerName', 'data-name');
      setVal('chkCustomerPhone', 'data-phone');
      setVal('chkShippingAddress', 'data-address');
      setVal('chkShippingCity', 'data-city');
      setVal('chkShippingState', 'data-state');
      setVal('chkShippingPincode', 'data-pincode');
    });
  }
});
