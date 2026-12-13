<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VeriGrid_WPML_Linker {

    public function get_wpml_languages() {
        $langs = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
        return is_array( $langs ) ? $langs : [];
    }

    public function get_default_language() {
        $default = apply_filters( 'wpml_default_language', null );
        return $default ? (string) $default : 'en';
    }

    /**
     * Preflight check: compare total published posts vs. posts with WPML icl_translations records.
     */
    public function get_orphan_status( $post_type ) {
        global $wpdb;
        $element_type = 'post_' . $post_type;

        $total_published = (int) $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(ID)
            FROM {$wpdb->posts}
            WHERE post_type = %s AND post_status = 'publish'
        ", $post_type ) );

        $wpml_assigned = (int) $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(DISTINCT p.ID)
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish'
        ", $element_type, $post_type ) );

        return [
            'post_type'       => $post_type,
            'total_published' => $total_published,
            'wpml_assigned'   => $wpml_assigned,
            'missing_records' => max( 0, $total_published - $wpml_assigned ),
        ];
    }

    private function get_field_value( $post_id, $meta_key ) {
        if ( ! $meta_key ) {
            return '';
        }
        if ( function_exists( 'geodir_get_post_meta' ) ) {
            $val = geodir_get_post_meta( $post_id, $meta_key, true );
            if ( $val !== '' && $val !== null && $val !== false ) {
                return trim( (string) $val );
            }
        }
        return trim( (string) get_post_meta( $post_id, $meta_key, true ) );
    }

    private function get_match_meta( $post_id, $meta_key ) {
        return strtolower( $this->get_field_value( $post_id, $meta_key ) );
    }

    private function normalize_title( $title ) {
        return strtolower( trim( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) ) );
    }

    private function get_post_summary( $post_id, $post_title, $meta_key ) {
        $street = $this->get_field_value( $post_id, 'street' );
        $city   = $this->get_field_value( $post_id, 'city' );
        $region = $this->get_field_value( $post_id, 'region' );
        $zip    = $this->get_field_value( $post_id, 'zip' );

        $loc_parts = array_filter( [ $street, $city, $region, $zip ], function( $v ) {
            return $v !== '';
        } );

        return [
            'id'         => (int) $post_id,
            'title'      => (string) $post_title,
            'meta_value' => $meta_key ? $this->get_field_value( $post_id, $meta_key ) : '',
            'location'   => implode( ', ', $loc_parts ),
            'edit_url'   => admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ),
        ];
    }

    /**
     * Build a collision-safe source index with uniqueness diagnostics.
     *
     * Matching priority:
     *  1. Unique (meta_value | normalized_title)
     *  2. Unique meta_value alone (when meta_key is provided and unique across originals)
     *  3. Unique normalized_title alone (ONLY if that title is unique across all originals —
     *     multi-branch chains sharing a title will NOT blindly fall back to the first branch).
     */
    private function build_source_index( $src_posts, $meta_key ) {
        $meta_title_counts = [];
        $meta_counts       = [];
        $title_counts      = [];
        $prepared          = [];
        $meta_blank        = 0;

        foreach ( $src_posts as $p ) {
            $title = $this->normalize_title( $p->post_title );
            $meta  = $this->get_match_meta( $p->ID, $meta_key );
            $info  = [
                'id'         => (int) $p->ID,
                'post_title' => (string) $p->post_title,
                'trid'       => (int) $p->trid,
                'lang'       => (string) $p->language_code,
                'meta'       => $meta,
                'title'      => $title,
            ];
            $prepared[] = $info;

            if ( $meta_key ) {
                if ( $meta === '' ) {
                    $meta_blank++;
                } else {
                    $meta_counts[ $meta ] = ( $meta_counts[ $meta ] ?? 0 ) + 1;
                    if ( $title !== '' ) {
                        $k = $meta . '|' . $title;
                        $meta_title_counts[ $k ] = ( $meta_title_counts[ $k ] ?? 0 ) + 1;
                    }
                }
            }
            if ( $title !== '' ) {
                $title_counts[ $title ] = ( $title_counts[ $title ] ?? 0 ) + 1;
            }
        }

        $by_meta_title = [];
        $by_meta_only  = [];
        $by_title_uniq = [];

        foreach ( $prepared as $info ) {
            $meta  = $info['meta'];
            $title = $info['title'];

            if ( $meta !== '' && $title !== '' ) {
                $k = $meta . '|' . $title;
                if ( ( $meta_title_counts[ $k ] ?? 0 ) === 1 ) {
                    $by_meta_title[ $k ] = $info;
                }
            }
            if ( $meta !== '' && ( $meta_counts[ $meta ] ?? 0 ) === 1 ) {
                $by_meta_only[ $meta ] = $info;
            }
            if ( $title !== '' && ( $title_counts[ $title ] ?? 0 ) === 1 ) {
                $by_title_uniq[ $title ] = $info;
            }
        }

        $meta_duplicate_rows = 0;
        foreach ( $meta_counts as $cnt ) {
            if ( $cnt > 1 ) {
                $meta_duplicate_rows += $cnt;
            }
        }

        $title_duplicate_rows = 0;
        foreach ( $title_counts as $cnt ) {
            if ( $cnt > 1 ) {
                $title_duplicate_rows += $cnt;
            }
        }

        return [
            'by_meta_title' => $by_meta_title,
            'by_meta_only'  => $by_meta_only,
            'by_title_uniq' => $by_title_uniq,
            'title_counts'  => $title_counts,
            'meta_counts'   => $meta_counts,
            'uniqueness'    => [
                'meta_key'             => $meta_key,
                'meta_duplicate_rows'  => $meta_duplicate_rows,
                'meta_blank_rows'      => $meta_blank,
                'title_duplicate_rows' => $title_duplicate_rows,
            ],
        ];
    }

    private function find_match( $post_id, $post_title, $meta_key, $index ) {
        $title = $this->normalize_title( $post_title );
        $meta  = $this->get_match_meta( $post_id, $meta_key );

        if ( $meta !== '' && $title !== '' && isset( $index['by_meta_title'][ $meta . '|' . $title ] ) ) {
            return [ 'match' => $index['by_meta_title'][ $meta . '|' . $title ], 'reason' => '' ];
        }
        if ( $meta !== '' && isset( $index['by_meta_only'][ $meta ] ) ) {
            return [ 'match' => $index['by_meta_only'][ $meta ], 'reason' => '' ];
        }
        if ( $title !== '' && isset( $index['by_title_uniq'][ $title ] ) ) {
            return [ 'match' => $index['by_title_uniq'][ $title ], 'reason' => '' ];
        }

        // Provide a clear diagnostic reason for why this listing could not be safely matched.
        if ( $meta_key && $meta !== '' && ( $index['meta_counts'][ $meta ] ?? 0 ) > 1 ) {
            $reason = "Ambiguous {$meta_key} ('{$meta}') shared by multiple originals";
        } elseif ( $title !== '' && ( $index['title_counts'][ $title ] ?? 0 ) > 1 ) {
            $reason = 'Duplicate title across multiple originals (title fallback disabled for safety)';
        } else {
            $reason = 'No matching original found';
        }

        return [ 'match' => null, 'reason' => $reason ];
    }

    /**
     * Map of occupied target-language TRIDs => claiming post object.
     */
    private function get_occupied_target_trids( $post_type, $target_lang ) {
        global $wpdb;
        $element_type = 'post_' . $post_type;

        $rows = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s
        ", $element_type, $post_type, $target_lang ) );

        $occupied = [];
        foreach ( $rows as $r ) {
            $trid = (int) $r->trid;
            if ( $trid > 0 && ! isset( $occupied[ $trid ] ) ) {
                $occupied[ $trid ] = $r;
            }
        }
        return $occupied;
    }

    /**
     * Detach a single target-language post from its current WPML TRID so it becomes a standalone
     * post in the same language (equivalent to setting "This is a translation of: —None—").
     */
    public function unlink_post( $post_id, $post_type, $target_lang ) {
        global $wpdb;
        $post_id      = (int) $post_id;
        $element_type = 'post_' . $post_type;

        $old_trid = (int) $wpdb->get_var( $wpdb->prepare( "
            SELECT trid
            FROM {$wpdb->prefix}icl_translations
            WHERE element_id = %d AND element_type = %s
            LIMIT 1
        ", $post_id, $element_type ) );

        if ( ! $old_trid ) {
            return [ 'success' => false, 'message' => 'WPML translation record not found for post #' . $post_id . '.' ];
        }

        do_action( 'wpml_set_element_language_details', [
            'element_id'           => $post_id,
            'element_type'         => $element_type,
            'trid'                 => false,
            'language_code'        => $target_lang,
            'source_language_code' => null,
        ] );

        $new_trid = (int) $wpdb->get_var( $wpdb->prepare( "
            SELECT trid
            FROM {$wpdb->prefix}icl_translations
            WHERE element_id = %d AND element_type = %s
            LIMIT 1
        ", $post_id, $element_type ) );

        if ( ! $new_trid || $new_trid === $old_trid ) {
            return [ 'success' => false, 'message' => 'WPML did not assign a new standalone TRID for post #' . $post_id . '.' ];
        }

        return [
            'success'  => true,
            'post_id'  => $post_id,
            'old_trid' => $old_trid,
            'new_trid' => $new_trid,
        ];
    }

    public function preview_linker( $target_lang, $post_type, $meta_key ) {
        global $wpdb;
        @set_time_limit( 300 );

        $source_lang  = $this->get_default_language();
        $element_type = 'post_' . $post_type;

        $src_posts = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid, t.language_code
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s
        ", $element_type, $post_type, $source_lang ) );

        $index    = $this->build_source_index( $src_posts, $meta_key );
        $occupied = $this->get_occupied_target_trids( $post_type, $target_lang );

        $tgt_posts = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s
        ", $element_type, $post_type, $target_lang ) );

        $already_linked = 0;
        $to_link        = 0;
        $collisions     = [];
        $unmatched      = [];
        $planned_trids  = [];

        foreach ( $tgt_posts as $p ) {
            $res   = $this->find_match( $p->ID, $p->post_title, $meta_key, $index );
            $match = $res['match'];

            if ( $match && $match['trid'] ) {
                $target_trid = (int) $match['trid'];
                if ( (int) $p->trid === $target_trid ) {
                    $already_linked++;
                } elseif ( isset( $occupied[ $target_trid ] ) && (int) $occupied[ $target_trid ]->ID !== (int) $p->ID ) {
                    $claimant = $occupied[ $target_trid ];
                    $collisions[] = [
                        'trid'      => $target_trid,
                        'candidate' => $this->get_post_summary( $p->ID, $p->post_title, $meta_key ),
                        'claimant'  => $this->get_post_summary( $claimant->ID, $claimant->post_title, $meta_key ),
                        'original'  => $this->get_post_summary( $match['id'], $match['post_title'], $meta_key ),
                        'in_batch'  => false,
                    ];
                } elseif ( isset( $planned_trids[ $target_trid ] ) ) {
                    $claimant = $planned_trids[ $target_trid ];
                    $collisions[] = [
                        'trid'      => $target_trid,
                        'candidate' => $this->get_post_summary( $p->ID, $p->post_title, $meta_key ),
                        'claimant'  => $this->get_post_summary( $claimant->ID, $claimant->post_title, $meta_key ),
                        'original'  => $this->get_post_summary( $match['id'], $match['post_title'], $meta_key ),
                        'in_batch'  => true,
                    ];
                } else {
                    $to_link++;
                    $planned_trids[ $target_trid ] = $p;
                }
            } else {
                $unmatched[] = '#' . $p->ID . ' — ' . $p->post_title . ' (' . $res['reason'] . ')';
            }
        }

        return [
            'mode'           => 'link',
            'source_lang'    => $source_lang,
            'target_lang'    => $target_lang,
            'post_type'      => $post_type,
            'meta_key'       => $meta_key,
            'source_total'   => count( $src_posts ),
            'target_total'   => count( $tgt_posts ),
            'already_linked' => $already_linked,
            'to_link'        => $to_link,
            'collisions'     => $collisions,
            'unmatched'      => $unmatched,
            'uniqueness'     => $index['uniqueness'],
            'orphan_status'  => $this->get_orphan_status( $post_type ),
        ];
    }

    public function run_linker_batch( $target_lang, $post_type, $meta_key, $offset, $batch_size ) {
        global $wpdb;

        $source_lang  = $this->get_default_language();
        $element_type = 'post_' . $post_type;

        $src_posts = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid, t.language_code
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s
        ", $element_type, $post_type, $source_lang ) );

        $index    = $this->build_source_index( $src_posts, $meta_key );
        $occupied = $this->get_occupied_target_trids( $post_type, $target_lang );

        $total = (int) $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(p.ID)
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s
        ", $element_type, $post_type, $target_lang ) );

        $batch = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish' AND t.language_code = %s
            ORDER BY p.ID ASC
            LIMIT %d OFFSET %d
        ", $element_type, $post_type, $target_lang, $batch_size, $offset ) );

        $linked             = 0;
        $already_linked     = 0;
        $collisions_skipped = 0;
        $unmatched          = 0;

        foreach ( $batch as $p ) {
            $res   = $this->find_match( $p->ID, $p->post_title, $meta_key, $index );
            $match = $res['match'];

            if ( $match && $match['trid'] ) {
                $target_trid = (int) $match['trid'];
                if ( (int) $p->trid === $target_trid ) {
                    $already_linked++;
                    continue;
                }
                if ( isset( $occupied[ $target_trid ] ) && (int) $occupied[ $target_trid ]->ID !== (int) $p->ID ) {
                    $collisions_skipped++;
                    continue;
                }
                do_action( 'wpml_set_element_language_details', [
                    'element_id'           => (int) $p->ID,
                    'element_type'         => $element_type,
                    'trid'                 => $target_trid,
                    'language_code'        => $target_lang,
                    'source_language_code' => $match['lang'],
                ] );
                $occupied[ $target_trid ] = $p;
                $linked++;
            } else {
                $unmatched++;
            }
        }

        $processed = count( $batch );
        return [
            'total'              => $total,
            'processed'          => $processed,
            'linked'             => $linked,
            'already_linked'     => $already_linked,
            'collisions_skipped' => $collisions_skipped,
            'unmatched_count'    => $unmatched,
            'done'               => ( $offset + $processed >= $total || $processed === 0 ),
        ];
    }

    public function preview_rescue( $target_lang, $post_type, $meta_key, $content_phrase ) {
        global $wpdb;
        @set_time_limit( 300 );

        $source_lang  = $this->get_default_language();
        $element_type = 'post_' . $post_type;
        $like         = '%' . $wpdb->esc_like( $content_phrase ) . '%';

        $misplaced = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish'
              AND t.language_code = %s AND p.post_content LIKE %s
        ", $element_type, $post_type, $source_lang, $like ) );

        $originals = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid, t.language_code
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish'
              AND t.language_code = %s AND p.post_content NOT LIKE %s
        ", $element_type, $post_type, $source_lang, $like ) );

        $index         = $this->build_source_index( $originals, $meta_key );
        $occupied      = $this->get_occupied_target_trids( $post_type, $target_lang );
        $planned_trids = [];

        $to_link    = 0;
        $collisions = [];
        $unmatched  = [];

        foreach ( $misplaced as $p ) {
            $res   = $this->find_match( $p->ID, $p->post_title, $meta_key, $index );
            $match = $res['match'];

            if ( $match && $match['trid'] ) {
                $target_trid = (int) $match['trid'];
                if ( isset( $occupied[ $target_trid ] ) ) {
                    $claimant = $occupied[ $target_trid ];
                    $collisions[] = [
                        'trid'      => $target_trid,
                        'candidate' => $this->get_post_summary( $p->ID, $p->post_title, $meta_key ),
                        'claimant'  => $this->get_post_summary( $claimant->ID, $claimant->post_title, $meta_key ),
                        'original'  => $this->get_post_summary( $match['id'], $match['post_title'], $meta_key ),
                        'in_batch'  => false,
                    ];
                } elseif ( isset( $planned_trids[ $target_trid ] ) ) {
                    $claimant = $planned_trids[ $target_trid ];
                    $collisions[] = [
                        'trid'      => $target_trid,
                        'candidate' => $this->get_post_summary( $p->ID, $p->post_title, $meta_key ),
                        'claimant'  => $this->get_post_summary( $claimant->ID, $claimant->post_title, $meta_key ),
                        'original'  => $this->get_post_summary( $match['id'], $match['post_title'], $meta_key ),
                        'in_batch'  => true,
                    ];
                } else {
                    $to_link++;
                    $planned_trids[ $target_trid ] = $p;
                }
            } else {
                $unmatched[] = '#' . $p->ID . ' — ' . $p->post_title . ' (' . $res['reason'] . ')';
            }
        }

        return [
            'mode'           => 'rescue',
            'source_lang'    => $source_lang,
            'target_lang'    => $target_lang,
            'post_type'      => $post_type,
            'meta_key'       => $meta_key,
            'source_total'   => count( $originals ),
            'target_total'   => count( $misplaced ),
            'already_linked' => 0,
            'to_link'        => $to_link,
            'collisions'     => $collisions,
            'unmatched'      => $unmatched,
            'uniqueness'     => $index['uniqueness'],
            'orphan_status'  => $this->get_orphan_status( $post_type ),
        ];
    }

    public function run_rescue_batch( $target_lang, $post_type, $meta_key, $content_phrase, $offset, $batch_size ) {
        global $wpdb;

        $source_lang  = $this->get_default_language();
        $element_type = 'post_' . $post_type;
        $like         = '%' . $wpdb->esc_like( $content_phrase ) . '%';

        $total = (int) $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(p.ID)
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish'
              AND t.language_code = %s AND p.post_content LIKE %s
        ", $element_type, $post_type, $source_lang, $like ) );

        $originals = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title, t.trid, t.language_code
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish'
              AND t.language_code = %s AND p.post_content NOT LIKE %s
        ", $element_type, $post_type, $source_lang, $like ) );

        $index    = $this->build_source_index( $originals, $meta_key );
        $occupied = $this->get_occupied_target_trids( $post_type, $target_lang );

        $batch = $wpdb->get_results( $wpdb->prepare( "
            SELECT p.ID, p.post_title
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON p.ID = t.element_id AND t.element_type = %s
            WHERE p.post_type = %s AND p.post_status = 'publish'
              AND t.language_code = %s AND p.post_content LIKE %s
            ORDER BY p.ID ASC
            LIMIT %d OFFSET %d
        ", $element_type, $post_type, $source_lang, $like, $batch_size, $offset ) );

        $linked             = 0;
        $collisions_skipped = 0;
        $unmatched          = 0;

        foreach ( $batch as $p ) {
            $res   = $this->find_match( $p->ID, $p->post_title, $meta_key, $index );
            $match = $res['match'];

            if ( $match && $match['trid'] ) {
                $target_trid = (int) $match['trid'];
                if ( isset( $occupied[ $target_trid ] ) ) {
                    $collisions_skipped++;
                    continue;
                }
                do_action( 'wpml_set_element_language_details', [
                    'element_id'           => (int) $p->ID,
                    'element_type'         => $element_type,
                    'trid'                 => $target_trid,
                    'language_code'        => $target_lang,
                    'source_language_code' => $match['lang'],
                ] );
                $occupied[ $target_trid ] = $p;
                $linked++;
            } else {
                $unmatched++;
            }
        }

        $processed = count( $batch );
        return [
            'total'              => $total,
            'processed'          => $processed,
            'linked'             => $linked,
            'already_linked'     => 0,
            'collisions_skipped' => $collisions_skipped,
            'unmatched_count'    => $unmatched,
            'done'               => ( $processed < $batch_size || $processed === 0 ),
        ];
    }

    /**
     * Read-only Link Integrity Audit:
     * Compares the chosen Primary Match Field across all already-linked original/translation pairs
     * to catch cross-linked sibling branches immediately.
     */
    public function audit_links( $target_lang, $post_type, $meta_key ) {
        global $wpdb;
        @set_time_limit( 300 );

        $source_lang  = $this->get_default_language();
        $element_type = 'post_' . $post_type;

        $pairs = $wpdb->get_results( $wpdb->prepare( "
            SELECT
                p_src.ID AS src_id,
                p_src.post_title AS src_title,
                p_tgt.ID AS tgt_id,
                p_tgt.post_title AS tgt_title,
                t_src.trid
            FROM {$wpdb->prefix}icl_translations t_src
            INNER JOIN {$wpdb->posts} p_src
                ON p_src.ID = t_src.element_id AND p_src.post_type = %s AND p_src.post_status = 'publish'
            INNER JOIN {$wpdb->prefix}icl_translations t_tgt
                ON t_tgt.trid = t_src.trid AND t_tgt.element_type = %s AND t_tgt.language_code = %s
            INNER JOIN {$wpdb->posts} p_tgt
                ON p_tgt.ID = t_tgt.element_id AND p_tgt.post_type = %s AND p_tgt.post_status = 'publish'
            WHERE t_src.element_type = %s AND t_src.language_code = %s
            ORDER BY p_src.ID ASC
        ", $post_type, $element_type, $target_lang, $post_type, $element_type, $source_lang ) );

        $matched    = 0;
        $both_blank = 0;
        $mismatches = [];

        foreach ( $pairs as $row ) {
            $src_val = $this->get_match_meta( $row->src_id, $meta_key );
            $tgt_val = $this->get_match_meta( $row->tgt_id, $meta_key );

            if ( $src_val === '' && $tgt_val === '' ) {
                $both_blank++;
            } elseif ( $src_val === $tgt_val ) {
                $matched++;
            } else {
                $mismatches[] = [
                    'trid'        => (int) $row->trid,
                    'original'    => $this->get_post_summary( $row->src_id, $row->src_title, $meta_key ),
                    'translation' => $this->get_post_summary( $row->tgt_id, $row->tgt_title, $meta_key ),
                ];
            }
        }

        return [
            'mode'         => 'audit',
            'source_lang'  => $source_lang,
            'target_lang'  => $target_lang,
            'post_type'    => $post_type,
            'meta_key'     => $meta_key,
            'total_pairs'  => count( $pairs ),
            'matched'      => $matched,
            'both_blank'   => $both_blank,
            'mismatches'   => $mismatches,
        ];
    }
}
