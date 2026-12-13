# VeriGrid WPML Directory Suite

An independent, free, open-source (**GPLv2+**) WordPress utility built by [VeriGrid](https://verigrid.ca) for site owners operating large multilingual directories with **GeoDirectory** and **WPML**.

> **Important Notice & Backup Warning:** This plugin performs bulk database operations on GeoDirectory listings, taxonomy metadata, and WPML translation tables. Always take a full database backup before running batch linking, rescue operations, or category syncs. VeriGrid WPML Directory Suite is an independent third-party utility and is not affiliated with, endorsed by, or sponsored by GeoDirectory (AyeCode) or WPML (OnTheGoSystems). Provided as-is under GPLv2+ with no warranty.

---

## Key Features

### Tab 1 — Batch Linker & Import Rescue
- **Chunked AJAX Batch Linking:** Links multilingual GeoDirectory listings in safe batches (100 listings per batch) using configurable match fields to avoid PHP timeouts on large directories.
- **Misplaced Import Rescue:** Identifies and reassigns imported listings that landed under the wrong language or failed to bind to their WPML translation group.

### Tab 2 — Category Map Icon & Legend Sync
- **One-Click Visual Parity:** Synchronizes GeoDirectory category map icons and map legends across all active WPML languages.
- **Dry-Run Previews:** Inspect proposed changes before writing anything to the database.

### Tab 3 — Opt-In Frontend Compatibility Fixes
- **Dynamic Location Slugs:** Resolves multilingual routing edge cases for GeoDirectory location slugs.
- **Language Switchers & Shortcodes:** Supports multi-format WPML language switchers and language-aware listing shortcodes.
- **Clean Uninstall:** Removes plugin options cleanly upon uninstallation.

---

## Installation

1. Download the latest `verigrid-wpml-directory-suite.zip` from the [**Releases**](../../releases) page.
2. In your WordPress Admin, go to **Plugins → Add New → Upload Plugin**.
3. Upload the `.zip` file, click **Install Now**, and **Activate**.
4. Make a full database backup before running any bulk tool.

---

## Requirements

- WordPress 6.0+
- PHP 7.4+ (PHP 8.1+ recommended)
- GeoDirectory v2+
- WPML Multilingual CMS

---

## License

Licensed under the **GNU General Public License v2.0 or later (GPLv2+)**.

Built and maintained in production across the [VeriGrid](https://verigrid.ca/verigrid-wpml-directory-suite/) directory network.
