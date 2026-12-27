# Changelog — RatnaMahal Royal Jewellery House

## ZIP 28 — Royal Heritage Luxe Navbar Visual Correction

### 1. Resolved Legacy CSS Specificity Conflicts (`assets/css/navbar-heritage.css`)
- Diagnosed and fixed the exact cause of dark/black text and invisible hover text on the burgundy navigation ribbon: legacy `style.css` rules (`.primary-nav a { color: var(--text-main); padding: 6px 0; }` and `.primary-nav a:hover, .primary-nav a.active { color: var(--burgundy); }`) and `responsive.css` overrides outranked ZIP 27's single-class `.rh-nav-link` selectors.
- Re-scoped every navbar rule cleanly under `.rh-header` / `.rh-drawer` / `nav.rh-bottom-nav` with **zero `!important` shortcuts**:
  - Restored readable warm champagne-ivory (`#FFF7E8`) default text + brushed-gold (`#F2CC6E`) icons on all burgundy ribbon links (`Home`, `Real Gold`, `Imitation Jewellery`, `Collections`, `About`, `Contact`).
  - Restored warm gold hover wash with bright `#FFFDF8` text, brushed-gold active capsule with dark burgundy `#2B0710` text, properly styled curved gold `Our Heritage →` CTA, and dark-on-ivory dropdown link colors.
  - Eliminated legacy `responsive.css` collisions on `.brand-wordmark`, `.brand-descriptor`, `.header-search-form`, and `.header-bag-btn` (including equalized mobile bottom-bar Bag tab sizing).

### 2. Fixed Search Field Focus Border & Dark Browser Autocomplete Popup (`includes/header.php`, `assets/css/navbar-heritage.css`)
- Confirmed zero custom JS suggestions or `<datalist>` elements existed — the dark `"original gold"` popup was native browser form-history autocomplete. Added `autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"` on header and drawer search inputs while preserving `action="search.php"`, `method="get"`, and `name="q"`.
- Removed the inner `<input>` focus outline so focused search shows a single clean metallic-gold pill ring (`:focus-within`) with `-webkit-autofill` styling safeguards.

### 3. Fixed Accidental Dropdown Opening Over Hero (`assets/css/navbar-heritage.css`, `assets/js/main.js`)
- Removed the pure CSS `:hover > .rh-dropdown-menu` rule that accidentally popped the Real Gold dropdown open over the hero when moving from the search bar.
- Replaced with intentional JS-controlled dropdown state (`.is-open`): click/tap toggle, keyboard `ArrowDown` & `Escape` support, 150ms desktop-only mouse hover-intent delay (suppressed while search input is focused), immediate close on search focus/input/outside-click/scroll/resize, single-open-menu guard, and automatic viewport-edge right-alignment clamping.
- Bumped cache-busters to `?v=28` in `includes/header.php` and `includes/footer.php`. Zero database or backend changes.

---

## ZIP 27 — Option E: Royal Heritage Luxe Navbar Upgrade
- Implemented the 3-tier Option E Royal Heritage Luxe shared storefront navbar across all 21 public storefront pages (`includes/header.php`, `assets/css/navbar-heritage.css`, `assets/js/main.js`, `includes/footer.php`), including the Heritage Announcement Bar, Ivory Brand Header, Burgundy Navigation Strip, accessible slide-over drawer with category accordions, and safe-area-aware mobile bottom navigation bar.

---

## ZIP 26 — Final Packaging Cleanup & Production Release
- Removed leftover test product images (`uploads/products/test_zip24_*.jpg`) and generated banner cache (`uploads/cache/promo-banners.json`), added `uploads/cache/.gitkeep`, and tightened InfinityFree live upload rules to protect `config/database.local.php` and live `uploads/`.

---

## ZIP 25 & ZIP 24
- Cleaned fresh-install `database/database.sql`, created idempotent `database/migration-zip25-cleanup-legacy-ai.sql`, completely removed AI integration, and upgraded Manual Bulk Design Studio (`Select All Products`) and wide-desktop responsive layouts.
