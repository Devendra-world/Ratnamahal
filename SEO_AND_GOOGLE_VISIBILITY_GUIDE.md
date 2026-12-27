# RatnaMahal — SEO, Google Search Visibility & Local SEO Guide (ZIP 21)

This guide documents the technical SEO architecture, brand favicon & site-name setup, natural keyword-to-page mapping, XML sitemap deployment, Google Search Console onboarding, and Google Business Profile steps for **RATNAMAHAL – ROYAL JEWELLERY HOUSE** (`https://ratnamahal.site.je/`).

> **Important Honesty Notice:** Proper technical SEO, structured data, crawlable favicons, XML sitemaps, and Google Business Profile optimization make your website clean and eligible for Google Search features, but **no code change can guarantee** Google rankings, indexing speed, rich-result display, site-name rendering, favicon rendering, or Google Maps local pack placement. Google decides these independently based on crawl history, domain authority, user signals, and verification.

---

## 1. Technical SEO Audit & ZIP 21 Implementation Summary

### Root Cause Fixed: Google Search Favicon & Brand Icon
- **Previous Issue (ZIP 20):** `includes/header.php` previously emitted an inline `<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,...">`. Google Search does not index `data:` URI favicons and requires real, crawlable, square icon files served over HTTPS (in multiples of `48×48` px) or a valid `/favicon.ico`.
- **ZIP 21 Fix:** Replaced inline `data:` icons across both the public storefront (`includes/header.php`) and Admin panel (`admin/includes/admin-header.php`) with a complete crawlable brand icon set:
  - `/favicon.ico` — multi-resolution ICO (`16×16`, `32×32`, `48×48`)
  - `/assets/favicon-48.png` — `48×48` PNG (Google minimum square multiple)
  - `/assets/favicon-96.png` — `96×96` PNG
  - `/assets/apple-touch-icon.png` — `180×180` PNG (iOS/Safari home screen)
  - `/assets/favicon-192.png` — `192×192` PNG (Android/Chrome & Search)
  - `/assets/favicon-512.png` — `512×512` PNG (Brand logo & `Organization` / `JewelryStore` JSON-LD `logo`)
  - `/assets/logo.svg` — scalable vector royal burgundy & champagne gold "R" crest
- `robots.php` and `robots.txt` explicitly allow `/favicon.ico`, `/assets/`, `/uploads/`, and `Googlebot-Image`.

### Metadata, Canonical URLs & Indexing Controls
- **Unique `<title>` and `<meta name="description">`** on every public page (`index.php`, `shop.php`, `category.php`, `product.php`, `ahmedabad-jewellers.php`, `about.php`, `contact.php`, `privacy.php`, `terms.php`, `returns.php`, `shipping.php`).
- **Brand Site Name (`RATNAMAHAL`)**: Emitted consistently in `<title>`, `og:site_name`, and homepage `WebSite` JSON-LD (`"name": "RATNAMAHAL"`, `"alternateName": ["RATNAMAHAL – ROYAL JEWELLERY HOUSE", "RatnaMahal"]`).
- **Self-referencing `<link rel="canonical">`** on every indexable page using clean HTTPS URLs under `https://ratnamahal.site.je/`.
- **Strict `noindex` Protection on Private / Duplicate / Parameterized Pages**:
  - Admin pages (`/admin/*`): disallowed in `robots.txt` + `noindex, nofollow`.
  - Auth, Cart, Checkout, Customer Account, Private Actions & APIs (`login.php`, `register.php`, `forgot-password.php`, `reset-password.php`, `cart.php`, `checkout.php`, `order-success.php`, `account.php`, `wishlist.php`, `actions/*`, `api/*`): disallowed / `noindex`.
  - `search.php`: `noindex, follow` to prevent unlimited filter/query URL index bloat while letting Googlebot follow links to real product pages.
  - Paginated category listings (`category.php?...&page=2+`): `noindex, follow` to avoid near-duplicate thin pagination pages.

