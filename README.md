# VeriGrid WPML Directory Suite

**Version:** 1.4.1  
**Requires:** WordPress 6.0+ | PHP 7.4+ | WPML Multilingual CMS | GeoDirectory  
**License:** GPL-2.0-or-later  
**Homepage:** https://verigrid.ca/verigrid-wpml-directory-suite/

Guided toolkit for GeoDirectory + WPML directories: bulk-link CSV-imported translations in WPML at **0 WPML translation words** using auto-detected short-ID comparison fields with live uniqueness scoring, audit existing translation links, resolve TRID collisions side-by-side, rescue misplaced imports, sync translated category map icons, and enable opt-in GeoDirectory + WPML frontend compatibility fixes.

---

## What's New in v1.4.1 & v1.4.0

- **Smarter Short-ID Primary Match Field Discovery (v1.4.1):** Automatically inspects GeoDirectory custom fields, detail table columns, and post meta while excluding HTML tables (e.g., `accreditations_table`), `textarea`/`html` fields, multiline content, serialized payloads, and >120-character prose columns—ranking compact permanent IDs (`lab_id`, `certificate_number`, `license_number`, `sku`) at the top of the **Recommended** tier.
- **Backward-Compatible Admin URL Redirect (v1.4.1):** Automatically redirects legacy `?page=verigrid-wpml-suite` links and bookmarks from v1.2.x/v1.3.0 to `?page=verigrid-wpml-directory-suite` (preserving active `tab` parameters).
- **Auto-Detected Directory & Category Taxonomy Dropdowns:** Selects registered GeoDirectory post types (`gd_place`, etc.) on Tab 1 and category taxonomies (`gd_placecategory`, etc.) on Tab 2 automatically.
- **At-a-Glance Directory Language Snapshot:** Live header bar on Tab 1 displaying per-language published counts, balance badges, and missing-WPML-record preflight checks.
- **Guided Step-by-Step Action Cards:** Every button and toggle across Tabs 1, 2, and 3 displays a **Read-Only** or **Writes to Database** badge, what symptom it addresses, and when to click it.
- **Collapsible Quick-Start Workflow & Emergency Rescue Panel:** Keeps the everyday interface clean while making the 4-step CSV import checklist and Rescue Misplaced Imports tool available in one click.
- **Stronger Matching & Diagnostic Tables:** Supports unique-field matching even when titles are localized, remembers your last-used Match Field per post type, adds a user-controllable **Allow Safe Title-Only Fallback** toggle (blocking fallback across conflicting non-empty field values), explains per-row Unmatched reasons, and adds one-click **Unlink** buttons directly inside Link Integrity Audit mismatch tables.

---

## Installation

1. **Back up your WordPress database** before running any bulk operation.
2. Download `verigrid-wpml-directory-suite-v1.4.1.zip` (SHA-256: `42e96892e8eb6ce5f6417c2a944edc5175eb3d8ad444bcb69e2553591ee5dc18`).
3. In WordPress, go to **Plugins -> Add New -> Upload Plugin**, upload `verigrid-wpml-directory-suite-v1.4.1.zip`, and click **Install Now -> Replace current with uploaded** (or **Activate**).
4. Open **WPML -> Directory Suite** in the left sidebar (or click **Open Suite** on the Plugins screen).

---

## Support Policy & Disclaimer

This plugin is built for internal use across the VeriGrid directory network and shared publicly as-is under the GPL-2.0-or-later license. **No support is provided.** VeriGrid does not offer troubleshooting, installation assistance, custom configuration, or bug-fix guarantees via GitHub, email, or verigrid.ca. Always test in a staging environment first and maintain verified database backups.

Not affiliated with, endorsed by, or officially supported by OnTheGoSystems (WPML) or AyeCode Ltd (GeoDirectory).
