<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VeriGrid_WPML_Frontend_Fixes {

    /** @var array */
    private $settings;

    public function __construct() {
        $raw            = get_option( VG_WPML_SUITE_OPT, [] );
        $this->settings = is_array( $raw ) ? $raw : [];

        if ( ! empty( $this->settings['fix_location_switcher'] ) ) {
            add_filter( 'icl_ls_languages', [ $this, 'fix_location_switcher_urls' ], 20 );
        }

        if ( ! empty( $this->settings['fix_gd_listings_lang'] ) ) {
            add_filter( 'geodir_filter_widget_listings_where', [ $this, 'filter_gd_listings_by_wpml_lang' ], 20, 3 );
        }

        if ( self::is_template_routing_enabled( $this->settings ) ) {
            foreach ( [ 'page_details', 'page_archive', 'page_archive_item', 'page_search' ] as $gd_page_opt ) {
                add_filter( 'geodir_get_option_' . $gd_page_opt, [ $this, 'route_gd_template_page' ], 20 );
            }
        }
    }

    /**
     * Checks whether GD Dynamic Template Routing is enabled (supports v1.3.0 & v1.4.0 option keys).
     *
     * @param array $settings Plugin settings array.
     * @return bool
     */
    public static function is_template_routing_enabled( $settings ) {
        if ( ! is_array( $settings ) ) {
            return false;
        }
        return ! empty( $settings['fix_gd_template_routing'] )
            || ! empty( $settings['fix_template_routing'] )
            || ! empty( $settings['gd_template_routing'] );
    }

    /**
     * Auto-detects the GeoDirectory Location page slug (falls back to 'location').
     *
     * @return string
     */
    public static function detect_location_slug() {
        if ( function_exists( 'geodir_get_option' ) ) {
            $page_id = (int) geodir_get_option( 'page_location' );
            if ( $page_id > 0 ) {
                $slug = get_post_field( 'post_name', $page_id );
                if ( is_string( $slug ) && $slug !== '' ) {
                    return trim( $slug, '/' );
                }
            }
        }
        return 'location';
    }

    /**
     * Preserves GD Location URLs across WPML's language switcher when GD Location is left untranslated.
     * Supports WPML directory prefixes, domains per language, and ?lang= query parameters.
     *
     * @param array $languages WPML switcher languages array.
     * @return array
     */
    public function fix_location_switcher_urls( $languages ) {
        if ( is_admin() || empty( $languages ) || ! is_array( $languages ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
            return $languages;
        }

        $slug = ! empty( $this->settings['custom_location_slug'] )
            ? trim( (string) $this->settings['custom_location_slug'], '/' )
            : self::detect_location_slug();

        if ( $slug === '' ) {
            return $languages;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
        $path        = (string) strtok( $request_uri, '?' );
        $pattern     = '#^(/[a-z]{2}(?:-[a-z]{2})?)?(/' . preg_quote( $slug, '#' ) . '(?:/.*|$))$#i';

        if ( ! preg_match( $pattern, $path, $m ) ) {
            return $languages;
        }

        $base_path    = $m[2];
        $default_lang = apply_filters( 'wpml_default_language', null );
        $url_format   = (int) apply_filters( 'wpml_setting', 1, 'language_negotiation_type' );
        $urls_setting = apply_filters( 'wpml_setting', [], 'urls' );
        $dir_for_def  = is_array( $urls_setting ) && ! empty( $urls_setting['directory_for_default_language'] );
        $root_url     = untrailingslashit( get_option( 'home' ) );

        foreach ( $languages as $code => &$lang ) {
            if ( $url_format === 2 && ! empty( $lang['url'] ) ) {
                $parsed = wp_parse_url( $lang['url'] );
                if ( ! empty( $parsed['scheme'] ) && ! empty( $parsed['host'] ) ) {
                    $port        = ! empty( $parsed['port'] ) ? ':' . (int) $parsed['port'] : '';
                    $lang['url'] = $parsed['scheme'] . '://' . $parsed['host'] . $port . $base_path;
                }
            } elseif ( $url_format === 3 ) {
                $lang['url'] = ( $code === $default_lang )
                    ? $root_url . $base_path
                    : add_query_arg( 'lang', $code, $root_url . $base_path );
            } else {
                $lang['url'] = ( $code === $default_lang && ! $dir_for_def )
                    ? $root_url . $base_path
                    : $root_url . '/' . $code . $base_path;
            }
        }
        unset( $lang );

        return $languages;
    }

    /**
     * Restricts [gd_listings] custom SQL queries to the active WPML language.
     *
     * @param string $where      SQL WHERE clause.
     * @param array  $query_args Query arguments.
     * @param string $post_type  GeoDirectory post type.
     * @return string
     */
    public function filter_gd_listings_by_wpml_lang( $where, $query_args = [], $post_type = 'gd_place' ) {
        if ( is_admin() || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
            return $where;
        }

        $current_lang = apply_filters( 'wpml_current_language', null );
        if ( ! $current_lang || $current_lang === 'all' ) {
            return $where;
        }

        global $wpdb;
        $pt           = ( is_string( $post_type ) && $post_type !== '' ) ? sanitize_key( $post_type ) : 'gd_place';
        $element_type = 'post_' . $pt;

        $where .= $wpdb->prepare(
            " AND {$wpdb->posts}.ID IN ( SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND language_code = %s ) ",
            $element_type,
            $current_lang
        );

        return $where;
    }

    /**
     * Routes GeoDirectory template pages (Details, Archive, Archive Item, Search — never Location)
     * to their active-language WPML translations on the frontend.
     *
     * @param mixed $page_id Original GeoDirectory template page ID.
     * @return mixed
     */
    public function route_gd_template_page( $page_id ) {
        if ( ( is_admin() && ! wp_doing_ajax() ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
            return $page_id;
        }

        if ( ! empty( $page_id ) && has_filter( 'wpml_object_id' ) ) {
            return (int) apply_filters( 'wpml_object_id', (int) $page_id, 'page', true );
        }

        return $page_id;
    }
}
