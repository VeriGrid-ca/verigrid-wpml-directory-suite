<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VeriGrid_WPML_Icon_Sync {

    private $meta_keys = [ 'ct_cat_icon', 'ct_cat_font_icon', 'ct_cat_color' ];

    public function run_sync( $taxonomy = 'gd_placecategory', $dry_run = true ) {
        $default_lang = apply_filters( 'wpml_default_language', null );
        $languages    = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );

        if ( ! is_array( $languages ) || ! taxonomy_exists( $taxonomy ) ) {
            return [
                'dry_run'          => $dry_run,
                'source_terms'     => 0,
                'updated_terms'    => 0,
                'meta_keys_copied' => 0,
            ];
        }

        // Temporarily switch to default language to read source terms cleanly.
        $current_lang = apply_filters( 'wpml_current_language', null );
        do_action( 'wpml_switch_language', $default_lang );

        $terms = get_terms( [
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
        ] );

        do_action( 'wpml_switch_language', $current_lang );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return [
                'dry_run'          => $dry_run,
                'source_terms'     => 0,
                'updated_terms'    => 0,
                'meta_keys_copied' => 0,
            ];
        }

        $updated_terms    = 0;
        $meta_keys_copied = 0;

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

            foreach ( $languages as $code => $lang_info ) {
                if ( $code === $default_lang ) {
                    continue;
                }

                $translated_id = apply_filters( 'wpml_object_id', $term->term_id, $taxonomy, false, $code );
                if ( ! $translated_id || (int) $translated_id === (int) $term->term_id ) {
                    continue;
                }

                $term_changed = false;
                foreach ( $source_meta as $key => $val ) {
                    $existing = get_term_meta( $translated_id, $key, true );
                    if ( $existing !== $val ) {
                        $term_changed = true;
                        $meta_keys_copied++;
                        if ( ! $dry_run ) {
                            update_term_meta( $translated_id, $key, $val );
                        }
                    }
                }

                if ( $term_changed ) {
                    $updated_terms++;
                }
            }
        }

        if ( ! $dry_run && $meta_keys_copied > 0 ) {
            // Clear GeoDirectory cached category icons / legend transients.
            delete_transient( 'geodir_cat_icon_cache' );
            if ( function_exists( 'geodir_clear_version_numbers' ) ) {
                geodir_clear_version_numbers();
            }
            wp_cache_flush();
        }

        return [
            'dry_run'          => $dry_run,
            'source_terms'     => count( $terms ),
            'updated_terms'    => $updated_terms,
            'meta_keys_copied' => $meta_keys_copied,
        ];
    }
}
