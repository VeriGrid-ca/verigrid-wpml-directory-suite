<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VeriGrid_WPML_Frontend_Fixes {

    private $settings;

    public function __construct() {
        $this->settings = get_option( VG_WPML_SUITE_OPT, [] );

        if ( ! empty( $this->settings['fix_location_switcher'] ) ) {
            add_filter( 'icl_ls_languages', [ $this, 'fix_location_switcher_urls' ], 20 );
        }

        if ( ! empty( $this->settings['fix_gd_listings_lang'] ) ) {
            add_filter( 'geodir_filter_widget_listings_where', [ $this, 'filter_gd_listings_by_wpml_lang' ], 20, 3 );
        }

        if ( ! empty( $this->settings['fix_gd_template_routing'] ) ) {
            foreach ( [ 'page_details', 'page_archive', 'page_archive_item', 'page_search' ] as $gd_page_opt ) {
                add_filter( 'geodir_get_option_' . $gd_page_opt, [ $this, 'route_gd_template_page' ], 20 );
            }
        }
    }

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
     */
    public function fix_location_switcher_urls( $languages ) {
        if ( is_admin() || empty( $languages ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
            return $languages;
        }

        $slug = ! empty( $this->settings['custom_location_slug'] )
            ? trim( $this->settings['custom_location_slug'], '/' )
            : self::detect_location_slug();

        if ( ! $slug ) {
            return $languages;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
        $path        = strtok( $request_uri, '?' );
        $pattern     = '#^(/[a-z]{2}(?:-[a-z]{2})?)?(/' . preg_quote( $slug, '#' ) . '/.*)$#i';

        if ( ! preg_match( $pattern, $path, $m ) ) {
            return $languages;
        }

        $base_path    = $m[2];
        $default_lang = apply_filters( 'wpml_default_language', null );
        $url_format   = (int) apply_filters( 'wpml_setting', 1, 'language_negotiation_type' );
        $urls_setting = apply_filters( 'wpml_setting', [], 'urls' );
        $dir_for_def  = ! empty( $urls_setting['directory_for_default_language'] );
        $root_url     = untrailingslashit( get_option( 'home' ) );

        foreach ( $languages as $code => &$lang ) {
            if ( $url_format === 2 && ! empty( $lang['url'] ) ) {
                // Different domain per language: preserve each language's scheme + host.
                $parsed = wp_parse_url( $lang['url'] );
                if ( ! empty( $parsed['scheme'] ) && ! empty( $parsed['host'] ) ) {
                    $lang['url'] = $parsed['scheme'] . '://' . $parsed['host'] . $base_path;
                }
            } elseif ( $url_format === 3 ) {
                // Language name added as a parameter (?lang=xx).
                $lang['url'] = ( $code === $default_lang )
                    ? $root_url . $base_path
                    : add_query_arg( 'lang', $code, $root_url . $base_path );
            } else {
                // Different languages in directories (default WPML mode).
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
        $pt           = is_string( $post_type ) && $post_type !== '' ? $post_type : 'gd_place';
        $element_type = 'post_' . $pt;

        $where .= $wpdb->prepare(
            " AND {$wpdb->posts}.ID IN ( SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND language_code = %s ) ",
            $element_type,
            $current_lang
        );

        return $where;
    }

    /**
     * Routes GeoDirectory template pages (Details, Archive, Archive Item, Search)
     * to their active-language WPML translations while deliberately excluding GD Location.
     */
    public function route_gd_template_page( $page_id ) {
        if ( is_admin() && ! wp_doing_ajax() ) {
            return $page_id;
        }
        if ( ! empty( $page_id ) && defined( 'ICL_SITEPRESS_VERSION' ) && has_filter( 'wpml_object_id' ) ) {
            return (int) apply_filters( 'wpml_object_id', (int) $page_id, 'page', true );
        }
        return $page_id;
    }
}
