// RatnaMahal Storefront Interactions
document.addEventListener('DOMContentLoaded', () => {
  // Royal Heritage Navigation: Sticky Scroll, Intentional Accessible Dropdowns & Drawer
  const siteHeader = document.getElementById('siteHeader') || document.querySelector('.site-header');
  const mobileBtn = document.getElementById('mobileMenuBtn');
  const mobileDrawer = document.getElementById('mobileNavDrawer');
  const mobileBackdrop = document.getElementById('mobileNavBackdrop');
  const drawerCloseBtn = document.getElementById('rhDrawerCloseBtn');

  if (siteHeader && siteHeader.dataset.rhNavBound !== '1') {
    siteHeader.dataset.rhNavBound = '1';

    const syncHeaderHeight = () => {
      const h = Math.round(siteHeader.getBoundingClientRect().height);
      document.documentElement.style.setProperty('--mobile-header-h', `${h}px`);
    };

    // Accessible Desktop/Tablet Dropdowns (strictly single-open, zero accidental popups)
    const dropdownItems = Array.from(siteHeader.querySelectorAll('[data-rh-dropdown]'));
    const hoverOpenTimers = new WeakMap();
    const hoverCloseTimers = new WeakMap();
    const finePointerQuery = window.matchMedia ? window.matchMedia('(hover: hover) and (pointer: fine)') : null;

    const clearItemTimers = (item) => {
      const tOpen = hoverOpenTimers.get(item);
      if (tOpen) {
        clearTimeout(tOpen);
        hoverOpenTimers.delete(item);
      }
      const tClose = hoverCloseTimers.get(item);
      if (tClose) {
        clearTimeout(tClose);
        hoverCloseTimers.delete(item);
      }
    };

    const alignDropdownWithinViewport = (item) => {
      const menu = item.querySelector('.rh-dropdown-menu');
      if (!menu) return;
      menu.classList.remove('is-align-right');
      const rect = menu.getBoundingClientRect();
      if (rect.right > window.innerWidth - 16) {
        menu.classList.add('is-align-right');
      }
    };

    const closeAllDropdowns = (exceptItem = null) => {
      dropdownItems.forEach((item) => {
        if (item === exceptItem) return;
        clearItemTimers(item);
        item.classList.remove('is-open');
        const btn = item.querySelector('[data-rh-dropdown-btn]');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      });
    };

    const openDropdown = (item) => {
      clearItemTimers(item);
      closeAllDropdowns(item);
      item.classList.add('is-open');
      const btn = item.querySelector('[data-rh-dropdown-btn]');
      if (btn) btn.setAttribute('aria-expanded', 'true');
      alignDropdownWithinViewport(item);
    };

    let lastScrollY = window.scrollY;
    const syncScrollState = () => {
      siteHeader.classList.toggle('is-scrolled', window.scrollY > 40);
      if (Math.abs(window.scrollY - lastScrollY) > 100) {
        closeAllDropdowns();
        lastScrollY = window.scrollY;
      }
    };

    syncHeaderHeight();
    syncScrollState();
    window.addEventListener('scroll', syncScrollState, { passive: true });

    // Focusing or typing in header search immediately dismisses any open nav dropdown
    const headerSearchInput = siteHeader.querySelector('.rh-search-input');
    if (headerSearchInput) {
      headerSearchInput.addEventListener('focus', () => closeAllDropdowns());
      headerSearchInput.addEventListener('input', () => closeAllDropdowns());
    }

    dropdownItems.forEach((item) => {
      const btn = item.querySelector('[data-rh-dropdown-btn]');
      if (!btn) return;

      btn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (item.classList.contains('is-open')) {
          closeAllDropdowns();
        } else {
          openDropdown(item);
        }
      });

      btn.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          openDropdown(item);
          const firstLink = item.querySelector('.rh-dropdown-menu a');
          if (firstLink) firstLink.focus();
        }
      });

      // Gentle desktop hover-intent (150ms open delay prevents accidental popup when moving from search bar)
      item.addEventListener('pointerenter', (e) => {
        if (e.pointerType !== 'mouse' || (finePointerQuery && !finePointerQuery.matches)) return;
        if (headerSearchInput && document.activeElement === headerSearchInput) return;
        clearItemTimers(item);
        const timer = setTimeout(() => {
          if (headerSearchInput && document.activeElement === headerSearchInput) return;
          openDropdown(item);
        }, 150);
        hoverOpenTimers.set(item, timer);
      });

      item.addEventListener('pointerleave', (e) => {
        if (e.pointerType !== 'mouse') return;
        clearItemTimers(item);
        const timer = setTimeout(() => {
          item.classList.remove('is-open');
          btn.setAttribute('aria-expanded', 'false');
        }, 180);
        hoverCloseTimers.set(item, timer);
      });

      item.addEventListener('focusout', (e) => {
        if (!item.contains(e.relatedTarget)) {
          clearItemTimers(item);
          item.classList.remove('is-open');
          btn.setAttribute('aria-expanded', 'false');
        }
      });
    });

    document.addEventListener('click', (e) => {
      if (!e.target.closest('[data-rh-dropdown]')) {
        closeAllDropdowns();
      }
    });

    // Accessible Mobile & Portrait-Tablet Navigation Drawer
    let setDrawerState = null;
    if (mobileBtn && mobileDrawer) {
      setDrawerState = (open, restoreFocus = false) => {
        syncHeaderHeight();
        if (open) closeAllDropdowns();
        mobileDrawer.classList.toggle('open', open);
        mobileBtn.classList.toggle('is-open', open);
        if (mobileBackdrop) mobileBackdrop.classList.toggle('open', open);
        document.body.classList.toggle('mobile-nav-open', open);
        mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        mobileBtn.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
        mobileDrawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (open && drawerCloseBtn) {
          drawerCloseBtn.focus({ preventScroll: true });
        } else if (!open && restoreFocus) {
          mobileBtn.focus({ preventScroll: true });
        }
      };

      mobileBtn.addEventListener('click', () => {
        setDrawerState(!mobileDrawer.classList.contains('open'));
      });
      if (drawerCloseBtn) {
        drawerCloseBtn.addEventListener('click', () => setDrawerState(false, true));
      }
      if (mobileBackdrop) {
        mobileBackdrop.addEventListener('click', () => setDrawerState(false, true));
      }
      mobileDrawer.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => setDrawerState(false));
      });

      // Accessible Accordion Submenus inside Drawer
      mobileDrawer.querySelectorAll('[data-rh-acc-btn]').forEach((accBtn) => {
        accBtn.addEventListener('click', () => {
          const accordion = accBtn.closest('.rh-drawer-accordion');
          const panel = accordion ? accordion.querySelector('.rh-drawer-acc-panel') : null;
          if (!panel) return;
          const willOpen = panel.hasAttribute('hidden');
          if (willOpen) {
            panel.removeAttribute('hidden');
          } else {
            panel.setAttribute('hidden', '');
          }
          accBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (mobileDrawer && mobileDrawer.classList.contains('open') && setDrawerState) {
        setDrawerState(false, true);
        return;
      }
      const openDrop = dropdownItems.find((item) => item.classList.contains('is-open'));
      if (openDrop) {
        const toggleBtn = openDrop.querySelector('[data-rh-dropdown-btn]');
        const shouldReturnFocus = openDrop.contains(document.activeElement);
        closeAllDropdowns();
        if (shouldReturnFocus && toggleBtn) toggleBtn.focus();
      }
    });

    window.addEventListener('resize', () => {
      syncHeaderHeight();
      closeAllDropdowns();
      if (window.innerWidth >= 960 && mobileDrawer && mobileDrawer.classList.contains('open') && setDrawerState) {
        setDrawerState(false);
      }
    });
  }

  // Product Detail Gallery Switcher & Hover Zoom
  const mainImg = document.getElementById('pdpMainImage');
  const mainVid = document.getElementById('pdpMainVideo');
  const mainBox = document.getElementById('pdpMainImageBox');
  let activeMediaType = 'image';

  document.querySelectorAll('.pdp-thumb').forEach((btn) => {
    btn.addEventListener('click', () => {
      const src = btn.getAttribute('data-src');
      const mediaType = btn.getAttribute('data-type') || 'image';
      if (!src) return;

      document.querySelectorAll('.pdp-thumb').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      activeMediaType = mediaType;

      if (mediaType === 'video' && mainVid) {
        if (mainImg) {
          mainImg.style.display = 'none';
          mainImg.style.transform = 'scale(1)';
        }
        if (mainBox) mainBox.style.cursor = 'default';
        mainVid.setAttribute('src', src);
        mainVid.style.display = 'block';
        mainVid.play().catch(() => {});
      } else if (mainImg) {
        if (mainVid) {
          mainVid.pause();
          mainVid.style.display = 'none';
        }
        if (mainBox) mainBox.style.cursor = 'zoom-in';
        mainImg.setAttribute('src', src);
        mainImg.style.display = 'block';
      }
    });
  });

  if (mainBox && mainImg) {
    mainBox.addEventListener('mousemove', (e) => {
      if (activeMediaType !== 'image') return;
      const rect = mainBox.getBoundingClientRect();
      const x = ((e.clientX - rect.left) / rect.width) * 100;
      const y = ((e.clientY - rect.top) / rect.height) * 100;
      mainImg.style.transformOrigin = `${x}% ${y}%`;
      mainImg.style.transform = 'scale(1.65)';
    });
    mainBox.addEventListener('mouseleave', () => {
      mainImg.style.transform = 'scale(1)';
    });
  }

  // Quick View Modal
  const qvModal = document.getElementById('quickViewModal');
  const qvClose = document.getElementById('qvCloseBtn');
  const qvAddToBagForm = document.getElementById('qvAddToBagForm');
  const qvEnquireLink = document.getElementById('qvEnquireLink');

  document.querySelectorAll('[data-quick-view]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!qvModal) return;
      const isMadeToOrder = btn.getAttribute('data-made-to-order') === '1';
      const detailUrl = btn.getAttribute('data-url') || '#';
      const enquiryUrl = btn.getAttribute('data-enquiry-url') || (detailUrl + '#designEnquirySection');

      document.getElementById('qvTitle').textContent = btn.getAttribute('data-name') || '';
      document.getElementById('qvMeta').textContent = btn.getAttribute('data-meta') || '';
      document.getElementById('qvPrice').textContent = btn.getAttribute('data-price') || '';
      document.getElementById('qvDesc').textContent = btn.getAttribute('data-desc') || '';
      document.getElementById('qvImg').setAttribute('src', btn.getAttribute('data-img') || '');
      document.getElementById('qvLink').setAttribute('href', detailUrl);
      document.getElementById('qvProductId').value = btn.getAttribute('data-id') || '';

      if (qvAddToBagForm && qvEnquireLink) {
        if (isMadeToOrder) {
          qvAddToBagForm.style.display = 'none';
          qvEnquireLink.style.display = 'inline-flex';
          qvEnquireLink.setAttribute('href', enquiryUrl);
        } else {
          qvAddToBagForm.style.display = 'inline-flex';
          qvEnquireLink.style.display = 'none';
        }
      }
      qvModal.style.display = 'flex';
    });
  });

  if (qvClose && qvModal) {
    qvClose.addEventListener('click', () => { qvModal.style.display = 'none'; });
    qvModal.addEventListener('click', (e) => {
      if (e.target === qvModal) qvModal.style.display = 'none';
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && qvModal.style.display === 'flex') {
        qvModal.style.display = 'none';
      }
    });
  }

  // Optional Show / Hide Password Toggle
  document.addEventListener('click', (e) => {
    const toggleBtn = e.target.closest('[data-pw-toggle]');
    if (!toggleBtn) return;
    const wrap = toggleBtn.closest('.password-field-wrap');
    const input = wrap ? wrap.querySelector('input') : null;
    if (!input) return;
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    toggleBtn.textContent = showing ? 'Show' : 'Hide';
    toggleBtn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
  });

  // Live Confirm Password Match Validation (server PHP remains authoritative)
  document.querySelectorAll('[data-pw-match-form]').forEach((form) => {
    const primary = form.querySelector('[data-pw-primary]');
    const confirm = form.querySelector('[data-pw-confirm]');
    const msgBox  = form.querySelector('[data-pw-match-msg]');
    if (!primary || !confirm) return;

    const evaluateMatch = () => {
      const p1 = primary.value;
      const p2 = confirm.value;
      if (!p1 && !p2) {
        if (msgBox) { msgBox.textContent = ''; msgBox.className = 'pw-match-msg'; }
        confirm.setCustomValidity('');
        return true;
      }
      if (p1.length > 0 && p1.length < 8) {
        if (msgBox) { msgBox.textContent = 'Password must be at least 8 characters.'; msgBox.className = 'pw-match-msg is-error'; }
        confirm.setCustomValidity('');
        return false;
      }
      if (p2.length === 0) {
        if (msgBox) { msgBox.textContent = ''; msgBox.className = 'pw-match-msg'; }
        confirm.setCustomValidity('');
        return true;
      }
      if (p1 === p2) {
        if (msgBox) { msgBox.textContent = 'Passwords match.'; msgBox.className = 'pw-match-msg is-ok'; }
        confirm.setCustomValidity('');
        return true;
      }
      if (msgBox) { msgBox.textContent = 'Passwords do not match.'; msgBox.className = 'pw-match-msg is-error'; }
      confirm.setCustomValidity('Passwords do not match.');
      return false;
    };

    primary.addEventListener('input', evaluateMatch);
    confirm.addEventListener('input', evaluateMatch);
    form.addEventListener('submit', (e) => {
      if (primary.value.length < 8) {
        e.preventDefault();
        if (msgBox) { msgBox.textContent = 'Password must be at least 8 characters.'; msgBox.className = 'pw-match-msg is-error'; }
        primary.focus();
        return;
      }
      if (primary.value !== confirm.value) {
        e.preventDefault();
        if (msgBox) { msgBox.textContent = 'Passwords do not match. Please re-enter to confirm.'; msgBox.className = 'pw-match-msg is-error'; }
        confirm.setCustomValidity('Passwords do not match.');
        confirm.focus();
      }
    });
  });

  // Copy Account Backup Code Button
  document.addEventListener('click', (e) => {
    const copyBtn = e.target.closest('[data-copy-backup-code]');
    if (!copyBtn) return;
    const targetId = copyBtn.getAttribute('data-copy-backup-code');
    const codeEl   = targetId ? document.getElementById(targetId) : null;
    const codeText = codeEl ? codeEl.textContent.trim() : '';
    if (!codeText) return;

    const markCopied = () => {
      const origLabel = copyBtn.getAttribute('data-orig-label') || copyBtn.textContent;
      copyBtn.setAttribute('data-orig-label', origLabel);
      copyBtn.textContent = 'Copied!';
      setTimeout(() => { copyBtn.textContent = origLabel; }, 2500);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(codeText).then(markCopied).catch(() => {
        const ta = document.createElement('textarea');
        ta.value = codeText;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); markCopied(); } catch (_) {}
        document.body.removeChild(ta);
      });
    } else {
      const ta = document.createElement('textarea');
      ta.value = codeText;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); markCopied(); } catch (_) {}
      document.body.removeChild(ta);
    }
  });

  // Single-submit lock for checkout and sensitive forms to prevent accidental double clicks
  document.querySelectorAll('form[data-single-submit="1"]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (form.dataset.submitted === '1') {
        e.preventDefault();
        return;
      }
      form.dataset.submitted = '1';
      const btn = form.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.textContent = btn.getAttribute('data-submitting-label') || 'Processing Order...';
      }
    });
  });

  // Luxury Promotional Banner Carousel (reduced-motion & visibility aware)
  const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.querySelectorAll('[data-pb-carousel="1"]').forEach((carousel) => {
    const slides = Array.from(carousel.querySelectorAll('[data-pb-slide]'));
    const dots = Array.from(carousel.querySelectorAll('[data-pb-dot]'));
    const prevBtn = carousel.querySelector('[data-pb-prev]');
    const nextBtn = carousel.querySelector('[data-pb-next]');
    if (slides.length <= 1) return;

    let current = 0;
    let timer = null;
    const intervalMs = Math.max(3500, parseInt(carousel.getAttribute('data-pb-interval') || '6500', 10));

    const showSlide = (idx) => {
      current = (idx + slides.length) % slides.length;
      slides.forEach((s, i) => {
        const active = i === current;
        s.classList.toggle('is-active', active);
        s.setAttribute('aria-hidden', active ? 'false' : 'true');
      });
      dots.forEach((d, i) => {
        const active = i === current;
        d.classList.toggle('is-active', active);
        d.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    };

    const stopAuto = () => {
      if (timer !== null) {
        clearInterval(timer);
        timer = null;
      }
    };
    const startAuto = () => {
      if (prefersReducedMotion || document.hidden || timer !== null) return;
      timer = setInterval(() => showSlide(current + 1), intervalMs);
    };

    if (prevBtn) prevBtn.addEventListener('click', () => { showSlide(current - 1); stopAuto(); startAuto(); });
    if (nextBtn) nextBtn.addEventListener('click', () => { showSlide(current + 1); stopAuto(); startAuto(); });
    dots.forEach((dot, i) => {
      dot.addEventListener('click', () => { showSlide(i); stopAuto(); startAuto(); });
    });
    carousel.addEventListener('mouseenter', stopAuto);
    carousel.addEventListener('mouseleave', startAuto);
    carousel.addEventListener('focusin', stopAuto);
    carousel.addEventListener('focusout', startAuto);
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) stopAuto(); else startAuto();
    });

    startAuto();
  });
});