### Structured Data (JSON-LD) Accuracy & Policy Compliance
- **`WebSite`** (`index.php`): Brand name `RATNAMAHAL`, canonical URL, and `SearchAction` pointing to `search.php?q={search_term_string}`.
- **`Organization` & `JewelryStore`** (`includes/functions.php`, `index.php`, `ahmedabad-jewellers.php`, `contact.php`):
  - Verified business name: `RATNAMAHAL – ROYAL JEWELLERY HOUSE`
  - Verified showroom locality: `Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India`
  - Verified phone numbers: `+91 97379 88789`, `+91 91061 87776`, `+91 92656 43180`
  - Verified Google Maps link (`hasMap`)
  - Real `assets/favicon-512.png` brand logo
  - **Zero fabricated data:** No invented opening hours, no fake street numbers, and no fake aggregate ratings.
- **`Product` (`product.php`)**:
  - **Imitation Jewellery:** Outputs valid `Offer` with `priceCurrency: "INR"`, actual database `price`, and real inventory-backed `availability` (`InStock` / `OutOfStock`).
  - **Real Gold Jewellery (Made to Order):** Strictly respects **Price on Request** — never fabricates a numeric gold price, never outputs a misleading `0` INR offer, and never fabricates `AggregateRating` unless real verified customer reviews exist.
- **`CollectionPage`, `ItemList`, & `BreadcrumbList`**: Emitted cleanly on `shop.php`, `category.php`, `product.php`, and `ahmedabad-jewellers.php`.

---

## 2. Natural Keyword-to-Page Mapping

All keywords are mapped cleanly to real, useful storefront pages backed by live database products — with **zero thin doorway pages**, **zero keyword stuffing**, and **zero fabricated Real Gold prices**.

| Target Page | Primary Focus | Secondary Natural Topics |
|---|---|---|
| `/` (`index.php`) | RATNAMAHAL Royal Gold & Imitation Jewellery in Ahmedabad | Heritage gold craftsmanship, made-to-order gold jewellery, imitation jewellery online shopping India |
| `/ahmedabad-jewellers.php` | Ahmedabad Jewellers — Vaghanpole, Ratanpole | Traditional Ratanpole goldsmiths, custom bridal gold jewellery in Ahmedabad, showroom contact & Google Maps directions |
| `/shop.php?type=real_gold` | Real Gold Jewellery (Made to Order, Price on Request) | Custom 22K/18K gold jewellery Ahmedabad, bridal gold inquiry, bespoke craftsmanship |
| `/shop.php?type=imitation` | Imitation Jewellery Online Shopping (Displayed Prices & Stock) | Designer fashion & bridal imitation jewellery, ethnic necklaces, earrings, bangles with INR pricing |
| `/category.php?slug=gold-necklaces` | Gold Necklaces (Made to Order) | Bridal gold haar, traditional Gujarati necklaces, bespoke gold chokers |
| `/category.php?slug=gold-earrings` | Gold Earrings (Made to Order) | Gold jhumkas, heritage studs, chandbali designs |
| `/category.php?slug=gold-bangles` | Gold Bangles & Kadas (Made to Order) | Bridal gold bangles, carved kadas, traditional kangan |
| `/category.php?slug=gold-rings` | Gold Rings (Made to Order) | Statement gold rings, traditional & bridal rings |
| `/category.php?slug=gold-bridal-sets` | Gold Bridal Jewellery Sets (Made to Order) | Complete heritage bridal sets in Ahmedabad |
| `/category.php?slug=imitation-necklaces` | Imitation Necklaces Online | Kundan, AD, and ethnic choker sets with live price & stock |
| `/category.php?slug=imitation-earrings` | Imitation Earrings Online | Jhumkas, chandbalis, festive drop earrings |
| `/category.php?slug=imitation-bangles` | Imitation Bangles Online | Bridal chooda, kundan bangles, festive kadas |
| `/category.php?slug=imitation-bridal-sets` | Imitation Bridal Jewellery Sets Online | Wedding imitation sets ready to order online |
| `/contact.php` | Contact RATNAMAHAL Ahmedabad | Direct phone, WhatsApp consultation, Ratanpole showroom directions |

---

## 3. XML Sitemap & `robots.txt` Verification

