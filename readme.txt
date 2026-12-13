=== VeriGrid WPML Directory Suite ===
Contributors: verigrid
Tags: wpml, geodirectory, csv import, multilingual, directory
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bulk-link CSV-imported GeoDirectory translations in WPML at 0 translation words, audit link integrity, resolve TRID collisions, rescue misplaced imports, sync category map icons, and fix GD + WPML compatibility.

== Description ==

GeoDirectory's native CSV importer stores custom fields in its own database tables and ignores unregistered columns (such as `_wpml_import_*`), preventing standard WPML import tools from linking bulk-imported secondary-language listings to their default-language originals.

**VeriGrid WPML Directory Suite** solves this and bundles GeoDirectory + WPML diagnostics and compatibility utilities in one lightweight, opt-in toolkit:

1. **CSV Translation Linker (Batched AJAX + Dry Run + Collision Guardrails):**
   Links published GeoDirectory listings imported in secondary languages to their WPML default-language originals using the official `wpml_set_element_language_details` API—consuming **0 WPML translation words**. Features match-field uniqueness pre-checks, safe title fallback (disabled for duplicate titles), automatic TRID collision skipping, side-by-side collision comparison with one-click claimant unlinking, and automatic post-run self-verification.

2. **Link Integrity Audit (Read-Only):**
   Compares your chosen Primary Match Field (e.g., `lab_id` or `certificate_number`) across all already-linked original/translation pairs to immediately surface cross-linked multi-branch listings, with one-click unlinking.

3. **Rescue Misplaced Imports + Orphan Preflight Warning:**
   Automatically flags when published listings are missing WPML `icl_translations` records (prompting WPML's *Set language information* repair first), and rescues translated listings accidentally imported under the default language by matching a unique target-language phrase in `post_content`.

4. **One-Click Category Map Icon & Legend Sync:**
   Copies GeoDirectory's `ct_cat_icon`, `ct_cat_font_icon`, and `ct_cat_color` term meta from default-language categories to all translated equivalents and clears cached legend icons.

5. **Opt-In Frontend Compatibility Fixes (Disabled by Default):**
   * Preserve `/location/...` paths in WPML's language switcher when `GD Location` is left untranslated (supports directory, subdomain, and `?lang=` URL formats, and auto-detects your custom Location slug).
   * Restrict `[gd_listings]` widgets to the active WPML language to prevent translated listings from bleeding into untranslated location pages.
   * Dynamically route GeoDirectory template pages (`page_details`, `page_archive`, `page_archive_item`, `page_search`) to their active-language WPML twins while deliberately excluding `page_location`.

== Installation ==

1. Upload the `verigrid-wpml-directory-suite` folder to `/wp-content/plugins/`, or upload the `.zip` file via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Access the tool under **WPML -> Directory Suite** (or click **Open Suite** directly from the Plugins list).

== Recommended Workflow ==

1. **Take a full database backup** before running any bulk operation.
2. Switch the top WordPress admin bar language selector to your **target language** (e.g., Spanish or French) before importing your translated CSV.
3. Import via **GeoDirectory -> Settings -> Import / Export -> Listings: Import CSV** with **If post ID already exists -> Skip row**.
4. Open **WPML -> Directory Suite -> 1. CSV Translation Linker**. If the preflight banner reports missing WPML language records, run **WPML -> Support -> Fix language data -> Set language information** first.
5. Choose your Target Language, Post Type, and a unique Primary Match Field (e.g., `lab_id` or `certificate_number`), then click **Preview Matches (Dry Run)**.
6. Resolve any **TRID Collisions** or **Unmatched** rows before clicking **Link Translations Now (Batched)**.
7. After linking completes and passes post-run self-verification, run **GeoDirectory -> Status -> Tools -> Term counts** and purge your page/object cache.

== Frequently Asked Questions ==

= Does this plugin consume WPML translation credits? =
No. It links listings you have already translated and imported via CSV using WPML's internal `trid` relationship API, using 0 WPML translation words.

= Do the frontend fixes turn on automatically when I activate the plugin? =
No. All frontend compatibility fixes are opt-in and disabled by default. You can enable them individually under **Tab 3: Frontend Compatibility Fixes**. If you previously used standalone Code Snippets for the same fixes, deactivate those snippets before enabling the plugin checkboxes.

= What happens if I delete this plugin? =
All WPML links and synced category icons remain intact in your WordPress database. The plugin's `uninstall.php` cleanly removes its settings option (`vg_wpml_suite_settings`).

== Disclaimer ==

VeriGrid WPML Directory Suite is an independent community utility developed by VeriGrid (https://verigrid.ca) and released under the GNU General Public License v2.0 or later.

This plugin is NOT affiliated with, endorsed by, or officially supported by OnTheGoSystems (WPML) or AyeCode Ltd (GeoDirectory). All trademarks belong to their respective owners.

THIS SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE, AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES, OR OTHER LIABILITY ARISING FROM THE USE OF THIS SOFTWARE. ALWAYS MAINTAIN VERIFIED DATABASE BACKUPS AND TEST IN A STAGING ENVIRONMENT BEFORE RUNNING BULK OPERATIONS ON A PRODUCTION SITE.

== Changelog ==

= 1.3.0 =
* Replaced all native JavaScript `window.confirm()` and `alert()` dialogs with an accessible, automation-friendly in-DOM confirmation modal.
* Added upfront TRID collision detection in both Standard Linker and Rescue modes: collisions are skipped during live batches so posts are never orphaned, and Dry-Run Previews display a 3-column side-by-side comparison table with one-click Claimant Unlinking.
* Added read-only Link Integrity Audit mode on Tab 1 to compare the chosen Primary Match Field across all already-linked pairs and flag cross-linked branches.
* Added match-field uniqueness pre-check warnings and safe title fallback (disables title-only fallback whenever multiple originals share a title).
* Added preflight orphan warning banner when published posts lack WPML `icl_translations` records.
* Added automatic post-run self-verification after batched runs complete.
* Added third opt-in toggle on Tab 3: GeoDirectory Dynamic Template Routing (`page_details`, `page_archive`, `page_archive_item`, `page_search`, excluding `page_location`).

= 1.2.1 =
* Auto-detect active WPML parent menu slug (`tm/menu/main.php` on newer WPML versions, with fallback to `languages.php` and `tools.php`) so Directory Suite appears reliably in the WPML sidebar menu.
* Fixed Target Language dropdown labels to use WPML's `translated_name` / `native_name` keys so language names display properly (e.g., `Spanish (es)`).
* Synced plugin action link and tab URLs with the detected parent menu slug.

= 1.2.0 =
* Relocated primary menu to WPML -> Directory Suite (with Tools fallback and Plugins screen shortcut).
* Added configurable Primary Match Field (with title-only fallback).
* Upgraded Linker and Rescue execution to chunked AJAX batching (100 listings/batch) with live progress bar.
* Added Tab 2: Category Map Icon & Legend Sync (with Dry Run).
* Added Tab 3: Opt-in Frontend Compatibility Fixes (dynamic GD Location slug + multi-format WPML switcher fix, and [gd_listings] language filter).
* Added backup warnings, confirmation prompts, uninstall.php cleanup, and public disclaimer.

= 1.1.0 =
* Added Rescue Misplaced Imports mode.

= 1.0.0 =
* Initial internal release for VeriGrid directories.
