<?php
/**
 * Plugin Name:       VeriGrid WPML Directory Suite
 * Plugin URI:        https://verigrid.ca/verigrid-wpml-directory-suite/
 * Description:       Guided toolkit for GeoDirectory + WPML sites: bulk-link CSV-imported translations at 0 WPML words with auto-detected match fields & uniqueness scoring, audit link integrity, resolve TRID collisions, rescue misplaced imports, sync category map icons, and enable opt-in frontend compatibility fixes.
 * Version:           1.4.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            VeriGrid
 * Author URI:        https://verigrid.ca
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       verigrid-wpml-directory-suite
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'VG_WPML_SUITE_VERSION', '1.4.1' );
define( 'VG_WPML_SUITE_OPT', 'vg_wpml_suite_settings' );
define( 'VG_WPML_SUITE_SLUG', 'verigrid-wpml-directory-suite' );
define( 'VG_WPML_SUITE_LEGACY_SLUG', 'verigrid-wpml-suite' );
define( 'VG_WPML_SUITE_DIR', plugin_dir_path( __FILE__ ) );
define( 'VG_WPML_SUITE_URL', plugin_dir_url( __FILE__ ) );

require_once VG_WPML_SUITE_DIR . 'includes/class-frontend-fixes.php';
new VeriGrid_WPML_Frontend_Fixes();

if ( is_admin() ) {
    require_once VG_WPML_SUITE_DIR . 'includes/class-linker.php';
    require_once VG_WPML_SUITE_DIR . 'includes/class-icon-sync.php';

    class VeriGrid_WPML_Directory_Suite_Admin {

        const SLUG        = VG_WPML_SUITE_SLUG;
        const LEGACY_SLUG = VG_WPML_SUITE_LEGACY_SLUG;

        /** @var string */
        private $parent_slug = 'tools.php';

        /** @var VeriGrid_WPML_Linker */
        private $linker;

        /** @var VeriGrid_WPML_Icon_Sync */
        private $icon_sync;

        public function __construct() {
            $this->linker    = new VeriGrid_WPML_Linker();
            $this->icon_sync = new VeriGrid_WPML_Icon_Sync();

            add_action( 'admin_menu', [ $this, 'register_menu' ], 99 );
            add_action( 'admin_menu', [ $this, 'maybe_redirect_legacy_slug' ], 100 );
            add_action( 'admin_head', [ $this, 'admin_styles' ] );
            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'plugin_action_links' ] );

            // AJAX endpoints for Tab 1 & Tab 2 guided operations.
            add_action( 'wp_ajax_vg_wpml_get_directory_meta', [ $this, 'ajax_get_directory_meta' ] );
            add_action( 'wp_ajax_vg_wpml_linker_run', [ $this, 'ajax_linker_run' ] );
            add_action( 'wp_ajax_vg_wpml_linker_audit', [ $this, 'ajax_linker_audit' ] );
            add_action( 'wp_ajax_vg_wpml_linker_unlink', [ $this, 'ajax_linker_unlink' ] );
            add_action( 'wp_ajax_vg_wpml_icon_sync', [ $this, 'ajax_icon_sync' ] );
        }

        /**
         * Returns the VeriGrid SVG brand mark as a data URI.
         *
         * @return string
         */
        public static function get_brand_icon_uri() {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="42" height="42" fill="none">'
                 . '<rect x="7" y="7" width="21" height="21" rx="5" stroke="#20D8F5" stroke-width="5.5"/>'
                 . '<rect x="36" y="7" width="21" height="21" rx="5" stroke="#1E7385" stroke-width="5.5"/>'
                 . '<rect x="7" y="36" width="21" height="21" rx="5" stroke="#1E7385" stroke-width="5.5"/>'
                 . '<rect x="33.5" y="33.5" width="26" height="26" rx="6.5" fill="#10B981"/>'
                 . '</svg>';
            return 'data:image/svg+xml;base64,' . base64_encode( $svg );
        }

        /**
         * Auto-detects WPML's active sidebar menu slug (supports WPML 4.x & 5.x, falls back to Tools).
         */
        public function register_menu() {
            global $menu;
            $parent_slug = 'tools.php';

            if ( defined( 'ICL_SITEPRESS_VERSION' ) && is_array( $menu ) ) {
                $candidates = [
                    'tm/menu/main.php',
                    defined( 'WPML_PLUGIN_FOLDER' ) ? WPML_PLUGIN_FOLDER . '/menu/languages.php' : 'sitepress-multilingual-cms/menu/languages.php',
                    'sitepress-multilingual-cms/menu/languages.php',
                ];
                foreach ( $candidates as $slug ) {
                    foreach ( $menu as $item ) {
                        if ( isset( $item[2] ) && $item[2] === $slug ) {
                            $parent_slug = $slug;
                            break 2;
                        }
                    }
                }
            }

            $this->parent_slug = $parent_slug;

            add_submenu_page(
                $parent_slug,
                'VeriGrid WPML Directory Suite',
                'Directory Suite',
                'manage_options',
                self::SLUG,
                [ $this, 'render_page' ]
            );

            // Hidden backward-compatible alias so legacy v1.2.x/v1.3.0 URLs (?page=verigrid-wpml-suite) never hit a WP permissions error.
            add_submenu_page(
                'options.php',
                'VeriGrid WPML Directory Suite',
                'Directory Suite',
                'manage_options',
                self::LEGACY_SLUG,
                [ $this, 'render_page' ]
            );
        }

        /**
         * Automatically redirects legacy ?page=verigrid-wpml-suite links & bookmarks to ?page=verigrid-wpml-directory-suite
         * while preserving any active tab parameter.
         */
        public function maybe_redirect_legacy_slug() {
            if ( wp_doing_ajax() || ! isset( $_GET['page'] ) ) {
                return;
            }

            $requested_page = sanitize_key( wp_unslash( $_GET['page'] ) );
            if ( $requested_page !== self::LEGACY_SLUG ) {
                return;
            }

            if ( ! current_user_can( 'manage_options' ) ) {
                return;
            }

            $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
            if ( ! in_array( $tab, [ 'linker', 'icons', 'fixes' ], true ) ) {
                $tab = '';
            }

            if ( ! headers_sent() ) {
                wp_safe_redirect( $this->get_suite_url( $tab ), 302 );
                exit;
            }
        }

        /**
         * Builds the correct admin URL whether docked under WPML or Tools.
         *
         * @param string $tab Optional tab key.
         * @return string
         */
        public function get_suite_url( $tab = '' ) {
            $base = ( $this->parent_slug === 'tools.php' && ! defined( 'ICL_SITEPRESS_VERSION' ) )
                ? admin_url( 'tools.php?page=' . self::SLUG )
                : admin_url( 'admin.php?page=' . self::SLUG );

            if ( $tab !== '' ) {
                $base = add_query_arg( 'tab', $tab, $base );
            }
            return $base;
        }

        /**
         * Adds "Open Suite" quick link on the WordPress Plugins screen.
         */
        public function plugin_action_links( $links ) {
            $url  = $this->get_suite_url();
            $link = '<a href="' . esc_url( $url ) . '" style="font-weight:600;color:#0f766e;">Open Suite</a>';
            array_unshift( $links, $link );
            return $links;
        }

        /**
         * Verifies AJAX nonce and admin capability.
         */
        private function verify_ajax_access() {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Unauthorized user.' ], 403 );
            }
            check_ajax_referer( 'vg_wpml_suite_ajax', 'nonce' );
        }

        /**
         * Persists last-used match field per post type for smoother repeat visits.
         */
        private function remember_match_field( $post_type, $match_field, $allow_fallback ) {
            $raw      = get_option( VG_WPML_SUITE_OPT, [] );
            $settings = is_array( $raw ) ? $raw : [];
            if ( ! isset( $settings['saved_match_fields'] ) || ! is_array( $settings['saved_match_fields'] ) ) {
                $settings['saved_match_fields'] = [];
            }
            $settings['saved_match_fields'][ sanitize_key( $post_type ) ] = [
                'field'          => sanitize_text_field( $match_field ),
                'allow_fallback' => $allow_fallback ? 1 : 0,
            ];
            update_option( VG_WPML_SUITE_OPT, $settings );
        }

        /**
         * AJAX: Fetches Directory Language Snapshot + Auto-Scored Match Fields when Post Type changes.
         */
        public function ajax_get_directory_meta() {
            $this->verify_ajax_access();

            $post_type  = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';
            $snapshot   = $this->linker->get_directory_snapshot( $post_type );
            $discovery  = $this->linker->discover_match_fields( $post_type );
            $raw           = get_option( VG_WPML_SUITE_OPT, [] );
            $settings      = is_array( $raw ) ? $raw : [];
            $saved_meta    = $settings['saved_match_fields'][ $post_type ] ?? null;
            $excluded_keys = isset( $discovery['excluded_keys'] ) && is_array( $discovery['excluded_keys'] )
                ? $discovery['excluded_keys']
                : [];

            if ( is_array( $saved_meta ) && ! empty( $saved_meta['field'] ) && in_array( $saved_meta['field'], $excluded_keys, true ) ) {
                unset( $settings['saved_match_fields'][ $post_type ] );
                update_option( VG_WPML_SUITE_OPT, $settings );
                $saved_meta = null;
            }

            wp_send_json_success( [
                'snapshot'   => $snapshot,
                'discovery'  => $discovery,
                'saved_meta' => $saved_meta,
            ] );
        }

        /**
         * AJAX: Runs Standard Linker or Rescue mode (Dry Run or single cursor-paginated batch step).
         */
        public function ajax_linker_run() {
            $this->verify_ajax_access();

            $mode           = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'link';
            $target_lang    = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : '';
            $post_type      = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';
            $match_field    = isset( $_POST['match_field'] ) ? sanitize_text_field( wp_unslash( $_POST['match_field'] ) ) : '';
            $allow_fallback = ! empty( $_POST['allow_title_fallback'] );
            $rescue_phrase  = isset( $_POST['rescue_phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['rescue_phrase'] ) ) : '';
            $dry_run        = ! empty( $_POST['dry_run'] );
            $cursor_id      = isset( $_POST['cursor_id'] ) ? (int) $_POST['cursor_id'] : 0;

            if ( $target_lang === '' ) {
                wp_send_json_error( [ 'message' => 'Please select a Target Language first.' ] );
            }
            if ( $mode === 'rescue' && trim( $rescue_phrase ) === '' ) {
                wp_send_json_error( [ 'message' => 'Please enter a unique target-language phrase to identify misplaced listings.' ] );
            }

            if ( $cursor_id === 0 ) {
                $this->remember_match_field( $post_type, $match_field, $allow_fallback );
            }

            $res              = $this->linker->process_run( [
                'mode'                 => $mode,
                'target_lang'          => $target_lang,
                'post_type'            => $post_type,
                'match_field'          => $match_field,
                'allow_title_fallback' => $allow_fallback,
                'rescue_phrase'        => $rescue_phrase,
                'dry_run'              => $dry_run,
                'cursor_id'            => $cursor_id,
                'batch_size'           => 100,
            ] );
            $res['snapshot']  = $this->linker->get_directory_snapshot( $post_type );

            wp_send_json_success( $res );
        }

        /**
         * AJAX: Runs Read-Only Link Integrity Audit across already-linked pairs.
         */
        public function ajax_linker_audit() {
            $this->verify_ajax_access();

            $target_lang = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : '';
            $post_type   = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';
            $match_field = isset( $_POST['match_field'] ) ? sanitize_text_field( wp_unslash( $_POST['match_field'] ) ) : '';

            if ( $target_lang === '' ) {
                wp_send_json_error( [ 'message' => 'Please select a Target Language first.' ] );
            }

            $this->remember_match_field( $post_type, $match_field, ! empty( $_POST['allow_title_fallback'] ) );

            $res             = $this->linker->run_audit( $target_lang, $post_type, $match_field );
            $res['snapshot'] = $this->linker->get_directory_snapshot( $post_type );

            wp_send_json_success( $res );
        }

        /**
         * AJAX: Unlinks a single secondary-language claimant/mismatched post into a standalone TRID.
         */
        public function ajax_linker_unlink() {
            $this->verify_ajax_access();

            $post_id   = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
            $post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';

            $res = $this->linker->unlink_translation( $post_id, $post_type );
            if ( empty( $res['success'] ) ) {
                wp_send_json_error( [ 'message' => $res['message'] ?? 'Could not unlink post.' ] );
            }

            $res['snapshot'] = $this->linker->get_directory_snapshot( $post_type );
            wp_send_json_success( $res );
        }

        /**
         * AJAX: Previews or executes Category Map Icon & Legend Sync (Tab 2).
         */
        public function ajax_icon_sync() {
            $this->verify_ajax_access();

            $taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : 'gd_placecategory';
            $dry_run  = ! empty( $_POST['dry_run'] );

            if ( ! taxonomy_exists( $taxonomy ) ) {
                wp_send_json_error( [ 'message' => sprintf( 'Taxonomy "%s" does not exist on this site.', $taxonomy ) ] );
            }

            $res = $this->icon_sync->run_sync( $taxonomy, $dry_run );
            wp_send_json_success( $res );
        }

        /**
         * Scoped admin CSS for the VeriGrid WPML Directory Suite screen.
         */
        public function admin_styles() {
            $screen = get_current_screen();
            if ( ! $screen || ( strpos( $screen->id, self::SLUG ) === false && strpos( $screen->id, self::LEGACY_SLUG ) === false ) ) {
                return;
            }
            ?>
            <style>
                .vg-wrap { max-width: 1080px; margin: 20px 20px 40px 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, sans-serif; color: #1e293b; }
                .vg-wrap * { box-sizing: border-box; }

                /* Brand Header */
                .vg-header {
                    display: flex; align-items: center; justify-content: space-between; gap: 16px;
                    background: linear-gradient(135deg, #0b1115 0%, #111c24 100%);
                    color: #f8fafc; padding: 20px 26px; border-radius: 10px;
                    margin-bottom: 18px; border-left: 4px solid #20d8f5;
                    box-shadow: 0 2px 8px rgba(15,23,42,0.12);
                }
                .vg-header-left { display: flex; align-items: center; gap: 16px; }
                .vg-header .vg-logo { width: 42px; height: 42px; flex-shrink: 0; }
                .vg-header h1 { color: #ffffff; margin: 0 0 4px 0; font-size: 20px; font-weight: 600; line-height: 1.25; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
                .vg-version-pill { background: rgba(32, 216, 245, 0.16); color: #20d8f5; border: 1px solid rgba(32, 216, 245, 0.35); font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; letter-spacing: 0.02em; }
                .vg-zero-words-pill { background: rgba(16, 185, 129, 0.16); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.35); font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 999px; white-space: nowrap; }
                .vg-header p { color: #94a3b8; margin: 0; font-size: 13px; line-height: 1.45; }

                /* Navigation Tabs */
                .vg-tabs { display: flex; gap: 6px; border-bottom: 1px solid #cbd5e1; margin-bottom: 18px; flex-wrap: wrap; }
                .vg-tab {
                    display: inline-flex; align-items: center; gap: 8px;
                    padding: 10px 18px; font-size: 13.5px; font-weight: 600;
                    color: #475569; text-decoration: none; background: #f1f5f9;
                    border: 1px solid #cbd5e1; border-bottom: none; border-radius: 8px 8px 0 0;
                    transition: all 0.15s ease;
                }
                .vg-tab:hover { background: #e2e8f0; color: #0f172a; }
                .vg-tab.is-active { background: #ffffff; color: #0f172a; border-color: #cbd5e1; box-shadow: 0 2px 0 #ffffff; position: relative; }
                .vg-tab.is-active::after { content: ""; position: absolute; top: 0; left: 0; right: 0; height: 3px; background: #0ea5e9; border-radius: 8px 8px 0 0; }

                /* Cards & Panels */
                .vg-card {
                    background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px;
                    padding: 22px 24px; margin-bottom: 18px; box-shadow: 0 1px 3px rgba(15,23,42,0.04);
                }
                .vg-card h2 { margin: 0 0 6px 0; font-size: 16px; font-weight: 600; color: #0f172a; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
                .vg-card-lead { margin: 0 0 16px 0; color: #475569; font-size: 13px; line-height: 1.5; }

                /* Directory Language Snapshot Bar */
                .vg-snapshot-bar {
                    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
                    padding: 14px 16px; margin-bottom: 16px;
                }
                .vg-snapshot-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; flex-wrap: wrap; }
                .vg-snapshot-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; }
                .vg-snapshot-title code { text-transform: none; font-size: 12px; }
                .vg-lang-pills { display: flex; gap: 10px; flex-wrap: wrap; }
                .vg-lang-pill {
                    display: inline-flex; align-items: center; gap: 8px;
                    background: #ffffff; border: 1px solid #cbd5e1; border-radius: 7px;
                    padding: 7px 12px; font-size: 12.5px;
                }
                .vg-lang-pill strong { color: #0f172a; font-size: 14px; }
                .vg-badge { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; line-height: 1.4; }
                .vg-badge-info { background: #e0f2fe; color: #0369a1; }
                .vg-badge-ok { background: #dcfce7; color: #15803d; }
                .vg-badge-warn { background: #fef3c7; color: #b45309; }
                .vg-badge-danger { background: #fee2e2; color: #b91c1c; }
                .vg-badge-neutral { background: #f1f5f9; color: #475569; }

                /* Callouts & Collapsible Workflow Guide */
                .vg-callout { border-radius: 8px; padding: 13px 16px; margin: 12px 0; font-size: 13px; line-height: 1.5; border: 1px solid transparent; }
                .vg-callout-info { background: #f0f9ff; border-color: #bae6fd; color: #0c4a6e; }
                .vg-callout-ok { background: #f0fdf4; border-color: #bbf7d0; color: #14532d; }
                .vg-callout-warn { background: #fffbeb; border-color: #fde68a; color: #78350f; }
                .vg-callout-danger { background: #fef2f2; border-color: #fecaca; color: #7f1d1d; }
                .vg-callout strong { font-weight: 600; }

                details.vg-guide-details, details.vg-rescue-details {
                    background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px;
                    margin-bottom: 18px; overflow: hidden;
                }
                details.vg-rescue-details { border-left: 4px solid #f59e0b; }
                details.vg-guide-details > summary, details.vg-rescue-details > summary {
                    padding: 14px 20px; cursor: pointer; font-weight: 600; font-size: 14px;
                    color: #0f172a; background: #f8fafc; display: flex; align-items: center;
                    justify-content: space-between; gap: 12px; list-style: none; user-select: none;
                }
                details.vg-guide-details > summary::-webkit-details-marker,
                details.vg-rescue-details > summary::-webkit-details-marker { display: none; }
                details.vg-guide-details[open] > summary,
                details.vg-rescue-details[open] > summary { border-bottom: 1px solid #e2e8f0; }
                .vg-details-body { padding: 18px 22px; }
                .vg-summary-chevron { font-size: 12px; color: #64748b; font-weight: 500; }

                .vg-steps-list { margin: 0; padding-left: 20px; color: #334155; font-size: 13px; line-height: 1.65; }
                .vg-steps-list li { margin-bottom: 6px; }

                /* Form Layout */
                .vg-form-grid { display: grid; grid-template-columns: 230px 1fr; gap: 16px 20px; align-items: start; margin-top: 14px; }
                @media (max-width: 782px) { .vg-form-grid { grid-template-columns: 1fr; gap: 8px; } }
                .vg-field-label { font-weight: 600; font-size: 13.5px; color: #0f172a; padding-top: 6px; }
                .vg-field-label small { display: block; font-weight: 400; color: #64748b; font-size: 12px; margin-top: 2px; }
                .vg-wrap .vg-field-control select, .vg-wrap .vg-field-control input[type="text"] {
                    width: 100%; max-width: 680px; min-height: 36px; font-size: 13.5px;
                }
                .vg-custom-key-wrap { margin-top: 8px; display: none; }
                .vg-custom-key-wrap.is-visible { display: block; }
                .vg-micro-help { font-size: 12.5px; color: #475569; margin: 6px 0 0 0; line-height: 1.5; max-width: 680px; }
                .vg-field-rules {
                    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 7px;
                    padding: 10px 14px; margin-top: 10px; max-width: 680px; font-size: 12.5px; color: #334155;
                }
                .vg-field-rules ul { margin: 4px 0 0 16px; padding: 0; list-style: disc; }
                .vg-field-rules li { margin-bottom: 3px; }
                .vg-inline-check { display: flex; align-items: flex-start; gap: 8px; margin-top: 10px; max-width: 680px; font-size: 13px; color: #1e293b; }
                .vg-inline-check input[type="checkbox"] { margin-top: 3px; }

                /* Guided Action Button Cards */
                .vg-action-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; margin-top: 20px; }
                .vg-action-box {
                    border: 1px solid #cbd5e1; border-radius: 9px; padding: 16px 18px;
                    background: #f8fafc; display: flex; flex-direction: column; justify-content: space-between;
                }
                .vg-action-box.is-primary { background: #f0fdf4; border-color: #86efac; }
                .vg-action-box-top { margin-bottom: 14px; }
                .vg-action-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; flex-wrap: wrap; }
                .vg-action-title { font-size: 14px; font-weight: 700; color: #0f172a; margin: 0; }
                .vg-action-desc { font-size: 12.5px; color: #334155; margin: 0 0 6px 0; line-height: 1.48; }
                .vg-action-when { font-size: 12px; color: #475569; margin: 0; line-height: 1.45; background: rgba(255,255,255,0.75); padding: 6px 9px; border-radius: 5px; border: 1px dashed #cbd5e1; }
                .vg-btn {
                    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
                    padding: 8px 15px; font-size: 13px; font-weight: 600; border-radius: 6px;
                    cursor: pointer; border: 1px solid #94a3b8; background: #ffffff; color: #0f172a;
                    text-decoration: none; transition: all 0.15s ease; min-height: 36px; width: 100%;
                }
                .vg-btn:hover { background: #f1f5f9; border-color: #64748b; color: #0f172a; }
                .vg-btn:disabled { opacity: 0.55; cursor: not-allowed; }
                .vg-btn-primary { background: #059669; border-color: #047857; color: #ffffff; }
                .vg-btn-primary:hover { background: #047857; border-color: #065f46; color: #ffffff; }
                .vg-btn-warn { background: #d97706; border-color: #b45309; color: #ffffff; }
                .vg-btn-warn:hover { background: #b45309; border-color: #92400e; color: #ffffff; }
                .vg-btn-inline { width: auto; padding: 5px 11px; font-size: 12px; min-height: 28px; }

                /* Progress & Results */
                .vg-progress-wrap { display: none; margin-bottom: 16px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px 18px; }
                .vg-progress-wrap.is-active { display: block; }
                .vg-progress-track { width: 100%; height: 12px; background: #e2e8f0; border-radius: 999px; overflow: hidden; margin: 8px 0; }
                .vg-progress-bar { height: 100%; width: 0%; background: linear-gradient(90deg, #0ea5e9, #10b981); transition: width 0.2s ease; }
                .vg-progress-meta { font-size: 12.5px; color: #334155; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; }

                .vg-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin: 14px 0; }
                .vg-stat { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; }
                .vg-stat-num { font-size: 22px; font-weight: 700; color: #0f172a; line-height: 1.2; }
                .vg-stat-lbl { font-size: 12px; color: #64748b; margin-top: 3px; }

                /* Comparison & Diagnostic Tables */
                .vg-table-scroll { overflow-x: auto; margin-top: 12px; border: 1px solid #e2e8f0; border-radius: 8px; max-height: 440px; overflow-y: auto; }
                .vg-table { width: 100%; border-collapse: collapse; font-size: 12.5px; background: #ffffff; }
                .vg-table th { background: #f1f5f9; color: #334155; font-weight: 600; text-align: left; padding: 10px 12px; border-bottom: 1px solid #cbd5e1; position: sticky; top: 0; z-index: 1; }
                .vg-table td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; vertical-align: top; line-height: 1.45; }
                .vg-table tr:last-child td { border-bottom: none; }
                .vg-code-chip { display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 1px 6px; border-radius: 4px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 11.5px; color: #0f172a; }
                .vg-meta-sub { display: block; color: #64748b; font-size: 11.5px; margin-top: 3px; }

                /* Tab 3 Fix Cards */
                .vg-fix-item { border: 1px solid #cbd5e1; border-radius: 9px; padding: 16px 18px; margin-bottom: 14px; background: #f8fafc; }
                .vg-fix-item.is-enabled { background: #f0fdf4; border-color: #86efac; }
                .vg-fix-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
                .vg-fix-label { display: flex; align-items: flex-start; gap: 10px; font-size: 14px; font-weight: 600; color: #0f172a; cursor: pointer; }
                .vg-fix-label input[type="checkbox"] { margin-top: 3px; }
                .vg-fix-body { padding-left: 26px; font-size: 13px; color: #334155; line-height: 1.5; }
                .vg-fix-body p { margin: 4px 0; }

                /* Accessible In-DOM Confirmation Modal (Automation-Friendly DOM Dialog) */
                .vg-modal-backdrop {
                    display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55);
                    z-index: 100050; align-items: center; justify-content: center; padding: 20px;
                }
                .vg-modal-backdrop.is-open { display: flex; }
                .vg-modal {
                    background: #ffffff; border-radius: 10px; max-width: 520px; width: 100%;
                    padding: 22px 24px; box-shadow: 0 20px 40px rgba(15, 23, 42, 0.25);
                    border-top: 4px solid #0ea5e9;
                }
                .vg-modal h3 { margin: 0 0 10px 0; font-size: 17px; color: #0f172a; }
                .vg-modal-body { font-size: 13.5px; color: #334155; line-height: 1.55; margin-bottom: 18px; }
                .vg-modal-summary { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 7px; padding: 10px 14px; margin-top: 10px; font-size: 12.5px; }
                .vg-modal-actions { display: flex; justify-content: flex-end; gap: 10px; }

                .vg-footer-note { font-size: 12px; color: #64748b; margin-top: 22px; line-height: 1.55; padding: 0 4px; }
            </style>
            <?php
        }

        /**
         * Renders the 3-tab VeriGrid WPML Directory Suite interface.
         */
        public function render_page() {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( 'Unauthorized.' );
            }

            $active_tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'linker';
            if ( ! in_array( $active_tab, [ 'linker', 'icons', 'fixes' ], true ) ) {
                $active_tab = 'linker';
            }

            $wpml_active = defined( 'ICL_SITEPRESS_VERSION' );
            $raw_opt     = get_option( VG_WPML_SUITE_OPT, [] );
            $settings    = is_array( $raw_opt ) ? $raw_opt : [];
            $saved_notice = '';

            // Handle Tab 3 synchronous settings save.
            if ( $active_tab === 'fixes' && isset( $_POST['vg_save_fixes'] ) && check_admin_referer( 'vg_wpml_save_fixes', 'vg_fixes_nonce' ) ) {
                $settings['fix_location_switcher']   = ! empty( $_POST['fix_location_switcher'] ) ? 1 : 0;
                $settings['fix_gd_listings_lang']    = ! empty( $_POST['fix_gd_listings_lang'] ) ? 1 : 0;
                $tpl_val                             = ! empty( $_POST['fix_gd_template_routing'] ) ? 1 : 0;
                $settings['fix_gd_template_routing'] = $tpl_val;
                $settings['fix_template_routing']    = $tpl_val; // Maintain v1.3.0 compatibility alias.
                $settings['custom_location_slug']    = isset( $_POST['custom_location_slug'] )
                    ? trim( sanitize_text_field( wp_unslash( $_POST['custom_location_slug'] ) ), '/' )
                    : '';

                update_option( VG_WPML_SUITE_OPT, $settings );
                $saved_notice = 'Frontend compatibility settings saved. Remember to purge any page cache (e.g., LiteSpeed Cache) if you toggled a frontend hook.';
            }

            $ajax_nonce = wp_create_nonce( 'vg_wpml_suite_ajax' );
            ?>
            <div class="wrap vg-wrap">
                <div class="vg-header">
                    <div class="vg-header-left">
                        <img src="<?php echo esc_attr( self::get_brand_icon_uri() ); ?>" alt="VeriGrid" class="vg-logo" />
                        <div>
                            <h1>
                                VeriGrid WPML Directory Suite
                                <span class="vg-version-pill">v<?php echo esc_html( VG_WPML_SUITE_VERSION ); ?></span>
                            </h1>
                            <p>Guided GeoDirectory + WPML translation linker, link integrity auditor, category map icon sync, and opt-in frontend fixes.</p>
                        </div>
                    </div>
                    <span class="vg-zero-words-pill">0 WPML Translation Words</span>
                </div>

                <nav class="vg-tabs" aria-label="VeriGrid WPML Directory Suite Tabs">
                    <a href="<?php echo esc_url( $this->get_suite_url( 'linker' ) ); ?>" class="vg-tab <?php echo $active_tab === 'linker' ? 'is-active' : ''; ?>">
                        1. CSV Translation Linker
                    </a>
                    <a href="<?php echo esc_url( $this->get_suite_url( 'icons' ) ); ?>" class="vg-tab <?php echo $active_tab === 'icons' ? 'is-active' : ''; ?>">
                        2. Category Icon Sync
                    </a>
                    <a href="<?php echo esc_url( $this->get_suite_url( 'fixes' ) ); ?>" class="vg-tab <?php echo $active_tab === 'fixes' ? 'is-active' : ''; ?>">
                        3. Frontend Compatibility Fixes
                    </a>
                </nav>

                <?php if ( $saved_notice !== '' ) : ?>
                    <div class="vg-callout vg-callout-ok" role="status">
                        <strong>Saved:</strong> <?php echo esc_html( $saved_notice ); ?>
                    </div>
                <?php endif; ?>

                <?php if ( ! $wpml_active && $active_tab !== 'fixes' ) : ?>
                    <div class="vg-callout vg-callout-danger">
                        <strong>WPML Multilingual CMS is not active.</strong> Please activate WPML before using the CSV Translation Linker or Category Icon Sync tools.
                    </div>
                <?php endif; ?>

                <?php
                if ( $active_tab === 'linker' ) {
                    $this->render_tab_linker( $wpml_active, $settings, $ajax_nonce );
                } elseif ( $active_tab === 'icons' ) {
                    $this->render_tab_icons( $wpml_active, $ajax_nonce );
                } else {
                    $this->render_tab_fixes( $settings );
                }
                ?>

                <!-- Accessible In-DOM Confirmation Modal (Used Across All Write Actions) -->
                <div id="vg-confirm-modal" class="vg-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="vg-modal-title">
                    <div class="vg-modal">
                        <h3 id="vg-modal-title">Confirm Action</h3>
                        <div class="vg-modal-body" id="vg-modal-body"></div>
                        <div class="vg-modal-actions">
                            <button type="button" id="vg-modal-cancel" class="vg-btn vg-btn-inline">Cancel</button>
                            <button type="button" id="vg-modal-confirm" class="vg-btn vg-btn-primary vg-btn-inline">Confirm &amp; Run</button>
                        </div>
                    </div>
                </div>
                <script>
                (function() {
                    const modalEl   = document.getElementById('vg-confirm-modal');
                    const titleEl   = document.getElementById('vg-modal-title');
                    const bodyEl    = document.getElementById('vg-modal-body');
                    const cancelBtn = document.getElementById('vg-modal-cancel');
                    const okBtn     = document.getElementById('vg-modal-confirm');
                    let activeCb    = null;

                    function close() {
                        if (!modalEl) return;
                        modalEl.classList.remove('is-open');
                        activeCb = null;
                    }
                    if (cancelBtn) cancelBtn.addEventListener('click', close);
                    if (modalEl) {
                        modalEl.addEventListener('click', function(e) {
                            if (e.target === modalEl) close();
                        });
                    }
                    document.addEventListener('keydown', function(e) {
                        if (e.key === 'Escape' && modalEl && modalEl.classList.contains('is-open')) close();
                    });
                    if (okBtn) {
                        okBtn.addEventListener('click', function() {
                            const fn = activeCb;
                            close();
                            if (typeof fn === 'function') fn();
                        });
                    }
                    window.vgOpenConfirmModal = function(title, htmlBody, okLabel, onConfirm) {
                        if (!modalEl) return;
                        titleEl.textContent = title;
                        bodyEl.innerHTML    = htmlBody;
                        okBtn.textContent   = okLabel || 'Confirm & Run';
                        activeCb            = onConfirm;
                        modalEl.classList.add('is-open');
                        okBtn.focus();
                    };
                })();
                </script>

                <div class="vg-footer-note">
                    <strong>Backup &amp; Independence Notice:</strong> Always back up your WordPress database before running bulk operations.
                    VeriGrid WPML Directory Suite is an independent open-source GPL-2.0-or-later utility developed by <a href="https://verigrid.ca" target="_blank" rel="noopener noreferrer">VeriGrid</a> and is not affiliated with or endorsed by OnTheGoSystems (WPML) or AyeCode Ltd (GeoDirectory).
                </div>
            </div>
            <?php
        }

        /**
         * Renders Tab 1: Guided CSV Translation Linker, Match Field Advisor, Link Audit & Emergency Rescue.
         */
        private function render_tab_linker( $wpml_active, array $settings, $ajax_nonce ) {
            $gd_post_types = $this->linker->get_gd_post_types();
            $first_pt      = array_key_first( $gd_post_types ) ?: 'gd_place';
            $default_pt    = isset( $gd_post_types['gd_place'] ) ? 'gd_place' : $first_pt;

            $snapshot     = $wpml_active ? $this->linker->get_directory_snapshot( $default_pt ) : [
                'default_lang'         => 'en',
                'total_wp_posts'       => 0,
                'total_wpml_assigned'  => 0,
                'missing_wpml_records' => 0,
                'source_count'         => 0,
                'languages'            => [],
            ];
            $discovery    = $wpml_active ? $this->linker->discover_match_fields( $default_pt ) : [
                'total_originals'       => 0,
                'duplicate_title_posts' => 0,
                'title_only_safe'       => false,
                'recommended_key'       => '',
                'fields'                => [],
            ];

            $default_lang = $snapshot['default_lang'];
            $languages    = $snapshot['languages'];
            $target_langs = array_filter( $languages, function( $l ) {
                return empty( $l['is_default'] );
            } );

            $saved_for_pt   = $settings['saved_match_fields'][ $default_pt ] ?? null;
            $excluded_keys  = isset( $discovery['excluded_keys'] ) && is_array( $discovery['excluded_keys'] )
                ? $discovery['excluded_keys']
                : [];
            if ( is_array( $saved_for_pt ) && ! empty( $saved_for_pt['field'] ) && in_array( $saved_for_pt['field'], $excluded_keys, true ) ) {
                unset( $settings['saved_match_fields'][ $default_pt ] );
                update_option( VG_WPML_SUITE_OPT, $settings );
                $saved_for_pt = null;
            }
            $initial_field  = '';
            if ( is_array( $saved_for_pt ) && isset( $saved_for_pt['field'] ) && $saved_for_pt['field'] !== '' ) {
                $initial_field = (string) $saved_for_pt['field'];
            } elseif ( ! empty( $discovery['recommended_key'] ) ) {
                $initial_field = (string) $discovery['recommended_key'];
            } else {
                $initial_field = 'certificate_number';
            }

            $gd_tools_url = admin_url( 'admin.php?page=gd-status&tab=tools' );
            ?>
            <!-- Collapsible Quick-Start Workflow Guide -->
            <details class="vg-guide-details">
                <summary>
                    <span>Quick-Start Guide: Recommended CSV Import &amp; Linking Workflow (Click to expand)</span>
                    <span class="vg-summary-chevron">Show / Hide Steps ▾</span>
                </summary>
                <div class="vg-details-body">
                    <ol class="vg-steps-list">
                        <li><strong>Before importing your translated CSV:</strong> Back up your database, switch the top WordPress admin bar language selector to your <strong>Target Language</strong> (e.g., Spanish or French), and set GeoDirectory's CSV importer to <em>If post ID already exists → Skip row</em>.</li>
                        <li><strong>Choose your Comparison Field below:</strong> Pick a permanent, 100%-unique identifier that stays identical across languages (such as <code>lab_id</code>, <code>certificate_number</code>, or <code>license_number</code>). Avoid shared fields like <code>zip</code>, <code>city</code>, or <code>latitude</code> on multi-branch directories.</li>
                        <li><strong>Preview first, then Link:</strong> Click <strong>Step 1: Preview Matches (Dry Run)</strong> to confirm 0 unexpected collisions or unmatched rows, then click <strong>Step 2: Link Translations Now (Batched)</strong>.</li>
                        <li><strong>Finish up:</strong> Once post-run verification shows <em>Balanced</em>, recount category totals under <a href="<?php echo esc_url( $gd_tools_url ); ?>">GeoDirectory → Status → Tools → Term counts</a> and purge your page cache.</li>
                    </ol>
                </div>
            </details>

            <div class="vg-card">
                <h2>Configure Directory &amp; Comparison Field</h2>
                <p class="vg-card-lead">
                    GeoDirectory's CSV importer ignores WPML import columns, leaving bulk-imported secondary-language listings unlinked from their default-language originals. Choose which directory and comparison field to align below.
                </p>

                <!-- At-a-Glance Directory Language Snapshot -->
                <div class="vg-snapshot-bar" id="vg-snapshot-bar">
                    <div class="vg-snapshot-head">
                        <span class="vg-snapshot-title">Directory Language Snapshot (<code id="vg-snap-pt"><?php echo esc_html( $default_pt ); ?></code>)</span>
                        <span id="vg-snap-orphan-pill">
                            <?php if ( (int) $snapshot['missing_wpml_records'] > 0 ) : ?>
                                <span class="vg-badge vg-badge-danger"><?php echo (int) $snapshot['missing_wpml_records']; ?> published listings missing WPML language records</span>
                            <?php else : ?>
                                <span class="vg-badge vg-badge-ok">All <?php echo (int) $snapshot['total_wp_posts']; ?> published listings have WPML records</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="vg-lang-pills" id="vg-snap-pills">
                        <?php if ( empty( $languages ) ) : ?>
                            <span class="vg-badge vg-badge-neutral">No active WPML languages detected.</span>
                        <?php else : ?>
                            <?php foreach ( $languages as $l ) : ?>
                                <div class="vg-lang-pill">
                                    <span><?php echo esc_html( $l['display_name'] ); ?>:</span>
                                    <strong><?php echo (int) $l['count']; ?></strong>
                                    <?php if ( $l['is_default'] ) : ?>
                                        <span class="vg-badge vg-badge-info">Default Originals</span>
                                    <?php elseif ( $l['status'] === 'balanced' ) : ?>
                                        <span class="vg-badge vg-badge-ok">Count Matches</span>
                                    <?php elseif ( $l['status'] === 'empty' ) : ?>
                                        <span class="vg-badge vg-badge-neutral">None Imported</span>
                                    <?php else : ?>
                                        <span class="vg-badge vg-badge-warn"><?php echo ( $l['diff'] > 0 ? '+' : '' ) . (int) $l['diff']; ?> vs Originals</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Preflight Missing WPML Records Warning -->
                <div id="vg-orphan-warning" class="vg-callout vg-callout-danger" style="<?php echo (int) $snapshot['missing_wpml_records'] > 0 ? '' : 'display:none;'; ?>">
                    <strong>Action Required Before Linking:</strong>
                    <span id="vg-orphan-count"><?php echo (int) $snapshot['missing_wpml_records']; ?></span> published listing(s) exist in WordPress (<code>wp_posts</code>) without a WPML language row in <code>icl_translations</code>.
                    Because WPML has not assigned them a language yet, neither the Linker nor Rescue can see them.
                    <br><strong>Fix this first:</strong> Go to <strong>WPML → Support → Troubleshooting</strong> (or activate the <em>WPML Troubleshooting</em> add-on in WPML 5.0+) and click <strong>only "Set language information"</strong>, then reload this page.
                </div>

                <div class="vg-form-grid">
                    <!-- 1. Default Source Language -->
                    <div class="vg-field-label">
                        Default Source Language
                        <small>Your primary directory language</small>
                    </div>
                    <div class="vg-field-control">
                        <span class="vg-code-chip" id="vg-default-lang-chip"><?php echo esc_html( $default_lang ); ?></span>
                        <span class="vg-micro-help" style="display:inline;margin-left:8px;">Auto-detected from WPML. Translations will be linked back to originals in this language.</span>
                    </div>

                    <!-- 2. Target Language -->
                    <div class="vg-field-label">
                        <label for="vg_target_lang">Target Language</label>
                        <small>Secondary language to link or audit</small>
                    </div>
                    <div class="vg-field-control">
                        <?php if ( empty( $target_langs ) ) : ?>
                            <em>No secondary WPML languages are active yet.</em>
                        <?php else : ?>
                            <select id="vg_target_lang" name="vg_target_lang">
                                <?php foreach ( $target_langs as $tl ) : ?>
                                    <option value="<?php echo esc_attr( $tl['code'] ); ?>">
                                        <?php echo esc_html( $tl['display_name'] . ' — ' . (int) $tl['count'] . ' published' ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="vg-micro-help">Select which translated language layer you want to preview, link, audit, or rescue.</p>
                        <?php endif; ?>
                    </div>

                    <!-- 3. GeoDirectory Post Type -->
                    <div class="vg-field-label">
                        <label for="vg_post_type_select">Directory (Post Type)</label>
                        <small>Auto-detected GeoDirectory CPTs</small>
                    </div>
                    <div class="vg-field-control">
                        <select id="vg_post_type_select">
                            <?php foreach ( $gd_post_types as $pt_slug => $pt_meta ) : ?>
                                <option value="<?php echo esc_attr( $pt_slug ); ?>" <?php selected( $default_pt, $pt_slug ); ?>>
                                    <?php echo esc_html( $pt_meta['label'] ); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="__custom__">— Enter a custom post type slug manually… —</option>
                        </select>
                        <div id="vg_custom_pt_wrap" class="vg-custom-key-wrap">
                            <input type="text" id="vg_post_type_custom" placeholder="e.g., gd_place or gd_labs" />
                        </div>
                        <p class="vg-micro-help">Switching directories automatically refreshes the available comparison fields and uniqueness scores below.</p>
                    </div>

                    <!-- 4. Smart Primary Match Field Dropdown -->
                    <div class="vg-field-label">
                        <label for="vg_match_field_select">Primary Match Field</label>
                        <small>Comparison field used to pair translations with originals</small>
                    </div>
                    <div class="vg-field-control">
                        <select id="vg_match_field_select" aria-describedby="vg-field-guidance"></select>

                        <div id="vg_custom_field_wrap" class="vg-custom-key-wrap">
                            <input type="text" id="vg_match_field_custom" placeholder="Enter exact GeoDirectory field or postmeta key (e.g., lab_id)" />
                        </div>

                        <!-- Dynamic Live Suitability Callout -->
                        <div id="vg-field-guidance" class="vg-callout vg-callout-info" style="max-width:680px;margin-top:10px;">
                            Checking field uniqueness across default-language originals…
                        </div>

                        <!-- Safe Title-Only Fallback Checkbox -->
                        <label class="vg-inline-check" id="vg-fallback-wrap">
                            <input type="checkbox" id="vg_allow_title_fallback" value="1" />
                            <span>
                                <strong>Allow Safe Title-Only Fallback</strong> when the Match Field is blank on a listing
                                <span class="vg-meta-sub">Automatically blocked whenever multiple originals share the same title or carry a different non-empty Match Field value. Leave unchecked when using a 100%-unique ID field like <code>lab_id</code>.</span>
                            </span>
                        </label>

                        <!-- Clear "How to Choose" Rules -->
                        <div class="vg-field-rules">
                            <strong>How to choose the right Comparison Field:</strong>
                            <ul>
                                <li><strong>Best choice (Recommended):</strong> A permanent, unique record ID that is never translated in your CSV (e.g., <code>lab_id</code>, <code>certificate_number</code>, <code>license_number</code>, accreditation ID, or SKU).</li>
                                <li><strong>Avoid on multi-branch directories:</strong> Shared location/contact fields (<code>zip</code>, <code>city</code>, <code>latitude</code>, <code>phone</code>) — two accreditations at the same facility or two branches in the same ZIP will collide.</li>
                                <li><strong>Title Only mode:</strong> Safe <em>only</em> when every single listing in your directory has a unique name and you kept listing titles identical across languages.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Guided Action Cards: Standard Linker & Audit -->
                <div class="vg-action-grid">
                    <!-- Step 1: Dry Run -->
                    <div class="vg-action-box">
                        <div class="vg-action-box-top">
                            <div class="vg-action-head">
                                <h3 class="vg-action-title">Step 1: Preview Matches</h3>
                                <span class="vg-badge vg-badge-info">Read-Only • Safe</span>
                            </div>
                            <p class="vg-action-desc">
                                Scans originals and target-language listings using your chosen Match Field. Reports how many pairs are ready to link, plus any occupied-slot (TRID) collisions or unmatched rows.
                            </p>
                            <p class="vg-action-when">
                                <strong>When to push:</strong> Always click this first before linking. Makes zero database changes.
                            </p>
                        </div>
                        <button type="button" id="vg-btn-preview" class="vg-btn" <?php disabled( ! $wpml_active || empty( $target_langs ) ); ?>>
                            Preview Matches (Dry Run)
                        </button>
                    </div>

                    <!-- Step 2: Execute Batched Link -->
                    <div class="vg-action-box is-primary">
                        <div class="vg-action-box-top">
                            <div class="vg-action-head">
                                <h3 class="vg-action-title">Step 2: Link Translations Now</h3>
                                <span class="vg-badge vg-badge-ok">Writes WPML • 0 Words</span>
                            </div>
                            <p class="vg-action-desc">
                                Connects matched target-language listings to their default-language originals in batches of 100 via WPML's official relationship API, skipping collisions safely and verifying balance afterward.
                            </p>
                            <p class="vg-action-when">
                                <strong>When to push:</strong> Click only after Step 1 Preview shows clean matches. Opens an on-page confirmation first.
                            </p>
                        </div>
                        <button type="button" id="vg-btn-link" class="vg-btn vg-btn-primary" <?php disabled( ! $wpml_active || empty( $target_langs ) ); ?>>
                            Link Translations Now (Batched)
                        </button>
                    </div>

                    <!-- Optional Health Check: Audit Existing Links -->
                    <div class="vg-action-box">
                        <div class="vg-action-box-top">
                            <div class="vg-action-head">
                                <h3 class="vg-action-title">Health Check: Audit Linked Pairs</h3>
                                <span class="vg-badge vg-badge-neutral">Read-Only • Diagnostic</span>
                            </div>
                            <p class="vg-action-desc">
                                Inspects listings that are <em>already</em> linked in WPML and verifies that both sides of every pair carry the exact same Primary Match Field value.
                            </p>
                            <p class="vg-action-when">
                                <strong>When to push:</strong> Run anytime after linking (or on existing directories) to catch cross-linked multi-branch listings.
                            </p>
                        </div>
                        <button type="button" id="vg-btn-audit" class="vg-btn" <?php disabled( ! $wpml_active || empty( $target_langs ) ); ?>>
                            Audit Linked Pairs (Read-Only)
                        </button>
                    </div>
                </div>
            </div>

            <!-- Collapsible Emergency Tool: Rescue Misplaced Imports -->
            <details class="vg-rescue-details" id="vg-rescue-panel">
                <summary>
                    <span>
                        Emergency Tool: Rescue Misplaced Imports
                        <span class="vg-badge vg-badge-warn" style="margin-left:8px;">Only if imported under <?php echo esc_html( $default_lang ); ?> by mistake</span>
                    </span>
                    <span class="vg-summary-chevron">Expand Rescue Tool ▾</span>
                </summary>
                <div class="vg-details-body">
                    <div class="vg-callout vg-callout-warn" style="margin-top:0;">
                        <strong>When do I need this tool?</strong>
                        Only open this if you imported a translated CSV while your top WordPress admin bar language selector was accidentally left on <code><?php echo esc_html( $default_lang ); ?></code> (causing your default-language listing count to jump above normal).
                        If your translated listings are already assigned to your Target Language, use the <strong>Standard Linker</strong> above instead.
                    </div>

                    <div class="vg-form-grid">
                        <div class="vg-field-label">
                            <label for="vg_rescue_phrase">Unique Target-Language Phrase</label>
                            <small>Phrase found only in translated descriptions</small>
                        </div>
                        <div class="vg-field-control">
                            <input type="text" id="vg_rescue_phrase" placeholder="e.g., es un laboratorio / est un laboratoire" />
                            <p class="vg-micro-help">
                                Enter a recurring phrase from your translated <code>post_content</code> descriptions that <strong>never</strong> appears in your <code><?php echo esc_html( $default_lang ); ?></code> originals.
                                Rescue uses the <strong>Target Language</strong>, <strong>Directory</strong>, and <strong>Primary Match Field</strong> selected in the card above.
                            </p>
                        </div>
                    </div>

                    <div class="vg-action-grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));">
                        <div class="vg-action-box">
                            <div class="vg-action-box-top">
                                <div class="vg-action-head">
                                    <h3 class="vg-action-title">Rescue Step 1: Preview Misplaced</h3>
                                    <span class="vg-badge vg-badge-info">Read-Only • Safe</span>
                                </div>
                                <p class="vg-action-desc">
                                    Finds listings currently assigned to <code><?php echo esc_html( $default_lang ); ?></code> whose descriptions contain your phrase, and previews how they pair against the remaining true originals.
                                </p>
                                <p class="vg-action-when">
                                    <strong>When to push:</strong> Always run this first to confirm True Originals + Misplaced Found match your expected counts.
                                </p>
                            </div>
                            <button type="button" id="vg-btn-rescue-preview" class="vg-btn" <?php disabled( ! $wpml_active || empty( $target_langs ) ); ?>>
                                Preview Misplaced Listings (Dry Run)
                            </button>
                        </div>

                        <div class="vg-action-box" style="background:#fffbeb;border-color:#fcd34d;">
                            <div class="vg-action-box-top">
                                <div class="vg-action-head">
                                    <h3 class="vg-action-title">Rescue Step 2: Move &amp; Link Now</h3>
                                    <span class="vg-badge vg-badge-warn">Moves Language &amp; Links</span>
                                </div>
                                <p class="vg-action-desc">
                                    Reassigns matched misplaced listings from <code><?php echo esc_html( $default_lang ); ?></code> straight to your Target Language and links them to their originals in batches of 100—no deleting or re-importing needed.
                                </p>
                                <p class="vg-action-when">
                                    <strong>When to push:</strong> Click only after Rescue Step 1 Preview reports your exact expected counts and 0 collisions.
                                </p>
                            </div>
                            <button type="button" id="vg-btn-rescue-run" class="vg-btn vg-btn-warn" <?php disabled( ! $wpml_active || empty( $target_langs ) ); ?>>
                                Move to Target Language &amp; Link Now (Batched)
                            </button>
                        </div>
                    </div>
                </div>
            </details>

            <!-- Live Progress & Results Container -->
            <div id="vg-progress-box" class="vg-progress-wrap" aria-live="polite">
                <strong id="vg-progress-title">Processing batch…</strong>
                <div class="vg-progress-track"><div id="vg-progress-bar" class="vg-progress-bar"></div></div>
                <div class="vg-progress-meta">
                    <span id="vg-progress-text">Starting…</span>
                    <span id="vg-progress-pct">0%</span>
                </div>
            </div>

            <div id="vg-results-container"></div>

            <script>
            (function() {
                const ajaxUrl      = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                const nonce        = <?php echo wp_json_encode( $ajax_nonce ); ?>;
                const gdToolsUrl   = <?php echo wp_json_encode( $gd_tools_url ); ?>;
                const adminEditUrl = <?php echo wp_json_encode( admin_url( 'edit.php' ) ); ?>;

                let currentDiscovery = <?php echo wp_json_encode( $discovery ); ?>;
                let currentSavedField = <?php echo wp_json_encode( $initial_field ); ?>;
                let currentSavedFallback = <?php echo wp_json_encode( is_array( $saved_for_pt ) ? ! empty( $saved_for_pt['allow_fallback'] ) : null ); ?>;
                let lastPreviewSummary = null;
                let lastActionContext  = null;


                const ptSelect       = document.getElementById('vg_post_type_select');
                const ptCustomWrap   = document.getElementById('vg_custom_pt_wrap');
                const ptCustomInput  = document.getElementById('vg_post_type_custom');
                const langSelect     = document.getElementById('vg_target_lang');
                const mfSelect       = document.getElementById('vg_match_field_select');
                const mfCustomWrap   = document.getElementById('vg_custom_field_wrap');
                const mfCustomInput  = document.getElementById('vg_match_field_custom');
                const mfGuidance     = document.getElementById('vg-field-guidance');
                const fallbackCheck  = document.getElementById('vg_allow_title_fallback');
                const fallbackWrap   = document.getElementById('vg-fallback-wrap');
                const rescueInput    = document.getElementById('vg_rescue_phrase');
                const progressBox    = document.getElementById('vg-progress-box');
                const progressTitle  = document.getElementById('vg-progress-title');
                const progressBar    = document.getElementById('vg-progress-bar');
                const progressText   = document.getElementById('vg-progress-text');
                const progressPct    = document.getElementById('vg-progress-pct');
                const resultsBox     = document.getElementById('vg-results-container');

                function escHtml(str) {
                    const div = document.createElement('div');
                    div.textContent = (str === null || str === undefined) ? '' : String(str);
                    return div.innerHTML;
                }

                function openModal(title, htmlBody, okLabel, onConfirm) {
                    if (typeof window.vgOpenConfirmModal === 'function') {
                        window.vgOpenConfirmModal(title, htmlBody, okLabel, onConfirm);
                    }
                }

                function getSelectedPostType() {
                    if (!ptSelect) return 'gd_place';
                    if (ptSelect.value === '__custom__') {
                        return (ptCustomInput.value || '').trim() || 'gd_place';
                    }
                    return ptSelect.value;
                }

                function getSelectedMatchField() {
                    if (!mfSelect) return 'certificate_number';
                    if (mfSelect.value === '__custom__') {
                        return (mfCustomInput.value || '').trim();
                    }
                    return mfSelect.value;
                }

                function findFieldMeta(key) {
                    if (!currentDiscovery || !Array.isArray(currentDiscovery.fields)) return null;
                    for (let i = 0; i < currentDiscovery.fields.length; i++) {
                        if (currentDiscovery.fields[i].key === key) return currentDiscovery.fields[i];
                    }
                    return null;
                }

                function populateMatchFieldDropdown(preferredKey, savedFallback) {
                    if (!mfSelect) return;
                    mfSelect.innerHTML = '';

                    const fields = (currentDiscovery && Array.isArray(currentDiscovery.fields)) ? currentDiscovery.fields : [];
                    const groups = {
                        recommended: { label: '★ Recommended — 100% Unique Across Originals', items: [] },
                        usable:      { label: 'Mostly Unique — Usable with Safe Title Tie-Breaker', items: [] },
                        avoid:       { label: 'Shared / Non-Unique — Avoid for Multi-Branch Directories', items: [] },
                        empty:       { label: 'Other / Currently Blank Fields', items: [] }
                    };

                    let keyExistsInList = false;
                    fields.forEach(function(f) {
                        const bucket = groups[f.tier] ? f.tier : 'empty';
                        groups[bucket].items.push(f);
                        if (f.key === preferredKey) keyExistsInList = true;
                    });

                    ['recommended', 'usable', 'avoid', 'empty'].forEach(function(gKey) {
                        if (!groups[gKey].items.length) return;
                        const og = document.createElement('optgroup');
                        og.label = groups[gKey].label;
                        groups[gKey].items.forEach(function(f) {
                            const opt = document.createElement('option');
                            opt.value = f.key;
                            opt.textContent = (gKey === 'recommended' ? '★ ' : '') + f.option_text;
                            og.appendChild(opt);
                        });
                        mfSelect.appendChild(og);
                    });

                    const specialOg = document.createElement('optgroup');
                    specialOg.label = 'Special Modes';

                    const titleOpt = document.createElement('option');
                    titleOpt.value = '__title_only__';
                    const dupTitles = currentDiscovery ? (currentDiscovery.duplicate_title_posts || 0) : 0;
                    titleOpt.textContent = dupTitles > 0
                        ? 'Title Only (post_title) — ' + dupTitles + ' originals share duplicate names (Not Safe)'
                        : 'Title Only (post_title) — All current original titles are unique';
                    specialOg.appendChild(titleOpt);

                    const customOpt = document.createElement('option');
                    customOpt.value = '__custom__';
                    customOpt.textContent = 'Enter a custom field / meta key manually…';
                    specialOg.appendChild(customOpt);
                    mfSelect.appendChild(specialOg);

                    if (preferredKey === '__title_only__') {
                        mfSelect.value = '__title_only__';
                        mfCustomWrap.classList.remove('is-visible');
                    } else if (keyExistsInList) {
                        mfSelect.value = preferredKey;
                        mfCustomWrap.classList.remove('is-visible');
                    } else if (currentDiscovery && currentDiscovery.recommended_key && !preferredKey) {
                        mfSelect.value = currentDiscovery.recommended_key;
                        mfCustomWrap.classList.remove('is-visible');
                    } else if (preferredKey) {
                        mfSelect.value = '__custom__';
                        mfCustomInput.value = preferredKey;
                        mfCustomWrap.classList.add('is-visible');
                    } else if (fields.length > 0) {
                        mfSelect.value = fields[0].key;
                        mfCustomWrap.classList.remove('is-visible');
                    } else {
                        mfSelect.value = '__custom__';
                        mfCustomInput.value = 'certificate_number';
                        mfCustomWrap.classList.add('is-visible');
                    }

                    updateFieldGuidance(savedFallback);
                }

                function updateFieldGuidance(explicitFallback) {
                    if (!mfSelect || !mfGuidance) return;
                    const val = mfSelect.value;

                    if (val === '__custom__') {
                        mfCustomWrap.classList.add('is-visible');
                        fallbackWrap.style.display = 'flex';
                        if (typeof explicitFallback === 'boolean') {
                            fallbackCheck.checked = explicitFallback;
                        }
                        const typed = (mfCustomInput.value || '').trim();
                        mfGuidance.className = 'vg-callout vg-callout-info';
                        mfGuidance.innerHTML = typed
                            ? '<strong>Custom Match Field (<code>' + escHtml(typed) + '</code>):</strong> Run <strong>Step 1: Preview Matches (Dry Run)</strong> first—the preview will check uniqueness across your originals before you link anything.'
                            : '<strong>Enter a custom field key above:</strong> Type the exact GeoDirectory custom field <code>htmlvar_name</code> or WordPress <code>postmeta</code> key.';
                        return;
                    }

                    mfCustomWrap.classList.remove('is-visible');

                    if (val === '__title_only__') {
                        fallbackWrap.style.display = 'none';
                        const dupT = currentDiscovery ? (currentDiscovery.duplicate_title_posts || 0) : 0;
                        const tot  = currentDiscovery ? (currentDiscovery.total_originals || 0) : 0;
                        if (dupT > 0) {
                            mfGuidance.className = 'vg-callout vg-callout-danger';
                            mfGuidance.innerHTML = '<strong>Warning — Duplicate Titles Detected:</strong> <strong>' + dupT + '</strong> of ' + tot + ' default-language originals share an identical title. In Title-Only mode, ambiguous titles are safely skipped as Unmatched so branches are never cross-linked. Select a unique ID field above to link multi-branch organizations.';
                        } else {
                            mfGuidance.className = 'vg-callout vg-callout-ok';
                            mfGuidance.innerHTML = '<strong>Title-Only Mode:</strong> All <strong>' + tot + '</strong> default-language originals currently have unique titles. This works only if your translated CSV kept the exact same company/listing titles.';
                        }
                        return;
                    }

                    fallbackWrap.style.display = 'flex';
                    const meta = findFieldMeta(val);
                    if (!meta) return;

                    if (typeof explicitFallback === 'boolean') {
                        fallbackCheck.checked = explicitFallback;
                    } else {
                        // Sensible auto-default: strict matching (no title fallback) when field is 100% populated & unique!
                        fallbackCheck.checked = (meta.tier !== 'recommended');
                    }

                    if (meta.tier === 'recommended') {
                        mfGuidance.className = 'vg-callout vg-callout-ok';
                        mfGuidance.innerHTML = '<strong>Recommended Field (<code>' + escHtml(meta.key) + '</code>):</strong> 100% unique across all <strong>' + meta.total + '</strong> default-language originals (0 duplicates, 0 blanks). Ideal for deterministic branch-to-branch alignment—as long as your translated CSV kept the same <code>' + escHtml(meta.key) + '</code> values.';
                    } else if (meta.tier === 'usable') {
                        mfGuidance.className = 'vg-callout vg-callout-warn';
                        mfGuidance.innerHTML = '<strong>Mostly Unique Field (<code>' + escHtml(meta.key) + '</code>):</strong> ' + meta.distinct + ' distinct values across ' + meta.total + ' originals (' + meta.duplicates + ' duplicate' + (meta.duplicates === 1 ? '' : 's') + ', ' + meta.blanks + ' blank). The linker pairs <code>' + escHtml(meta.key) + ' + post_title</code> first and refuses to guess if two branches share both.';
                    } else if (meta.tier === 'avoid') {
                        const recHint = (currentDiscovery && currentDiscovery.recommended_key)
                            ? ' Consider switching to <strong><code>' + escHtml(currentDiscovery.recommended_key) + '</code></strong> (100% unique) at the top of the dropdown.'
                            : '';
                        mfGuidance.className = 'vg-callout vg-callout-danger';
                        mfGuidance.innerHTML = '<strong>High Collision Risk (<code>' + escHtml(meta.key) + '</code>):</strong> ' + meta.duplicates + ' originals share duplicate values and ' + meta.blanks + ' are blank. Shared attributes like ZIP, city, or coordinates cannot distinguish multiple accreditations at one address or multi-branch chains.' + recHint;
                    } else {
                        mfGuidance.className = 'vg-callout vg-callout-info';
                        mfGuidance.innerHTML = '<strong>Field <code>' + escHtml(meta.key) + '</code> currently has 0 populated values</strong> on default-language originals.';
                    }
                }

                function updateSnapshotUI(snap) {
                    if (!snap) return;
                    const ptCode = document.getElementById('vg-snap-pt');
                    const pillEl = document.getElementById('vg-snap-orphan-pill');
                    const listEl = document.getElementById('vg-snap-pills');
                    const warnEl = document.getElementById('vg-orphan-warning');
                    const cntEl  = document.getElementById('vg-orphan-count');

                    if (ptCode) ptCode.textContent = snap.post_type;
                    if (pillEl) {
                        if (snap.missing_wpml_records > 0) {
                            pillEl.innerHTML = '<span class="vg-badge vg-badge-danger">' + snap.missing_wpml_records + ' published listings missing WPML language records</span>';
                        } else {
                            pillEl.innerHTML = '<span class="vg-badge vg-badge-ok">All ' + snap.total_wp_posts + ' published listings have WPML records</span>';
                        }
                    }
                    if (warnEl && cntEl) {
                        cntEl.textContent = snap.missing_wpml_records;
                        warnEl.style.display = snap.missing_wpml_records > 0 ? '' : 'none';
                    }

                    if (listEl && snap.languages) {
                        let html = '';
                        Object.keys(snap.languages).forEach(function(code) {
                            const l = snap.languages[code];
                            let badge = '';
                            if (l.is_default) {
                                badge = '<span class="vg-badge vg-badge-info">Default Originals</span>';
                            } else if (l.status === 'balanced') {
                                badge = '<span class="vg-badge vg-badge-ok">Count Matches</span>';
                            } else if (l.status === 'empty') {
                                badge = '<span class="vg-badge vg-badge-neutral">None Imported</span>';
                            } else {
                                const diffStr = (l.diff > 0 ? '+' : '') + l.diff;
                                badge = '<span class="vg-badge vg-badge-warn">' + escHtml(diffStr) + ' vs Originals</span>';
                            }
                            html += '<div class="vg-lang-pill"><span>' + escHtml(l.display_name) + ':</span> <strong>' + Number(l.count) + '</strong> ' + badge + '</div>';
                        });
                        listEl.innerHTML = html;

                        // Keep Target Language dropdown counts fresh too.
                        if (langSelect) {
                            Array.from(langSelect.options).forEach(function(opt) {
                                if (snap.languages[opt.value]) {
                                    const l = snap.languages[opt.value];
                                    opt.textContent = l.display_name + ' — ' + Number(l.count) + ' published';
                                }
                            });
                        }
                    }
                }

                async function postAjax(action, data) {
                    const form = new URLSearchParams();
                    form.append('action', action);
                    form.append('nonce', nonce);
                    Object.keys(data || {}).forEach(function(k) {
                        form.append(k, data[k]);
                    });
                    const resp = await fetch(ajaxUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: form.toString(),
                        credentials: 'same-origin'
                    });
                    return resp.json();
                }

                async function refreshDirectoryMeta() {
                    const pt = getSelectedPostType();
                    mfGuidance.className = 'vg-callout vg-callout-info';
                    mfGuidance.textContent = 'Inspecting fields and uniqueness for ' + pt + '…';
                    try {
                        const json = await postAjax('vg_wpml_get_directory_meta', { post_type: pt });
                        if (json && json.success && json.data) {
                            currentDiscovery = json.data.discovery;
                            updateSnapshotUI(json.data.snapshot);
                            const saved = json.data.saved_meta;
                            const prefKey = (saved && saved.field) ? saved.field : (currentDiscovery.recommended_key || '');
                            const prefFb  = (saved && typeof saved.allow_fallback !== 'undefined') ? Boolean(Number(saved.allow_fallback)) : undefined;
                            populateMatchFieldDropdown(prefKey, prefFb);
                        }
                    } catch (err) {
                        mfGuidance.className = 'vg-callout vg-callout-danger';
                        mfGuidance.textContent = 'Could not load directory field metadata: ' + err.message;
                    }
                }

                if (ptSelect) {
                    ptSelect.addEventListener('change', function() {
                        if (ptSelect.value === '__custom__') {
                            ptCustomWrap.classList.add('is-visible');
                            ptCustomInput.focus();
                        } else {
                            ptCustomWrap.classList.remove('is-visible');
                            refreshDirectoryMeta();
                        }
                    });
                }
                if (ptCustomInput) {
                    ptCustomInput.addEventListener('change', refreshDirectoryMeta);
                }
                if (mfSelect) {
                    mfSelect.addEventListener('change', function() {
                        lastPreviewSummary = null;
                        updateFieldGuidance(undefined);
                    });
                }
                if (mfCustomInput) {
                    mfCustomInput.addEventListener('input', function() {
                        lastPreviewSummary = null;
                        updateFieldGuidance(fallbackCheck.checked);
                    });
                }

                // Initialize dropdown on page load
                populateMatchFieldDropdown(
                    currentSavedField,
                    typeof currentSavedFallback === 'boolean' ? currentSavedFallback : undefined
                );

                function renderRecordCell(rec, fieldLabel) {
                    const valBadge = rec.raw_val
                        ? '<span class="vg-code-chip">' + escHtml(fieldLabel) + ': ' + escHtml(rec.raw_val) + '</span>'
                        : '<span class="vg-badge vg-badge-warn">' + escHtml(fieldLabel) + ': (blank)</span>';
                    const locLine = rec.location ? '<span class="vg-meta-sub">' + escHtml(rec.location) + '</span>' : '';
                    return '<strong><a href="' + escHtml(rec.edit_url) + '" target="_blank" rel="noopener">#' + Number(rec.id) + ' — ' + escHtml(rec.title) + '</a></strong><br>' + valBadge + locLine;
                }

                function renderPreviewOrLiveResults(d, isPostVerify) {
                    const mfLabel = d.match_field === '__title_only__' ? 'post_title' : d.match_field;
                    let html = '<div class="vg-card">';

                    if (isPostVerify && d.is_balanced) {
                        const listUrl = adminEditUrl + '?post_type=' + encodeURIComponent(d.post_type) + '&lang=' + encodeURIComponent(d.target_lang);
                        html += '<div class="vg-callout vg-callout-ok" style="margin-top:0;">'
                             +  '<strong>Directory Balanced — Automatic Post-Run Verification Passed!</strong><br>'
                             +  'All <strong>' + Number(d.source_total) + '</strong> originals (<code>' + escHtml(d.source_lang) + '</code>) are cleanly linked 1-to-1 with <strong>' + Number(d.target_total) + '</strong> translations (<code>' + escHtml(d.target_lang) + '</code>) — 0 pending, 0 collisions, 0 unmatched.'
                             +  '<div style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap;">'
                             +  '<a class="vg-btn vg-btn-primary vg-btn-inline" href="' + escHtml(gdToolsUrl) + '">Next Step: Recount GeoDirectory Term Counts →</a>'
                             +  '<a class="vg-btn vg-btn-inline" href="' + escHtml(listUrl) + '">View ' + escHtml(d.target_lang.toUpperCase()) + ' Listings →</a>'
                             +  '</div></div>';
                    }

                    let heading = '';
                    if (d.mode === 'rescue') {
                        heading = d.dry_run ? 'Rescue Dry-Run Preview (Read-Only)' : 'Rescue & Linking Results';
                    } else {
                        heading = isPostVerify
                            ? 'Post-Run Self-Verification Summary'
                            : (d.dry_run ? 'Standard Linker Dry-Run Preview (Read-Only)' : 'Linking Batch Summary');
                    }

                    html += '<h2>' + escHtml(heading) + ' <span class="vg-code-chip">Match: ' + escHtml(mfLabel) + '</span></h2>';

                    // Uniqueness pre-check warning inside results if duplicates exist on chosen match field
                    if (d.field_stats && d.match_field !== '__title_only__' && (d.field_stats.dup_field_originals > 0 || d.field_stats.empty_field_originals > 0)) {
                        html += '<div class="vg-callout vg-callout-warn">'
                             +  '<strong>Match-Field Uniqueness Pre-Check:</strong> Across ' + Number(d.field_stats.source_total) + ' originals, <code>' + escHtml(mfLabel) + '</code> has <strong>' + Number(d.field_stats.dup_field_originals) + '</strong> duplicate row(s) and <strong>' + Number(d.field_stats.empty_field_originals) + '</strong> blank row(s). Ambiguous duplicates are never guessed.'
                             +  '</div>';
                    }

                    html += '<div class="vg-stats">'
                         +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.source_total) + '</div><div class="vg-stat-lbl">' + (d.mode === 'rescue' ? 'True Originals' : 'Originals') + ' (' + escHtml(d.source_lang) + ')</div></div>'
                         +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.target_total) + '</div><div class="vg-stat-lbl">' + (d.mode === 'rescue' ? 'Misplaced Found' : 'Target (' + escHtml(d.target_lang) + ')') + '</div></div>';

                    if (d.mode === 'link') {
                        html += '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.already_linked) + '</div><div class="vg-stat-lbl">Already Linked</div></div>';
                    }

                    const readyNum = d.dry_run ? Number(d.to_link) : Number(d.linked);
                    html += '<div class="vg-stat"><div class="vg-stat-num" style="color:#059669;">' + readyNum + '</div><div class="vg-stat-lbl">' + (d.dry_run ? (d.mode === 'rescue' ? 'Ready to Move & Link' : 'Ready to Link') : (d.mode === 'rescue' ? 'Moved & Linked' : 'Linked Now')) + '</div></div>'
                         +  '<div class="vg-stat"><div class="vg-stat-num" style="color:' + (d.collisions_count > 0 ? '#dc2626' : '#0f172a') + ';">' + Number(d.collisions_count) + '</div><div class="vg-stat-lbl">TRID Collisions (Skipped)</div></div>'
                         +  '<div class="vg-stat"><div class="vg-stat-num" style="color:' + (d.unmatched_count > 0 ? '#d97706' : '#0f172a') + ';">' + Number(d.unmatched_count) + '</div><div class="vg-stat-lbl">Unmatched</div></div>'
                         +  '</div>';

                    if (d.dry_run && readyNum > 0 && d.collisions_count === 0 && d.unmatched_count === 0) {
                        html += '<div class="vg-callout vg-callout-ok">'
                             +  '<strong>Clean Preview:</strong> All <strong>' + readyNum + '</strong> candidate listing(s) matched cleanly with 0 collisions and 0 unmatched rows. You are clear to click <strong>'
                             +  (d.mode === 'rescue' ? 'Move to Target Language &amp; Link Now (Batched)' : 'Link Translations Now (Batched)') + '</strong>.'
                             +  '</div>';
                    }

                    // Side-by-Side 3-Column TRID Collision Resolution Table
                    if (Array.isArray(d.collisions) && d.collisions.length > 0) {
                        html += '<div class="vg-callout vg-callout-danger">'
                             +  '<strong>TRID Collisions Detected (' + Number(d.collisions_count) + '):</strong> Each original below already has a <code>' + escHtml(d.target_lang) + '</code> translation occupying its WPML slot (<code>trid</code>). Live batches skip collisions automatically so no listing is ever orphaned. Compare the three records side-by-side below—if the <em>Currently Claiming Post</em> was cross-linked from an earlier run, click <strong>Unlink Claimant</strong> to free the slot.'
                             +  '</div>'
                             +  '<div class="vg-table-scroll"><table class="vg-table">'
                             +  '<thead><tr>'
                             +  '<th>1. Unlinked / Orphan Candidate</th>'
                             +  '<th>2. Matched Original (' + escHtml(d.source_lang) + ')</th>'
                             +  '<th>3. Currently Claiming Post (' + escHtml(d.target_lang) + ')</th>'
                             +  '<th style="width:160px;">Resolution</th>'
                             +  '</tr></thead><tbody>';

                        d.collisions.forEach(function(col) {
                            html += '<tr>'
                                 +  '<td>' + renderRecordCell(col.candidate, mfLabel) + '</td>'
                                 +  '<td>' + renderRecordCell(col.original, mfLabel) + '<span class="vg-meta-sub">TRID: ' + Number(col.trid) + '</span></td>'
                                 +  '<td>' + renderRecordCell(col.claimant, mfLabel) + '</td>'
                                 +  '<td><button type="button" class="vg-btn vg-btn-warn vg-btn-inline vg-unlink-btn" data-post-id="' + Number(col.claimant.id) + '" data-post-title="' + escHtml(col.claimant.title) + '">Unlink Claimant #' + Number(col.claimant.id) + '</button></td>'
                                 +  '</tr>';
                        });
                        html += '</tbody></table></div>';
                    }

                    // Diagnostic Unmatched Table
                    if (Array.isArray(d.unmatched) && d.unmatched.length > 0) {
                        html += '<h3 style="margin:18px 0 6px 0;font-size:14.5px;">Unmatched Listings (' + Number(d.unmatched_count) + (d.unmatched_count > d.unmatched.length ? ' — showing first ' + d.unmatched.length : '') + ')</h3>'
                             +  '<div class="vg-table-scroll"><table class="vg-table">'
                             +  '<thead><tr><th>Listing</th><th>Match Field Value</th><th>Why It Did Not Match</th></tr></thead><tbody>';

                        d.unmatched.forEach(function(u) {
                            const loc = u.location ? '<span class="vg-meta-sub">' + escHtml(u.location) + '</span>' : '';
                            html += '<tr>'
                                 +  '<td><strong><a href="' + escHtml(u.edit_url) + '" target="_blank" rel="noopener">#' + Number(u.id) + ' — ' + escHtml(u.title) + '</a></strong>' + loc + '</td>'
                                 +  '<td>' + (u.raw_val ? '<span class="vg-code-chip">' + escHtml(u.raw_val) + '</span>' : '<em>(blank)</em>') + '</td>'
                                 +  '<td>' + escHtml(u.reason) + '</td>'
                                 +  '</tr>';
                        });
                        html += '</tbody></table></div>';
                    }

                    html += '</div>';
                    resultsBox.innerHTML = html;
                    bindUnlinkButtons();
                }

                function renderAuditResults(d) {
                    const mfLabel = d.match_field === '__title_only__' ? 'post_title' : d.match_field;
                    let html = '<div class="vg-card">'
                             + '<h2>Link Integrity Audit Results (Read-Only) <span class="vg-code-chip">Checked Field: ' + escHtml(mfLabel) + '</span></h2>';

                    if (d.mismatches_count === 0 && d.pairs_audited > 0) {
                        html += '<div class="vg-callout vg-callout-ok">'
                             +  '<strong>Audit Clean — 0 Mismatches Found!</strong> All <strong>' + Number(d.pairs_audited) + '</strong> linked pairs between <code>' + escHtml(d.source_lang) + '</code> and <code>' + escHtml(d.target_lang) + '</code> agree on <code>' + escHtml(mfLabel) + '</code>'
                             +  (d.both_blank > 0 ? ' (' + Number(d.both_blank) + ' pair(s) had blank values on both sides).' : '.')
                             +  '</div>';
                    } else if (d.pairs_audited === 0) {
                        html += '<div class="vg-callout vg-callout-info">No linked pairs exist yet between <code>' + escHtml(d.source_lang) + '</code> and <code>' + escHtml(d.target_lang) + '</code>. Run <strong>Step 1: Preview Matches</strong> first.</div>';
                    } else {
                        html += '<div class="vg-callout vg-callout-danger">'
                             +  '<strong>' + Number(d.mismatches_count) + ' Cross-Linked Pair(s) Detected!</strong> The linked pairs below have <em>different</em> values for <code>' + escHtml(mfLabel) + '</code>. You can unlink any mislinked translation directly below, then re-run Step 1 &amp; Step 2 to connect each listing to its true counterpart.'
                             +  '</div>';
                    }

                    html += '<div class="vg-stats">'
                         +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.pairs_audited) + '</div><div class="vg-stat-lbl">Linked Pairs Audited</div></div>'
                         +  '<div class="vg-stat"><div class="vg-stat-num" style="color:#059669;">' + Number(d.verified_clean) + '</div><div class="vg-stat-lbl">Verified Matching</div></div>'
                         +  '<div class="vg-stat"><div class="vg-stat-num" style="color:' + (d.mismatches_count > 0 ? '#dc2626' : '#0f172a') + ';">' + Number(d.mismatches_count) + '</div><div class="vg-stat-lbl">Field Mismatches</div></div>'
                         +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.both_blank) + '</div><div class="vg-stat-lbl">Both Sides Blank</div></div>'
                         +  '</div>';

                    if (Array.isArray(d.mismatches) && d.mismatches.length > 0) {
                        html += '<div class="vg-table-scroll"><table class="vg-table">'
                             +  '<thead><tr>'
                             +  '<th>Original Listing (' + escHtml(d.source_lang) + ')</th>'
                             +  '<th>Currently Linked Translation (' + escHtml(d.target_lang) + ')</th>'
                             +  '<th style="width:165px;">Action</th>'
                             +  '</tr></thead><tbody>';

                        d.mismatches.forEach(function(m) {
                            html += '<tr>'
                                 +  '<td>' + renderRecordCell(m.original, mfLabel) + '<span class="vg-meta-sub">TRID: ' + Number(m.trid) + '</span></td>'
                                 +  '<td>' + renderRecordCell(m.translation, mfLabel) + '</td>'
                                 +  '<td><button type="button" class="vg-btn vg-btn-warn vg-btn-inline vg-unlink-btn" data-post-id="' + Number(m.translation.id) + '" data-post-title="' + escHtml(m.translation.title) + '">Unlink #' + Number(m.translation.id) + '</button></td>'
                                 +  '</tr>';
                        });
                        html += '</tbody></table></div>';
                    }

                    html += '</div>';
                    resultsBox.innerHTML = html;
                    bindUnlinkButtons();
                }

                function bindUnlinkButtons() {
                    const btns = resultsBox.querySelectorAll('.vg-unlink-btn');
                    btns.forEach(function(btn) {
                        btn.addEventListener('click', function() {
                            const pid   = btn.getAttribute('data-post-id');
                            const title = btn.getAttribute('data-post-title') || '';
                            const pt    = getSelectedPostType();
                            openModal(
                                'Unlink Translation #' + pid + '?',
                                '<p>This disconnects <strong>#' + escHtml(pid) + ' (' + escHtml(title) + ')</strong> from its current English/default-language original while keeping it published in its secondary language as an unlinked standalone listing (0 content or category changes).</p>',
                                'Unlink #' + pid,
                                async function() {
                                    btn.disabled = true;
                                    btn.textContent = 'Unlinking…';
                                    try {
                                        const json = await postAjax('vg_wpml_linker_unlink', { post_id: pid, post_type: pt });
                                        if (!json || !json.success) {
                                            throw new Error((json && json.data && json.data.message) ? json.data.message : 'Unlink failed.');
                                        }
                                        updateSnapshotUI(json.data.snapshot);
                                        // Automatically re-run the last read-only view so table refreshes cleanly!
                                        if (lastActionContext === 'audit') {
                                            await runAudit();
                                        } else if (lastActionContext === 'rescue_preview') {
                                            await runDryRun('rescue');
                                        } else {
                                            await runDryRun('link');
                                        }
                                    } catch (err) {
                                        btn.disabled = false;
                                        btn.textContent = 'Retry Unlink';
                                        resultsBox.insertAdjacentHTML('afterbegin', '<div class="vg-callout vg-callout-danger"><strong>Unlink Error:</strong> ' + escHtml(err.message) + '</div>');
                                    }
                                }
                            );
                        });
                    });
                }

                function setButtonsDisabled(disabled) {
                    ['vg-btn-preview', 'vg-btn-link', 'vg-btn-audit', 'vg-btn-rescue-preview', 'vg-btn-rescue-run'].forEach(function(id) {
                        const el = document.getElementById(id);
                        if (el) el.disabled = disabled;
                    });
                }

                async function runDryRun(mode) {
                    if (!langSelect) return;
                    const pt     = getSelectedPostType();
                    const lang   = langSelect.value;
                    const mf     = getSelectedMatchField();
                    const phrase = rescueInput ? rescueInput.value.trim() : '';

                    if (mode === 'rescue' && !phrase) {
                        resultsBox.innerHTML = '<div class="vg-callout vg-callout-warn"><strong>Phrase Required:</strong> Enter a unique target-language phrase from your translated descriptions before running Rescue Preview.</div>';
                        return;
                    }

                    lastActionContext = (mode === 'rescue') ? 'rescue_preview' : 'preview';
                    setButtonsDisabled(true);
                    resultsBox.innerHTML = '<div class="vg-card"><p style="margin:0;color:#475569;">Scanning listings (read-only)…</p></div>';

                    try {
                        const json = await postAjax('vg_wpml_linker_run', {
                            mode: mode,
                            target_lang: lang,
                            post_type: pt,
                            match_field: mf,
                            allow_title_fallback: fallbackCheck.checked ? 1 : 0,
                            rescue_phrase: phrase,
                            dry_run: 1,
                            cursor_id: 0
                        });
                        if (!json || !json.success) {
                            throw new Error((json && json.data && json.data.message) ? json.data.message : 'Preview request failed.');
                        }
                        lastPreviewSummary = json.data;
                        updateSnapshotUI(json.data.snapshot);
                        renderPreviewOrLiveResults(json.data, false);
                    } catch (err) {
                        resultsBox.innerHTML = '<div class="vg-callout vg-callout-danger"><strong>Error:</strong> ' + escHtml(err.message) + '</div>';
                    } finally {
                        setButtonsDisabled(false);
                    }
                }

                async function runAudit() {
                    if (!langSelect) return;
                    lastActionContext = 'audit';
                    setButtonsDisabled(true);
                    resultsBox.innerHTML = '<div class="vg-card"><p style="margin:0;color:#475569;">Auditing already-linked pairs (read-only)…</p></div>';

                    try {
                        const json = await postAjax('vg_wpml_linker_audit', {
                            target_lang: langSelect.value,
                            post_type: getSelectedPostType(),
                            match_field: getSelectedMatchField(),
                            allow_title_fallback: fallbackCheck.checked ? 1 : 0
                        });
                        if (!json || !json.success) {
                            throw new Error((json && json.data && json.data.message) ? json.data.message : 'Audit failed.');
                        }
                        updateSnapshotUI(json.data.snapshot);
                        renderAuditResults(json.data);
                    } catch (err) {
                        resultsBox.innerHTML = '<div class="vg-callout vg-callout-danger"><strong>Error:</strong> ' + escHtml(err.message) + '</div>';
                    } finally {
                        setButtonsDisabled(false);
                    }
                }

                function confirmAndRunBatch(mode) {
                    if (!langSelect) return;
                    const pt     = getSelectedPostType();
                    const lang   = langSelect.value;
                    const mf     = getSelectedMatchField();
                    const mfDisp = mf === '__title_only__' || mf === '' ? 'Title Only (post_title)' : mf;
                    const phrase = rescueInput ? rescueInput.value.trim() : '';

                    if (mode === 'rescue' && !phrase) {
                        resultsBox.innerHTML = '<div class="vg-callout vg-callout-warn"><strong>Phrase Required:</strong> Enter a unique target-language phrase before running Rescue.</div>';
                        return;
                    }

                    let summaryHtml = '<p>' + (mode === 'rescue'
                        ? 'This will reassign matching misplaced listings to your Target Language and link them to their default-language originals in batches of 100 (0 WPML words).'
                        : 'This will link matched Target-Language listings to their default-language originals in batches of 100 (0 WPML words), automatically skipping any TRID collisions.') + '</p>';

                    summaryHtml += '<div class="vg-modal-summary">'
                                +  '<div><strong>Target Language:</strong> <code>' + escHtml(lang) + '</code></div>'
                                +  '<div><strong>Directory:</strong> <code>' + escHtml(pt) + '</code></div>'
                                +  '<div><strong>Primary Match Field:</strong> <code>' + escHtml(mfDisp) + '</code></div>'
                                +  '<div><strong>Safe Title Fallback:</strong> ' + (fallbackCheck.checked ? 'Enabled' : 'Disabled (Strict Field Match)') + '</div>';

                    if (mode === 'rescue') {
                        summaryHtml += '<div><strong>Rescue Phrase:</strong> <code>' + escHtml(phrase) + '</code></div>';
                    }

                    if (lastPreviewSummary && lastPreviewSummary.mode === mode && lastPreviewSummary.target_lang === lang && lastPreviewSummary.post_type === pt) {
                        summaryHtml += '<hr style="border:none;border-top:1px solid #e2e8f0;margin:8px 0;">'
                                    +  '<div><strong>Latest Dry-Run Preview:</strong> '
                                    +  Number(lastPreviewSummary.to_link) + ' ready to link, '
                                    +  Number(lastPreviewSummary.collisions_count) + ' collision(s) skipped, '
                                    +  Number(lastPreviewSummary.unmatched_count) + ' unmatched.</div>';
                    } else {
                        summaryHtml += '<hr style="border:none;border-top:1px solid #e2e8f0;margin:8px 0;">'
                                    +  '<div style="color:#b45309;"><strong>Tip:</strong> You have not run a Dry-Run Preview with these exact settings yet. Make sure you have a database backup before proceeding.</div>';
                    }
                    summaryHtml += '</div>';

                    openModal(
                        mode === 'rescue' ? 'Confirm Rescue & Batched Linking' : 'Confirm Batched Translation Linking',
                        summaryHtml,
                        mode === 'rescue' ? 'Start Rescue & Link Batch' : 'Start Linking Batch',
                        function() { executeBatchLoop(mode, lang, pt, mf, phrase); }
                    );
                }

                async function executeBatchLoop(mode, lang, pt, mf, phrase) {
                    setButtonsDisabled(true);
                    progressBox.classList.add('is-active');
                    progressTitle.textContent = mode === 'rescue' ? 'Running Rescue & Linking Batches…' : 'Linking Translations (Batched)…';
                    progressBar.style.width   = '2%';
                    progressPct.textContent   = '0%';
                    progressText.textContent  = 'Initializing batch…';

                    let cursorId       = 0;
                    let examinedSoFar  = 0;
                    let initialTotal   = null;
                    let totalLinked    = 0;
                    let totalAlready   = 0;
                    let totalCollided  = 0;
                    let totalUnmatched = 0;

                    try {
                        while (true) {
                            const json = await postAjax('vg_wpml_linker_run', {
                                mode: mode,
                                target_lang: lang,
                                post_type: pt,
                                match_field: mf,
                                allow_title_fallback: fallbackCheck.checked ? 1 : 0,
                                rescue_phrase: phrase,
                                dry_run: 0,
                                cursor_id: cursorId
                            });

                            if (!json || !json.success) {
                                throw new Error((json && json.data && json.data.message) ? json.data.message : 'Batch step failed.');
                            }

                            const d = json.data;
                            if (initialTotal === null) {
                                initialTotal = Number(d.target_total) || 0;
                            }

                            examinedSoFar  += Number(d.examined_in_step) || 0;
                            totalLinked    += Number(d.linked) || 0;
                            totalAlready   += Number(d.already_linked) || 0;
                            totalCollided  += Number(d.collisions_count) || 0;
                            totalUnmatched += Number(d.unmatched_count) || 0;

                            const pct = initialTotal > 0 ? Math.min(100, Math.round((examinedSoFar / initialTotal) * 100)) : 100;
                            progressBar.style.width  = pct + '%';
                            progressPct.textContent  = pct + '%';
                            progressText.textContent = 'Processed: ' + Math.min(examinedSoFar, initialTotal) + ' / ' + initialTotal
                                + ' | Linked: ' + totalLinked
                                + (mode === 'link' ? ' | Already Linked: ' + totalAlready : '')
                                + ' | Collisions Skipped: ' + totalCollided
                                + ' | Unmatched: ' + totalUnmatched;

                            if (d.done || !d.next_cursor || Number(d.next_cursor) <= cursorId) {
                                updateSnapshotUI(d.snapshot);
                                break;
                            }
                            cursorId = Number(d.next_cursor);
                        }

                        // Automatic Post-Run Self-Verification (Read-Only Standard Linker check)
                        progressTitle.textContent = 'Complete! Running automatic post-run self-verification…';
                        progressBar.style.width   = '100%';
                        progressPct.textContent   = '100%';

                        const verifyJson = await postAjax('vg_wpml_linker_run', {
                            mode: 'link',
                            target_lang: lang,
                            post_type: pt,
                            match_field: mf,
                            allow_title_fallback: fallbackCheck.checked ? 1 : 0,
                            dry_run: 1,
                            cursor_id: 0
                        });

                        progressTitle.textContent = 'Complete! Linked in this run: ' + totalLinked;
                        if (verifyJson && verifyJson.success) {
                            lastPreviewSummary = verifyJson.data;
                            updateSnapshotUI(verifyJson.data.snapshot);
                            renderPreviewOrLiveResults(verifyJson.data, true);
                        }
                    } catch (err) {
                        progressTitle.textContent = 'Batch stopped due to an error.';
                        resultsBox.innerHTML = '<div class="vg-callout vg-callout-danger"><strong>Batch Error:</strong> ' + escHtml(err.message) + '</div>';
                    } finally {
                        setButtonsDisabled(false);
                    }
                }

                const btnPreview       = document.getElementById('vg-btn-preview');
                const btnLink          = document.getElementById('vg-btn-link');
                const btnAudit         = document.getElementById('vg-btn-audit');
                const btnRescuePreview = document.getElementById('vg-btn-rescue-preview');
                const btnRescueRun     = document.getElementById('vg-btn-rescue-run');

                if (btnPreview)       btnPreview.addEventListener('click', function() { runDryRun('link'); });
                if (btnLink)          btnLink.addEventListener('click', function() { confirmAndRunBatch('link'); });
                if (btnAudit)         btnAudit.addEventListener('click', runAudit);
                if (btnRescuePreview) btnRescuePreview.addEventListener('click', function() { runDryRun('rescue'); });
                if (btnRescueRun)     btnRescueRun.addEventListener('click', function() { confirmAndRunBatch('rescue'); });
            })();
            </script>
            <?php
        }

        /**
         * Renders Tab 2: Guided Category Map Icon & Legend Sync.
         */
        private function render_tab_icons( $wpml_active, $ajax_nonce ) {
            $taxonomies = $this->icon_sync->get_gd_category_taxonomies();
            $default_tx = isset( $taxonomies['gd_placecategory'] ) ? 'gd_placecategory' : ( array_key_first( $taxonomies ) ?: 'gd_placecategory' );
            ?>
            <div class="vg-card">
                <h2>Category Map Icon &amp; Legend Sync</h2>
                <p class="vg-card-lead">
                    Copies GeoDirectory's map pin icon (<code>ct_cat_icon</code>), font icon (<code>ct_cat_font_icon</code>), and category badge color (<code>ct_cat_color</code>) from your default-language categories to all linked WPML category translations, then clears GeoDirectory's map icon cache.
                </p>

                <div class="vg-callout vg-callout-info">
                    <strong>Symptom this fixes:</strong> Translated category archive maps show blank/broken map pins, missing category icons, or default grey badges because WPML does not automatically copy GeoDirectory's custom term meta when you translate categories.
                </div>

                <div class="vg-form-grid">
                    <div class="vg-field-label">
                        <label for="vg_icon_tax_select">Category Taxonomy</label>
                        <small>Auto-detected GeoDirectory taxonomies</small>
                    </div>
                    <div class="vg-field-control">
                        <select id="vg_icon_tax_select">
                            <?php foreach ( $taxonomies as $tx_slug => $tx_meta ) : ?>
                                <option value="<?php echo esc_attr( $tx_slug ); ?>" <?php selected( $default_tx, $tx_slug ); ?>>
                                    <?php echo esc_html( $tx_meta['label'] ); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="__custom__">— Enter a custom category taxonomy slug manually… —</option>
                        </select>
                        <div id="vg_icon_tax_custom_wrap" class="vg-custom-key-wrap">
                            <input type="text" id="vg_icon_tax_custom" placeholder="e.g., gd_placecategory" />
                        </div>
                        <p class="vg-micro-help">Make sure your categories are already translated and linked in <strong>WPML → Taxonomy translation</strong> before syncing icons.</p>
                    </div>
                </div>

                <div class="vg-action-grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));">
                    <div class="vg-action-box">
                        <div class="vg-action-box-top">
                            <div class="vg-action-head">
                                <h3 class="vg-action-title">Step 1: Preview Icon Sync</h3>
                                <span class="vg-badge vg-badge-info">Read-Only • Safe</span>
                            </div>
                            <p class="vg-action-desc">
                                Checks every default-language category with an icon or color and lists which translated categories are missing matching term meta.
                            </p>
                            <p class="vg-action-when">
                                <strong>When to push:</strong> Click first to see exactly how many translated categories need updates.
                            </p>
                        </div>
                        <button type="button" id="vg-btn-icon-preview" class="vg-btn" <?php disabled( ! $wpml_active ); ?>>
                            Preview Icon Sync (Dry Run)
                        </button>
                    </div>

                    <div class="vg-action-box is-primary">
                        <div class="vg-action-box-top">
                            <div class="vg-action-head">
                                <h3 class="vg-action-title">Step 2: Sync Icons &amp; Clear Cache</h3>
                                <span class="vg-badge vg-badge-ok">Updates Term Meta</span>
                            </div>
                            <p class="vg-action-desc">
                                Copies icon and color term meta to all out-of-sync translated categories across all active languages and flushes GeoDirectory's cached map legend icons.
                            </p>
                            <p class="vg-action-when">
                                <strong>When to push:</strong> Click after Step 1 shows pending category updates (or anytime you add/change category icons).
                            </p>
                        </div>
                        <button type="button" id="vg-btn-icon-run" class="vg-btn vg-btn-primary" <?php disabled( ! $wpml_active ); ?>>
                            Sync Icons &amp; Clear Cache Now
                        </button>
                    </div>
                </div>
            </div>

            <div id="vg-icon-results"></div>

            <script>
            (function() {
                const ajaxUrl    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                const nonce      = <?php echo wp_json_encode( $ajax_nonce ); ?>;
                const taxSelect  = document.getElementById('vg_icon_tax_select');
                const customWrap = document.getElementById('vg_icon_tax_custom_wrap');
                const customInp  = document.getElementById('vg_icon_tax_custom');
                const btnPrev    = document.getElementById('vg-btn-icon-preview');
                const btnRun     = document.getElementById('vg-btn-icon-run');
                const resBox     = document.getElementById('vg-icon-results');

                let lastIconPreview  = null;

                function escHtml(s) {
                    const d = document.createElement('div');
                    d.textContent = (s === null || s === undefined) ? '' : String(s);
                    return d.innerHTML;
                }

                if (taxSelect) {
                    taxSelect.addEventListener('change', function() {
                        if (taxSelect.value === '__custom__') {
                            customWrap.classList.add('is-visible');
                            customInp.focus();
                        } else {
                            customWrap.classList.remove('is-visible');
                        }
                    });
                }

                function getTaxonomy() {
                    if (!taxSelect) return 'gd_placecategory';
                    return taxSelect.value === '__custom__' ? ((customInp.value || '').trim() || 'gd_placecategory') : taxSelect.value;
                }



                async function executeSync(dryRun) {
                    const tax = getTaxonomy();
                    btnPrev.disabled = true;
                    btnRun.disabled  = true;
                    resBox.innerHTML = '<div class="vg-card"><p style="margin:0;color:#475569;">' + (dryRun ? 'Scanning category icons (read-only)…' : 'Syncing category icons & flushing caches…') + '</p></div>';

                    try {
                        const form = new URLSearchParams();
                        form.append('action', 'vg_wpml_icon_sync');
                        form.append('nonce', nonce);
                        form.append('taxonomy', tax);
                        form.append('dry_run', dryRun ? '1' : '0');

                        const resp = await fetch(ajaxUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                            body: form.toString(),
                            credentials: 'same-origin'
                        });
                        const json = await resp.json();
                        if (!json || !json.success) {
                            throw new Error((json && json.data && json.data.message) ? json.data.message : 'Icon sync failed.');
                        }

                        const d = json.data;
                        if (dryRun) lastIconPreview = d;

                        let html = '<div class="vg-card">'
                                 + '<h2>' + (d.dry_run ? 'Icon Sync Dry-Run Preview' : 'Category Icon Sync Complete') + ' <span class="vg-code-chip">' + escHtml(d.taxonomy) + '</span></h2>';

                        if (d.updated_terms === 0) {
                            html += '<div class="vg-callout vg-callout-ok"><strong>All Translated Categories Already in Sync!</strong> Checked ' + Number(d.source_terms) + ' default-language categories (' + Number(d.already_in_sync) + ' translated category links already carry matching icons and colors).</div>';
                        } else if (d.dry_run) {
                            html += '<div class="vg-callout vg-callout-info"><strong>' + Number(d.updated_terms) + ' translated category term(s)</strong> need icon/color updates (' + Number(d.meta_keys_copied) + ' meta values ready to copy). Click <strong>Sync Icons &amp; Clear Cache Now</strong> above to apply.</div>';
                        } else {
                            html += '<div class="vg-callout vg-callout-ok"><strong>Synced Successfully!</strong> Updated <strong>' + Number(d.updated_terms) + '</strong> translated category term(s) (' + Number(d.meta_keys_copied) + ' meta values copied) and flushed GeoDirectory\'s category icon cache. Purge your page cache if frontend map icons are cached.</div>';
                        }

                        html += '<div class="vg-stats">'
                             +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.source_terms) + '</div><div class="vg-stat-lbl">Source Categories</div></div>'
                             +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.terms_with_icons) + '</div><div class="vg-stat-lbl">With Icon / Color</div></div>'
                             +  '<div class="vg-stat"><div class="vg-stat-num">' + Number(d.already_in_sync) + '</div><div class="vg-stat-lbl">Already in Sync</div></div>'
                             +  '<div class="vg-stat"><div class="vg-stat-num" style="color:#059669;">' + Number(d.updated_terms) + '</div><div class="vg-stat-lbl">' + (d.dry_run ? 'Terms Needing Sync' : 'Terms Updated') + '</div></div>'
                             +  '<div class="vg-stat"><div class="vg-stat-num" style="color:#059669;">' + Number(d.meta_keys_copied) + '</div><div class="vg-stat-lbl">' + (d.dry_run ? 'Meta Keys to Copy' : 'Meta Keys Copied') + '</div></div>'
                             +  '</div>';

                        if (Array.isArray(d.changes) && d.changes.length > 0) {
                            html += '<div class="vg-table-scroll"><table class="vg-table">'
                                 +  '<thead><tr><th>Default Category</th><th>Language</th><th>Translated Category</th><th>Meta Keys ' + (d.dry_run ? 'to Copy' : 'Copied') + '</th></tr></thead><tbody>';
                            d.changes.forEach(function(c) {
                                html += '<tr>'
                                     +  '<td><strong>' + escHtml(c.source_name) + '</strong> (#' + Number(c.source_id) + ')</td>'
                                     +  '<td><span class="vg-code-chip">' + escHtml(c.target_lang) + '</span></td>'
                                     +  '<td><strong>' + escHtml(c.target_name) + '</strong> (#' + Number(c.target_id) + ')</td>'
                                     +  '<td><code>' + escHtml((c.keys || []).join(', ')) + '</code></td>'
                                     +  '</tr>';
                            });
                            html += '</tbody></table></div>';
                        }

                        html += '</div>';
                        resBox.innerHTML = html;
                    } catch (err) {
                        resBox.innerHTML = '<div class="vg-callout vg-callout-danger"><strong>Error:</strong> ' + escHtml(err.message) + '</div>';
                    } finally {
                        btnPrev.disabled = false;
                        btnRun.disabled  = false;
                    }
                }

                if (btnPrev) btnPrev.addEventListener('click', function() { executeSync(true); });
                if (btnRun) {
                    btnRun.addEventListener('click', function() {
                        const tax = getTaxonomy();
                        let body = '<p>This will copy <code>ct_cat_icon</code>, <code>ct_cat_font_icon</code>, and <code>ct_cat_color</code> from your default-language categories to all linked WPML category translations in <code>' + escHtml(tax) + '</code> and flush GeoDirectory\'s cached map legend icons.</p>';
                        if (lastIconPreview && lastIconPreview.taxonomy === tax) {
                            body += '<div class="vg-modal-summary"><strong>Latest Dry-Run Preview:</strong> ' + Number(lastIconPreview.updated_terms) + ' translated category term(s) (' + Number(lastIconPreview.meta_keys_copied) + ' meta keys) queued to update.</div>';
                        }
                        if (typeof window.vgOpenConfirmModal === 'function') {
                            window.vgOpenConfirmModal('Confirm Category Icon & Color Sync', body, 'Sync Icons Now', function() { executeSync(false); });
                        }
                    });
                }
            })();
            </script>
            <?php
        }

        /**
         * Renders Tab 3: Guided Opt-In Frontend Compatibility Fixes.
         */
        private function render_tab_fixes( array $settings ) {
            $detected_slug = VeriGrid_WPML_Frontend_Fixes::detect_location_slug();
            $fix_loc       = ! empty( $settings['fix_location_switcher'] );
            $fix_list      = ! empty( $settings['fix_gd_listings_lang'] );
            $fix_tpl       = VeriGrid_WPML_Frontend_Fixes::is_template_routing_enabled( $settings );
            $custom_slug   = isset( $settings['custom_location_slug'] ) ? (string) $settings['custom_location_slug'] : '';
            ?>
            <div class="vg-card">
                <h2>Opt-In GeoDirectory + WPML Frontend Compatibility Fixes</h2>
                <p class="vg-card-lead">
                    All frontend hooks are <strong>disabled by default</strong> when you install this plugin. Turn on only the fixes your directory needs, then click <strong>Save Compatibility Settings</strong>.
                </p>

                <div class="vg-callout vg-callout-warn">
                    <strong>Migrating from Code Snippets?</strong> If you previously added standalone PHP snippets in <em>Code Snippets</em> or <code>functions.php</code> for any of the three fixes below, <strong>deactivate those duplicate snippets first</strong> so the same filter does not run twice.
                </div>

                <form method="post">
                    <?php wp_nonce_field( 'vg_wpml_save_fixes', 'vg_fixes_nonce' ); ?>

                    <!-- Fix 1: GD Location Language Switcher -->
                    <div class="vg-fix-item <?php echo $fix_loc ? 'is-enabled' : ''; ?>">
                        <div class="vg-fix-head">
                            <label class="vg-fix-label">
                                <input type="checkbox" name="fix_location_switcher" value="1" <?php checked( $fix_loc ); ?> />
                                <span>1. Preserve <code>/<?php echo esc_html( $detected_slug ); ?>/…</code> paths in WPML's Language Switcher</span>
                            </label>
                            <span class="vg-badge <?php echo $fix_loc ? 'vg-badge-ok' : 'vg-badge-neutral'; ?>">
                                <?php echo $fix_loc ? 'Active' : 'Inactive (Default)'; ?>
                            </span>
                        </div>
                        <div class="vg-fix-body">
                            <p><strong>Symptom this fixes:</strong> Clicking another language in your header/menu switcher while viewing a country, region, or city page (e.g., <code>/<?php echo esc_html( $detected_slug ); ?>/united-states/</code>) dumps visitors back onto the site homepage instead of <code>/es/<?php echo esc_html( $detected_slug ); ?>/united-states/</code>.</p>
                            <p><strong>How it works &amp; important rule:</strong> GeoDirectory's <code>GD Location</code> page must remain <strong>untranslated</strong> in WPML so Location Manager rewrite rules do not break. This filter rewrites WPML switcher URLs across directory (<code>/es/</code>), subdomain, and <code>?lang=</code> formats automatically.</p>
                            <div style="margin-top:10px;">
                                <label for="custom_location_slug" style="font-weight:600;font-size:12.5px;display:block;margin-bottom:4px;">
                                    Optional Custom Location Base Slug Override <span style="font-weight:400;color:#64748b;">(Leave blank to use auto-detected slug: <code><?php echo esc_html( $detected_slug ); ?></code>)</span>
                                </label>
                                <input type="text" name="custom_location_slug" id="custom_location_slug" value="<?php echo esc_attr( $custom_slug ); ?>" placeholder="<?php echo esc_attr( $detected_slug ); ?>" style="max-width:280px;" />
                            </div>
                        </div>
                    </div>

                    <!-- Fix 2: [gd_listings] Active Language Filter -->
                    <div class="vg-fix-item <?php echo $fix_list ? 'is-enabled' : ''; ?>">
                        <div class="vg-fix-head">
                            <label class="vg-fix-label">
                                <input type="checkbox" name="fix_gd_listings_lang" value="1" <?php checked( $fix_list ); ?> />
                                <span>2. Restrict <code>[gd_listings]</code> widgets &amp; blocks to the active WPML language</span>
                            </label>
                            <span class="vg-badge <?php echo $fix_list ? 'vg-badge-ok' : 'vg-badge-neutral'; ?>">
                                <?php echo $fix_list ? 'Active' : 'Inactive (Default)'; ?>
                            </span>
                        </div>
                        <div class="vg-fix-body">
                            <p><strong>Symptom this fixes:</strong> Secondary-language listings bleed into default-language Location pages (or default-language listings appear inside translated Location archives) because GeoDirectory's <code>[gd_listings]</code> widget runs custom SQL that bypasses WPML's main query filter on untranslated Location templates.</p>
                            <p><strong>How it works:</strong> Appends a fast <code>icl_translations</code> active-language filter to <code>geodir_filter_widget_listings_where</code> on frontend requests.</p>
                        </div>
                    </div>

                    <!-- Fix 3: GD Dynamic Template Routing -->
                    <div class="vg-fix-item <?php echo $fix_tpl ? 'is-enabled' : ''; ?>">
                        <div class="vg-fix-head">
                            <label class="vg-fix-label">
                                <input type="checkbox" name="fix_gd_template_routing" value="1" <?php checked( $fix_tpl ); ?> />
                                <span>3. Route GeoDirectory template pages to their active WPML translations</span>
                            </label>
                            <span class="vg-badge <?php echo $fix_tpl ? 'vg-badge-ok' : 'vg-badge-neutral'; ?>">
                                <?php echo $fix_tpl ? 'Active' : 'Inactive (Default)'; ?>
                            </span>
                        </div>
                        <div class="vg-fix-body">
                            <p><strong>Symptom this fixes:</strong> Viewing a translated listing detail page, category archive, or search results page still renders English headings/layout from your default-language GeoDirectory template pages.</p>
                            <p><strong>How it works &amp; guardrails:</strong> Routes <code>page_details</code>, <code>page_archive</code>, <code>page_archive_item</code>, and <code>page_search</code> to their linked WPML page translations on the frontend while <strong>deliberately excluding <code>page_location</code></strong> (keeping Location Manager routing safe) and guarding <code>wp-admin</code> settings screens so template assignments cannot be overwritten accidentally.</p>
                        </div>
                    </div>

                    <div style="margin-top:18px;">
                        <button type="submit" name="vg_save_fixes" value="1" class="vg-btn vg-btn-primary" style="width:auto;padding:9px 22px;">
                            Save Compatibility Settings
                        </button>
                    </div>
                </form>
            </div>
            <?php
        }
    }

    new VeriGrid_WPML_Directory_Suite_Admin();
}
