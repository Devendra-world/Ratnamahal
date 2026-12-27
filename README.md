# RATNAMAHAL – ROYAL JEWELLERY HOUSE (ZIP 28 – Royal Heritage Luxe Navbar Visual Correction)

Production PHP 8.2 + MySQL/MariaDB e-commerce storefront and Atelier Admin Console for **RATNAMAHAL – ROYAL JEWELLERY HOUSE** (`https://ratnamahal.site.je/`), built for **InfinityFree** shared hosting with zero Node.js, Firebase, AI, or external backend dependencies.

---

## What's Fixed in ZIP 28 (Navbar CSS, Search & Dropdown Correction)

Built directly on ZIP 27, ZIP 28 fixes every visual, specificity, search, and dropdown issue identified in live testing — while keeping the database schema, PHP backend, authentication, search logic, cart/checkout, wishlist, product pages, footer, SEO, and Admin Console completely untouched:

1. **Navigation Text Color & Contrast Fix (`assets/css/navbar-heritage.css`)**:
   - Resolved CSS specificity conflicts where legacy `style.css` (`.primary-nav a { color: var(--text-main); padding: 6px 0; }` and `.primary-nav a:hover { color: var(--burgundy); }`) and `responsive.css` overrode ZIP 27's single-class `.rh-nav-link` selectors and turned burgundy-bar links nearly black or invisible on hover.
   - All navbar links (`Home`, `Real Gold`, `Imitation Jewellery`, `Collections`, `About`, `Contact`, `Our Heritage`) now use scoped `.rh-header .primary-nav.rh-nav-ribbon a.*` selectors with zero `!important` shortcuts: crisp champagne-ivory (`#FFF7E8`) text + brushed-gold (`#F2CC6E`) icons by default, warm gold hover wash with bright `#FFFDF8` text, brushed-gold active capsule with dark burgundy `#2B0710` text, and high-contrast keyboard `:focus-visible` outlines.
2. **Search Field & Native Browser Autocomplete Fix (`includes/header.php`, `assets/css/navbar-heritage.css`)**:
   - Confirmed the dark `"original gold"` popup was native browser form-history autocomplete (zero `<datalist>` or custom JS suggestion box exists in the codebase). Added `autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"` on the navbar search inputs while preserving `action="search.php"`, `method="get"`, and `name="q"`.
   - Fixed the double-looking focus border by suppressing the inner `<input>` focus rectangle so only the outer rounded pill displays a single crisp metallic-gold focus ring (`:focus-within`).
3. **Dropdown Behavior & Hero Overlap Fix (`assets/css/navbar-heritage.css`, `assets/js/main.js`)**:
   - Removed the unpredictable pure-CSS `:hover` pop-open rule that caused the Real Gold dropdown to open over the hero area whenever the cursor crossed near it.
   - Dropdowns are now strictly JS-managed (`.is-open`) with click/tap/keyboard (`ArrowDown`, `Escape`) activation, a 150ms desktop-only mouse hover-intent delay, immediate dismissal when the search input is focused or typed in, outside-click/scroll/resize dismissal, single-open-menu enforcement, and automatic viewport-edge alignment clamping.
4. **Legacy Responsive Conflict Cleanup (`assets/css/navbar-heritage.css`)**:
   - Neutralized legacy `responsive.css` overrides affecting `.brand-wordmark`, `.brand-descriptor`, `.header-search-form`, and `.header-bag-btn` (including mobile bottom-nav Bag height/padding parity) across `1920px` down to `360px`.

---

## Release Folder Structure

Both webroot folders inside `RatnaMahal-ZIP-28-Royal-Heritage-Navbar-CSS-Fix.zip` are 100% SHA-256 identical:

- `htdocs-ready/` — Ready for InfinityFree `/htdocs/`
- `public_html/` — Identical copy for cPanel / standard Apache `public_html/` hosting

Root documentation included: `README.md`, `DEPLOYMENT_GUIDE_INFINITYFREE.md`, `CHANGELOG.md`, `SEO_AND_GOOGLE_VISIBILITY_GUIDE.md`, `PROMOTIONAL_BANNER_GUIDE.md`, `VERIFICATION_REPORT.md`.

---

## Zero Database Changes (ZIP 26/27 → ZIP 28)

- **No SQL migration required** when upgrading from ZIP 25, ZIP 26, or ZIP 27.
- **Never overwrite** `htdocs/config/database.local.php` or the live `htdocs/uploads/` directory.
