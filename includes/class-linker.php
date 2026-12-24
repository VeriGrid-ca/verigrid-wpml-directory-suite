<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VeriGrid_WPML_Linker {

    /** @var array<string, string[]> Cached detail table columns per post type */
    private $detail_columns_cache = [];

    /**
     * Returns WPML's default language code.
     *
     * @return string
     */
    public function get_default_language() {
        $default = apply_filters( 'wpml_default_language', null );
        return $default ? (string) $default : 'en';
    }

    /**
     * Returns active WPML languages keyed by language code, with normalized human labels.
     *
     * @return array
     */
    public function get_wpml_languages() {
        $langs = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
        if ( ! is_array( $langs ) ) {
            return [];
        }

        $out = [];
        foreach ( $langs as $code => $info ) {
            $c     = isset( $info['code'] ) ? (string) $info['code'] : (string) $code;
            $label = $info['translated_name']
                ?? $info['native_name']
                ?? $info['english_name']
                ?? strtoupper( $c );

            $out[ $c ] = [
                'code'         => $c,
                'label'        => (string) $label,
                'display_name' => (string) $label . ' (' . $c . ')',
            ];
        }
        return $out;
    }

    /**
     * Auto-detects registered GeoDirectory custom post types for the Post Type dropdown.
     *
     * @return array
     */
    public function get_gd_post_types() {
        $detected = [];

        if ( function_exists( 'geodir_get_posttypes' ) ) {
            $gd_opts = geodir_get_posttypes( 'options-plural' );
            if ( is_array( $gd_opts ) && ! empty( $gd_opts ) ) {
                foreach ( $gd_opts as $slug => $plural_label ) {
                    $s              = sanitize_key( $slug );
                    $detected[ $s ] = [
                        'slug'  => $s,
                        'label' => $plural_label . ' (' . $s . ')',
                    ];
                }
            } else {
                $gd_names = geodir_get_posttypes();
                if ( is_array( $gd_names ) ) {
                    foreach ( $gd_names as $slug ) {
                        $s              = sanitize_key( $slug );
                        $pt_obj         = get_post_type_object( $s );
                        $name           = ( $pt_obj && ! empty( $pt_obj->labels->name ) ) ? $pt_obj->labels->name : $s;
                        $detected[ $s ] = [
                            'slug'  => $s,
                            'label' => $name . ' (' . $s . ')',
                        ];
                    }
                }
            }
        }

        if ( empty( $detected ) ) {
            $public_pts = get_post_types( [ 'public' => true ], 'objects' );
            if ( is_array( $public_pts ) ) {
                foreach ( $public_pts as $slug => $pt_obj ) {
                    if ( strpos( $slug, 'gd_' ) === 0 ) {
                        $name              = ! empty( $pt_obj->labels->name ) ? $pt_obj->labels->name : $slug;
                        $detected[ $slug ] = [
                            'slug'  => $slug,
                            'label' => $name . ' (' . $slug . ')',
                        ];
                    }
                }
            }
        }

        if ( empty( $detected ) ) {
            $detected['gd_place'] = [
                'slug'  => 'gd_place',
                'label' => 'Places (gd_place)',
            ];
        }

        return $detected;
    }

    /**
     * Returns an at-a-glance language balance & orphan preflight snapshot for a post type.
     *
     * @param string $post_type Post type slug.
     * @return array
     */
    public function get_directory_snapshot( $post_type = 'gd_place' ) {
        global $wpdb;

        $post_type    = sanitize_key( $post_type );
        $default_lang = $this->get_default_language();
        $languages    = $this->get_wpml_languages();
        $element_type = 'post_' . $post_type;

        $total_wp_posts = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'",
            $post_type
        ) );

        $icl_table   = $wpdb->prefix . 'icl_translations';
        $table_check = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $icl_table ) );
        if ( $table_check !== $icl_table ) {
            return [
                'post_type'            => $post_type,
                'default_lang'         => $default_lang,
                'total_wp_posts'       => $total_wp_posts,
                'total_wpml_assigned'  => 0,
                'missing_wpml_records' => 0,
                'source_count'         => 0,
                'languages'            => [],
            ];
        }

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT t.language_code, COUNT(DISTINCT p.ID) AS cnt
             FROM {$wpdb->posts} p
             INNER JOIN {$icl_table} t
                 ON p.ID = t.element_id AND t.element_type = %s
             WHERE p.post_type = %s AND p.post_status = 'publish'
             GROUP BY t.language_code",
            $element_type,
            $post_type
        ) );

        $counts_by_lang = [];
        $assigned_total = 0;
        if ( is_array( $rows ) ) {
            foreach ( $rows as $r ) {
                $c                    = (string) $r->language_code;
                $cnt                  = (int) $r->cnt;
                $counts_by_lang[ $c ] = $cnt;
                $assigned_total      += $cnt;
            }
        }

        $source_count = isset( $counts_by_lang[ $default_lang ] ) ? $counts_by_lang[ $default_lang ] : 0;
        $lang_summary = [];

        foreach ( $languages as $code => $info ) {
            $cnt        = isset( $counts_by_lang[ $code ] ) ? $counts_by_lang[ $code ] : 0;
            $is_default = ( $code === $default_lang );
            $status     = 'default';
            if ( ! $is_default ) {
                if ( $cnt === 0 ) {
                    $status = 'empty';
                } elseif ( $source_count > 0 && $cnt === $source_count ) {
                    $status = 'balanced';
                } else {
                    $status = 'imbalanced';
                }
            }

            $lang_summary[ $code ] = [
                'code'         => $code,
                'label'        => $info['label'],
                'display_name' => $info['display_name'],
                'count'        => $cnt,
                'is_default'   => $is_default,
                'diff'         => $cnt - $source_count,
                'status'       => $status,
            ];
        }

        $missing = max( 0, $total_wp_posts - $assigned_total );

        return [
            'post_type'            => $post_type,
            'default_lang'         => $default_lang,
            'total_wp_posts'       => $total_wp_posts,
            'total_wpml_assigned'  => $assigned_total,
            'missing_wpml_records' => $missing,
            'source_count'         => $source_count,
            'languages'            => $lang_summary,
        ];
    }

    /**
     * Returns verified columns for GeoDirectory's per-CPT detail table (if present).
     *
     * @param string $post_type Post type slug.
     * @return array{table: string, exists: bool, columns: string[]}
     */
    private function get_gd_detail_schema( $post_type ) {
        global $wpdb;
        $post_type = sanitize_key( $post_type );

        if ( isset( $this->detail_columns_cache[ $post_type ] ) ) {
            return $this->detail_columns_cache[ $post_type ];
        }

        $table  = $wpdb->prefix . 'geodir_' . $post_type . '_detail';
        $exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
        $cols   = [];

        if ( $exists ) {
            $col_rows = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`" );
            if ( is_array( $col_rows ) ) {
                foreach ( $col_rows as $cr ) {
                    if ( ! empty( $cr->Field ) ) {
                        $cols[] = (string) $cr->Field;
                    }
                }
            }
        }

        $this->detail_columns_cache[ $post_type ] = [
            'table'   => $table,
            'exists'  => $exists,
            'columns' => $cols,
        ];

        return $this->detail_columns_cache[ $post_type ];
    }

    /**
     * Discovers available comparison fields for a given GeoDirectory post type, excludes HTML tables /
     * rich-text / multi-line / long-prose columns, and ranks compact permanent IDs first.
     *
     * @param string $post_type Post type slug.
     * @return array
     */
    public function discover_match_fields( $post_type = 'gd_place' ) {
        global $wpdb;

        $post_type    = sanitize_key( $post_type );
        $default_lang = $this->get_default_language();
        $element_type = 'post_' . $post_type;
        $icl_table    = $wpdb->prefix . 'icl_translations';
        $icl_exists   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $icl_table ) ) === $icl_table );

        // 1. Gather default-language original post IDs and title uniqueness stats.
        $src_posts = [];
        if ( $icl_exists ) {
            $src_posts = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID, p.post_title
                 FROM {$wpdb->posts} p
                 INNER JOIN {$icl_table} t
                     ON p.ID = t.element_id AND t.element_type = %s
                 WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s",
                $element_type,
                $post_type,
                $default_lang
            ) );
        }

        $total_originals = is_array( $src_posts ) ? count( $src_posts ) : 0;
        $title_counts    = [];

        if ( is_array( $src_posts ) ) {
            foreach ( $src_posts as $sp ) {
                $norm_t = $this->normalize_title( $sp->post_title );
                if ( $norm_t !== '' ) {
                    $title_counts[ $norm_t ] = isset( $title_counts[ $norm_t ] ) ? $title_counts[ $norm_t ] + 1 : 1;
                }
            }
        }

        $duplicate_title_posts = 0;
        foreach ( $title_counts as $cnt ) {
            if ( $cnt > 1 ) {
                $duplicate_title_posts += $cnt;
            }
        }

        // 2. Inspect GeoDirectory Custom Fields table (remembering excluded HTML/textarea/file/inactive keys
        //    so detail-table column scanning never re-admits rich-text or HTML table columns).
        $field_labels       = [];
        $cf_field_types     = [];
        $excluded_field_set = [];
        $non_id_cf_types    = [
            'fieldset', 'file', 'files', 'images', 'image', 'textarea', 'html',
            'wysiwyg', 'editor', 'business_hours', 'video', 'address', 'categories', 'tags',
        ];

        $gd_cf_table = $wpdb->prefix . 'geodir_custom_fields';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $gd_cf_table ) ) === $gd_cf_table ) {
            $cf_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT htmlvar_name, admin_title, frontend_title, field_type, is_active
                 FROM `{$gd_cf_table}`
                 WHERE post_type = %s
                 ORDER BY sort_order ASC, id ASC",
                $post_type
            ) );
            if ( is_array( $cf_rows ) ) {
                foreach ( $cf_rows as $cf ) {
                    $key       = isset( $cf->htmlvar_name ) ? trim( (string) $cf->htmlvar_name ) : '';
                    $ft        = isset( $cf->field_type ) ? strtolower( trim( (string) $cf->field_type ) ) : '';
                    $is_active = ! isset( $cf->is_active ) || (int) $cf->is_active === 1;
                    if ( $key === '' ) {
                        continue;
                    }
                    $cf_field_types[ $key ] = $ft;

                    if ( ! $is_active || in_array( $ft, $non_id_cf_types, true ) || $this->is_excluded_blob_field_name( $key ) ) {
                        $excluded_field_set[ $key ] = true;
                        continue;
                    }

                    $lbl = ! empty( $cf->admin_title ) ? $cf->admin_title : ( ! empty( $cf->frontend_title ) ? $cf->frontend_title : $key );
                    $field_labels[ $key ] = wp_strip_all_tags( (string) $lbl );
                }
            }
        }

        $schema            = $this->get_gd_detail_schema( $post_type );
        $detail_candidates = [];

        if ( $schema['exists'] ) {
            // Prioritize active scalar custom fields first, then remaining detail columns (capped at 45 for fast single-pass SQL).
            $ordered_cols = array_values( array_unique( array_merge( array_keys( $field_labels ), $schema['columns'] ) ) );
            foreach ( $ordered_cols as $col ) {
                if ( ! in_array( $col, $schema['columns'], true ) ) {
                    continue;
                }
                if ( isset( $excluded_field_set[ $col ] ) || $this->is_excluded_blob_field_name( $col ) ) {
                    $excluded_field_set[ $col ] = true;
                    continue;
                }
                $detail_candidates[] = $col;
                if ( ! isset( $field_labels[ $col ] ) ) {
                    $field_labels[ $col ] = ucwords( str_replace( '_', ' ', $col ) );
                }
                if ( count( $detail_candidates ) >= 45 ) {
                    break;
                }
            }
        }

        // 3. Score uniqueness, compactness, and HTML/multiline presence in a single aggregate SQL query.
        $scored_fields   = [];
        $known_avoid_set = [
            'zip', 'post_code', 'postcode', 'postal_code', 'city', 'region', 'state',
            'province', 'country', 'country_code', 'neighbourhood', 'neighborhood',
            'latitude', 'longitude', 'street2',
        ];

        if ( $schema['exists'] && ! empty( $detail_candidates ) && $total_originals > 0 && $icl_exists ) {
            $select_parts = [];
            foreach ( $detail_candidates as $idx => $col ) {
                $safe_col       = str_replace( '`', '', $col );
                $val_expr       = "TRIM(CAST(d.`{$safe_col}` AS CHAR))";
                $select_parts[] = "COUNT( CASE WHEN d.`{$safe_col}` IS NOT NULL AND {$val_expr} <> '' THEN 1 END ) AS `f_{$idx}`";
                $select_parts[] = "COUNT( DISTINCT CASE WHEN d.`{$safe_col}` IS NOT NULL AND {$val_expr} <> '' THEN LOWER({$val_expr}) END ) AS `u_{$idx}`";
                $select_parts[] = "COALESCE( MAX( CASE WHEN d.`{$safe_col}` IS NOT NULL AND {$val_expr} <> '' THEN CHAR_LENGTH({$val_expr}) END ), 0 ) AS `ml_{$idx}`";
                $select_parts[] = "COALESCE( ROUND( AVG( CASE WHEN d.`{$safe_col}` IS NOT NULL AND {$val_expr} <> '' THEN CHAR_LENGTH({$val_expr}) END ), 1 ), 0 ) AS `al_{$idx}`";
                $select_parts[] = "COUNT( CASE WHEN d.`{$safe_col}` IS NOT NULL AND ( (LOCATE('<', {$val_expr}) > 0 AND LOCATE('>', {$val_expr}) > 0) OR LOCATE(CHAR(10), {$val_expr}) > 0 OR LOCATE(CHAR(13), {$val_expr}) > 0 OR (LOCATE(':{', {$val_expr}) > 0 AND LEFT({$val_expr}, 2) = 'a:') ) THEN 1 END ) AS `ht_{$idx}`";
            }

            $agg_sql = $wpdb->prepare(
                'SELECT ' . implode( ', ', $select_parts ) . "
                 FROM {$wpdb->posts} p
                 INNER JOIN {$icl_table} t
                     ON p.ID = t.element_id AND t.element_type = %s
                 LEFT JOIN `{$schema['table']}` d
                     ON p.ID = d.post_id
                 WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s",
                $element_type,
                $post_type,
                $default_lang
            );

            $agg_row = $wpdb->get_row( $agg_sql, ARRAY_A );
            if ( is_array( $agg_row ) ) {
                foreach ( $detail_candidates as $idx => $col ) {
                    $filled    = isset( $agg_row[ "f_{$idx}" ] ) ? (int) $agg_row[ "f_{$idx}" ] : 0;
                    $distinct  = isset( $agg_row[ "u_{$idx}" ] ) ? (int) $agg_row[ "u_{$idx}" ] : 0;
                    $max_len   = isset( $agg_row[ "ml_{$idx}" ] ) ? (int) $agg_row[ "ml_{$idx}" ] : 0;
                    $avg_len   = isset( $agg_row[ "al_{$idx}" ] ) ? (float) $agg_row[ "al_{$idx}" ] : 0.0;
                    $blob_rows = isset( $agg_row[ "ht_{$idx}" ] ) ? (int) $agg_row[ "ht_{$idx}" ] : 0;
                    $cf_type   = $cf_field_types[ $col ] ?? '';

                    // Exclude any column containing HTML tags, multiline content, serialized arrays, or >120-char prose/tables.
                    if ( $blob_rows > 0 || $max_len > 120 ) {
                        $excluded_field_set[ $col ] = true;
                        continue;
                    }

                    // Skip completely unused columns unless they look like canonical short ID fields.
                    if ( $filled === 0 && $this->compute_id_priority_score( $col, $cf_type, 0.0, 0 ) < 75 ) {
                        continue;
                    }

                    $scored_fields[ $col ] = $this->format_field_score(
                        $col,
                        $field_labels[ $col ] ?? $col,
                        'geodir',
                        $cf_type,
                        $total_originals,
                        $filled,
                        $distinct,
                        $max_len,
                        $avg_len,
                        in_array( strtolower( $col ), $known_avoid_set, true )
                    );
                }
            }
        } elseif ( ! empty( $field_labels ) ) {
            // Directory has 0 originals imported yet; still expose discovered scalar GD fields cleanly.
            foreach ( $field_labels as $col => $lbl ) {
                if ( isset( $excluded_field_set[ $col ] ) || $this->is_excluded_blob_field_name( $col ) ) {
                    continue;
                }
                $cf_type               = $cf_field_types[ $col ] ?? '';
                $scored_fields[ $col ] = $this->format_field_score(
                    $col,
                    $lbl,
                    'geodir',
                    $cf_type,
                    0,
                    0,
                    0,
                    0,
                    0.0,
                    in_array( strtolower( $col ), $known_avoid_set, true )
                );
            }
        }

        // 4. Also check compact scalar public postmeta keys on originals (excluding HTML, multiline, serialized, and >120-char values).
        if ( $total_originals > 0 && $icl_exists ) {
            $pm_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.meta_key,
                        COUNT( CASE WHEN pm.meta_value IS NOT NULL AND TRIM(pm.meta_value) <> '' THEN 1 END ) AS filled_cnt,
                        COUNT( DISTINCT CASE WHEN pm.meta_value IS NOT NULL AND TRIM(pm.meta_value) <> '' THEN LOWER(TRIM(pm.meta_value)) END ) AS uniq_cnt,
                        COALESCE( MAX( CASE WHEN pm.meta_value IS NOT NULL AND TRIM(pm.meta_value) <> '' THEN CHAR_LENGTH(TRIM(pm.meta_value)) END ), 0 ) AS max_len,
                        COALESCE( ROUND( AVG( CASE WHEN pm.meta_value IS NOT NULL AND TRIM(pm.meta_value) <> '' THEN CHAR_LENGTH(TRIM(pm.meta_value)) END ), 1 ), 0 ) AS avg_len,
                        COUNT( CASE WHEN pm.meta_value IS NOT NULL AND ( (LOCATE('<', pm.meta_value) > 0 AND LOCATE('>', pm.meta_value) > 0) OR LOCATE(CHAR(10), pm.meta_value) > 0 OR LOCATE(CHAR(13), pm.meta_value) > 0 OR (LOCATE(':{', pm.meta_value) > 0 AND LEFT(TRIM(pm.meta_value), 2) = 'a:') ) THEN 1 END ) AS blob_cnt
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 INNER JOIN {$icl_table} t ON p.ID = t.element_id AND t.element_type = %s
                 WHERE p.post_type = %s
                   AND p.post_status = 'publish'
                   AND t.language_code = %s
                   AND pm.meta_key NOT LIKE %s
                   AND pm.meta_key NOT LIKE %s
                   AND pm.meta_key NOT IN ('classic-editor-remember', 'footnotes')
                 GROUP BY pm.meta_key
                 HAVING filled_cnt > 0
                 LIMIT 40",
                $element_type,
                $post_type,
                $default_lang,
                $wpdb->esc_like( '_' ) . '%',
                $wpdb->esc_like( 'rank_math_' ) . '%'
            ) );

            if ( is_array( $pm_rows ) ) {
                foreach ( $pm_rows as $pmr ) {
                    $mkey = (string) $pmr->meta_key;
                    if ( isset( $scored_fields[ $mkey ] ) || isset( $excluded_field_set[ $mkey ] ) || strlen( $mkey ) > 64 ) {
                        continue;
                    }
                    if ( $this->is_excluded_blob_field_name( $mkey ) || (int) $pmr->blob_cnt > 0 || (int) $pmr->max_len > 120 ) {
                        $excluded_field_set[ $mkey ] = true;
                        continue;
                    }
                    $scored_fields[ $mkey ] = $this->format_field_score(
                        $mkey,
                        ucwords( str_replace( [ '_', '-' ], ' ', $mkey ) ) . ' [Post Meta]',
                        'postmeta',
                        '',
                        $total_originals,
                        (int) $pmr->filled_cnt,
                        (int) $pmr->uniq_cnt,
                        (int) $pmr->max_len,
                        (float) $pmr->avg_len,
                        in_array( strtolower( $mkey ), $known_avoid_set, true )
                    );
                }
            }
        }

        // 5. Sort fields: Recommended short IDs first (by id_score DESC, distinct DESC, avg_len ASC, key ASC).
        uasort( $scored_fields, function( $a, $b ) {
            $tier_order = [ 'recommended' => 1, 'usable' => 2, 'empty' => 3, 'avoid' => 4 ];
            $ta         = $tier_order[ $a['tier'] ] ?? 5;
            $tb         = $tier_order[ $b['tier'] ] ?? 5;
            if ( $ta !== $tb ) {
                return $ta - $tb;
            }
            if ( $b['id_score'] !== $a['id_score'] ) {
                return $b['id_score'] - $a['id_score'];
            }
            if ( $b['distinct'] !== $a['distinct'] ) {
                return $b['distinct'] - $a['distinct'];
            }
            if ( $a['avg_len'] > 0 && $b['avg_len'] > 0 && abs( $a['avg_len'] - $b['avg_len'] ) >= 1.0 ) {
                return ( $a['avg_len'] < $b['avg_len'] ) ? -1 : 1;
            }
            return strcmp( $a['key'], $b['key'] );
        } );

        // Pick highest-ranked recommended short-ID field automatically if available.
        $recommended_key = '';
        foreach ( $scored_fields as $key => $meta ) {
            if ( $meta['tier'] === 'recommended' ) {
                $recommended_key = $key;
                break;
            }
        }
        if ( $recommended_key === '' ) {
            foreach ( [ 'lab_id', 'certificate_number', 'license_number' ] as $pref ) {
                if ( isset( $scored_fields[ $pref ] ) && $scored_fields[ $pref ]['filled'] > 0 ) {
                    $recommended_key = $pref;
                    break;
                }
            }
        }

        return [
            'post_type'             => $post_type,
            'default_lang'          => $default_lang,
            'total_originals'       => $total_originals,
            'unique_titles'         => count( $title_counts ),
            'duplicate_title_posts' => $duplicate_title_posts,
            'title_only_safe'       => ( $total_originals > 0 && $duplicate_title_posts === 0 ),
            'recommended_key'       => $recommended_key,
            'excluded_keys'         => array_values( array_keys( $excluded_field_set ) ),
            'fields'                => array_values( $scored_fields ),
        ];
    }

    /**
     * Checks whether a column/meta key name represents a non-identifier rich-text, HTML table,
     * JSON/serialized payload, media attachment, or internal GeoDirectory system column.
     *
     * @param string $key Column or meta key.
     * @return bool
     */
    private function is_excluded_blob_field_name( $key ) {
        $k = strtolower( trim( (string) $key ) );
        if ( $k === '' || strpos( $k, '_' ) === 0 ) {
            return true;
        }

        $ignored_exact = [
            'post_id', 'post_title', '_search_title', 'post_status', 'post_dummy',
            'post_tags', 'post_category', 'default_category', 'featured', 'submit_ip',
            'overall_rating', 'rating_count', 'post_locations', 'marker_json',
            'claimed', 'package_id', 'expire_date', 'alive_days', 'post_content',
            'logo', 'featured_image', 'business_hours', 'video', 'special_offers',
        ];
        if ( in_array( $k, $ignored_exact, true ) ) {
            return true;
        }

        $blob_suffixes = [
            '_table', '_html', '_json', '_markup', '_embed', '_iframe',
            '_gallery', '_images', '_image', '_logo', '_video', '_hours',
            '_description', '_desc', '_content', '_excerpt', '_notes',
            '_summary', '_bio', '_overview',
        ];
        foreach ( $blob_suffixes as $sfx ) {
            if ( substr( $k, -strlen( $sfx ) ) === $sfx ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detects URL, email, phone, street address, and social-handle fields that should not be
     * promoted into the primary Recommended Short-ID tier even when values happen to be distinct.
     *
     * @param string $key     Field key.
     * @param string $cf_type GeoDirectory field_type if known.
     * @return bool
     */
    private function is_contact_or_url_field( $key, $cf_type = '' ) {
        $k  = strtolower( trim( (string) $key ) );
        $ft = strtolower( trim( (string) $cf_type ) );

        if ( in_array( $ft, [ 'url', 'email', 'phone', 'datepicker', 'time', 'multiselect', 'checkbox' ], true ) ) {
            return true;
        }

        $contact_exact = [
            'website', 'url', 'email', 'phone', 'fax', 'street', 'street2',
            'address', 'twitter', 'facebook', 'instagram', 'linkedin', 'youtube',
        ];
        if ( in_array( $k, $contact_exact, true ) ) {
            return true;
        }

        foreach ( [ '_url', '_link', '_website', '_email', '_phone', '_fax', '_address', '_street' ] as $sfx ) {
            if ( substr( $k, -strlen( $sfx ) ) === $sfx ) {
                return true;
            }
        }

        if ( strpos( $k, 'url_' ) === 0 || strpos( $k, 'http' ) === 0 ) {
            return true;
        }

        return false;
    }

    /**
     * Computes a graded priority score (0–100) for permanent, untranslated short record identifiers
     * so true IDs (like lab_id, certificate_number, license_number, SKU) always outrank prose or contact fields.
     *
     * @param string $key     Field key.
     * @param string $cf_type Optional GeoDirectory field type.
     * @param float  $avg_len Average populated character length.
     * @param int    $max_len Maximum populated character length.
     * @return int
     */
    private function compute_id_priority_score( $key, $cf_type = '', $avg_len = 0.0, $max_len = 0 ) {
        $k = strtolower( trim( (string) $key ) );
        if ( $this->is_excluded_blob_field_name( $k ) || $this->is_contact_or_url_field( $k, $cf_type ) ) {
            return 0;
        }

        $non_id_exact = [
            'zip', 'post_code', 'postcode', 'postal_code', 'city', 'region', 'state',
            'province', 'country', 'country_code', 'neighbourhood', 'neighborhood',
            'latitude', 'longitude', 'post_slug', 'post_name', 'slug',
        ];
        if ( in_array( $k, $non_id_exact, true ) ) {
            return 0;
        }

        $canonical_ids = [
            'lab_id', 'listing_id', 'record_id', 'facility_id', 'branch_id',
            'external_id', 'import_id', 'entity_id', 'org_id', 'company_id',
            'member_id', 'provider_id', 'directory_id', 'sku', 'uuid', 'guid',
        ];

        $cert_or_license_ids = [
            'certificate_number', 'cert_number', 'cert_no', 'certificate_no',
            'license_number', 'licence_number', 'license_no', 'licence_no',
            'accreditation_number', 'accred_number', 'accreditation_no',
            'registration_number', 'reg_number', 'reg_no', 'permit_number',
            'duns', 'duns_number', 'npi', 'npi_number',
        ];

        if ( in_array( $k, $canonical_ids, true ) || substr( $k, -3 ) === '_id' || strpos( $k, 'id_' ) === 0 ) {
            $score = 100;
        } elseif ( in_array( $k, $cert_or_license_ids, true ) ) {
            $score = 90;
        } else {
            $score = 0;
            foreach ( [ 'cert', 'license', 'licence', 'permit', 'code', 'ref', 'number' ] as $tok ) {
                if ( strpos( $k, $tok ) !== false ) {
                    $score = 75;
                    break;
                }
            }
        }

        if ( $score > 0 && $max_len > 64 ) {
            $score = max( 15, $score - 50 );
        } elseif ( $score === 0 && $max_len > 0 && $max_len <= 32 && in_array( $cf_type, [ 'text', '' ], true ) ) {
            $score = 10;
        }

        return $score;
    }

    /**
     * Formats a single field's uniqueness metrics, compactness score, and UI tier.
     */
    private function format_field_score( $key, $label, $storage, $cf_type, $total, $filled, $distinct, $max_len, $avg_len, $force_avoid = false ) {
        $empty_count    = max( 0, $total - $filled );
        $dup_count      = max( 0, $filled - $distinct );
        $pct            = ( $total > 0 ) ? round( ( $distinct / $total ) * 100, 1 ) : 0.0;
        $contact_or_url = $this->is_contact_or_url_field( $key, $cf_type );
        $id_score       = $this->compute_id_priority_score( $key, $cf_type, $avg_len, $max_len );
        $is_id_like     = ( $id_score >= 75 );

        if ( $total === 0 || $filled === 0 ) {
            $tier  = 'empty';
            $badge = ( $total === 0 ) ? 'No originals imported yet' : '0 values populated';
        } elseif ( ! $force_avoid && ! $contact_or_url && $max_len <= 64 && $distinct === $total && $filled === $total ) {
            $tier  = 'recommended';
            $badge = sprintf( '100%% unique (%d/%d)%s', $distinct, $total, $is_id_like ? ' — Recommended' : '' );
        } elseif ( ! $force_avoid && $pct >= 85.0 ) {
            $tier  = 'usable';
            $parts = [ ( $distinct === $total && $filled === $total ? '100%' : $pct . '%' ) . ' unique' ];
            if ( $dup_count > 0 ) {
                $parts[] = $dup_count . ' duplicate' . ( $dup_count === 1 ? '' : 's' );
            }
            if ( $empty_count > 0 ) {
                $parts[] = $empty_count . ' blank';
            }
            if ( $contact_or_url && $dup_count === 0 && $empty_count === 0 ) {
                $parts[] = 'URL/Contact field';
            }
            $badge = implode( ', ', $parts );
        } else {
            $tier  = 'avoid';
            $parts = [];
            if ( $dup_count > 0 ) {
                $parts[] = $dup_count . ' duplicate' . ( $dup_count === 1 ? '' : 's' );
            }
            if ( $empty_count > 0 ) {
                $parts[] = $empty_count . ' blank';
            }
            $badge = ( ! empty( $parts ) ? implode( ', ', $parts ) : ( $pct . '% unique' ) ) . ' (Avoid)';
        }

        return [
            'key'         => $key,
            'label'       => $label,
            'storage'     => $storage,
            'total'       => $total,
            'filled'      => $filled,
            'distinct'    => $distinct,
            'duplicates'  => $dup_count,
            'blanks'      => $empty_count,
            'unique_pct'  => $pct,
            'max_len'     => $max_len,
            'avg_len'     => $avg_len,
            'id_score'    => $id_score,
            'is_id_like'  => $is_id_like,
            'tier'        => $tier,
            'option_text' => sprintf( '%s (%s) — %s', $label, $key, $badge ),
        ];
    }

    /**
     * Normalizes a listing title for deterministic comparison.
     *
     * @param string $title Raw post title.
     * @return string
     */
    private function normalize_title( $title ) {
        $decoded = html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' );
        $trimmed = preg_replace( '/\s+/u', ' ', trim( $decoded ) );
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $trimmed, 'UTF-8' ) : strtolower( (string) $trimmed );
    }

    /**
     * Normalizes a match field value for deterministic comparison.
     *
     * @param mixed $val Raw value.
     * @return string
     */
    private function normalize_field_val( $val ) {
        if ( is_array( $val ) || is_object( $val ) ) {
            return '';
        }
        $str = trim( (string) $val );
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
    }

    /**
     * Bulk-loads match field values and optional location diagnostics (street, city, zip, coords)
     * for an array of post IDs in 1-2 SQL queries instead of thousands of per-post queries.
     *
     * @param int[]  $post_ids    List of post IDs.
     * @param string $post_type   GeoDirectory post type.
     * @param string $match_field Match field slug (empty string for Title Only mode).
     * @return array<int, array{raw_val: string, norm_val: string, location: string}>
     */
    private function bulk_load_post_details( array $post_ids, $post_type, $match_field ) {
        global $wpdb;

        $result = [];
        if ( empty( $post_ids ) ) {
            return $result;
        }

        $clean_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
        if ( empty( $clean_ids ) ) {
            return $result;
        }

        foreach ( $clean_ids as $pid ) {
            $result[ $pid ] = [
                'raw_val'  => '',
                'norm_val' => '',
                'location' => '',
            ];
        }

        $schema        = $this->get_gd_detail_schema( $post_type );
        $field_in_gd   = ( $match_field !== '' && $schema['exists'] && in_array( $match_field, $schema['columns'], true ) );
        $loc_cols      = [];
        if ( $schema['exists'] ) {
            foreach ( [ 'street', 'city', 'region', 'zip', 'latitude', 'longitude' ] as $lc ) {
                if ( in_array( $lc, $schema['columns'], true ) ) {
                    $loc_cols[] = $lc;
                }
            }
        }

        // Query GeoDirectory detail table in chunks of 1000 IDs.
        if ( $schema['exists'] && ( $field_in_gd || ! empty( $loc_cols ) ) ) {
            $select_cols = [ '`post_id`' ];
            if ( $field_in_gd ) {
                $safe_mf       = str_replace( '`', '', $match_field );
                $select_cols[] = "`{$safe_mf}` AS `_vg_match_val`";
            }
            foreach ( $loc_cols as $lc ) {
                $select_cols[] = "`{$lc}`";
            }

            foreach ( array_chunk( $clean_ids, 1000 ) as $id_chunk ) {
                $id_list = implode( ',', $id_chunk );
                $rows    = $wpdb->get_results(
                    'SELECT ' . implode( ', ', $select_cols ) . " FROM `{$schema['table']}` WHERE `post_id` IN ({$id_list})",
                    ARRAY_A
                );
                if ( is_array( $rows ) ) {
                    foreach ( $rows as $r ) {
                        $pid = (int) $r['post_id'];
                        if ( ! isset( $result[ $pid ] ) ) {
                            continue;
                        }
                        if ( $field_in_gd && isset( $r['_vg_match_val'] ) && trim( (string) $r['_vg_match_val'] ) !== '' ) {
                            $raw                         = trim( (string) $r['_vg_match_val'] );
                            $result[ $pid ]['raw_val']   = $raw;
                            $result[ $pid ]['norm_val']  = $this->normalize_field_val( $raw );
                        }

                        $loc_parts = [];
                        foreach ( [ 'street', 'city', 'region', 'zip' ] as $addr_k ) {
                            if ( ! empty( $r[ $addr_k ] ) ) {
                                $loc_parts[] = trim( (string) $r[ $addr_k ] );
                            }
                        }
                        if ( ! empty( $r['latitude'] ) && ! empty( $r['longitude'] ) ) {
                            $loc_parts[] = '(' . round( (float) $r['latitude'], 4 ) . ', ' . round( (float) $r['longitude'], 4 ) . ')';
                        }
                        $result[ $pid ]['location'] = implode( ', ', $loc_parts );
                    }
                }
            }
        }

        // Fallback to wp_postmeta for any IDs still missing match_field values.
        if ( $match_field !== '' ) {
            $missing_ids = [];
            foreach ( $clean_ids as $pid ) {
                if ( $result[ $pid ]['norm_val'] === '' ) {
                    $missing_ids[] = $pid;
                }
            }

            if ( ! empty( $missing_ids ) ) {
                foreach ( array_chunk( $missing_ids, 1000 ) as $id_chunk ) {
                    $id_list = implode( ',', $id_chunk );
                    $pm_rows = $wpdb->get_results( $wpdb->prepare(
                        "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ({$id_list})",
                        $match_field
                    ) );
                    if ( is_array( $pm_rows ) ) {
                        foreach ( $pm_rows as $pmr ) {
                            $pid = (int) $pmr->post_id;
                            $raw = is_scalar( $pmr->meta_value ) ? trim( (string) $pmr->meta_value ) : '';
                            if ( $raw !== '' && isset( $result[ $pid ] ) && $result[ $pid ]['norm_val'] === '' ) {
                                $result[ $pid ]['raw_val']  = $raw;
                                $result[ $pid ]['norm_val'] = $this->normalize_field_val( $raw );
                            }
                        }
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Builds the deterministic source-language lookup index and uniqueness report.
     *
     * Matching tiers:
     *   1. Unique (match_field + post_title) pair
     *   2. Unique match_field alone (handles translated post_titles safely when match_field is unique per original)
     *   3. Unique post_title alone (ONLY if $allow_title_fallback is true, title is unique across originals,
     *      and target does not carry a conflicting non-empty match_field value)
     */
    private function build_source_index( array $src_posts, $post_type, $match_field, $allow_title_fallback = true ) {
        $src_ids = [];
        foreach ( $src_posts as $p ) {
            $src_ids[] = (int) $p->ID;
        }

        $details = $this->bulk_load_post_details( $src_ids, $post_type, $match_field );

        $field_title_counts = [];
        $field_counts       = [];
        $title_counts       = [];
        $originals_by_trid  = [];

        foreach ( $src_posts as $p ) {
            $pid   = (int) $p->ID;
            $title = $this->normalize_title( $p->post_title );
            $fval  = $details[ $pid ]['norm_val'] ?? '';

            if ( $fval !== '' && $title !== '' ) {
                $ft_key                        = $fval . '|' . $title;
                $field_title_counts[ $ft_key ] = ( $field_title_counts[ $ft_key ] ?? 0 ) + 1;
            }
            if ( $fval !== '' ) {
                $field_counts[ $fval ] = ( $field_counts[ $fval ] ?? 0 ) + 1;
            }
            if ( $title !== '' ) {
                $title_counts[ $title ] = ( $title_counts[ $title ] ?? 0 ) + 1;
            }
        }

        $by_field_title = [];
        $by_unique_field = [];
        $by_unique_title = [];
        $empty_field_cnt = 0;

        foreach ( $src_posts as $p ) {
            $pid   = (int) $p->ID;
            $trid  = (int) $p->trid;
            $title = $this->normalize_title( $p->post_title );
            $fval  = $details[ $pid ]['norm_val'] ?? '';
            $raw   = $details[ $pid ]['raw_val'] ?? '';
            $loc   = $details[ $pid ]['location'] ?? '';

            if ( $match_field !== '' && $fval === '' ) {
                $empty_field_cnt++;
            }

            $entry = [
                'id'       => $pid,
                'title'    => (string) $p->post_title,
                'trid'     => $trid,
                'lang'     => (string) $p->language_code,
                'raw_val'  => $raw,
                'norm_val' => $fval,
                'location' => $loc,
                'edit_url' => get_edit_post_link( $pid, 'raw' ) ?: admin_url( 'post.php?post=' . $pid . '&action=edit' ),
            ];

            $originals_by_trid[ $trid ] = $entry;

            if ( $fval !== '' && $title !== '' && ( $field_title_counts[ $fval . '|' . $title ] ?? 0 ) === 1 ) {
                $by_field_title[ $fval . '|' . $title ] = $entry;
            }
            if ( $fval !== '' && ( $field_counts[ $fval ] ?? 0 ) === 1 ) {
                $by_unique_field[ $fval ] = $entry;
            }
            if ( $title !== '' && ( $title_counts[ $title ] ?? 0 ) === 1 ) {
                $by_unique_title[ $title ] = $entry;
            }
        }

        $dup_field_originals = 0;
        foreach ( $field_counts as $cnt ) {
            if ( $cnt > 1 ) {
                $dup_field_originals += $cnt;
            }
        }

        $dup_title_originals = 0;
        foreach ( $title_counts as $cnt ) {
            if ( $cnt > 1 ) {
                $dup_title_originals += $cnt;
            }
        }

        return [
            'by_field_title'       => $by_field_title,
            'by_unique_field'      => $by_unique_field,
            'by_unique_title'      => $by_unique_title,
            'originals_by_trid'    => $originals_by_trid,
            'field_counts'         => $field_counts,
            'title_counts'         => $title_counts,
            'allow_title_fallback' => (bool) $allow_title_fallback,
            'match_field'          => $match_field,
            'stats'                => [
                'source_total'         => count( $src_posts ),
                'distinct_field_vals'  => count( $field_counts ),
                'dup_field_originals'  => $dup_field_originals,
                'empty_field_originals'=> $empty_field_cnt,
                'dup_title_originals'  => $dup_title_originals,
            ],
        ];
    }

    /**
     * Resolves a single target/misplaced post against the source index and explains why if unmatched.
     */
    private function match_candidate_to_source( $post, array $cand_detail, array $index ) {
        $title       = $this->normalize_title( $post->post_title );
        $fval        = $cand_detail['norm_val'] ?? '';
        $raw_val     = $cand_detail['raw_val'] ?? '';
        $match_field = $index['match_field'];

        // Title-Only mode explicitly chosen by admin.
        if ( $match_field === '' ) {
            if ( $title !== '' && isset( $index['by_unique_title'][ $title ] ) ) {
                return [ 'match' => $index['by_unique_title'][ $title ], 'tier' => 'unique_title', 'reason' => '' ];
            }
            if ( $title !== '' && ( $index['title_counts'][ $title ] ?? 0 ) > 1 ) {
                return [
                    'match'  => null,
                    'tier'   => '',
                    'reason' => sprintf( 'Ambiguous title (%d default-language originals share this exact name; pick a unique Match Field)', $index['title_counts'][ $title ] ),
                ];
            }
            return [ 'match' => null, 'tier' => '', 'reason' => 'No default-language original shares this exact title' ];
        }

        // Tier 1: Exact match_field + exact post_title (unique pair).
        if ( $fval !== '' && $title !== '' && isset( $index['by_field_title'][ $fval . '|' . $title ] ) ) {
            return [ 'match' => $index['by_field_title'][ $fval . '|' . $title ], 'tier' => 'field_and_title', 'reason' => '' ];
        }

        // Tier 2: Unique match_field value alone (works even when post_title is localized).
        if ( $fval !== '' && isset( $index['by_unique_field'][ $fval ] ) ) {
            return [ 'match' => $index['by_unique_field'][ $fval ], 'tier' => 'unique_field', 'reason' => '' ];
        }

        // If fval exists on multiple originals AND title didn't disambiguate it, stop safely rather than guessing!
        if ( $fval !== '' && ( $index['field_counts'][ $fval ] ?? 0 ) > 1 ) {
            return [
                'match'  => null,
                'tier'   => '',
                'reason' => sprintf(
                    'Ambiguous %s "%s" (shared by %d originals and title differs; choose a 100%%-unique ID field)',
                    $match_field,
                    $raw_val,
                    $index['field_counts'][ $fval ]
                ),
            ];
        }

        // Tier 3: Optional Safe Title-Only Fallback.
        if ( $index['allow_title_fallback'] && $title !== '' ) {
            if ( isset( $index['by_unique_title'][ $title ] ) ) {
                $candidate_orig = $index['by_unique_title'][ $title ];
                // Guardrail: never title-fallback if both sides have non-empty, differing match_field values!
                if ( $fval !== '' && $candidate_orig['norm_val'] !== '' && $fval !== $candidate_orig['norm_val'] ) {
                    return [
                        'match'  => null,
                        'tier'   => '',
                        'reason' => sprintf(
                            'No original has %s "%s" (blocked title fallback onto original #%d which carries "%s")',
                            $match_field,
                            $raw_val,
                            $candidate_orig['id'],
                            $candidate_orig['raw_val']
                        ),
                    ];
                }
                return [ 'match' => $candidate_orig, 'tier' => 'safe_title_fallback', 'reason' => '' ];
            }

            if ( ( $index['title_counts'][ $title ] ?? 0 ) > 1 ) {
                return [
                    'match'  => null,
                    'tier'   => '',
                    'reason' => sprintf(
                        '%s%s; title fallback disabled because %d originals share this title',
                        $fval === '' ? 'Blank ' . $match_field : 'No original has ' . $match_field . ' "' . $raw_val . '"',
                        '',
                        $index['title_counts'][ $title ]
                    ),
                ];
            }
        }

        if ( $fval !== '' ) {
            return [
                'match'  => null,
                'tier'   => '',
                'reason' => sprintf( 'No default-language original found with %s "%s"', $match_field, $raw_val ),
            ];
        }

        return [
            'match'  => null,
            'tier'   => '',
            'reason' => sprintf( 'Blank %s on this listing%s', $match_field, $index['allow_title_fallback'] ? ' and no unique title match' : ' (Title Fallback is turned off)' ),
        ];
    }

    /**
     * Loads all target-language TRID owners so TRID collisions can be caught before calling WPML.
     *
     * @param string $post_type   Post type slug.
     * @param string $target_lang Target language code.
     * @param string $match_field Match field slug.
     * @return array<int, array> Map of trid => claiming post details.
     */
    private function get_occupied_target_trids( $post_type, $target_lang, $match_field ) {
        global $wpdb;

        $element_type = 'post_' . $post_type;
        $rows         = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.ID, p.post_title, t.trid, t.source_language_code
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->prefix}icl_translations t
                 ON p.ID = t.element_id AND t.element_type = %s
             WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s",
            $element_type,
            $post_type,
            $target_lang
        ) );

        if ( empty( $rows ) ) {
            return [];
        }

        $ids = [];
        foreach ( $rows as $r ) {
            $ids[] = (int) $r->ID;
        }
        $details = $this->bulk_load_post_details( $ids, $post_type, $match_field );

        $occupied = [];
        foreach ( $rows as $r ) {
            $pid               = (int) $r->ID;
            $trid              = (int) $r->trid;
            $occupied[ $trid ] = [
                'id'          => $pid,
                'title'       => (string) $r->post_title,
                'trid'        => $trid,
                'source_lang' => (string) $r->source_language_code,
                'raw_val'     => $details[ $pid ]['raw_val'] ?? '',
                'norm_val'    => $details[ $pid ]['norm_val'] ?? '',
                'location'    => $details[ $pid ]['location'] ?? '',
                'edit_url'    => get_edit_post_link( $pid, 'raw' ) ?: admin_url( 'post.php?post=' . $pid . '&action=edit' ),
            ];
        }

        return $occupied;
    }

    /**
     * Runs a read-only Dry Run or single cursor-paginated batch step for Standard Linker or Rescue mode.
     *
     * @param array $args Parameters: mode ('link'|'rescue'), target_lang, post_type, match_field,
     *                    allow_title_fallback, rescue_phrase, dry_run, cursor_id, batch_size.
     * @return array
     */
    public function process_run( array $args ) {
        global $wpdb;
        @set_time_limit( 300 );

        $mode                 = ( isset( $args['mode'] ) && $args['mode'] === 'rescue' ) ? 'rescue' : 'link';
        $source_lang          = $this->get_default_language();
        $target_lang          = sanitize_text_field( (string) ( $args['target_lang'] ?? '' ) );
        $post_type            = sanitize_key( (string) ( $args['post_type'] ?? 'gd_place' ) );
        $match_field          = trim( sanitize_text_field( (string) ( $args['match_field'] ?? '' ) ) );
        if ( $match_field === '__title_only__' ) {
            $match_field = '';
        }
        $allow_title_fallback = ! empty( $args['allow_title_fallback'] );
        $rescue_phrase        = trim( (string) ( $args['rescue_phrase'] ?? '' ) );
        $dry_run              = ! isset( $args['dry_run'] ) || (bool) $args['dry_run'];
        $cursor_id            = isset( $args['cursor_id'] ) ? max( 0, (int) $args['cursor_id'] ) : 0;
        $batch_size           = isset( $args['batch_size'] ) ? max( 10, min( 250, (int) $args['batch_size'] ) ) : 100;
        $element_type         = 'post_' . $post_type;

        if ( $mode === 'rescue' ) {
            $like      = '%' . $wpdb->esc_like( $rescue_phrase ) . '%';
            $src_posts = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID, p.post_title, t.trid, t.language_code
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->prefix}icl_translations t
                     ON p.ID = t.element_id AND t.element_type = %s
                 WHERE p.post_type = %s
                   AND p.post_status = 'publish'
                   AND t.language_code = %s
                   AND p.post_content NOT LIKE %s
                 ORDER BY p.ID ASC",
                $element_type,
                $post_type,
                $source_lang,
                $like
            ) );

            $total_candidates = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->prefix}icl_translations t
                     ON p.ID = t.element_id AND t.element_type = %s
                 WHERE p.post_type = %s
                   AND p.post_status = 'publish'
                   AND t.language_code = %s
                   AND p.post_content LIKE %s",
                $element_type,
                $post_type,
                $source_lang,
                $like
            ) );

            if ( $dry_run ) {
                $candidates = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID, p.post_title, t.trid
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->prefix}icl_translations t
                         ON p.ID = t.element_id AND t.element_type = %s
                     WHERE p.post_type = %s
                       AND p.post_status = 'publish'
                       AND t.language_code = %s
                       AND p.post_content LIKE %s
                     ORDER BY p.ID ASC",
                    $element_type,
                    $post_type,
                    $source_lang,
                    $like
                ) );
            } else {
                $candidates = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID, p.post_title, t.trid
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->prefix}icl_translations t
                         ON p.ID = t.element_id AND t.element_type = %s
                     WHERE p.post_type = %s
                       AND p.post_status = 'publish'
                       AND t.language_code = %s
                       AND p.post_content LIKE %s
                       AND p.ID > %d
                     ORDER BY p.ID ASC
                     LIMIT %d",
                    $element_type,
                    $post_type,
                    $source_lang,
                    $like,
                    $cursor_id,
                    $batch_size
                ) );
            }
        } else {
            $src_posts = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID, p.post_title, t.trid, t.language_code
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->prefix}icl_translations t
                     ON p.ID = t.element_id AND t.element_type = %s
                 WHERE p.post_type = %s
                   AND p.post_status = 'publish'
                   AND t.language_code = %s
                 ORDER BY p.ID ASC",
                $element_type,
                $post_type,
                $source_lang
            ) );

            $total_candidates = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->prefix}icl_translations t
                     ON p.ID = t.element_id AND t.element_type = %s
                 WHERE p.post_type = %s
                   AND p.post_status = 'publish'
                   AND t.language_code = %s",
                $element_type,
                $post_type,
                $target_lang
            ) );

            if ( $dry_run ) {
                $candidates = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID, p.post_title, t.trid
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->prefix}icl_translations t
                         ON p.ID = t.element_id AND t.element_type = %s
                     WHERE p.post_type = %s
                       AND p.post_status = 'publish'
                       AND t.language_code = %s
                     ORDER BY p.ID ASC",
                    $element_type,
                    $post_type,
                    $target_lang
                ) );
            } else {
                $candidates = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID, p.post_title, t.trid
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->prefix}icl_translations t
                         ON p.ID = t.element_id AND t.element_type = %s
                     WHERE p.post_type = %s
                       AND p.post_status = 'publish'
                       AND t.language_code = %s
                       AND p.ID > %d
                     ORDER BY p.ID ASC
                     LIMIT %d",
                    $element_type,
                    $post_type,
                    $target_lang,
                    $cursor_id,
                    $batch_size
                ) );
            }
        }

        $src_posts  = is_array( $src_posts ) ? $src_posts : [];
        $candidates = is_array( $candidates ) ? $candidates : [];

        $index    = $this->build_source_index( $src_posts, $post_type, $match_field, $allow_title_fallback );
        $occupied = $this->get_occupied_target_trids( $post_type, $target_lang, $match_field );

        $cand_ids = [];
        foreach ( $candidates as $c ) {
            $cand_ids[] = (int) $c->ID;
        }
        $cand_details = $this->bulk_load_post_details( $cand_ids, $post_type, $match_field );

        $already_linked = 0;
        $to_link        = 0;
        $linked         = 0;
        $fallback_used  = 0;
        $collisions     = [];
        $unmatched      = [];
        $next_cursor    = $cursor_id;

        foreach ( $candidates as $p ) {
            $pid         = (int) $p->ID;
            $next_cursor = $pid;
            $cdet        = $cand_details[ $pid ] ?? [ 'raw_val' => '', 'norm_val' => '', 'location' => '' ];
            $res         = $this->match_candidate_to_source( $p, $cdet, $index );

            if ( ! empty( $res['match'] ) ) {
                $orig = $res['match'];
                $trid = (int) $orig['trid'];

                if ( $mode === 'link' && (int) $p->trid === $trid ) {
                    $already_linked++;
                    continue;
                }

                // Check if another target-language post already claims this TRID!
                if ( isset( $occupied[ $trid ] ) && (int) $occupied[ $trid ]['id'] !== $pid ) {
                    $claimant     = $occupied[ $trid ];
                    $collisions[] = [
                        'trid'      => $trid,
                        'candidate' => [
                            'id'       => $pid,
                            'title'    => (string) $p->post_title,
                            'raw_val'  => $cdet['raw_val'],
                            'location' => $cdet['location'],
                            'edit_url' => get_edit_post_link( $pid, 'raw' ) ?: admin_url( 'post.php?post=' . $pid . '&action=edit' ),
                        ],
                        'original'  => $orig,
                        'claimant'  => $claimant,
                    ];
                    continue;
                }

                if ( $res['tier'] === 'safe_title_fallback' ) {
                    $fallback_used++;
                }

                $to_link++;
                if ( ! $dry_run ) {
                    do_action( 'wpml_set_element_language_details', [
                        'element_id'           => $pid,
                        'element_type'         => $element_type,
                        'trid'                 => $trid,
                        'language_code'        => $target_lang,
                        'source_language_code' => $orig['lang'],
                    ] );
                    // Mark TRID as occupied within this batch so two candidates in the same batch cannot collide!
                    $occupied[ $trid ] = [
                        'id'          => $pid,
                        'title'       => (string) $p->post_title,
                        'trid'        => $trid,
                        'source_lang' => $orig['lang'],
                        'raw_val'     => $cdet['raw_val'],
                        'norm_val'    => $cdet['norm_val'],
                        'location'    => $cdet['location'],
                        'edit_url'    => get_edit_post_link( $pid, 'raw' ) ?: admin_url( 'post.php?post=' . $pid . '&action=edit' ),
                    ];
                    $linked++;
                } else {
                    // Also guard against intra-batch duplicate candidates in Dry-Run preview!
                    $occupied[ $trid ] = [
                        'id'          => $pid,
                        'title'       => (string) $p->post_title,
                        'trid'        => $trid,
                        'source_lang' => $orig['lang'],
                        'raw_val'     => $cdet['raw_val'],
                        'norm_val'    => $cdet['norm_val'],
                        'location'    => $cdet['location'],
                        'edit_url'    => get_edit_post_link( $pid, 'raw' ) ?: admin_url( 'post.php?post=' . $pid . '&action=edit' ),
                    ];
                }
            } else {
                $unmatched[] = [
                    'id'       => $pid,
                    'title'    => (string) $p->post_title,
                    'raw_val'  => $cdet['raw_val'],
                    'location' => $cdet['location'],
                    'reason'   => $res['reason'],
                    'edit_url' => get_edit_post_link( $pid, 'raw' ) ?: admin_url( 'post.php?post=' . $pid . '&action=edit' ),
                ];
            }
        }

        $done = $dry_run ? true : ( count( $candidates ) < $batch_size );

        $is_balanced = (
            $mode === 'link'
            && count( $src_posts ) > 0
            && count( $src_posts ) === $total_candidates
            && $already_linked === count( $src_posts )
            && $to_link === 0
            && empty( $collisions )
            && empty( $unmatched )
        );

        return [
            'mode'                 => $mode,
            'dry_run'              => $dry_run,
            'done'                 => $done,
            'next_cursor'          => $next_cursor,
            'examined_in_step'     => count( $candidates ),
            'source_lang'          => $source_lang,
            'target_lang'          => $target_lang,
            'post_type'            => $post_type,
            'match_field'          => $match_field === '' ? '__title_only__' : $match_field,
            'allow_title_fallback' => $allow_title_fallback,
            'source_total'         => count( $src_posts ),
            'target_total'         => $total_candidates,
            'already_linked'       => $already_linked,
            'to_link'              => $to_link,
            'linked'               => $linked,
            'fallback_used'        => $fallback_used,
            'collisions_count'     => count( $collisions ),
            'collisions'           => array_slice( $collisions, 0, 100 ),
            'unmatched_count'      => count( $unmatched ),
            'unmatched'            => array_slice( $unmatched, 0, 200 ),
            'field_stats'          => $index['stats'],
            'is_balanced'          => $is_balanced,
        ];
    }

    /**
     * Read-Only Link Integrity Audit: inspects every already-linked pair between default language
     * and target language and flags pairs whose Primary Match Field values disagree.
     *
     * @param string $target_lang Target language code.
     * @param string $post_type   Post type slug.
     * @param string $match_field Match field slug (or '__title_only__').
     * @return array
     */
    public function run_audit( $target_lang, $post_type = 'gd_place', $match_field = 'certificate_number' ) {
        global $wpdb;
        @set_time_limit( 300 );

        $source_lang  = $this->get_default_language();
        $target_lang  = sanitize_text_field( (string) $target_lang );
        $post_type    = sanitize_key( (string) $post_type );
        $match_field  = trim( sanitize_text_field( (string) $match_field ) );
        if ( $match_field === '__title_only__' ) {
            $match_field = '';
        }
        $element_type = 'post_' . $post_type;

        $pairs = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                 src_p.ID AS src_id,
                 src_p.post_title AS src_title,
                 tgt_p.ID AS tgt_id,
                 tgt_p.post_title AS tgt_title,
                 t_src.trid AS trid
             FROM {$wpdb->prefix}icl_translations t_src
             INNER JOIN {$wpdb->posts} src_p
                 ON src_p.ID = t_src.element_id
                AND src_p.post_type = %s
                AND src_p.post_status = 'publish'
             INNER JOIN {$wpdb->prefix}icl_translations t_tgt
                 ON t_tgt.trid = t_src.trid
                AND t_tgt.element_type = %s
                AND t_tgt.language_code = %s
             INNER JOIN {$wpdb->posts} tgt_p
                 ON tgt_p.ID = t_tgt.element_id
                AND tgt_p.post_type = %s
                AND tgt_p.post_status = 'publish'
             WHERE t_src.element_type = %s
               AND t_src.language_code = %s
             ORDER BY src_p.ID ASC",
            $post_type,
            $element_type,
            $target_lang,
            $post_type,
            $element_type,
            $source_lang
        ) );

        $pairs     = is_array( $pairs ) ? $pairs : [];
        $all_ids   = [];
        foreach ( $pairs as $pr ) {
            $all_ids[] = (int) $pr->src_id;
            $all_ids[] = (int) $pr->tgt_id;
        }

        $details    = $this->bulk_load_post_details( $all_ids, $post_type, $match_field );
        $verified   = 0;
        $both_blank = 0;
        $mismatches = [];

        foreach ( $pairs as $pr ) {
            $sid  = (int) $pr->src_id;
            $tid  = (int) $pr->tgt_id;
            $sdet = $details[ $sid ] ?? [ 'raw_val' => '', 'norm_val' => '', 'location' => '' ];
            $tdet = $details[ $tid ] ?? [ 'raw_val' => '', 'norm_val' => '', 'location' => '' ];

            if ( $match_field === '' ) {
                $same = ( $this->normalize_title( $pr->src_title ) === $this->normalize_title( $pr->tgt_title ) );
            } else {
                if ( $sdet['norm_val'] === '' && $tdet['norm_val'] === '' ) {
                    $both_blank++;
                    $same = true;
                } else {
                    $same = ( $sdet['norm_val'] === $tdet['norm_val'] );
                }
            }

            if ( $same ) {
                $verified++;
            } else {
                $mismatches[] = [
                    'trid'     => (int) $pr->trid,
                    'original' => [
                        'id'       => $sid,
                        'title'    => (string) $pr->src_title,
                        'raw_val'  => $sdet['raw_val'],
                        'location' => $sdet['location'],
                        'edit_url' => get_edit_post_link( $sid, 'raw' ) ?: admin_url( 'post.php?post=' . $sid . '&action=edit' ),
                    ],
                    'translation' => [
                        'id'       => $tid,
                        'title'    => (string) $pr->tgt_title,
                        'raw_val'  => $tdet['raw_val'],
                        'location' => $tdet['location'],
                        'edit_url' => get_edit_post_link( $tid, 'raw' ) ?: admin_url( 'post.php?post=' . $tid . '&action=edit' ),
                    ],
                ];
            }
        }

        return [
            'mode'             => 'audit',
            'dry_run'          => true,
            'source_lang'      => $source_lang,
            'target_lang'      => $target_lang,
            'post_type'        => $post_type,
            'match_field'      => $match_field === '' ? '__title_only__' : $match_field,
            'pairs_audited'    => count( $pairs ),
            'verified_clean'   => $verified,
            'both_blank'       => $both_blank,
            'mismatches_count' => count( $mismatches ),
            'mismatches'       => array_slice( $mismatches, 0, 200 ),
        ];
    }

    /**
     * Safely disconnects a secondary-language post from its current WPML TRID while keeping it
     * published in its secondary language with a fresh standalone TRID (never unlinks default-language originals).
     *
     * @param int    $post_id   Post ID to unlink.
     * @param string $post_type Expected GeoDirectory post type.
     * @return array{success: bool, message: string}
     */
    public function unlink_translation( $post_id, $post_type = 'gd_place' ) {
        global $wpdb;

        $post_id      = (int) $post_id;
        $post_type    = sanitize_key( $post_type );
        $default_lang = $this->get_default_language();
        $element_type = 'post_' . $post_type;
        $icl_table    = $wpdb->prefix . 'icl_translations';

        if ( $post_id <= 0 ) {
            return [ 'success' => false, 'message' => 'Invalid post ID.' ];
        }

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT translation_id, trid, language_code, source_language_code
             FROM `{$icl_table}`
             WHERE element_id = %d AND element_type = %s",
            $post_id,
            $element_type
        ) );

        if ( ! $row ) {
            return [ 'success' => false, 'message' => sprintf( 'Post #%d does not have a WPML translation record.', $post_id ) ];
        }

        if ( (string) $row->language_code === $default_lang ) {
            return [ 'success' => false, 'message' => sprintf( 'Safety stop: Post #%d is in your default language (%s) and cannot be unlinked as a translation.', $post_id, $default_lang ) ];
        }

        $old_trid  = (int) $row->trid;
        $keep_lang = (string) $row->language_code;

        do_action( 'wpml_set_element_language_details', [
            'element_id'           => $post_id,
            'element_type'         => $element_type,
            'trid'                 => false,
            'language_code'        => $keep_lang,
            'source_language_code' => null,
        ] );

        // Verify TRID actually rotated to a standalone TRID (defensive fallback across WPML 4.x/5.x).
        $updated = $wpdb->get_row( $wpdb->prepare(
            "SELECT trid, source_language_code FROM `{$icl_table}` WHERE element_id = %d AND element_type = %s",
            $post_id,
            $element_type
        ) );

        if ( ! $updated || (int) $updated->trid === $old_trid || $updated->source_language_code !== null ) {
            $new_trid = (int) $wpdb->get_var( "SELECT MAX(trid) FROM `{$icl_table}`" ) + 1;
            $wpdb->update(
                $icl_table,
                [
                    'trid'                 => $new_trid,
                    'language_code'        => $keep_lang,
                    'source_language_code' => null,
                ],
                [
                    'element_id'   => $post_id,
                    'element_type' => $element_type,
                ],
                [ '%d', '%s', '%s' ],
                [ '%d', '%s' ]
            );
            do_action( 'wpml_cache_clear' );
        }

        return [
            'success' => true,
            'message' => sprintf( 'Post #%d is now unlinked and preserved as a standalone %s listing.', $post_id, strtoupper( $keep_lang ) ),
        ];
    }
}
