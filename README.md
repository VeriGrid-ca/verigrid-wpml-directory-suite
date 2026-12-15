# VeriGrid WPML Directory Suite

**Current Release:** v1.3.0 | **License:** GPLv2+ | **Homepage:** [verigrid.ca](https://verigrid.ca/verigrid-wpml-directory-suite/)

An independent, free, open-source (**GPLv2+**) WordPress utility built by [VeriGrid](https://verigrid.ca) for site owners operating large multilingual directories with **GeoDirectory** and **WPML**—linking CSV-imported translations at **0 WPML translation words**.

> **Important Notice & Backup Warning:** This plugin performs bulk database operations on GeoDirectory listings, taxonomy metadata, and WPML translation tables. Always take a full database backup and run a **Dry-Run Preview** before executing batch linking, rescue operations, or category syncs. VeriGrid WPML Directory Suite is an independent third-party utility and is not affiliated with, endorsed by, or sponsored by GeoDirectory (AyeCode) or WPML (OnTheGoSystems). Provided as-is under GPLv2+ with no warranty.

---

## Key Features

### Tab 1 — CSV Translation Linker, Audit & Import Rescue
- **Chunked AJAX Batch Linking (0 WPML Words):** Links multilingual GeoDirectory listings in safe batches (100 listings per batch) using configurable match fields (e.g., `lab_id`, `certificate_number`) with upfront uniqueness warnings and safe title fallback (automatically disabled when multiple originals share a title).
- **TRID Collision Guardrails & Side-by-Side Resolution:** Detects occupied target-language `trid`s before writing, skips collisions during live batches so posts are never orphaned, and displays a 3-column comparison table (Candidate / Original / Claiming Post) with one-click unlinking.
- **Link Integrity Audit (Read-Only):** Compares the chosen Primary Match Field across all already-linked pairs to immediately surface cross-linked multi-branch listings.
- **Misplaced Import Rescue & Orphan Preflight Check:** Flags published posts missing WPML `icl_translations` records before you run a batch, and rescues translated listings accidentally imported under the default language.
- **In-DOM Confirmation Modals & Self-Verification:** Uses accessible in-DOM modals (no native `window.confirm()` dialogs) and automatically runs a post-batch verification check.

### Tab 2 — Category Map Icon & Legend Sync
- **One-Click Visual Parity:** Synchronizes GeoDirectory category map icons (`ct_cat_icon`, `ct_cat_font_icon`, `ct_cat_color`) and flushes cached map legends across all active WPML languages.
- **Dry-Run Previews:** Inspect proposed term-meta updates before writing anything to the database.

### Tab 3 — Opt-In Frontend Compatibility Fixes *(Disabled by Default)*
- **GD Location Language Switcher:** Preserves `/location/...` paths across WPML's language switcher when `GD Location` is left untranslated (auto-detects custom location slugs and supports directory, subdomain, and `?lang=` WPML URL formats).
- **`[gd_listings]` Language Filter:** Restricts `[gd_listings]` widgets to the active WPML language to prevent translated listings from bleeding into untranslated location pages.
- **GD Dynamic Template Routing:** Routes GeoDirectory template pages (`page_details`, `page_archive`, `page_archive_item`, `page_search`) to their active-language WPML translations on the frontend while deliberately excluding `page_location`.
- **Clean Uninstall:** Removes plugin options cleanly upon uninstallation (`uninstall.php`).

---

## Installation

1. Download `verigrid-wpml-directory-suite-v1.3.0.zip` from the [**Releases**](../../releases) page.
2. In your WordPress Admin, go to **Plugins → Add New → Upload Plugin**.
3. Upload the `.zip` file, click **Install Now**, and **Activate**.
4. Open **WPML → Directory Suite** and make a full database backup before running any bulk tool.

**v1.3.0 SHA-256:** `ce6adf14eab76bb4f644209228364135bbdc4bd9350e47fb5081803c79c90769`

---

## Requirements

- WordPress 6.0+
- PHP 7.4+ (PHP 8.1+ recommended)
- GeoDirectory v2+
- WPML Multilingual CMS

---

## Changelog

- **v1.3.0:** Replaced native JS confirm/alert dialogs with in-DOM confirmation modals; added upfront TRID collision detection, batch skipping, and 3-column side-by-side resolution with one-click Claimant Unlinking; added read-only Link Integrity Audit; added match-field uniqueness pre-checks and safe title fallback; added orphan preflight banner and automatic post-run self-verification; added opt-in GD Dynamic Template Routing toggle on Tab 3.
- **v1.2.1:** Auto-detected WPML's `tm/menu/main.php` sidebar menu slug and fixed Target Language dropdown labels.
- **v1.2.0:** Docked under WPML → Directory Suite; added configurable Primary Match Field, chunked AJAX batching, Category Icon Sync, and opt-in Frontend Compatibility Fixes.
- **v1.1.0 & v1.0.0:** Initial internal releases with Standard Linker and Rescue Misplaced Imports mode.

---

## Live Production Deployments

VeriGrid WPML Directory Suite is actively maintained and runs in production across VeriGrid's trilingual (EN / FR / ES) B2B laboratory directories:

- [MetrologyIndex](https://metrologyindex.com) — Calibration & metrology laboratories
- [EnviroLabIndex](https://envirolabindex.com) — Environmental testing laboratories
- [EMCLabIndex](https://emclabindex.com) — EMC, RF & product safety laboratories

---

## Support Policy

This plugin is built for internal use across the VeriGrid directory network and shared publicly **as-is** under the GPLv2+ license. **No support is provided.** VeriGrid does not offer troubleshooting, installation assistance, custom configuration, or bug-fix guarantees via GitHub, email, or verigrid.ca, and GitHub Issues are intentionally disabled. Use at your own risk, test in a staging environment first, and always maintain verified database backups before running bulk operations.

---

## License

Licensed under the **GNU General Public License v2.0 or later (GPLv2+)**.

Built and maintained in production across the [VeriGrid](https://verigrid.ca/verigrid-wpml-directory-suite/) directory network.
