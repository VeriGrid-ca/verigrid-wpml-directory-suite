=== VeriGrid WPML Directory Suite ===
Contributors: verigrid
Tags: geodirectory, wpml, multilingual, csv-import, directory
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Guided GeoDirectory + WPML toolkit: bulk-link CSV translations at 0 WPML words with auto-detected match fields & uniqueness scoring, audit links, sync map icons, and enable opt-in frontend fixes.

== Description ==

GeoDirectory's native CSV importer stores custom fields in its own database tables and ignores unregistered columns (such as `_wpml_import_*`). As a result, standard WPML import workflows cannot automatically link bulk-imported secondary-language listings to their default-language originals.

**VeriGrid WPML Directory Suite** bridges that gap using WPML's official `wpml_set_element_language_details` API at **0 WPML translation words**, and bundles the most common GeoDirectory + WPML multilingual fixes into a guided, self-explanatory admin interface.

= Key Features =

1. **Guided CSV Translation Linker & Match Field Advisor (Tab 1)**
   * **Auto-Detected Directories & Match Fields:** Automatically inspects your active GeoDirectory post types and custom fields, scoring every candidate field's uniqueness across default-language originals (`100% unique — Recommended`, `Mostly Unique`, or `Avoid`) right inside the dropdown.
   * **At-a-Glance Directory Language Snapshot:** Live per-language published counts, balance badges, and preflight checks for published listings missing WPML `icl_translations` records.
   * **Clear Step-by-Step Button Guidance:** Every action button clearly explains what it does, whether it is Read-Only or Writes to WPML, and when to click it.
   * **TRID Collision Guardrails & Side-by-Side Resolution:** Detects occupied translation slots upfront, skips collisions during live batches so no post is ever orphaned, and displays a 3-column comparison table (Candidate / Original / Claiming Post) with one-click Claimant Unlinking.
   * **Read-Only Link Integrity Audit:** Compares your chosen Primary Match Field across all already-linked pairs to surface cross-linked multi-branch listings immediately (with one-click unlinking).
   * **Collapsible Emergency Rescue Tool:** Moves translated listings accidentally imported while wp-admin was set to the default language directly to the target language and links them without deleting or re-importing.

2. **Category Map Icon & Legend Sync (Tab 2)**
   * Auto-detects GeoDirectory category taxonomies, previews out-of-sync translated terms, copies `ct_cat_icon`, `ct_cat_font_icon`, and `ct_cat_color` term meta across all active WPML languages, and flushes GeoDirectory's cached map legend icons.

3. **Opt-In Frontend Compatibility Fixes (Tab 3 — Disabled by Default)**
   * **GD Location Language Switcher Fix:** Preserves `/location/...` paths across WPML's language switcher when `GD Location` is left untranslated (supports directory, subdomain, and `?lang=` URL formats).
   * **`[gd_listings]` Active-Language Filter:** Restricts `[gd_listings]` widgets to the active WPML language on untranslated Location pages.
   * **GD Dynamic Template Routing:** Routes `page_details`, `page_archive`, `page_archive_item`, and `page_search` to their active-language WPML translations on the frontend while deliberately excluding `page_location`.

== Installation ==

1. Back up your WordPress database before running any bulk operation.
2. Go to **Plugins -> Add New -> Upload Plugin**, upload `verigrid-wpml-directory-suite-v1.4.1.zip`, and click **Install Now -> Activate**.
3. Open **WPML -> Directory Suite** in the left sidebar (or click **Open Suite** on the Plugins screen).

== Changelog ==

= 1.4.1 =
* Added automatic backward-compatible admin URL redirect from legacy `?page=verigrid-wpml-suite` bookmarks/links to `?page=verigrid-wpml-directory-suite` (preserving active `tab` parameters and avoiding WordPress access-denied screens after upgrading from v1.3.0).
* Improved **Primary Match Field** discovery and short-ID ranking: excludes HTML tables (such as `accreditations_table`), `textarea`/`html` custom fields, multiline text, serialized payloads, and >120-character prose columns, and ranks compact permanent record IDs (`*_id`, `lab_id`, `certificate_number`, `license_number`, `sku`) ahead of URL/contact fields.
* Added automatic cleanup if an excluded rich-text/HTML field was previously remembered as a saved match field, plus full-width dropdown alignment (`680px`) so uniqueness labels are not clipped by WordPress core select styles.

= 1.4.0 =
* Added auto-detected **Primary Match Field** dropdown populated from GeoDirectory custom fields, detail tables, and post meta, complete with live uniqueness scoring (`100% unique — Recommended`, duplicate/blank counts, and collision warnings) and manual custom-key fallback.
* Added auto-detected **Directory (Post Type)** dropdown on Tab 1 and **Category Taxonomy** dropdown on Tab 2.
* Added **Directory Language Snapshot** bar at the top of Tab 1 showing live per-language published counts, balance badges, and missing-WPML-record preflight status.
* Redesigned all action areas across Tabs 1, 2, and 3 into guided step-by-step cards explaining what each button/toggle does, what symptom it solves, and when to push it, with explicit Read-Only vs. Database-Write badges.
* Added collapsible **Quick-Start CSV Import & Linking Workflow** guide and tucked **Rescue Misplaced Imports** into a clean collapsible emergency panel.
* Improved deterministic matching engine: added unique-field matching when listing titles are localized, added a user-controllable **Allow Safe Title-Only Fallback** toggle (auto-unchecked for 100%-unique ID fields), blocked title fallback across conflicting non-empty match field values, and switched to bulk SQL field loading + cursor-paginated batching.
* Added per-row diagnostic reasons to Unmatched listings, one-click Unlink buttons inside Link Integrity Audit mismatch tables, per-category change tables in Tab 2 Dry Run, and remembered last-used Match Field per post type.

= 1.3.0 =
* Replaced native JavaScript `window.confirm()` / `alert()` dialogs with accessible in-DOM confirmation modals across all execute and unlink actions.
* Added upfront TRID collision detection, automatic batch skipping, and 3-column side-by-side collision resolution with one-click Claimant Unlinking.
* Added read-only Link Integrity Audit mode, match-field uniqueness pre-checks, safe title fallback, preflight orphan warning banner, automatic post-run self-verification, and opt-in GD Dynamic Template Routing on Tab 3.

= 1.2.1 =
* Auto-detected WPML's newer `tm/menu/main.php` sidebar menu slug and fixed Target Language dropdown labels.

= 1.2.0 =
* Relocated menu to **WPML -> Directory Suite**, added configurable Primary Match Field, chunked AJAX batching, Category Icon Sync tab, and opt-in Frontend Compatibility Fixes tab.

= 1.1.0 & 1.0.0 =
* Initial internal releases with Standard Linker and Rescue Misplaced Imports mode.

== Disclaimer ==

VeriGrid WPML Directory Suite is an independent open-source utility developed by VeriGrid (verigrid.ca) under the GPL-2.0-or-later license. It is not affiliated with, endorsed by, or officially supported by OnTheGoSystems (WPML) or AyeCode Ltd (GeoDirectory). No support or warranty is provided; always back up your database and test on staging first.
