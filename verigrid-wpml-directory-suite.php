<?php
/**
 * Plugin Name: VeriGrid WPML Directory Suite
 * Plugin URI:  https://verigrid.ca
 * Description: Bulk-link CSV-imported GeoDirectory translations in WPML at 0 translation words, audit link integrity, resolve TRID collisions, rescue misplaced imports, sync category map icons, and enable opt-in WPML + GeoDirectory compatibility fixes.
 * Version:     1.3.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      VeriGrid
 * Author URI:  https://verigrid.ca
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: verigrid-wpml-suite
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'VG_WPML_SUITE_VERSION', '1.3.0' );
define( 'VG_WPML_SUITE_DIR', plugin_dir_path( __FILE__ ) );
define( 'VG_WPML_SUITE_OPT', 'vg_wpml_suite_settings' );

require_once VG_WPML_SUITE_DIR . 'includes/class-frontend-fixes.php';

// Boot lightweight opt-in frontend fixes (only runs hooks if explicitly enabled in settings).
new VeriGrid_WPML_Frontend_Fixes();

// Load admin-only engines and UI.
if ( is_admin() ) {
    require_once VG_WPML_SUITE_DIR . 'includes/class-linker.php';
    require_once VG_WPML_SUITE_DIR . 'includes/class-icon-sync.php';

    class VeriGrid_WPML_Directory_Suite {

        const SLUG = 'verigrid-wpml-suite';

        private $linker;
        private $icon_sync;
        private $parent_slug = 'tools.php';

        public function __construct() {
            $this->linker    = new VeriGrid_WPML_Linker();
            $this->icon_sync = new VeriGrid_WPML_Icon_Sync();

            add_action( 'admin_menu', [ $this, 'register_menu' ], 99 );
            add_action( 'admin_head', [ $this, 'admin_styles' ] );
            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'plugin_action_links' ] );

            // AJAX endpoints.
            add_action( 'wp_ajax_vg_wpml_linker_batch', [ $this, 'ajax_linker_batch' ] );
            add_action( 'wp_ajax_vg_wpml_preview', [ $this, 'ajax_preview' ] );
            add_action( 'wp_ajax_vg_wpml_unlink_post', [ $this, 'ajax_unlink_post' ] );
        }

        public function register_menu() {
            global $menu;
            $parent_slug = 'tools.php';

            if ( defined( 'ICL_SITEPRESS_VERSION' ) && is_array( $menu ) ) {
                $candidates = [
                    'tm/menu/main.php',
                    defined( 'WPML_PLUGIN_FOLDER' )
                        ? WPML_PLUGIN_FOLDER . '/menu/languages.php'
                        : 'sitepress-multilingual-cms/menu/languages.php',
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
        }

        private function get_suite_url( $tab = '' ) {
            $base = ( $this->parent_slug === 'tools.php' )
                ? 'tools.php?page=' . self::SLUG
                : 'admin.php?page=' . self::SLUG;

            if ( $tab ) {
                $base .= '&tab=' . $tab;
            }
            return admin_url( $base );
        }

        public function plugin_action_links( $links ) {
            $url    = $this->get_suite_url();
            $custom = '<a href="' . esc_url( $url ) . '"><strong>Open Suite</strong></a>';
            array_unshift( $links, $custom );
            return $links;
        }

        public static function get_logo_svg() {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="36" height="36" fill="none">'
                 . '<rect x="7" y="7" width="21" height="21" rx="5" stroke="#20D8F5" stroke-width="5.5"/>'
                 . '<rect x="36" y="7" width="21" height="21" rx="5" stroke="#1E7385" stroke-width="5.5"/>'
                 . '<rect x="7" y="36" width="21" height="21" rx="5" stroke="#1E7385" stroke-width="5.5"/>'
                 . '<rect x="33.5" y="33.5" width="26" height="26" rx="6.5" fill="#10B981"/>'
                 . '</svg>';
            return 'data:image/svg+xml;base64,' . base64_encode( $svg );
        }

        public function admin_styles() {
            $screen = get_current_screen();
            if ( ! $screen || strpos( $screen->id, self::SLUG ) === false ) {
                return;
            }
            ?>
            <style>
                .vg-wrap { max-width: 1040px; margin-top: 20px; }
                .vg-header {
                    display: flex; align-items: center; gap: 16px;
                    background: #0b1115; color: #f8fafc;
                    padding: 20px 24px; border-radius: 10px; margin-bottom: 18px;
                    border-left: 4px solid #20d8f5;
                }
                .vg-header img { width: 42px; height: 42px; flex-shrink: 0; }
                .vg-header h1 { color: #fff; margin: 0 0 4px 0; font-size: 20px; line-height: 1.2; }
                .vg-header p { color: #94a3b8; margin: 0; font-size: 13px; }
                .vg-banner-warn {
                    background: #fffbeb; border: 1px solid #f59e0b; border-left: 4px solid #d97706;
                    border-radius: 6px; padding: 12px 16px; margin-bottom: 14px; color: #78350f;
                }
                .vg-banner-orphan {
                    background: #fef2f2; border: 1px solid #f87171; border-left: 4px solid #dc2626;
                    border-radius: 6px; padding: 12px 16px; margin-bottom: 16px; color: #7f1d1d;
                }
                .vg-banner-success {
                    background: #ecfdf5; border: 1px solid #6ee7b7; border-left: 4px solid #059669;
                    border-radius: 6px; padding: 12px 16px; margin-top: 14px; color: #065f46;
                }
                .vg-tabs { display: flex; gap: 6px; border-bottom: 1px solid #c3c4c7; margin-bottom: 18px; }
                .vg-tab {
                    padding: 10px 16px; text-decoration: none; font-weight: 600; color: #50575e;
                    background: #f0f0f1; border: 1px solid #c3c4c7; border-bottom: none;
                    border-radius: 6px 6px 0 0; margin-bottom: -1px;
                }
                .vg-tab.active { background: #fff; color: #0f172a; border-bottom: 1px solid #fff; }
                .vg-card {
                    background: #fff; border: 1px solid #dcdcde; border-radius: 8px;
                    padding: 20px 24px; margin-bottom: 18px; box-shadow: 0 1px 2px rgba(0,0,0,0.03);
                }
                .vg-card h2 { margin-top: 0; font-size: 16px; }
                .vg-card-warn { border-left: 4px solid #f59e0b; }
                .vg-inline-warn {
                    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
                    padding: 10px 14px; border-radius: 6px; font-size: 13px; margin: 10px 0 14px;
                }
                .vg-inline-amber {
                    background: #fffbeb; border: 1px solid #fde68a; color: #92400e;
                    padding: 10px 14px; border-radius: 6px; font-size: 13px; margin: 10px 0 14px;
                }
                .vg-inline-info {
                    background: #f0f9ff; border: 1px solid #bae6fd; color: #075985;
                    padding: 10px 14px; border-radius: 6px; font-size: 13px; margin: 10px 0 14px;
                }
                .vg-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin: 16px 0; }
                .vg-stat { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 14px; }
                .vg-stat-num { font-size: 24px; font-weight: 700; color: #0f172a; line-height: 1.2; }
                .vg-stat-lbl { font-size: 12px; color: #64748b; margin-top: 2px; }
                .vg-actions { display: flex; gap: 10px; align-items: center; margin-top: 16px; flex-wrap: wrap; }
                .vg-unmatched {
                    max-height: 220px; overflow-y: auto; background: #fffbeb;
                    border: 1px solid #fde68a; border-radius: 6px; padding: 10px 14px;
                    font-family: monospace; font-size: 12px; margin-top: 12px;
                }
                .vg-table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 12.5px; }
                .vg-table th, .vg-table td { border: 1px solid #e2e8f0; padding: 8px 10px; text-align: left; vertical-align: top; }
                .vg-table th { background: #f8fafc; font-weight: 600; color: #334155; }
                .vg-rec-meta { color: #475569; font-size: 11.5px; margin-top: 3px; }
                .vg-badge-ok { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #d1fae5; color: #065f46; font-weight: 600; font-size: 11.5px; }
                .vg-progress-wrap { display: none; margin-top: 16px; padding: 16px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; }
                .vg-progress-bar-bg { width: 100%; height: 14px; background: #e2e8f0; border-radius: 7px; overflow: hidden; margin: 8px 0; }
                .vg-progress-bar-fill { height: 100%; width: 0%; background: #10b981; transition: width 0.2s ease; }
                .vg-inline-error {
                    display: none; margin-top: 12px; padding: 10px 14px; border-radius: 6px;
                    background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; font-size: 13px;
                }
                .vg-disclaimer {
                    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
                    padding: 14px 18px; font-size: 12px; color: #475569; margin-top: 24px;
                }
                /* In-DOM Confirmation Modal (automation-friendly replacement for window.confirm) */
                .vg-modal-backdrop {
                    display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55);
                    z-index: 100000; align-items: center; justify-content: center; padding: 20px;
                }
                .vg-modal-backdrop.is-open { display: flex; }
                .vg-modal {
                    background: #fff; border-radius: 10px; max-width: 520px; width: 100%;
                    box-shadow: 0 20px 45px rgba(0,0,0,0.25); overflow: hidden;
                }
                .vg-modal-header {
                    background: #0b1115; color: #fff; padding: 14px 20px;
                    border-bottom: 3px solid #20d8f5;
                }
                .vg-modal-header h3 { margin: 0; font-size: 16px; color: #fff; }
                .vg-modal-body { padding: 18px 20px; font-size: 13.5px; color: #1e293b; line-height: 1.5; }
                .vg-modal-summary {
                    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px;
                    padding: 10px 12px; margin: 12px 0; font-size: 12.5px;
                }
                .vg-modal-footer {
                    padding: 12px 20px; background: #f8fafc; border-top: 1px solid #e2e8f0;
                    display: flex; justify-content: flex-end; gap: 10px;
                }
            </style>
            <?php
        }

        public function ajax_linker_batch() {
            check_ajax_referer( 'vg_wpml_suite_ajax', 'nonce' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
            }

            $mode          = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'link';
            $target_lang   = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : '';
            $post_type     = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';
            $meta_key      = isset( $_POST['meta_key'] ) ? sanitize_key( wp_unslash( $_POST['meta_key'] ) ) : '';
            $rescue_phrase = isset( $_POST['rescue_phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['rescue_phrase'] ) ) : '';
            $offset        = isset( $_POST['offset'] ) ? max( 0, absint( $_POST['offset'] ) ) : 0;
            $batch_size    = 100;

            if ( ! $target_lang ) {
                wp_send_json_error( [ 'message' => 'Missing target language.' ] );
            }

            if ( $mode === 'rescue' ) {
                if ( ! $rescue_phrase ) {
                    wp_send_json_error( [ 'message' => 'Missing rescue phrase.' ] );
                }
                $res = $this->linker->run_rescue_batch( $target_lang, $post_type, $meta_key, $rescue_phrase, $offset, $batch_size );
            } else {
                $res = $this->linker->run_linker_batch( $target_lang, $post_type, $meta_key, $offset, $batch_size );
            }

            wp_send_json_success( $res );
        }

        public function ajax_preview() {
            check_ajax_referer( 'vg_wpml_suite_ajax', 'nonce' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
            }

            $mode          = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'link';
            $target_lang   = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : '';
            $post_type     = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';
            $meta_key      = isset( $_POST['meta_key'] ) ? sanitize_key( wp_unslash( $_POST['meta_key'] ) ) : '';
            $rescue_phrase = isset( $_POST['rescue_phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['rescue_phrase'] ) ) : '';

            if ( ! $target_lang ) {
                wp_send_json_error( [ 'message' => 'Missing target language.' ] );
            }

            if ( $mode === 'rescue' ) {
                if ( ! $rescue_phrase ) {
                    wp_send_json_error( [ 'message' => 'Missing rescue phrase.' ] );
                }
                $res = $this->linker->preview_rescue( $target_lang, $post_type, $meta_key, $rescue_phrase );
            } else {
                $res = $this->linker->preview_linker( $target_lang, $post_type, $meta_key );
            }

            wp_send_json_success( [
                'mode'           => $res['mode'],
                'source_total'   => $res['source_total'],
                'target_total'   => $res['target_total'],
                'already_linked' => $res['already_linked'],
                'to_link'        => $res['to_link'],
                'collisions'     => count( $res['collisions'] ),
                'unmatched'      => count( $res['unmatched'] ),
                'missing_wpml'   => $res['orphan_status']['missing_records'],
            ] );
        }

        public function ajax_unlink_post() {
            check_ajax_referer( 'vg_wpml_suite_ajax', 'nonce' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
            }

            $post_id     = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
            $post_type   = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'gd_place';
            $target_lang = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : '';

            if ( ! $post_id || ! $target_lang ) {
                wp_send_json_error( [ 'message' => 'Missing post ID or target language.' ] );
            }

            $res = $this->linker->unlink_post( $post_id, $post_type, $target_lang );
            if ( empty( $res['success'] ) ) {
                wp_send_json_error( [ 'message' => $res['message'] ?? 'Failed to unlink post.' ] );
            }

            wp_send_json_success( $res );
        }

        private function render_record_cell( $rec, $meta_key ) {
            $html  = '<strong><a href="' . esc_url( $rec['edit_url'] ) . '" target="_blank" rel="noopener noreferrer">#' . (int) $rec['id'] . '</a></strong> &mdash; ' . esc_html( $rec['title'] );
            if ( $meta_key ) {
                $val   = $rec['meta_value'] !== '' ? esc_html( $rec['meta_value'] ) : '<em>(blank)</em>';
                $html .= '<div class="vg-rec-meta"><code>' . esc_html( $meta_key ) . '</code>: ' . $val . '</div>';
            }
            if ( $rec['location'] !== '' ) {
                $html .= '<div class="vg-rec-meta">' . esc_html( $rec['location'] ) . '</div>';
            }
            return $html;
        }

        public function render_page() {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( 'Unauthorized.' );
            }

            $wpml_active  = defined( 'ICL_SITEPRESS_VERSION' );
            $gd_active    = defined( 'GEODIRECTORY_VERSION' );
            $active_tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'linker';
            $default_lang = $this->linker->get_default_language();
            $languages    = $this->linker->get_wpml_languages();
            $target_langs = array_filter( $languages, function( $l ) use ( $default_lang ) {
                return isset( $l['code'] ) && $l['code'] !== $default_lang;
            } );

            $settings = get_option( VG_WPML_SUITE_OPT, [] );

            // Handle Frontend Fixes Settings Save.
            $settings_saved = false;
            if ( isset( $_POST['vg_save_fixes'] ) && check_admin_referer( 'vg_wpml_save_fixes', 'vg_fixes_nonce' ) ) {
                $settings['fix_location_switcher']   = ! empty( $_POST['fix_location_switcher'] ) ? 1 : 0;
                $settings['fix_gd_listings_lang']    = ! empty( $_POST['fix_gd_listings_lang'] ) ? 1 : 0;
                $settings['fix_gd_template_routing'] = ! empty( $_POST['fix_gd_template_routing'] ) ? 1 : 0;
                $settings['custom_location_slug']    = isset( $_POST['custom_location_slug'] )
                    ? sanitize_title( wp_unslash( $_POST['custom_location_slug'] ) )
                    : '';
                update_option( VG_WPML_SUITE_OPT, $settings );
                $settings_saved = true;
            }

            // Handle Linker Dry-Run / Audit Preview.
            $selected_lang = isset( $_POST['vg_target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['vg_target_lang'] ) ) : '';
            if ( ! $selected_lang && ! empty( $target_langs ) ) {
                $first         = reset( $target_langs );
                $selected_lang = $first['code'];
            }
            $post_type     = isset( $_POST['vg_post_type'] ) ? sanitize_key( wp_unslash( $_POST['vg_post_type'] ) ) : 'gd_place';
            $meta_key      = isset( $_POST['vg_meta_key'] ) ? sanitize_key( wp_unslash( $_POST['vg_meta_key'] ) ) : 'certificate_number';
            $rescue_phrase = isset( $_POST['vg_rescue_phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['vg_rescue_phrase'] ) ) : '';

            $linker_result = null;
            $audit_result  = null;
            if ( $wpml_active && isset( $_POST['vg_linker_action'] ) && check_admin_referer( 'vg_wpml_linker_action', 'vg_nonce' ) ) {
                $act = sanitize_key( wp_unslash( $_POST['vg_linker_action'] ) );
                if ( $act === 'preview' && $selected_lang ) {
                    $linker_result = $this->linker->preview_linker( $selected_lang, $post_type, $meta_key );
                } elseif ( $act === 'rescue_preview' && $selected_lang && $rescue_phrase ) {
                    $linker_result = $this->linker->preview_rescue( $selected_lang, $post_type, $meta_key, $rescue_phrase );
                } elseif ( $act === 'audit' && $selected_lang ) {
                    $audit_result = $this->linker->audit_links( $selected_lang, $post_type, $meta_key );
                }
            }

            $orphan_status = ( $wpml_active && $active_tab === 'linker' )
                ? $this->linker->get_orphan_status( $post_type )
                : null;

            // Handle Icon Sync Preview / Execute.
            $icon_result = null;
            if ( $wpml_active && isset( $_POST['vg_icon_action'] ) && check_admin_referer( 'vg_wpml_icon_action', 'vg_icon_nonce' ) ) {
                $act      = sanitize_key( wp_unslash( $_POST['vg_icon_action'] ) );
                $taxonomy = isset( $_POST['vg_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['vg_taxonomy'] ) ) : 'gd_placecategory';
                if ( $act === 'preview' || $act === 'sync' ) {
                    $icon_result = $this->icon_sync->run_sync( $taxonomy, $act === 'preview' );
                }
            }
            ?>
            <div class="wrap vg-wrap">
                <div class="vg-header">
                    <img src="<?php echo esc_attr( self::get_logo_svg() ); ?>" alt="VeriGrid" />
                    <div>
                        <h1>VeriGrid WPML Directory Suite <small style="font-weight:400;color:#94a3b8;">v<?php echo esc_html( VG_WPML_SUITE_VERSION ); ?></small></h1>
                        <p>Bulk CSV translation linking, link integrity audit, collision resolution, misplaced import rescue, category icon sync, and opt-in GeoDirectory + WPML compatibility fixes.</p>
                    </div>
                </div>

                <div class="vg-banner-warn">
                    <strong>Important Safety Notice:</strong> Always create a full database backup before running bulk translation linking, rescue operations, or taxonomy meta syncs. Always run a <strong>Dry-Run Preview</strong> first and verify collisions or unmatched rows before committing changes.
                </div>

                <?php if ( ! $wpml_active ) : ?>
                    <div class="notice notice-error"><p><strong>WPML Multilingual CMS is not active.</strong> Activate WPML to use the tools in this suite.</p></div>
                <?php endif; ?>

                <?php if ( ! $gd_active ) : ?>
                    <div class="notice notice-warning"><p><strong>GeoDirectory does not appear to be active.</strong> Standard WordPress post meta fallbacks will be used, and GeoDirectory-specific fixes will remain dormant.</p></div>
                <?php endif; ?>

                <nav class="vg-tabs">
                    <a href="<?php echo esc_url( $this->get_suite_url( 'linker' ) ); ?>" class="vg-tab <?php echo $active_tab === 'linker' ? 'active' : ''; ?>">1. CSV Translation Linker</a>
                    <a href="<?php echo esc_url( $this->get_suite_url( 'icons' ) ); ?>" class="vg-tab <?php echo $active_tab === 'icons' ? 'active' : ''; ?>">2. Category Icon Sync</a>
                    <a href="<?php echo esc_url( $this->get_suite_url( 'fixes' ) ); ?>" class="vg-tab <?php echo $active_tab === 'fixes' ? 'active' : ''; ?>">3. Frontend Compatibility Fixes</a>
                </nav>

                <?php if ( $active_tab === 'linker' && $wpml_active ) : ?>
                    <?php if ( $orphan_status && $orphan_status['missing_records'] > 0 ) : ?>
                        <div class="vg-banner-orphan">
                            <strong>Preflight Warning — Missing WPML Language Records Detected:</strong>
                            WordPress has <strong><?php echo (int) $orphan_status['total_published']; ?></strong> published <code><?php echo esc_html( $orphan_status['post_type'] ); ?></code> posts,
                            but only <strong><?php echo (int) $orphan_status['wpml_assigned']; ?></strong> have WPML language records
                            (<strong><?php echo (int) $orphan_status['missing_records']; ?></strong> orphaned).
                            Before running Linker or Rescue, go to <strong>WPML &rarr; Support &rarr; Troubleshooting / Fix language data</strong> and click <strong>Set language information</strong> so WPML can see all listings.
                        </div>
                    <?php endif; ?>

                    <form method="post" id="vg-linker-form">
                        <?php wp_nonce_field( 'vg_wpml_linker_action', 'vg_nonce' ); ?>

                        <div class="vg-card">
                            <h2>Standard Linker &amp; Link Integrity Audit</h2>
                            <div class="vg-inline-info">
                                <strong>Before Importing CSVs:</strong> Switch the top WordPress admin bar language selector to your <strong>target language</strong> first, and set GeoDirectory's importer to <em>If post ID already exists &rarr; Skip row</em>. Use a <strong>unique per-branch field</strong> (such as <code>lab_id</code> or <code>certificate_number</code>) whenever your directory has multi-location chains sharing the same title.
                            </div>

                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row">Default Source Language</th>
                                    <td><code><?php echo esc_html( $default_lang ); ?></code> <span class="description">(auto-detected from WPML)</span></td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="vg_target_lang">Target Language</label></th>
                                    <td>
                                        <?php if ( empty( $target_langs ) ) : ?>
                                            <em>No secondary WPML languages are active yet.</em>
                                        <?php else : ?>
                                            <select name="vg_target_lang" id="vg_target_lang">
                                                <?php foreach ( $target_langs as $lang ) :
                                                    $label = ! empty( $lang['translated_name'] )
                                                        ? $lang['translated_name']
                                                        : ( ! empty( $lang['native_name'] )
                                                            ? $lang['native_name']
                                                            : ( ! empty( $lang['english_name'] ) ? $lang['english_name'] : strtoupper( $lang['code'] ) ) );
                                                ?>
                                                    <option value="<?php echo esc_attr( $lang['code'] ); ?>" <?php selected( $selected_lang, $lang['code'] ); ?>>
                                                        <?php echo esc_html( $label . ' (' . $lang['code'] . ')' ); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="vg_post_type">GeoDirectory Post Type</label></th>
                                    <td>
                                        <input type="text" name="vg_post_type" id="vg_post_type" value="<?php echo esc_attr( $post_type ); ?>" class="regular-text" />
                                        <p class="description">Default is <code>gd_place</code>. Supports any GeoDirectory custom post type.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="vg_meta_key">Primary Match Field (Recommended)</label></th>
                                    <td>
                                        <input type="text" name="vg_meta_key" id="vg_meta_key" value="<?php echo esc_attr( $meta_key ); ?>" class="regular-text" placeholder="e.g., lab_id, certificate_number, or license_number" />
                                        <p class="description">Matched by unique <code>field|title</code>, then unique <code>field</code>, then unique <code>post_title</code> (title fallback is automatically disabled when multiple originals share a title).</p>
                                    </td>
                                </tr>
                            </table>

                            <div class="vg-actions">
                                <button type="submit" name="vg_linker_action" value="preview" class="button button-secondary" <?php disabled( empty( $target_langs ) ); ?>>
                                    Preview Matches (Dry Run)
                                </button>
                                <button type="submit" name="vg_linker_action" value="audit" class="button button-secondary" <?php disabled( empty( $target_langs ) ); ?>>
                                    Audit Linked Pairs (Read-Only)
                                </button>
                                <button type="button" id="vg-btn-run-link" class="button button-primary" <?php disabled( empty( $target_langs ) ); ?>>
                                    Link Translations Now (Batched)
                                </button>
                            </div>
                        </div>

                        <div class="vg-card vg-card-warn">
                            <h2>Rescue Misplaced Imports (Imported Under Default Language <code><?php echo esc_html( $default_lang ); ?></code>)</h2>
                            <div class="vg-inline-warn">
                                <strong>Caution — Read Carefully:</strong> This tool searches listings currently assigned to <code><?php echo esc_html( $default_lang ); ?></code> whose description contains the phrase below, moves them to the Target Language selected above, and links them to their originals. <strong>Use a highly specific target-language phrase</strong> that never appears in your default-language listings, and <strong>always run Dry Run first</strong>.
                            </div>

                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row"><label for="vg_rescue_phrase">Unique Target-Language Phrase</label></th>
                                    <td>
                                        <input type="text" name="vg_rescue_phrase" id="vg_rescue_phrase" value="<?php echo esc_attr( $rescue_phrase ); ?>" class="regular-text" placeholder="e.g., es un laboratorio" />
                                        <p class="description">Must appear inside <code>post_content</code> of the misplaced target-language rows only.</p>
                                    </td>
                                </tr>
                            </table>

                            <div class="vg-actions">
                                <button type="submit" name="vg_linker_action" value="rescue_preview" class="button button-secondary" <?php disabled( empty( $target_langs ) ); ?>>
                                    Preview Misplaced Listings (Dry Run)
                                </button>
                                <button type="button" id="vg-btn-run-rescue" class="button button-primary" <?php disabled( empty( $target_langs ) ); ?>>
                                    Move to Target Language &amp; Link Now (Batched)
                                </button>
                            </div>
                            <div class="vg-inline-error" id="vg-linker-inline-error"></div>
                        </div>
                    </form>

                    <!-- Live AJAX Batch Progress & Auto-Verification Box -->
                    <div class="vg-progress-wrap" id="vg-progress-wrap">
                        <strong id="vg-progress-title">Processing batch...</strong>
                        <div class="vg-progress-bar-bg"><div class="vg-progress-bar-fill" id="vg-progress-fill"></div></div>
                        <div id="vg-progress-status" style="font-size:13px;color:#334155;">Initializing...</div>
                        <div id="vg-verify-box" style="margin-top:10px;"></div>
                    </div>

                    <?php if ( $linker_result ) : ?>
                        <?php
                        $uniq       = $linker_result['uniqueness'];
                        $coll_count = count( $linker_result['collisions'] );
                        $unm_count  = count( $linker_result['unmatched'] );
                        $is_balanced = (
                            $linker_result['mode'] === 'link'
                            && $linker_result['to_link'] === 0
                            && $coll_count === 0
                            && $unm_count === 0
                            && $linker_result['source_total'] === $linker_result['target_total']
                            && $linker_result['already_linked'] === $linker_result['source_total']
                        );
                        ?>
                        <div class="vg-card">
                            <h2><?php echo $linker_result['mode'] === 'rescue' ? 'Rescue Dry-Run Preview' : 'Standard Linker Dry-Run Preview'; ?></h2>

                            <?php if ( ! empty( $uniq['meta_key'] ) && ( $uniq['meta_duplicate_rows'] > 0 || $uniq['meta_blank_rows'] > 0 ) ) : ?>
                                <div class="vg-inline-amber">
                                    <strong>Match-Field Uniqueness Warning:</strong>
                                    Field <code><?php echo esc_html( $uniq['meta_key'] ); ?></code> has
                                    <strong><?php echo (int) $uniq['meta_duplicate_rows']; ?></strong> originals with duplicate values and
                                    <strong><?php echo (int) $uniq['meta_blank_rows']; ?></strong> originals with blank values.
                                    Consider using a unique per-branch ID field (e.g., <code>lab_id</code>) if collisions or unmatched rows appear.
                                </div>
                            <?php elseif ( empty( $uniq['meta_key'] ) && $uniq['title_duplicate_rows'] > 0 ) : ?>
                                <div class="vg-inline-amber">
                                    <strong>Duplicate Titles Detected:</strong>
                                    <strong><?php echo (int) $uniq['title_duplicate_rows']; ?></strong> originals share a duplicate <code>post_title</code>.
                                    Title-only fallback is disabled for those rows to prevent cross-linking &mdash; set a unique Primary Match Field to link them.
                                </div>
                            <?php endif; ?>

                            <div class="vg-stats">
                                <div class="vg-stat">
                                    <div class="vg-stat-num"><?php echo (int) $linker_result['source_total']; ?></div>
                                    <div class="vg-stat-lbl">True Originals (<?php echo esc_html( $linker_result['source_lang'] ); ?>)</div>
                                </div>
                                <div class="vg-stat">
                                    <div class="vg-stat-num"><?php echo (int) $linker_result['target_total']; ?></div>
                                    <div class="vg-stat-lbl"><?php echo $linker_result['mode'] === 'rescue' ? 'Misplaced Found' : 'Target (' . esc_html( $linker_result['target_lang'] ) . ')'; ?></div>
                                </div>
                                <?php if ( $linker_result['mode'] === 'link' ) : ?>
                                    <div class="vg-stat">
                                        <div class="vg-stat-num"><?php echo (int) $linker_result['already_linked']; ?></div>
                                        <div class="vg-stat-lbl">Already Linked</div>
                                    </div>
                                <?php endif; ?>
                                <div class="vg-stat">
                                    <div class="vg-stat-num" style="color:#10b981;"><?php echo (int) $linker_result['to_link']; ?></div>
                                    <div class="vg-stat-lbl">Ready to Link</div>
                                </div>
                                <div class="vg-stat">
                                    <div class="vg-stat-num" style="color:<?php echo $coll_count ? '#dc2626' : '#0f172a'; ?>;"><?php echo $coll_count; ?></div>
                                    <div class="vg-stat-lbl">TRID Collisions (Skipped)</div>
                                </div>
                                <div class="vg-stat">
                                    <div class="vg-stat-num" style="color:<?php echo $unm_count ? '#d97706' : '#0f172a'; ?>;"><?php echo $unm_count; ?></div>
                                    <div class="vg-stat-lbl">Unmatched</div>
                                </div>
                            </div>

                            <?php if ( $is_balanced ) : ?>
                                <div class="vg-banner-success">
                                    <strong>Balanced &amp; Verified:</strong> All <?php echo (int) $linker_result['source_total']; ?> originals and <?php echo (int) $linker_result['target_total']; ?> <code><?php echo esc_html( $linker_result['target_lang'] ); ?></code> translations are cleanly linked with 0 collisions and 0 unmatched listings.
                                </div>
                            <?php endif; ?>

                            <?php if ( $coll_count > 0 ) : ?>
                                <h3>TRID Collisions (<?php echo $coll_count; ?>) &mdash; Side-by-Side Comparison</h3>
                                <p class="description">Each row below matched an original whose <code><?php echo esc_html( $linker_result['target_lang'] ); ?></code> translation slot is already claimed. Live batches automatically skip collisions so no post is ever orphaned. If a claiming post was mislinked in an earlier pass, click <strong>Unlink Claimant</strong>, then re-run Dry Run.</p>
                                <table class="vg-table">
                                    <thead>
                                        <tr>
                                            <th>Candidate / Orphan</th>
                                            <th>Matched Original (<?php echo esc_html( $linker_result['source_lang'] ); ?>)</th>
                                            <th>Currently Claimed By (<?php echo esc_html( $linker_result['target_lang'] ); ?>)</th>
                                            <th style="width:140px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $linker_result['collisions'] as $c ) : ?>
                                            <tr>
                                                <td><?php echo $this->render_record_cell( $c['candidate'], $linker_result['meta_key'] ); ?></td>
                                                <td><?php echo $this->render_record_cell( $c['original'], $linker_result['meta_key'] ); ?><div class="vg-rec-meta">TRID: <code><?php echo (int) $c['trid']; ?></code></div></td>
                                                <td><?php echo $this->render_record_cell( $c['claimant'], $linker_result['meta_key'] ); ?></td>
                                                <td>
                                                    <?php if ( ! empty( $c['in_batch'] ) ) : ?>
                                                        <em>Duplicate in batch</em>
                                                    <?php else : ?>
                                                        <button
                                                            type="button"
                                                            class="button button-small vg-btn-unlink"
                                                            data-post-id="<?php echo (int) $c['claimant']['id']; ?>"
                                                            data-post-type="<?php echo esc_attr( $linker_result['post_type'] ); ?>"
                                                            data-target-lang="<?php echo esc_attr( $linker_result['target_lang'] ); ?>"
                                                        >
                                                            Unlink #<?php echo (int) $c['claimant']['id']; ?>
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>

                            <?php if ( $unm_count > 0 ) : ?>
                                <h3>Unmatched Listings (<?php echo $unm_count; ?>)</h3>
                                <div class="vg-unmatched"><?php echo implode( '<br>', array_map( 'esc_html', $linker_result['unmatched'] ) ); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( $audit_result ) : ?>
                        <?php $mis_count = count( $audit_result['mismatches'] ); ?>
                        <div class="vg-card">
                            <h2>Link Integrity Audit Results (Field: <code><?php echo esc_html( $audit_result['meta_key'] ?: '(none)' ); ?></code>)</h2>
                            <?php if ( empty( $audit_result['meta_key'] ) ) : ?>
                                <div class="vg-inline-amber">Enter a Primary Match Field (e.g., <code>lab_id</code> or <code>certificate_number</code>) above to compare linked pairs.</div>
                            <?php else : ?>
                                <div class="vg-stats">
                                    <div class="vg-stat">
                                        <div class="vg-stat-num"><?php echo (int) $audit_result['total_pairs']; ?></div>
                                        <div class="vg-stat-lbl">Linked Pairs Audited</div>
                                    </div>
                                    <div class="vg-stat">
                                        <div class="vg-stat-num" style="color:#10b981;"><?php echo (int) $audit_result['matched']; ?></div>
                                        <div class="vg-stat-lbl">Field Values Match</div>
                                    </div>
                                    <div class="vg-stat">
                                        <div class="vg-stat-num"><?php echo (int) $audit_result['both_blank']; ?></div>
                                        <div class="vg-stat-lbl">Both Blank</div>
                                    </div>
                                    <div class="vg-stat">
                                        <div class="vg-stat-num" style="color:<?php echo $mis_count ? '#dc2626' : '#0f172a'; ?>;"><?php echo $mis_count; ?></div>
                                        <div class="vg-stat-lbl">Mismatched Pairs</div>
                                    </div>
                                </div>

                                <?php if ( $mis_count === 0 ) : ?>
                                    <div class="vg-banner-success">
                                        <strong>Audit Clean:</strong> Every linked pair with a populated <code><?php echo esc_html( $audit_result['meta_key'] ); ?></code> matches across <code><?php echo esc_html( $audit_result['source_lang'] ); ?></code> and <code><?php echo esc_html( $audit_result['target_lang'] ); ?></code>.
                                    </div>
                                <?php else : ?>
                                    <h3>Mismatched Linked Pairs (<?php echo $mis_count; ?>)</h3>
                                    <p class="description">These translations are currently linked to originals with a different <code><?php echo esc_html( $audit_result['meta_key'] ); ?></code>. Click <strong>Unlink</strong> to detach the translation (keeping it published in <code><?php echo esc_html( $audit_result['target_lang'] ); ?></code>), then re-run Standard Linker.</p>
                                    <table class="vg-table">
                                        <thead>
                                            <tr>
                                                <th>Original (<?php echo esc_html( $audit_result['source_lang'] ); ?>)</th>
                                                <th>Linked Translation (<?php echo esc_html( $audit_result['target_lang'] ); ?>)</th>
                                                <th style="width:140px;">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ( $audit_result['mismatches'] as $m ) : ?>
                                                <tr>
                                                    <td><?php echo $this->render_record_cell( $m['original'], $audit_result['meta_key'] ); ?><div class="vg-rec-meta">TRID: <code><?php echo (int) $m['trid']; ?></code></div></td>
                                                    <td><?php echo $this->render_record_cell( $m['translation'], $audit_result['meta_key'] ); ?></td>
                                                    <td>
                                                        <button
                                                            type="button"
                                                            class="button button-small vg-btn-unlink"
                                                            data-post-id="<?php echo (int) $m['translation']['id']; ?>"
                                                            data-post-type="<?php echo esc_attr( $audit_result['post_type'] ); ?>"
                                                            data-target-lang="<?php echo esc_attr( $audit_result['target_lang'] ); ?>"
                                                        >
                                                            Unlink #<?php echo (int) $m['translation']['id']; ?>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                <?php elseif ( $active_tab === 'icons' && $wpml_active ) : ?>
                    <form method="post" id="vg-icon-form">
                        <?php wp_nonce_field( 'vg_wpml_icon_action', 'vg_icon_nonce' ); ?>
                        <input type="hidden" name="vg_icon_action" id="vg_icon_action_hidden" value="" />
                        <div class="vg-card">
                            <h2>Sync Translated Category Map Icons &amp; Legend Cache</h2>
                            <p>Secondary-language GeoDirectory category terms often miss <code>ct_cat_icon</code>, <code>ct_cat_font_icon</code>, and <code>ct_cat_color</code> term meta from the default language, causing blank map markers or broken map legends.</p>
                            <div class="vg-inline-info">
                                <strong>What this does:</strong> Copies those three term-meta keys from each default-language category to all active WPML-translated equivalents, then clears GeoDirectory's cached category icon/legend data.
                            </div>
                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row"><label for="vg_taxonomy">GeoDirectory Category Taxonomy</label></th>
                                    <td>
                                        <input type="text" name="vg_taxonomy" id="vg_taxonomy" value="<?php echo esc_attr( isset( $_POST['vg_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['vg_taxonomy'] ) ) : 'gd_placecategory' ); ?>" class="regular-text" />
                                        <p class="description">Default is <code>gd_placecategory</code>.</p>
                                    </td>
                                </tr>
                            </table>
                            <div class="vg-actions">
                                <button type="submit" name="vg_icon_action" value="preview" class="button button-secondary">Preview Icon Sync (Dry Run)</button>
                                <button type="button" id="vg-btn-run-icons" class="button button-primary">Sync Icons &amp; Clear Cache Now</button>
                            </div>
                        </div>
                    </form>

                    <?php if ( $icon_result ) : ?>
                        <div class="vg-card">
                            <h2><?php echo $icon_result['dry_run'] ? 'Icon Sync Dry-Run Preview' : 'Icon Sync Complete'; ?></h2>
                            <div class="vg-stats">
                                <div class="vg-stat">
                                    <div class="vg-stat-num"><?php echo (int) $icon_result['source_terms']; ?></div>
                                    <div class="vg-stat-lbl">Source Categories</div>
                                </div>
                                <div class="vg-stat">
                                    <div class="vg-stat-num" style="color:#10b981;"><?php echo (int) $icon_result['updated_terms']; ?></div>
                                    <div class="vg-stat-lbl"><?php echo $icon_result['dry_run'] ? 'Translated Terms to Update' : 'Translated Terms Updated'; ?></div>
                                </div>
                                <div class="vg-stat">
                                    <div class="vg-stat-num"><?php echo (int) $icon_result['meta_keys_copied']; ?></div>
                                    <div class="vg-stat-lbl">Meta Values <?php echo $icon_result['dry_run'] ? 'Queued' : 'Synced'; ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php elseif ( $active_tab === 'fixes' ) : ?>
                    <?php if ( $settings_saved ) : ?>
                        <div class="notice notice-success is-dismissible"><p>Frontend compatibility settings saved. Please purge your page cache and test in an incognito window.</p></div>
                    <?php endif; ?>
                    <form method="post">
                        <?php wp_nonce_field( 'vg_wpml_save_fixes', 'vg_fixes_nonce' ); ?>
                        <div class="vg-card">
                            <h2>Opt-In Frontend Compatibility Fixes</h2>
                            <div class="vg-inline-warn">
                                <strong>Opt-In Only (Disabled by Default):</strong> These fixes modify frontend language-switcher URLs, <code>[gd_listings]</code> SQL queries, or GeoDirectory template page routing. Only enable the options you need, and if you previously ran equivalent Code Snippets, deactivate those snippets to avoid duplicate hooks. Always test in an incognito browser after toggling.
                            </div>

                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row">GD Location Language Switcher</th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="fix_location_switcher" value="1" <?php checked( ! empty( $settings['fix_location_switcher'] ) ); ?> />
                                            <strong>Preserve <code>/location/...</code> paths in WPML's language switcher</strong>
                                        </label>
                                        <p class="description">Prevents WPML from bouncing visitors back to the homepage when switching languages on untranslated GeoDirectory Location pages. Supports directory, subdomain, and query-parameter WPML URL formats.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="custom_location_slug">Location Slug Override (Optional)</label></th>
                                    <td>
                                        <input type="text" name="custom_location_slug" id="custom_location_slug" value="<?php echo esc_attr( $settings['custom_location_slug'] ?? '' ); ?>" class="regular-text" placeholder="Auto-detected: <?php echo esc_attr( VeriGrid_WPML_Frontend_Fixes::detect_location_slug() ); ?>" />
                                        <p class="description">Leave blank to auto-detect from GeoDirectory's assigned Location page (currently <code><?php echo esc_html( VeriGrid_WPML_Frontend_Fixes::detect_location_slug() ); ?></code>).</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">Filter <code>[gd_listings]</code> by Language</th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="fix_gd_listings_lang" value="1" <?php checked( ! empty( $settings['fix_gd_listings_lang'] ) ); ?> />
                                            <strong>Restrict <code>[gd_listings]</code> widgets to the active WPML language</strong>
                                        </label>
                                        <p class="description">Prevents secondary-language listings from bleeding into default-language GeoDirectory Location pages when <code>[gd_listings]</code> bypasses WPML's main query filter.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">GD Dynamic Template Routing</th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="fix_gd_template_routing" value="1" <?php checked( ! empty( $settings['fix_gd_template_routing'] ) ); ?> />
                                            <strong>Route GeoDirectory template pages to their active WPML translations</strong>
                                        </label>
                                        <p class="description">Automatically routes <code>page_details</code>, <code>page_archive</code>, <code>page_archive_item</code>, and <code>page_search</code> to their active-language WPML twins on the frontend while deliberately excluding <code>page_location</code> so Location Manager rewrite rules stay intact.</p>
                                    </td>
                                </tr>
                            </table>

                            <div class="vg-actions">
                                <button type="submit" name="vg_save_fixes" value="1" class="button button-primary">Save Compatibility Settings</button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>

                <!-- Shared In-DOM Confirmation Modal (no native window.confirm dialogs) -->
                <div class="vg-modal-backdrop" id="vg-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="vg-modal-title">
                    <div class="vg-modal">
                        <div class="vg-modal-header">
                            <h3 id="vg-modal-title">Confirm Action</h3>
                        </div>
                        <div class="vg-modal-body">
                            <div id="vg-modal-message"></div>
                            <div class="vg-modal-summary" id="vg-modal-summary"></div>
                        </div>
                        <div class="vg-modal-footer">
                            <button type="button" class="button button-secondary" id="vg-modal-cancel">Cancel</button>
                            <button type="button" class="button button-primary" id="vg-modal-confirm">Confirm &amp; Execute</button>
                        </div>
                    </div>
                </div>

                <script>
                (function() {
                    const ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                    const nonce   = <?php echo wp_json_encode( wp_create_nonce( 'vg_wpml_suite_ajax' ) ); ?>;

                    const modalBackdrop = document.getElementById('vg-confirm-modal');
                    const modalTitle    = document.getElementById('vg-modal-title');
                    const modalMessage  = document.getElementById('vg-modal-message');
                    const modalSummary  = document.getElementById('vg-modal-summary');
                    const modalCancel   = document.getElementById('vg-modal-cancel');
                    const modalConfirm  = document.getElementById('vg-modal-confirm');
                    let pendingAction   = null;

                    function escHtml(str) {
                        return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
                    }

                    function openModal(title, messageHtml, summaryHtml, onConfirm) {
                        modalTitle.textContent = title;
                        modalMessage.innerHTML = messageHtml;
                        modalSummary.innerHTML = summaryHtml;
                        modalSummary.style.display = summaryHtml ? 'block' : 'none';
                        pendingAction = onConfirm;
                        modalBackdrop.classList.add('is-open');
                        modalConfirm.focus();
                    }

                    function closeModal() {
                        modalBackdrop.classList.remove('is-open');
                        pendingAction = null;
                    }

                    modalCancel?.addEventListener('click', closeModal);
                    modalBackdrop?.addEventListener('click', (e) => {
                        if (e.target === modalBackdrop) closeModal();
                    });
                    modalConfirm?.addEventListener('click', () => {
                        const fn = pendingAction;
                        closeModal();
                        if (typeof fn === 'function') fn();
                    });

                    function showInlineError(msg) {
                        const box = document.getElementById('vg-linker-inline-error');
                        if (!box) return;
                        if (!msg) {
                            box.style.display = 'none';
                            box.textContent = '';
                        } else {
                            box.textContent = msg;
                            box.style.display = 'block';
                        }
                    }

                    function runSelfVerification(mode, targetLang, postType, metaKey, rescuePhrase) {
                        const verifyBox = document.getElementById('vg-verify-box');
                        if (!verifyBox) return;
                        verifyBox.innerHTML = '<em>Running post-run self-verification...</em>';

                        const body = new URLSearchParams({
                            action: 'vg_wpml_preview',
                            nonce: nonce,
                            mode: mode,
                            target_lang: targetLang,
                            post_type: postType,
                            meta_key: metaKey,
                            rescue_phrase: rescuePhrase
                        });

                        fetch(ajaxUrl, { method: 'POST', body: body })
                            .then(r => r.json())
                            .then(res => {
                                if (!res.success) {
                                    verifyBox.innerHTML = '<div class="vg-inline-warn">Self-verification could not complete: ' + escHtml(res.data?.message || 'Unknown error') + '</div>';
                                    return;
                                }
                                const v = res.data;
                                const cleanRescue = (mode === 'rescue' && v.target_total === 0 && v.to_link === 0 && v.collisions === 0);
                                const cleanLink   = (mode === 'link' && v.to_link === 0 && v.collisions === 0 && v.unmatched === 0 && v.source_total === v.target_total && v.already_linked === v.source_total);

                                if (cleanRescue || cleanLink) {
                                    verifyBox.innerHTML =
                                        '<div class="vg-banner-success">' +
                                        '<strong>Post-Run Self-Verification Passed:</strong> ' +
                                        (mode === 'rescue'
                                            ? '0 misplaced listings remain (Originals: ' + v.source_total + ').'
                                            : 'Balanced at ' + v.source_total + ' originals &harr; ' + v.target_total + ' ' + escHtml(targetLang) + ' translations (0 ready, 0 collisions, 0 unmatched).') +
                                        ' <strong>Next step:</strong> Run <em>GeoDirectory &rarr; Status &rarr; Tools &rarr; Term counts</em> and purge your cache.' +
                                        '</div>';
                                } else {
                                    verifyBox.innerHTML =
                                        '<div class="vg-inline-amber">' +
                                        '<strong>Post-Run Verification Summary:</strong> ' +
                                        'Originals: ' + v.source_total +
                                        ' | Target/Misplaced: ' + v.target_total +
                                        (mode === 'link' ? ' | Already Linked: ' + v.already_linked : '') +
                                        ' | Ready: ' + v.to_link +
                                        ' | Collisions: ' + v.collisions +
                                        ' | Unmatched: ' + v.unmatched +
                                        '. Re-run Dry Run to inspect remaining items.' +
                                        '</div>';
                                }
                            })
                            .catch(err => {
                                verifyBox.innerHTML = '<div class="vg-inline-warn">Self-verification error: ' + escHtml(err.message) + '</div>';
                            });
                    }

                    function executeBatch(mode, targetLang, postType, metaKey, rescuePhrase) {
                        const wrap      = document.getElementById('vg-progress-wrap');
                        const fill      = document.getElementById('vg-progress-fill');
                        const status    = document.getElementById('vg-progress-status');
                        const title     = document.getElementById('vg-progress-title');
                        const verifyBox = document.getElementById('vg-verify-box');

                        wrap.style.display  = 'block';
                        fill.style.width    = '2%';
                        verifyBox.innerHTML = '';
                        title.textContent   = mode === 'rescue' ? 'Rescuing & Linking Listings...' : 'Linking Translations...';
                        status.textContent  = 'Starting batch 1...';

                        let offset = 0;
                        let initialTotal = null;
                        let totalLinked = 0;
                        let totalAlready = 0;
                        let totalCollisions = 0;
                        let totalUnmatched = 0;

                        function runNext() {
                            const body = new URLSearchParams({
                                action: 'vg_wpml_linker_batch',
                                nonce: nonce,
                                mode: mode,
                                target_lang: targetLang,
                                post_type: postType,
                                meta_key: metaKey,
                                rescue_phrase: rescuePhrase,
                                offset: offset
                            });

                            fetch(ajaxUrl, { method: 'POST', body: body })
                                .then(r => r.json())
                                .then(res => {
                                    if (!res.success) {
                                        title.textContent = 'Error';
                                        status.textContent = res.data?.message || 'Unknown error occurred.';
                                        return;
                                    }
                                    const d = res.data;
                                    if (initialTotal === null) {
                                        initialTotal = d.total;
                                    }
                                    totalLinked     += d.linked;
                                    totalAlready    += d.already_linked;
                                    totalCollisions += d.collisions_skipped;
                                    totalUnmatched  += d.unmatched_count;

                                    // In rescue mode, linked rows leave the source language; advance offset only by skipped rows.
                                    const skippedInBatch = d.collisions_skipped + d.unmatched_count;
                                    offset = (mode === 'rescue') ? (offset + skippedInBatch) : (offset + d.processed);

                                    const completed = (mode === 'rescue') ? (offset + totalLinked) : offset;
                                    const pct = initialTotal > 0 ? Math.min(100, Math.round(((d.done ? initialTotal : completed) / initialTotal) * 100)) : 100;
                                    fill.style.width = pct + '%';
                                    status.textContent =
                                        'Linked: ' + totalLinked +
                                        ' | Already Linked: ' + totalAlready +
                                        ' | Collisions Skipped: ' + totalCollisions +
                                        ' | Unmatched: ' + totalUnmatched;

                                    if (!d.done) {
                                        runNext();
                                    } else {
                                        fill.style.width = '100%';
                                        title.textContent = 'Batch Complete!';
                                        runSelfVerification(mode, targetLang, postType, metaKey, rescuePhrase);
                                    }
                                })
                                .catch(err => {
                                    title.textContent = 'Request Failed';
                                    status.textContent = err.message;
                                });
                        }
                        runNext();
                    }

                    function promptBatch(mode) {
                        showInlineError('');
                        const targetLang   = document.getElementById('vg_target_lang')?.value || '';
                        const postType     = document.getElementById('vg_post_type')?.value || 'gd_place';
                        const metaKey      = document.getElementById('vg_meta_key')?.value || '';
                        const rescuePhrase = document.getElementById('vg_rescue_phrase')?.value || '';

                        if (mode === 'rescue' && !rescuePhrase.trim()) {
                            showInlineError('Please enter a unique target-language phrase first and run a Dry Run before executing Rescue.');
                            return;
                        }

                        const title = mode === 'rescue'
                            ? 'Confirm Rescue & Linking Batch'
                            : 'Confirm Standard Linking Batch';
                        const msg = mode === 'rescue'
                            ? 'This will reassign matching listings out of the default language into <strong>' + escHtml(targetLang) + '</strong> and link them to their WPML originals in batches of 100. Collisions are skipped automatically.'
                            : 'This will link matching <strong>' + escHtml(targetLang) + '</strong> listings to their WPML originals in batches of 100. Collisions are skipped automatically.';
                        const summary =
                            '<strong>Target Language:</strong> ' + escHtml(targetLang) +
                            '<br><strong>Post Type:</strong> ' + escHtml(postType) +
                            '<br><strong>Primary Match Field:</strong> ' + escHtml(metaKey || '(title only — unique titles)') +
                            (mode === 'rescue' ? '<br><strong>Rescue Phrase:</strong> ' + escHtml(rescuePhrase) : '') +
                            '<br><br><em>Confirm that you have a current database backup and have reviewed the Dry-Run Preview.</em>';

                        openModal(title, msg, summary, () => executeBatch(mode, targetLang, postType, metaKey, rescuePhrase));
                    }

                    document.getElementById('vg-btn-run-link')?.addEventListener('click', () => promptBatch('link'));
                    document.getElementById('vg-btn-run-rescue')?.addEventListener('click', () => promptBatch('rescue'));

                    // Tab 2: Icon Sync in-DOM confirmation.
                    document.getElementById('vg-btn-run-icons')?.addEventListener('click', () => {
                        const tax = document.getElementById('vg_taxonomy')?.value || 'gd_placecategory';
                        openModal(
                            'Confirm Category Icon Sync',
                            'Copy default-language category icons, font icons, and colors to all active WPML-translated categories and clear GeoDirectory icon caches?',
                            '<strong>Taxonomy:</strong> ' + escHtml(tax),
                            () => {
                                document.getElementById('vg_icon_action_hidden').value = 'sync';
                                document.getElementById('vg-icon-form').submit();
                            }
                        );
                    });

                    // One-click Unlink Claimant / Mismatch buttons.
                    document.querySelectorAll('.vg-btn-unlink').forEach(btn => {
                        btn.addEventListener('click', () => {
                            const postId     = btn.dataset.postId;
                            const postType   = btn.dataset.postType;
                            const targetLang = btn.dataset.targetLang;

                            openModal(
                                'Confirm Unlink Post #' + postId,
                                'Detach post <strong>#' + escHtml(postId) + '</strong> from its current WPML translation group? The post will remain published in <strong>' + escHtml(targetLang) + '</strong> as an unlinked standalone listing so it can be re-linked cleanly.',
                                '<strong>Post ID:</strong> #' + escHtml(postId) + '<br><strong>Language Preserved:</strong> ' + escHtml(targetLang),
                                () => {
                                    btn.disabled = true;
                                    btn.textContent = 'Unlinking...';
                                    const body = new URLSearchParams({
                                        action: 'vg_wpml_unlink_post',
                                        nonce: nonce,
                                        post_id: postId,
                                        post_type: postType,
                                        target_lang: targetLang
                                    });
                                    fetch(ajaxUrl, { method: 'POST', body: body })
                                        .then(r => r.json())
                                        .then(res => {
                                            if (res.success) {
                                                btn.outerHTML = '<span class="vg-badge-ok">Unlinked &mdash; Re-run Dry Run</span>';
                                            } else {
                                                btn.disabled = false;
                                                btn.textContent = 'Retry Unlink #' + postId;
                                                showInlineError(res.data?.message || 'Failed to unlink post #' + postId);
                                            }
                                        })
                                        .catch(err => {
                                            btn.disabled = false;
                                            btn.textContent = 'Retry Unlink #' + postId;
                                            showInlineError(err.message);
                                        });
                                }
                            );
                        });
                    });
                })();
                </script>

                <div class="vg-disclaimer">
                    <strong>Disclaimer &amp; Independent Tool Notice:</strong> VeriGrid WPML Directory Suite is an independent community utility developed by <a href="https://verigrid.ca" target="_blank" rel="noopener noreferrer">VeriGrid</a> and released under the GPL-2.0-or-later license. It is <strong>not</strong> affiliated with, endorsed by, or officially supported by OnTheGoSystems (WPML) or AyeCode Ltd (GeoDirectory). This software is provided <em>"as is"</em>, without warranty of any kind. You are solely responsible for maintaining verified backups of your database and testing all operations in a staging environment before running them on a live site.
                </div>
            </div>
            <?php
        }
    }

    new VeriGrid_WPML_Directory_Suite();
}
