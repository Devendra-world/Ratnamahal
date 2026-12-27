# RatnaMahal — Promotional Banner Manager Guide (ZIP 21)

ZIP 21 introduces a full **Admin Promotional Banner Manager** paired with a luxury responsive storefront display system. Administrators can launch, schedule, preview, pause, archive, or delete seasonal, bridal, festive, gold-showcase, and imitation-collection banners directly from the Admin panel without editing code.

---

## 1. Database Prerequisite (Existing Stores Only)

- **Fresh Install (`database.sql`):** The `promotional_banners` InnoDB table is already included.
- **Upgrading from ZIP 20:** Run the additive, idempotent migration once via phpMyAdmin before opening the Promotional Banners admin page:
  - `database/migration-zip21-promotional-banners.sql`
- Existing products, orders, customers, legacy hero banners, and inventory records are untouched.

---

## 2. Accessing the Manager

1. Sign in to the Admin Panel (`/admin/`).
2. Click **Promotional Banners** in the sticky left sidebar (`admin/promotional-banners.php`).
3. Use the top status filter tabs to view banners by lifecycle state:
   - **All Active** — Live Now + Scheduled + Inactive (non-archived)
   - **Live Now** — Active banners whose schedule window is currently open
   - **Scheduled** — Active banners with a future `start_datetime`
   - **Expired** — Banners whose `end_datetime` has passed
   - **Inactive** — Manually paused banners
   - **Archived** — Soft-archived past campaigns retained for reuse or audit

---

## 3. Creating or Editing a Promotional Banner

### A. Campaign Category (14 Presets + Custom)
Choose from 14 built-in jewellery & retail campaign categories or select **Custom Category** and enter your own label:
1. Festive Offer
2. Diwali Sale
3. Navratri Special
4. Akshaya Tritiya
5. Dhanteras Special
6. Wedding / Bridal Collection
7. New Arrival
8. Real Gold Showcase
9. Imitation Jewellery Sale
10. Limited Time Deal
11. Clearance Offer
12. Brand Story
13. Ahmedabad Showroom Announcement
14. Seasonal Lookbook
15. Custom Category (admin-defined label)

### B. Banner Copy & Call to Action
- **Title (Required):** Concise headline (aim for 4–8 words for clean visual hierarchy).
- **Subtitle / Description:** Optional 1–2 short lines highlighting the offer or collection.
- **Badge / Eyebrow Label:** Short uppercase accent tag (e.g., `FESTIVE EDITION`, `MADE TO ORDER`, `AHMEDABAD SHOWROOM`).
- **CTA Button Text & Target Link:** Example: `Explore Bridal Gold` -> `category.php?slug=gold-bridal-sets` or `Shop Imitation` -> `shop.php?type=imitation`.
- **Internal Destination Policy:** Keep links pointing to real storefront pages (`shop.php`, `category.php`, `product.php`, `ahmedabad-jewellers.php`, `contact.php`). Never fabricate fake discounts or fake Real Gold prices.

### C. Responsive Images & Alt Text
Upload optimized artwork tailored for desktop and mobile viewports:
- **Desktop Image:** Recommended **`1600 × 680 px`** (wide luxury landscape framing, JPG/WebP/PNG).
- **Mobile Image (Optional):** Recommended **`900 × 900 px`** or **`900 × 1100 px`** (if omitted, the storefront gracefully reuses the desktop image with responsive `object-fit: cover`).
- **Image Alt Text:** Always provide clear descriptive alt text for accessibility and Google Image SEO (e.g., *"Traditional 22K bridal gold necklace collection by RATNAMAHAL Ahmedabad"*).
- **SEO & Accessibility Rule:** Never flatten all headline and CTA text solely into the image file. Keeping headlines, subtitles, and CTA links in HTML ensures crisp text on every screen, screen-reader accessibility, and crawlable content for search engines.

### D. Visual Theme, Overlay & Display Position
- **5 Luxury Visual Themes:**
  - `royal_burgundy` — Deep RatnaMahal burgundy silk with champagne gold framing
  - `champagne_gold` — Warm ivory & burnished gold editorial look
  - `midnight_velvet` — Deep obsidian night backdrop for diamond/kundan brilliance
  - `emerald_heritage` — Royal emerald jewel-tone accent for festive & bridal drops
  - `ivory_editorial` — Minimal light luxury card for daytime editorial highlights
- **Overlay Opacity (`0.00` to `0.85`):** Adjust contrast scrim behind text so copy stays legible over bright photography.
- **5 Storefront Display Positions:**
  - `homepage_hero` — Top luxury spotlight section on `index.php`
  - `homepage_top` — Upper promotional strip below hero on `index.php`
  - `homepage_mid` — Mid-page editorial campaign banner on `index.php`
  - `homepage_bottom` — Lower closing highlight above footer on `index.php`
  - `shop_top` — Top collection campaign banner on `shop.php`
- **Sort Order:** Lower numbers appear first when multiple banners share the same position (automatically rendered in a luxury responsive carousel).

### E. Campaign Scheduling (`start_datetime` & `end_datetime`)
- Leave both empty to display immediately whenever status is **Active**.
- Set **Start Date & Time** to queue a festive drop in advance (status automatically displays as **Scheduled** until the start time arrives).
- Set **End Date & Time** to automatically expire time-bound promotions without manual midnight edits.
- **Priority Toggle:** Enable **Featured / Priority** to elevate key seasonal campaigns ahead of routine banners.

### F. Live Luxury Preview Before Publishing
- As you type titles, switch themes, change badges, adjust overlay opacity, or pick new desktop/mobile images, the **Live Luxury Preview** panel updates in real time inside `admin/promotional-banners.php` so you can verify typography contrast and framing before clicking **Save Banner**.

---

## 4. Storefront Rendering, Caching & Reduced Motion

- **Automatic Performance Caching:** `includes/promo-banners.php` caches active banner metadata in `uploads/cache/promo-banners.json` (TTL 120 seconds) so homepage and shop views avoid repeated heavy queries on InfinityFree shared hosting.
- **Instant Cache Invalidation:** Every admin create, edit, toggle, archive, restore, or delete action immediately clears `uploads/cache/promo-banners.json` so changes appear live on the very next page load.
- **Multi-Banner Luxury Carousel:** When 2 or more live banners occupy the same display slot, the storefront automatically upgrades the slot into an accessible carousel (`[data-pb-carousel="1"]`) featuring smooth transitions, pause-on-hover/focus, prev/next controls, dot indicators, keyboard support, and touch swipe.
- **Reduced Motion Compliance:** Visitors with `prefers-reduced-motion: reduce` enabled automatically receive crisp static transitions without shimmer or continuous autoplay movement.

---

## 5. Safe Archiving, Deletion & Media Cleanup

- **Deactivate / Pause:** Hides a banner immediately while keeping it editable for later reuse.
- **Archive / Restore:** Moves finished campaigns out of your active list while preserving campaign copy and images for next year's festival.
- **Permanent Delete:** Requires explicit confirmation and valid CSRF token, logs an entry in `admin_audit_logs`, deletes the `promotional_banners` row, and calls `deleteUnusedUploadedMediaFile()` to safely remove uploaded desktop/mobile banner files **only if** no other banner, product, or category still references them.
