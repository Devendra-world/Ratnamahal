# Verification Report — RatnaMahal ZIP 28

**Release:** RatnaMahal ZIP 28 – Royal Heritage Luxe Navbar Visual Correction (`RatnaMahal-ZIP-28-Royal-Heritage-Navbar-CSS-Fix.zip`)  
**Runtime Verified (Local Sandbox):** PHP 8.2.36 (CLI), MariaDB 10.11.19 (isolated instance), Node.js syntax check  
**Target Hosting:** InfinityFree (`https://ratnamahal.site.je/`, PHP 8.2 + MySQL/MariaDB)

> **Verification Honesty Policy:** No Chromium or Playwright browser binary is installed in this sandbox container (`which chromium chromium-browser google-chrome playwright` returned no binary). Therefore, **actual visual browser screenshot verification was NOT performed** and is explicitly listed under `NOT TESTED` below. Every `PASS` item below was genuinely executed.

---

## 1. Status Summary

| Category | Count | Scope |
|---|---:|---|
| **Executed Local Runtime & Integrity Checks (`PASS`)** | 9 | PHP 8.2 syntax (`70/70`), Storefront JS syntax (`3/3`), CSS specificity & zero-`!important` audit (`187/187` braces balanced), Live 11-page PHP 8.2 + MariaDB 10.11.19 storefront rendering (`0` errors, `0` duplicate IDs, `0` open dropdowns on load, live `Bag (2)`), Clean `uploads/` (`6` exact files), Mirror SHA-256 parity (`121/121`), ZIP 28 integrity (`248` unique entries, `testzip=None`), Workspace build & lint |
| **Failures (`FAIL`)** | 0 | None |
| **Warnings (`WARNING`)** | 0 | None |
| **Not Performed (`NOT TESTED`)** | 2 | Actual browser screenshot rendering & interactive mouse/touch verification across `1920×1080` through `360×800`, and live InfinityFree upload/HTTPS verification |

---

## 2. Root-Cause CSS & Interaction Issues Identified and Corrected

| # | Live ZIP 27 Symptom | Verified Root Cause in Code | ZIP 28 Fix |
|---|---|---|---|
| 1 | Dark/black nav text on burgundy bar & invisible hover text | `style.css` `.primary-nav a` (`color: var(--text-main); padding: 6px 0;`, specificity `0,1,1`) and `.primary-nav a:hover` (`color: var(--burgundy)`, specificity `0,2,1`) outranked ZIP 27's `.rh-nav-link` (`0,1,0`) and `.rh-nav-link:hover` (`0,2,0`) | Scoped all ribbon, active, hover, dropdown, and Heritage link selectors with `.rh-header .primary-nav.rh-nav-ribbon a.*` (`0,3,1`–`0,4,1`, zero `!important`), enforcing champagne-ivory `#FFF7E8` text, brushed-gold `#F2CC6E` icons, warm gold hover highlight, and brushed-gold active capsule with `#2B0710` text |
| 2 | Awkward black `"original gold"` search suggestion popup | Confirmed zero `<datalist>` or custom JS suggestion box exists in codebase; popup was native browser form-history autocomplete on `<input type="search" name="q">` | Added `autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"` on header and drawer search inputs while preserving `action="search.php"`, `method="get"`, and `name="q"` |
| 3 | Double-looking focus border on search input | `.rh-header input:focus-visible` drew a rectangular outline inside the pill simultaneously with `.rh-search-form:focus-within` | Removed inner focus outline on `.rh-search-input:focus` / `:focus-visible` while keeping a crisp single metallic-gold ring on `.rh-header form.header-search-form.rh-search-form:focus-within` plus `-webkit-autofill` override |
| 4 | Real Gold dropdown overlapping hero while search was focused | Pure CSS `@media (hover: hover) { .rh-has-dropdown:hover > .rh-dropdown-menu }` popped open immediately whenever the cursor crossed near the Real Gold trigger or its `-14px` top hover bridge | Removed pure-CSS hover opening completely; moved to JS-controlled `.is-open` with click/tap/keyboard (`ArrowDown`, `Escape`), 150ms desktop mouse hover-intent delay (suppressed while search is focused), immediate close on search focus/input/outside-click/scroll/resize, single-open-menu guard, and viewport-edge alignment clamping |
| 5 | Responsive proportion drift & misaligned mobile bottom Bag tab | Legacy `responsive.css` rules (`.brand-wordmark`, `.header-search-form`, `.header-bag-btn { height: 38px; padding: 0 11px; }`) collided with ZIP 27 styles | Scoped all responsive overrides under `.rh-header` and `nav.rh-bottom-nav` so desktop (`1920`, `1600`, `1366`), tablet (`1024`, `768`), and mobile (`430`, `390`, `360`) rules apply cleanly without `!important` |

---

## 3. Executed Local Checks (`PASS`)

| # | Check | Status | Observed Result |
|---|---|---|---|
| 1 | PHP 8.2 Syntax (`php -l`) | **PASS** | `70 / 70` PHP files (`0` errors) |
| 2 | Storefront JS Syntax (`node --check`) | **PASS** | `3 / 3` scripts (`main.js`, `cart.js`, `animations.js`) — `0` errors |
| 3 | CSS Specificity & Cleanliness Audit | **PASS** | `187 / 187` balanced braces, `0` `!important` declarations, `0` pure-CSS hover dropdown rules |
| 4 | Live 11-Page PHP 8.2 + MariaDB Render Suite | **PASS** | `index.php`, `shop.php?department=original_gold`, `shop.php?department=imitation_gold`, `shop.php`, `product.php`, `search.php?q=gold`, `wishlist.php` (auth), `cart.php` (auth), `account.php` (auth), `login.php`, `ahmedabad-jewellers.php` — all `0` PHP errors, `0` duplicate IDs, `0` open dropdowns on initial render, `?v=28` & `autocomplete="off"` present, live `Bag (2)` verified |
| 5 | Clean `uploads/` & Mirror Parity | **PASS** | `121 / 121` files 100% SHA-256 identical between `public_html/` & `htdocs-ready/`; only `6` clean files in `uploads/` (`.htaccess` + 5 `.gitkeep`s) |
| 6 | ZIP 28 Archive Integrity | **PASS** | `RatnaMahal-ZIP-28-Royal-Heritage-Navbar-CSS-Fix.zip` — `248` unique entries, `0` duplicates, `0` secret/test/cache files, `testzip() = None` |
| 7 | Workspace Build & Lint | **PASS** | `compile_applet` + `lint_applet` passed (`0` errors) |

---

## 4. Not Performed in Headless Sandbox (`NOT TESTED`)

| # | Check | Status | Reason |
|---|---|---|---|
| 1 | **Actual Browser Screenshot Verification** (`1920×1080`, `1600×900`, `1366×768`, `1024×768`, `768×1024`, `430×932`, `390×844`, `360×800`) & live interactive hover/click/touch/Escape testing | **NOT TESTED** | No Chromium or Playwright browser binary is installed in this sandbox container. Visually inspect `https://ratnamahal.site.je/` after uploading the 4 files and hard-refreshing (`Ctrl+F5`). |
| 2 | **Live InfinityFree Upload & HTTPS Verification** | **NOT TESTED** | Sandbox cannot access live InfinityFree FTP or hosting environment. |
