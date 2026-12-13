# VeriGrid WPML Directory Suite

**Version:** 1.3.0  
**Requires:** WordPress 6.0+ | PHP 7.4+ | WPML Multilingual CMS | GeoDirectory  
**License:** GPL-2.0-or-later  
**Homepage:** https://verigrid.ca/verigrid-wpml-directory-suite/

Bulk-link CSV-imported GeoDirectory translations in WPML at **0 WPML translation words**, audit existing translation links, resolve TRID collisions, rescue misplaced imports, sync translated category map icons, and enable opt-in GeoDirectory + WPML compatibility fixes.

---

## Why This Plugin Exists

GeoDirectory's native CSV importer stores custom fields in its own database tables and ignores unregistered columns (such as `_wpml_import_*`). Standard WPML import tools therefore cannot link bulk-imported secondary-language listings to their default-language originals.

**VeriGrid WPML Directory Suite** bridges that gap using WPML's official `wpml_set_element_language_details` API and consolidates the most common GeoDirectory + WPML multilingual fixes into a single lightweight, opt-in plugin.

---

## Features

### 1. CSV Translation Linker & Link Integrity Audit
- **0 WPML Translation Words:** Links already-translated, CSV-imported listings directly via WPML's internal `trid` API.
- **Configurable Primary Match Field:** Match listings by any unique GeoDirectory field (e.g., `lab_id`, `certificate_number`, `license_number`), with upfront uniqueness warnings and safe title-only fallback (automatically disabled when multiple originals share a title).
- **TRID Collision Guardrails & Side-by-Side Resolution:** Detects occupied target-language `trid`s upfront, skips collisions during live batches so posts are never orphaned, and displays a 3-column comparison table (Candidate / Original / Claiming Post) with one-click unlinking.
- **Read-Only Link Integrity Audit:** Compares the chosen Primary Match Field across all already-linked pairs to immediately catch cross-linked multi-branch listings.
- **Batched AJAX Execution & Self-Verification:** Processes 100 listings per request with accessible in-DOM confirmation modals, a live progress bar, and automatic post-run verification.

### 2. Rescue Misplaced Imports & Orphan Preflight Check
- **Orphan Preflight Banner:** Compares published posts in `wp_posts` against `icl_translations` and alerts you to run **WPML -> Support -> Set language information** before linking if any records are missing.
- **Rescue Mode:** Reassigns translated listings accidentally imported under the default language (identified by a unique target-language phrase in `post_content`) and links them to their originals without deleting or re-importing.

### 3. Category Map Icon & Legend Sync
- Copies `ct_cat_icon`, `ct_cat_font_icon`, and `ct_cat_color` term meta from default-language categories to all active WPML-translated categories (with Dry-Run preview) and clears GeoDirectory's cached map legend icons.

### 4. Opt-In Frontend Compatibility Fixes (Disabled by Default)
All frontend hooks remain inactive until explicitly enabled under **WPML -> Directory Suite -> 3. Frontend Compatibility Fixes**:
- **GD Location Language Switcher Fix:** Preserves `/location/...` paths across WPML's language switcher when `GD Location` is left untranslated (supports directory, subdomain, and `?lang=` URL formats, with auto-detected location slug).
- **`[gd_listings]` Language Filter:** Restricts `[gd_listings]` widgets to the active WPML language to prevent translated listings from bleeding into untranslated Location pages.
- **GD Dynamic Template Routing:** Routes `page_details`, `page_archive`, `page_archive_item`, and `page_search` to their active-language WPML translations on the frontend while deliberately excluding `page_location`.

---

## Installation

### From a GitHub Release (Recommended for WordPress Admins)
1. Download `verigrid-wpml-directory-suite-v1.3.0.zip` from the [Releases](../../releases) page.
2. In WordPress, go to **Plugins -> Add New -> Upload Plugin**, select the `.zip` file, and click **Install Now -> Activate**.
3. Open **WPML -> Directory Suite** (or click **Open Suite** from the Plugins screen).

### From Source
Clone or copy the repository contents into `/wp-content/plugins/verigrid-wpml-directory-suite/` and activate the plugin in WordPress.

---

## Recommended Workflow

1. **Back up your database** before running any bulk operation.
2. Switch the WordPress admin bar language selector to your **target language** before importing your translated CSV.
3. Import via **GeoDirectory -> Settings -> Import / Export -> Listings: Import CSV** with **If post ID already exists -> Skip row**.
4. Open **WPML -> Directory Suite -> 1. CSV Translation Linker**. If the preflight banner flags missing WPML records, run **WPML -> Support -> Fix language data -> Set language information** first.
5. Select your Target Language, Post Type (`gd_place`), and a unique Primary Match Field, then click **Preview Matches (Dry Run)**.
6. Resolve any **TRID Collisions** or **Unmatched** rows, then click **Link Translations Now (Batched)**.
7. Once post-run self-verification passes, run **GeoDirectory -> Status -> Tools -> Term counts** and purge your page/object cache.

---

## Changelog

### v1.3.0
- Replaced native JavaScript `window.confirm()` and `alert()` dialogs with an accessible in-DOM confirmation modal across all execute and unlink actions.
- Added upfront TRID collision detection, automatic batch skipping, and a 3-column side-by-side collision table with one-click Claimant Unlinking.
- Added read-only Link Integrity Audit mode on Tab 1.
- Added match-field uniqueness pre-checks and safe title fallback (disabled when multiple originals share a title).
- Added preflight orphan warning banner when published posts lack WPML `icl_translations` records.
- Added automatic post-run self-verification after batched runs complete.
- Added opt-in **GD Dynamic Template Routing** toggle on Tab 3.

### v1.2.1
- Auto-detected WPML's newer `tm/menu/main.php` sidebar menu slug (with legacy `languages.php` and `tools.php` fallbacks).
- Fixed Target Language dropdown labels to use WPML's `translated_name` / `native_name` keys.

### v1.2.0
- Relocated menu to **WPML -> Directory Suite**, added configurable Primary Match Field, chunked AJAX batching, Category Icon Sync tab, and opt-in Frontend Compatibility Fixes tab.

### v1.1.0 & v1.0.0
- Initial internal releases with Standard Linker and Rescue Misplaced Imports mode.

---

## Disclaimer

VeriGrid WPML Directory Suite is an independent open-source utility developed by [VeriGrid](https://verigrid.ca) and released under the GPL-2.0-or-later license. It is **not** affiliated with, endorsed by, or officially supported by OnTheGoSystems (WPML) or AyeCode Ltd (GeoDirectory). Always maintain verified database backups and test in a staging environment before running bulk operations on a live site.