### What `sitemap.php` (rewritten as `/sitemap.xml`) Outputs
- Starts cleanly at **byte 0** with `<?xml version="1.0" encoding="UTF-8"?>` (defensive output-buffer guard prevents accidental BOM/whitespace corruption).
- Includes `xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"` with `<image:image>` entries for product photography.
- Lists only public, indexable pages: Homepage, `ahmedabad-jewellers.php`, `shop.php` department hubs, active categories (`category.php`), active public products (`product.php`), and trust/policy pages (`about.php`, `contact.php`, `privacy.php`, `terms.php`, `returns.php`, `shipping.php`).
- Automatically excludes admin, login, registration, account, cart, checkout, search, APIs, and inactive/draft products.

### Quick Live Check After Deployment
After uploading ZIP 21 to InfinityFree, open these URLs in an incognito browser:
1. `https://ratnamahal.site.je/robots.txt` — confirm `Sitemap: https://ratnamahal.site.je/sitemap.xml` and `Allow: /favicon.ico`.
2. `https://ratnamahal.site.je/sitemap.xml` — confirm valid XML with zero PHP warnings or blank leading lines.
3. `https://ratnamahal.site.je/favicon.ico` and `https://ratnamahal.site.je/assets/favicon-192.png` — confirm both return HTTP `200 OK`.

---

## 4. Google Search Console Deployment Steps

1. **Add & Verify Property:**
   - Sign in to [Google Search Console](https://search.google.com/search-console).
   - Add `https://ratnamahal.site.je/` as a **URL-prefix property** (or verify via DNS TXT record if you control the DNS zone).
   - If using HTML file verification, upload Google's verification `.html` file directly into `htdocs/` (never overwrite `.htaccess`).
2. **Submit the XML Sitemap:**
   - Open **Indexing -> Sitemaps**.
   - Enter `sitemap.xml` and click **Submit**.
   - Confirm status becomes **Success** and review discovered URL count.
3. **Inspect Priority URLs & Request Indexing:**
   - Use the top **URL Inspection** bar for:
     - `https://ratnamahal.site.je/`
     - `https://ratnamahal.site.je/ahmedabad-jewellers.php`
     - `https://ratnamahal.site.je/shop.php?type=real_gold`
     - `https://ratnamahal.site.je/shop.php?type=imitation`
     - Top category pages (e.g., `https://ratnamahal.site.je/category.php?slug=gold-necklaces`)
   - Click **Test Live URL** to verify Googlebot fetches HTML, CSS, images, and `/favicon.ico` without blocks, then click **Request Indexing**.
4. **Monitor Ongoing Health:**
   - Check **Page Indexing** weekly for unexpected `404` or `Soft 404` entries.
   - Check **Enhancements -> Merchant listings / Product snippets / Breadcrumbs** after Google recrawls.
   - Note that Google typically requires multiple crawl cycles (often days to several weeks) to refresh site names and favicons in search results.

---

## 5. Google Business Profile (Local SEO — Ahmedabad)

For legitimate visibility when local shoppers search for jewellers near Ratanpole / Ahmedabad:

1. **Claim or Create Profile:** Visit [Google Business Profile](https://business.google.com/) and create/verify the listing for **RATNAMAHAL – ROYAL JEWELLERY HOUSE**.
2. **Keep NAP 100% Consistent With Website:**
   - **Business Name:** `RATNAMAHAL – ROYAL JEWELLERY HOUSE` (do not stuff extra keywords into the business name; Google suspends keyword-stuffed profiles).
   - **Address:** `Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India` (match the exact showroom address and pin location shown on your Google Maps link).
   - **Phone:** Primary `9737988789` (and secondary verified numbers `9106187776` / `9265643180` if needed).
   - **Website:** `https://ratnamahal.site.je/` (or link directly to `https://ratnamahal.site.je/ahmedabad-jewellers.php` if desired).
3. **Accurate Categories & Business Details:**
   - Primary Category: **Jewelry store** (or **Gold dealer / Bridal shop** as secondary categories only if accurately offered).
   - Set **actual showroom business hours** inside Google Business Profile (only add hours you genuinely honor).
   - Clearly describe both offerings: Made-to-Order Real Gold Jewellery (consultation / price on request) and Imitation Jewellery available for online ordering.
4. **Authentic Photos & Reviews:**
   - Upload real, original photos of your showroom entrance, signage, and genuine jewellery craftsmanship.
   - Invite satisfied real customers to leave honest reviews on your Google Business Profile — **never purchase or fabricate reviews**.
