<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VeriGrid_WPML_Icon_Sync {

    /** @var string[] */
    private $meta_keys = [ 'ct_cat_icon', 'ct_cat_font_icon', 'ct_cat_color' ];

    /**
     * Auto-detects registered GeoDirectory category taxonomies for the Tab 2 dropdown.
     *
     * @return array Array of [ slug => [ 'slug' => ..., 'label' => ..., 'post_type' => ... ] ]
     */
    public function get_gd_category_taxonomies() {
        $detected = [];

        $cpts = [];
        if ( function_exists( 'geodir_get_posttypes' ) ) {
            $gd_types = geodir_get_posttypes();
            if ( is_array( $gd_types ) ) {
                $cpts = $gd_types;
            }
        }

        if ( empty( $cpts ) ) {
            $all_pts = get_post_types( [ 'public' => true ], 'names' );
            foreach ( $all_pts as $pt ) {
                if ( strpos( $pt, 'gd_' ) === 0 ) {
                    $cpts[] = $pt;
                }
            }
        }

        foreach ( $cpts as $pt ) {
            $cat_tax = $pt . 'category';
            if ( taxonomy_exists( $cat_tax ) ) {
                $tax_obj              = get_taxonomy( $cat_tax );
                $label                = ( $tax_obj && ! empty( $tax_obj->labels->name ) ) ? $tax_obj->labels->name : $cat_tax;
                $detected[ $cat_tax ] = [
                    'slug'      => $cat_tax,
                    'label'     => $label . ' (' . $cat_tax . ')',
                    'post_type' => $pt,
                ];
            }
        }

        // Also catch any other gd_*category taxonomy registered in WordPress.
        $all_tax = get_taxonomies( [ 'public' => true ], 'objects' );
        if ( is_array( $all_tax ) ) {
            foreach ( $all_tax as $slug => $tax_obj ) {
                if ( ! isset( $detected[ $slug ] ) && strpos( $slug, 'gd_' ) === 0 && substr( $slug, -8 ) === 'category' ) {
                    $label             = ! empty( $tax_obj->labels->name ) ? $tax_obj->labels->name : $slug;
                    $detected[ $slug ] = [
                        'slug'      => $slug,
                        'label'     => $label . ' (' . $slug . ')',
                        'post_type' => '',
                    ];
                }
            }
        }

        if ( empty( $detected ) ) {
            $detected['gd_placecategory'] = [
                'slug'      => 'gd_placecategory',
                'label'     => 'Place Categories (gd_placecategory)',
                'post_type' => 'gd_place',
            ];
        }

        return $detected;
    }

    /**
     * Copies GeoDirectory category icon & color meta from default-language terms to all active WPML translations.
     *
     * @param string $taxonomy Taxonomy slug (e.g., gd_placecategory).
     * @param bool   $dry_run  True to preview only, false to write term meta and flush caches.
     * @return array
     */
    public function run_sync( $taxonomy = 'gd_placecategory', $dry_run = true ) {
        $default_lang = apply_filters( 'wpml_default_language', null );
        $languages    = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );

        if ( ! is_array( $languages ) || ! taxonomy_exists( $taxonomy ) ) {
            return [
                'dry_run'            => (bool) $dry_run,
                'taxonomy'           => $taxonomy,
                'taxonomy_exists'    => taxonomy_exists( $taxonomy ),
                'source_terms'       => 0,
                'terms_with_icons'   => 0,
                'already_in_sync'    => 0,
                'updated_terms'      => 0,
                'meta_keys_copied'   => 0,
                'changes'            => [],
            ];
        }

        $current_lang = apply_filters( 'wpml_current_language', null );
        do_action( 'wpml_switch_language', $default_lang );

        $terms = get_terms( [
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
        ] );

        do_action( 'wpml_switch_language', $current_lang );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return [
                'dry_run'            => (bool) $dry_run,
                'taxonomy'           => $taxonomy,
                'taxonomy_exists'    => true,
                'source_terms'       => 0,
                'terms_with_icons'   => 0,
                'already_in_sync'    => 0,
                'updated_terms'      => 0,
                'meta_keys_copied'   => 0,
                'changes'            => [],
            ];
        }

        $terms_with_icons = 0;
        $already_in_sync  = 0;
        $updated_terms    = 0;
        $meta_keys_copied = 0;
        $changes          = [];

        foreach ( $terms as $term ) {
            $source_meta = [];
            foreach ( $this->meta_keys as $key ) {
                $val = get_term_meta( $term->term_id, $key, true );
                if ( $val !== '' && $val !== false && $val !== null ) {
                    $source_meta[ $key ] = $val;
                }
            }

            if ( empty( $source_meta ) ) {
                continue;
            }
            $terms_with_icons++;

            foreach ( $languages as $code => $lang_info ) {
                if ( $code === $default_lang ) {
                    continue;
                }

                $translated_id = apply_filters( 'wpml_object_id', $term->term_id, $taxonomy, false, $code );
                if ( ! $translated_id || (int) $translated_id === (int) $term->term_id ) {
                    continue;
                }

                $term_changed = false;
                $keys_updated = [];

                foreach ( $source_meta as $key => $val ) {
                    $existing = get_term_meta( $translated_id, $key, true );
                    if ( $existing !== $val ) {
                        $term_changed   = true;
                        $keys_updated[] = $key;
                        $meta_keys_copied++;
                        if ( ! $dry_run ) {
                            update_term_meta( $translated_id, $key, $val );
                        }
                    }
                }

                if ( $term_changed ) {
                    $updated_terms++;
                    $tr_term   = get_term( (int) $translated_id, $taxonomy );
                    $tr_name   = ( $tr_term && ! is_wp_error( $tr_term ) ) ? $tr_term->name : ( '#' . (int) $translated_id );
                    $changes[] = [
                        'source_id'   => (int) $term->term_id,
                        'source_name' => $term->name,
                        'target_lang' => $code,
                        'target_id'   => (int) $translated_id,
                        'target_name' => $tr_name,
                        'keys'        => $keys_updated,
                    ];
                } else {
                    $already_in_sync++;
                }
            }
        }

        if ( ! $dry_run && $meta_keys_copied > 0 ) {
            delete_transient( 'geodir_cat_icon_cache' );
            if ( function_exists( 'geodir_clear_version_numbers' ) ) {
                geodir_clear_version_numbers();
            }
            wp_cache_flush();
        }

        return [
            'dry_run'            => (bool) $dry_run,
            'taxonomy'           => $taxonomy,
            'taxonomy_exists'    => true,
            'source_terms'       => count( $terms ),
            'terms_with_icons'   => $terms_with_icons,
            'already_in_sync'    => $already_in_sync,
            'updated_terms'      => $updated_terms,
            'meta_keys_copied'   => $meta_keys_copied,
            'changes'            => array_slice( $changes, 0, 200 ),
        ];
    }
}
