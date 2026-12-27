# InfinityFree Deployment & Upgrade Guide — RatnaMahal ZIP 28

This guide covers **safe, zero-data-loss upgrades on live production (`https://ratnamahal.site.je`)**, **clean fresh installations**, **database safety**, and the **manual Bulk Design Studio workflow** on InfinityFree shared hosting (PHP 8.2 + MySQL/MariaDB).

---

## 1. Quick Upgrade: ZIP 26 / ZIP 27 → ZIP 28 (Navbar-Only Fix — Zero Database Changes)

ZIP 28 is a **frontend storefront navbar-only CSS/HTML/JS fix**. No database migration, no SQL import, and no backend or Admin Console changes are required when upgrading from ZIP 26 or ZIP 27.

### Exact 4 Files to Upload from `htdocs-ready/` into `/htdocs/`
1. `includes/header.php`
2. `includes/footer.php`
3. `assets/css/navbar-heritage.css`
4. `assets/js/main.js`

After uploading those 4 files, hard-refresh (`Ctrl+F5` / `Cmd+Shift+R`) `https://ratnamahal.site.je/` — cache-busters (`?v=28`) immediately apply the corrected ivory/gold nav colors, single search focus ring, clean search autocomplete behavior, and intentional dropdown logic while leaving `config/database.local.php`, live `uploads/`, products, orders, and customer sessions 100% untouched.

---

## 2. Critical Upload & Data-Preservation Rules (Full Upgrades from ZIP 20–25 → ZIP 28)

When updating an existing live RatnaMahal website, **never blindly overwrite or FTP-mirror-delete your live `/htdocs/` directory**:

### A. Live Files & Folders That Must NEVER Be Overwritten or Deleted
| Live Server Path | Why It Must Remain Untouched |
|---|---|
| **`htdocs/config/database.local.php`** | Stores your live InfinityFree MySQL hostname, database name, username, password, and `SITE_BASE_URL`. Overwriting or deleting it disconnects the live storefront and Admin Console. |
| **`htdocs/uploads/`** *(entire live folder)* | Holds all production product photos (`uploads/products/`), category images (`uploads/categories/`), promotional banners (`uploads/banners/`), videos (`uploads/videos/`), and active runtime cache (`uploads/cache/`). **Never delete, replace, or FTP-mirror-delete the live `uploads/` folder.** |

### B. Application Files From `htdocs-ready/` to Upload on Full Upgrades
- **Root PHP & Apache/SEO files**: `.htaccess`, `favicon.ico`, `robots.txt`, `robots.php`, `sitemap.php`, and all root `*.php` storefront pages.
- **Application directories** (merge/overwrite code files only — never delete extra remote files): `actions/`, `admin/`, `assets/`, `database/`, `includes/`.
- **Safe config files only**: `config/database.php` and `config/database.example.php` (**never touch** `config/database.local.php`).
- **Skip `uploads/`** on existing stores; only verify `htdocs/uploads/.htaccess` and the 5 writable (`0755`) subdirectories (`products/`, `categories/`, `banners/`, `videos/`, `cache/`) exist on the live server.

### C. Safe Steps for Existing Production Upgrade (ZIP 20–25 → ZIP 28)
1. **Back up first**: Export your live MySQL database in phpMyAdmin (`.sql`) and save a local backup copy of `htdocs/config/database.local.php` and `htdocs/uploads/`.
2. **Upload application files** from `htdocs-ready/` following Section 2B (excluding `config/database.local.php` and `uploads/`).
3. **Remove legacy AI files (only if upgrading from ZIP 21–23)**: Delete `htdocs/includes/ai-vision.php`, `htdocs/config/ai.example.php`, `htdocs/config/ai.local.php`, and `htdocs/config/.ai-secret.key.php` if present.
4. **Database migration**:
   - **Upgrading from ZIP 25, ZIP 26, or ZIP 27**: **No SQL migration required.**
   - **Upgrading from ZIP 20–24**: Import **`database/migration-zip25-cleanup-legacy-ai.sql`** in phpMyAdmin (safe, idempotent; removes only obsolete `ai_*` settings without dropping columns or deleting any production records). Never import `database/database.sql` on a live store.
5. **Verify live on `https://ratnamahal.site.je`**:
   - Hard-refresh (`Ctrl+F5`) and inspect initial load (zero open dropdowns over hero), ivory text contrast on burgundy nav strip, active gold capsule, clean search input focus (no dark browser autocomplete box, no double border), intentional dropdown opening/closing, and responsive layouts from `1920×1080` down to `360×800`.

---

## 3. Fresh Installation on InfinityFree (New Store Only)

1. Create a new MySQL database in InfinityFree Control Panel and note your **MySQL Hostname**, **Database Name**, **Username**, and **Password**.
2. Extract `RatnaMahal-ZIP-28-Royal-Heritage-Navbar-CSS-Fix.zip` and upload the complete contents of **`htdocs-ready/`** (including `uploads/` with its `.htaccess` and `.gitkeep` folders) into InfinityFree `/htdocs/`.
3. Copy `htdocs/config/database.example.php` to `htdocs/config/database.local.php` and fill in `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and `SITE_BASE_URL` (`https://ratnamahal.site.je`).
4. Open **phpMyAdmin → Select your new database → Import** and import **`database/database.sql`** (creates 29 clean AI-free InnoDB tables).
5. Open `https://ratnamahal.site.je/admin/setup-admin.php` once to create your first **Super Admin** account (locks automatically afterward).
6. Log in at `https://ratnamahal.site.je/admin/login.php` and configure showroom contact details, UPI/bank transfer instructions, and SEO settings under **Admin → Site Settings**.

---

## 4. Directory Permissions & Security Checklist

- Ensure `uploads/` and its 5 subdirectories (`products/`, `categories/`, `banners/`, `videos/`, `cache/`) are writable (`0755`).
- Keep root **`.htaccess`** intact (blocks direct web access to `config/`, `includes/`, `database/`, `admin/includes/`, and `.sql`/`.log`/`.env`/`.md`/`.bak` files).
- Keep **`uploads/.htaccess`** intact (blocks PHP, script, HTML, and SVG execution inside uploaded media folders).
- Keep `APP_ENV` set to `'production'` in `config/database.php`.
