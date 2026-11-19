<?php
/**
 * Shared Vocabulary Sync — sync a remote WordPress taxonomy into the local site.
 *
 * Implements the Shared Vocabularies feature. Each sync run:
 *   1. Fetches the full remote taxonomy via paginated WP REST (flat, with parent IDs).
 *   2. Reconstructs the remote tree locally.
 *   3. For each remote term in scope: match by slug → link or create local term.
 *   4. Detects renames (same remote_term_id, new slug) and renames local term.
 *   5. Detects orphans (previously delegated remote terms no longer in fetch).
 *
 * Slug is the canonical matching key (WordPress slug uniqueness per taxonomy
 * guarantees unambiguous matching). remote_term_id is stored as a secondary
 * reference for rename detection only.
 *
 * @package TermConnect
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==============================================================================
// PUBLIC API
// ==============================================================================

/**
 * Sort vocabulary sources into fixed scope order: full → group → roots → terms.
 * Relative order within each scope is preserved (determines first-wins priority).
 *
 * @since 1.0.0
 *
 * @param array[] $sources Raw tconn_shared_vocabularies array.
 * @return array[] Sorted copy.
 */
function tconn_sv_sort_sources( array $sources ): array {
    $rank    = array(
        'full' => 0,
        'remote_group' => 1,
        'local_group' => 2,
        'roots' => 3,
        'terms' => 4,
    );
    $buckets = array(
        0 => array(),
        1 => array(),
        2 => array(),
        3 => array(),
        4 => array(),
    );
    foreach ( $sources as $src ) {
        $r               = $rank[ $src['scope'] ?? 'full' ] ?? 4;
        $buckets[ $r ][] = $src;
    }
    return array_merge( $buckets[0], $buckets[1], $buckets[2], $buckets[3], $buckets[4] );
}

/**
 * Build a human-readable one-line summary from a sync result array.
 *
 * @since 1.0.0
 *
 * @param array $result  Return value of tconn_sv_sync_source().
 * @return string
 */
function tconn_sv_format_sync_result( array $result ): string {
    $msg = sprintf(
        /* translators: 1: synced count, 2: created count, 3: renamed count */
        __( '%1$d synced, %2$d created, %3$d renamed', 'termconnect' ),
        (int) ( $result['synced'] ?? 0 ),
        (int) ( $result['created'] ?? 0 ),
        (int) ( $result['renamed'] ?? 0 )
    );
    if ( ! empty( $result['skipped'] ) ) {
        /* translators: %d: number of terms skipped */
        $msg .= ', ' . sprintf( __( '%d skipped', 'termconnect' ), (int) $result['skipped'] );
    }
    if ( ! empty( $result['orphaned'] ) ) {
        /* translators: %d: number of orphaned terms */
        $msg .= ', ' . sprintf( __( '%d orphaned', 'termconnect' ), (int) $result['orphaned'] );
    }
    if ( ! empty( $result['rel_rows'] ) ) {
        /* translators: %d: number of relationship rows */
        $msg .= ', ' . sprintf( _n( '%d relationship row written', '%d relationship rows written', (int) $result['rel_rows'], 'termconnect' ), (int) $result['rel_rows'] );
    }
    if ( ! empty( $result['merge_proposals'] ) ) {
        /* translators: %d: number of merge proposals */
        $msg .= ', ' . sprintf( _n( '%d merge proposal', '%d merge proposals', (int) $result['merge_proposals'], 'termconnect' ), (int) $result['merge_proposals'] );
    }
    if ( ! empty( $result['errors'] ) ) {
        $msg .= ' — ' . $result['errors'][0];
    }
    return $msg;
}

/**
 * Sync a single vocabulary source against its remote peer.
 *
 * @since 1.0.0
 *
 * @param array $source  Source config from tconn_shared_vocabularies option.
 * @return array { synced: int, created: int, renamed: int, misplaced: int, orphaned: int, errors: string[] }
 */
function tconn_sv_sync_source( array $source ): array {
    $result = array(
        'synced'           => 0,
        'created'          => 0,
        'renamed'          => 0,
        'misplaced'        => 0,
        'orphaned'         => 0,
        'scope_exit'       => 0,
        'skipped'          => 0,
        'merge_proposals'  => 0,
        'rel_rows'         => 0,
        'stale_rel_terms'  => 0,
        'errors'           => array(),
    );

    $peer_site_slug = $source['peer_site_slug'] ?? '';
    $taxonomy       = $source['taxonomy'] ?? '';
    $scope          = $source['scope'] ?? 'full';
    $roots          = $source['roots'] ?? array();
    $misplace       = $source['misplacement'] ?? 'flag';

    if ( ! $peer_site_slug ) {
        $result['errors'][] = __( 'Missing peer_site_slug.', 'termconnect' );
        return $result;
    }

    // Remote group scope: fetch a remote HT group's members and mirror them locally.
    if ( 'remote_group' === $scope ) {
        return tconn_sv_sync_remote_group_source( $source, $result );
    }

    // Local group scope: use local HyperTaxonomy group members as the term list,
    // then delegate each member to the remote peer by slug.
    if ( 'local_group' === $scope ) {
        return tconn_sv_sync_local_group_source( $source, $result );
    }

    if ( ! $taxonomy ) {
        $result['errors'][] = __( 'Missing taxonomy.', 'termconnect' );
        return $result;
    }

    $link_type = tconn_get_link_type( $peer_site_slug );
    if ( ! $link_type ) {
        /* translators: %s: link type slug */
        $result['errors'][] = sprintf( __( 'Link type not found: %s', 'termconnect' ), $peer_site_slug );
        return $result;
    }

    $origin = tconn_external_get_site_origin( $link_type['uri_prefix'] ?? '' );
    if ( ! $origin ) {
        $result['errors'][] = __( 'Cannot resolve peer site URL.', 'termconnect' );
        return $result;
    }

    $rel_delegation = 'full' === $scope && ! empty( $source['relationship_delegation'] );
    $cross_taxonomy = $rel_delegation && ! empty( $source['cross_taxonomy_relationships'] );

    // Relationship delegation requires HT on the remote peer.
    if ( $rel_delegation && ! tconn_external_is_ht_enabled( $origin ) ) {
        $rel_delegation     = false;
        $result['errors'][] = __( 'Relationship delegation skipped — peer site does not have HyperTaxonomy active.', 'termconnect' );
    }

    // 1. Sync relationship type definitions before fetching terms, so types are
    // registered locally before any relationship rows reference them.
    if ( $rel_delegation ) {
        $type_result = tconn_sv_sync_relationship_types( $origin );
        if ( ! empty( $type_result['errors'] ) ) {
            foreach ( $type_result['errors'] as $e ) {
                $result['errors'][] = $e; }
        }
    }

    // 2. Fetch full remote taxonomy (paginated flat list).
    $extra_fields = $rel_delegation ? array( 'htax_includes', 'htax_relationships' ) : array();
    $remote_terms = tconn_sv_fetch_taxonomy( $origin, $taxonomy, $extra_fields );
    if ( is_wp_error( $remote_terms ) ) {
        $result['errors'][] = $remote_terms->get_error_message();
        return $result;
    }

    // 3. Build remote lookup maps.
    $remote_by_id   = array(); // remote_term_id => remote_term_data
    $remote_by_slug = array(); // slug => remote_term_data
    foreach ( $remote_terms as $rt ) {
        $remote_by_id[ (int) $rt['id'] ] = $rt;
        $remote_by_slug[ $rt['slug'] ]   = $rt;
    }

    // 4. Build existing-delegations map: remote_term_id => local_term_id (for this peer_site_slug).
    $delegations = tconn_sv_build_delegation_map( $peer_site_slug );

    // 5. Determine scope — collect remote term IDs to process.
    // 'full' = entire taxonomy; 'roots' = subtrees; 'terms' = specific terms only (no descendants).
    if ( 'full' === $scope ) {
        $scope_ids = array_keys( $remote_by_id );
    } elseif ( 'terms' === $scope ) {
        $scope_ids = array_map( fn( $r ) => (int) ( $r['remote_term_id'] ?? 0 ), $roots );
        $scope_ids = array_filter( $scope_ids );
    } else {
        $scope_ids = tconn_sv_subtree_ids( $roots, $remote_by_id );
    }

    // 6. Process each remote term in scope.
    $source_sync_flags = tconn_sv_get_sync_flags( $source );
    foreach ( $scope_ids as $remote_id ) {
        $rt = $remote_by_id[ $remote_id ] ?? null;
        if ( ! $rt ) {
            continue;
        }

        $sync_desc            = ( 'terms' !== $scope );
        $r                    = tconn_sv_process_term( $rt, $peer_site_slug, $taxonomy, $origin, $delegations, $remote_by_id, $misplace, $sync_desc, $source['id'] ?? '', $source_sync_flags['name'], $source_sync_flags['description'] );
        $result['synced']    += $r['synced'];
        $result['created']   += $r['created'];
        $result['renamed']   += $r['renamed'];
        $result['misplaced'] += $r['misplaced'];
        $result['skipped']   += $r['skipped'];
        if ( ! empty( $r['error'] ) ) {
            $result['errors'][] = $r['error'];
        }
    }

    // 7. Scope-exit detection (roots and terms scopes only): delegated terms owned by
    // this source that still exist on remote but have moved outside the configured
    // scope. The remote term is fine — we simply stop mirroring it. Clear identity.
    if ( 'full' !== $scope ) {
        $scope_ids_index = array_flip( $scope_ids );
        $sv_source_id    = $source['id'] ?? '';
        foreach ( $delegations as $remote_id => $local_term_id ) {
            if ( isset( $scope_ids_index[ $remote_id ] ) ) {
                continue; // Still in scope — was processed in step 5.
            }
            if ( ! isset( $remote_by_id[ $remote_id ] ) ) {
                continue; // Not on remote — handled as orphan in step 6.
            }
            $src = tconn_get_identity_source( $local_term_id );
            if ( ! $src || ( $src['sv_source_id'] ?? '' ) !== $sv_source_id ) {
                continue; // Not owned by this source.
            }
            tconn_remove_identity_source( $local_term_id );
            ++$result['scope_exit'];
        }
    }

    // 8. Detect orphans: delegated terms (for this peer_site_slug) whose remote_term_id
    // is no longer present in the fetched taxonomy.
    // Before marking as orphaned, attempt an individual slug fetch — the term
    // may have been missed due to a race during pagination or moved to another
    // taxonomy. Only apply the configured orphan action when confirmed gone.
    // Bails out after TCONN_CRON_TIME_BUDGET wall-clock seconds rather than probing
    // every orphan candidate in one run: each probe is a synchronous HTTP request,
    // and a source with many stale delegations could otherwise hit
    // max_execution_time mid-run. Delegations not reached this run are simply
    // re-evaluated on the next sync — nothing here is a queue that loses entries
    // by being skipped.
    $orphaned_ids          = array();
    $orphan_action         = $source['orphan_action'] ?? 'flag';
    $sv_source_id          = $source['id'] ?? '';
    $orphan_probe_deadline = time() + TCONN_CRON_TIME_BUDGET;
    foreach ( $delegations as $remote_id => $local_term_id ) {
        if ( time() >= $orphan_probe_deadline ) {
            break;
        }
        if ( isset( $remote_by_id[ $remote_id ] ) ) {
            continue;
        }
        $src = tconn_get_identity_source( $local_term_id );
        if ( ! $src ) {
            continue;
        }
        if ( ( $src['sv_source_id'] ?? '' ) !== $sv_source_id ) {
            continue; // Owned by a different SV source on this peer — not an orphan of THIS source.
        }
        $remote_slug = $src['remote_slug'] ?? '';
        if ( $remote_slug ) {
            $refreshed = tconn_fetch_remote_identity( $peer_site_slug, $taxonomy, $remote_slug );
            if ( is_wp_error( $refreshed ) ) {
                if ( 'tconn_not_found' !== $refreshed->get_error_code() ) {
                    // Network error or other transient failure — leave status unchanged.
                    continue;
                }
                // tconn_not_found: fall through to mark as orphaned below.
            } else {
                if ( ( $refreshed['type'] ?? '' ) !== 'term' ) {
                    // Redirect or unknown response type — skip, do not corrupt delegation.
                    continue;
                }
                // Still on remote — individual fetch recovered it; re-sync and move on.
                $term_sync_flags = tconn_sv_get_sync_flags( $src );
                tconn_set_identity_source( $local_term_id, $peer_site_slug, $remote_slug, $refreshed, (bool) ( $src['sync_descendants'] ?? false ), $src['sv_source_id'] ?? '', $term_sync_flags['name'], $term_sync_flags['description'] );
                ++$result['synced'];
                continue;
            }
        }
        // Confirmed gone from remote — update status and apply configured action.
        if ( 'not_found' !== ( $src['status'] ?? '' ) ) {
            $src['status'] = 'not_found';
            update_term_meta( $local_term_id, TCONN_META_IDENTITY_SOURCE, $src );
        }
        ++$result['orphaned'];
        $local_term = get_term( $local_term_id );
        if ( $local_term && ! is_wp_error( $local_term ) ) {
            $deleted = tconn_sv_apply_orphan_action( $local_term_id, $local_term->taxonomy, $orphan_action );
            if ( ! $deleted ) {
                $orphaned_ids[] = $local_term_id;
            }
        }
    }

    // 9. Detect merge proposals: orphaned terms that share a KB identifier
    // with an active delegation from the same peer.
    if ( ! empty( $orphaned_ids ) ) {
        $proposals = tconn_sv_detect_merge_proposals( $orphaned_ids, $delegations, $remote_by_id, $peer_site_slug );
        if ( ! empty( $proposals ) ) {
            $tconn_settings = get_option( 'tconn_settings', array() );
            // Auto-accept only applies to manual syncs (AJAX). A scheduled cron sync must
            // always queue the proposal for manual review — see docs/user-guide/shared-vocabularies.md
            // ("Merge proposals"): "a merge triggered during a manual sync (not cron) ... runs
            // automatically without review."
            $auto_merge = ! empty( $tconn_settings['auto_accept_redirects'] ) && wp_doing_ajax();

            $queued = array();
            foreach ( $proposals as $proposal_id => $proposal ) {
                if ( $auto_merge && function_exists( 'htax_merge_terms' ) ) {
                    $merge_result = tconn_sv_resolve_merge_proposal( $proposal );
                    if ( ! is_wp_error( $merge_result ) ) {
                        continue; // Merged — no proposal needed.
                    }
                }
                $queued[ $proposal_id ] = $proposal;
            }
            // Added to the stored proposals as they are now, after the merges above (deleting
            // a term prunes the proposals naming it) and whatever else changed them.
            if ( $queued ) {
                tconn_update_option_locked( 'tconn_merge_proposals', static function ( $stored ) use ( $queued, &$result ): ?array {
                    $stored = (array) $stored;
                    $added  = 0;
                    foreach ( $queued as $proposal_id => $proposal ) {
                        if ( ! isset( $stored[ $proposal_id ] ) ) {
                            $stored[ $proposal_id ] = $proposal;
                            $added++;
                        }
                    }
                    $result['merge_proposals'] += $added;
                    return $added ? $stored : null;
                }, array(), false );
            }
        }
    }

    // 10. Sync relationship rows (only for full-taxonomy scope with delegation enabled).
    if ( $rel_delegation ) {
        $row_result          = tconn_sv_sync_relationship_rows( $remote_terms, $delegations, $taxonomy, $cross_taxonomy, $peer_site_slug );
        $result['rel_rows'] += $row_result['rows_written'];
        foreach ( $row_result['errors'] as $e ) {
            $result['errors'][] = $e;
        }
    }

    // 11. Flag stale relationship rows: custom-type rows that exist locally but were
    // not present in the remote htax_relationships data for this sync.
    if ( $rel_delegation ) {
        $result['stale_rel_terms'] += tconn_sv_flag_stale_relationship_rows( $remote_terms, $delegations, $peer_site_slug, $origin, $taxonomy );
    }

    // 12. Update last_sync timestamp and result summary.
    tconn_sv_save_sync_result( (string) ( $source['id'] ?? '' ), $result );

    return $result;
}

/**
 * Read the name and description sync settings from a vocabulary source or a term's
 * identity source. Both are on unless explicitly turned off.
 *
 * @since 1.0.0
 * @param array $config Vocabulary source config or identity source meta.
 * @return array { name: bool, description: bool }
 */
function tconn_sv_get_sync_flags( array $config ): array {
    return array(
        'name'        => ! isset( $config['sync_name'] ) || ! empty( $config['sync_name'] ),
        'description' => ! isset( $config['sync_description'] ) || ! empty( $config['sync_description'] ),
    );
}

/**
 * Process a single remote term: match by slug → link or create; detect renames.
 *
 * A term that is already delegated keeps its own sync settings, because they can be
 * changed per term from the term edit screen. Editing a source's settings updates its
 * terms when the source is saved. The source's settings apply to newly delegated terms.
 *
 * @since 1.0.0
 *
 * @param array  $rt           Remote term data.
 * @param string $peer_site_slug      Peer link type slug.
 * @param string $taxonomy     Local taxonomy slug.
 * @param string $origin       Peer site base URL.
 * @param array  $delegations  remote_term_id => local_term_id map (passed by reference to update on create).
 * @param array  $remote_by_id Full remote id => term_data map (for parent resolution).
 * @param string $misplace     Misplacement handling: 'flag' | 'link-only' | 're-parent'.
 * @param bool   $sync_desc    Track descendants of this term.
 * @param string $sv_source_id Vocabulary source ID that owns this delegation.
 * @param bool   $sync_name    The source's name sync setting.
 * @param bool   $sync_description The source's description sync setting.
 * @return array { synced, created, renamed, misplaced, error }
 */
function tconn_sv_process_term( array $rt, string $peer_site_slug, string $taxonomy, string $origin, array &$delegations, array $remote_by_id, string $misplace, bool $sync_desc = true, string $sv_source_id = '', bool $sync_name = true, bool $sync_description = true ): array {
    $r = array(
        'synced' => 0,
        'created' => 0,
        'renamed' => 0,
        'misplaced' => 0,
        'skipped' => 0,
        'error' => '',
    );

    $remote_id   = (int) $rt['id'];
    $remote_slug = $rt['slug'];

    // Determine correct local parent: find the local term corresponding to remote parent.
    $local_parent_id = 0;
    $remote_parent   = (int) ( $rt['parent'] ?? 0 );
    if ( $remote_parent ) {
        $local_parent_id = $delegations[ $remote_parent ] ?? 0;
        if ( ! $local_parent_id ) {
            // Parent not yet delegated — try slug match.
            $parent_rt   = $remote_by_id[ $remote_parent ] ?? null;
            $parent_slug = $parent_rt['slug'] ?? '';
            if ( $parent_slug ) {
                $local_parent    = get_term_by( 'slug', $parent_slug, $taxonomy );
                $local_parent_id = $local_parent ? (int) $local_parent->term_id : 0;
            }
        }
    }

    // --- Rename detection via remote_term_id ---
    if ( isset( $delegations[ $remote_id ] ) ) {
        $local_term_id = $delegations[ $remote_id ];
        $local_term    = get_term( $local_term_id );

        if ( ! $local_term || is_wp_error( $local_term ) ) {
            // Stale entry; remove and fall through.
            unset( $delegations[ $remote_id ] );
        } else {
            // First-wins: tconn_sv_build_delegation_map() matches by peer_site_slug alone,
            // so this remote_term_id can show up here only because a *different*,
            // higher-priority source already claimed it (same peer, different source).
            // That source is the sole authority for this term's rename/reparent/identity
            // — skip entirely rather than have two sources fight over it.
            $existing_src = tconn_get_identity_source( $local_term_id );
            if ( $existing_src && ! empty( $existing_src['sv_source_id'] ) && $existing_src['sv_source_id'] !== $sv_source_id ) {
                ++$r['skipped'];
                return $r;
            }

            if ( $existing_src ) {
                $term_sync_flags  = tconn_sv_get_sync_flags( $existing_src );
                $sync_name        = $term_sync_flags['name'];
                $sync_description = $term_sync_flags['description'];
            }

            // Check for slug change → rename local term. The name follows below, when
            // tconn_set_identity_source() applies the term's sync settings.
            if ( $local_term->slug !== $remote_slug ) {
                $rename_result = wp_update_term( $local_term_id, $taxonomy, array( 'slug' => $remote_slug ) );
                if ( ! is_wp_error( $rename_result ) ) {
                    ++$r['renamed'];
                } else {
                    error_log( 'TermConnect: sv rename failed for term ' . $local_term_id . ': ' . $rename_result->get_error_message() );
                }
            }

            // Check parent position → misplacement handling.
            if ( $local_parent_id && (int) $local_term->parent !== $local_parent_id ) {
                if ( 're-parent' === $misplace ) {
                    $reparent_result = wp_update_term( $local_term_id, $taxonomy, array( 'parent' => $local_parent_id ) );
                    if ( is_wp_error( $reparent_result ) ) {
                        error_log( 'TermConnect: sv re-parent failed for term ' . $local_term_id . ': ' . $reparent_result->get_error_message() );
                    }
                } elseif ( 'flag' === $misplace ) {
                    tconn_sv_flag_misplaced( $local_term_id );
                    ++$r['misplaced'];
                }
                // 'link-only': leave parent unchanged.
            }

            // Update identity data using already-fetched remote term payload.
            $set_result = tconn_set_identity_source( $local_term_id, $peer_site_slug, $remote_slug, tconn_sv_build_remote_payload( $rt, $origin ), $sync_desc, $sv_source_id, $sync_name, $sync_description );
            if ( is_wp_error( $set_result ) ) {
                $r['error'] = $set_result->get_error_message();
                return $r;
            }
            ++$r['synced'];
            return $r;
        }
    }

    // --- Slug match ---
    $local_term = get_term_by( 'slug', $remote_slug, $taxonomy );

    if ( $local_term && ! is_wp_error( $local_term ) ) {
        $local_term_id = (int) $local_term->term_id;

        // First-wins: if already claimed by a different vocabulary source, skip. Compared
        // by sv_source_id, not peer_site_slug — two sources can target the same peer (e.g.
        // a Taxonomies-scope source and a Term Hierarchies source both pointing at "My Peer
        // Blog"), and the earlier-checked one must still win.
        $existing_src = tconn_get_identity_source( $local_term_id );
        if ( $existing_src && ! empty( $existing_src['sv_source_id'] ) && $existing_src['sv_source_id'] !== $sv_source_id ) {
            ++$r['skipped'];
            return $r;
        }

        // Check parent position.
        if ( $local_parent_id && (int) $local_term->parent !== $local_parent_id ) {
            if ( 're-parent' === $misplace ) {
                $reparent_result = wp_update_term( $local_term_id, $taxonomy, array( 'parent' => $local_parent_id ) );
                if ( is_wp_error( $reparent_result ) ) {
                    error_log( 'TermConnect: sv re-parent (new term) failed for term ' . $local_term_id . ': ' . $reparent_result->get_error_message() );
                }
            } elseif ( 'flag' === $misplace ) {
                tconn_sv_flag_misplaced( $local_term_id );
                ++$r['misplaced'];
            }
        }

        // Link: set or update identity source.
        if ( $existing_src ) {
            $term_sync_flags  = tconn_sv_get_sync_flags( $existing_src );
            $sync_name        = $term_sync_flags['name'];
            $sync_description = $term_sync_flags['description'];
        }
        $set_result = tconn_set_identity_source( $local_term_id, $peer_site_slug, $remote_slug, tconn_sv_build_remote_payload( $rt, $origin ), $sync_desc, $sv_source_id, $sync_name, $sync_description );
        if ( is_wp_error( $set_result ) ) {
            $r['error'] = $set_result->get_error_message();
            return $r;
        }
        $delegations[ $remote_id ] = $local_term_id;
        ++$r['synced'];
        return $r;
    }

    // --- Create new local term ---
    // Decode HTML entities from the remote name (REST API may return encoded strings).
    $insert_name = html_entity_decode( $rt['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $inserted    = wp_insert_term( $insert_name, $taxonomy, array(
        'slug'   => $remote_slug,
        'parent' => $local_parent_id,
    ) );

    if ( is_wp_error( $inserted ) ) {
        /* translators: 1: term slug, 2: error message */
        $r['error'] = sprintf( __( 'Failed to create term "%1$s": %2$s', 'termconnect' ), $remote_slug, $inserted->get_error_message() );
        return $r;
    }

    $local_term_id = (int) $inserted['term_id'];
    $set_result    = tconn_set_identity_source( $local_term_id, $peer_site_slug, $remote_slug, tconn_sv_build_remote_payload( $rt, $origin ), $sync_desc, $sv_source_id, $sync_name, $sync_description );
    if ( is_wp_error( $set_result ) ) {
        $r['error'] = $set_result->get_error_message();
        return $r;
    }
    $delegations[ $remote_id ] = $local_term_id;
    ++$r['created'];
    return $r;
}

// ==============================================================================
// REMOTE GROUP SCOPE
// ==============================================================================

/**
 * Sync a remote-group-scoped source: fetch a remote HT group's member list via
 * the peer's tconn/v1/group-members endpoint, then create or update local terms and
 * assign them to a local HT group (matched by slug or auto-created).
 *
 * @since 1.0.0
 *
 * @param array $source  Source config with scope='remote_group'.
 * @param array $result  Partial result array (passed from tconn_sv_sync_source).
 * @return array Updated result array.
 */
function tconn_sv_sync_remote_group_source( array $source, array $result ): array {
    if ( ! function_exists( 'htax_get_term_group_ids' ) || ! function_exists( 'htax_set_term_groups' ) ) {
        $result['errors'][] = __( 'Remote group scope requires HyperTaxonomy to be active.', 'termconnect' );
        return $result;
    }

    $peer_site_slug    = $source['peer_site_slug'] ?? '';
    $remote_group_slug = $source['remote_group_slug'] ?? '';
    $source_id         = $source['id'] ?? '';
    $orphan_action     = $source['orphan_action'] ?? 'flag';
    $sync_desc         = (bool) ( $source['sync_descendants'] ?? false );

    $origin = tconn_peer_origin( (string) $peer_site_slug );

    if ( ! $origin || ! $remote_group_slug ) {
        $result['errors'][] = __( 'Missing peer site or remote group slug.', 'termconnect' );
        return $result;
    }

    // 1. Fetch remote group members via tconn/v1/group-members endpoint.
    $body = tconn_sv_fetch_group_members( $origin, $remote_group_slug );
    if ( is_wp_error( $body ) ) {
        $result['errors'][] = $body->get_error_message();
        return $result;
    }

    $remote_group_name = sanitize_text_field( html_entity_decode( $body['group_name'] ?? $remote_group_slug, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    $remote_group_id   = absint( $body['group_id'] ?? 0 );

    // 2. Ensure local group exists: slug-match, else auto-create.
    $local_group_id = absint( $source['local_group_id'] ?? 0 );
    if ( ! $local_group_id || ! get_term( $local_group_id ) ) {
        $local_group = get_term_by( 'slug', $remote_group_slug, 'htax_group' );
        if ( $local_group instanceof WP_Term ) {
            $local_group_id = $local_group->term_id;
        } else {
            $inserted = wp_insert_term( $remote_group_name, 'htax_group', array( 'slug' => $remote_group_slug ) );
            if ( is_wp_error( $inserted ) ) {
                $result['errors'][] = __( 'Could not create local group: ', 'termconnect' ) . $inserted->get_error_message();
                return $result;
            }
            $local_group_id = (int) $inserted['term_id'];
        }
    }

    // 3. Build per-taxonomy remote term maps.
    $to_process   = array(); // taxonomy => [ remote_id => rt_data ]
    $remote_by_id = array(); // taxonomy => [ remote_id => rt_data ] (includes parent stubs)

    foreach ( (array) $body['members'] as $member ) {
        $taxonomy  = sanitize_key( $member['taxonomy'] ?? '' );
        $remote_id = absint( $member['id'] ?? 0 );
        if ( ! $taxonomy || ! $remote_id ) {
            continue;
        }
        // The taxonomy comes from the peer: write only to a local taxonomy TermConnect is
        // enabled for (never the group taxonomy itself).
        if ( 'htax_group' === $taxonomy || ! taxonomy_exists( $taxonomy ) || ! in_array( $taxonomy, TConn_Settings::get_enabled_taxonomies(), true ) ) {
            continue;
        }

        $rt = array(
            'id'          => $remote_id,
            'slug'        => sanitize_title( $member['slug'] ?? '' ),
            'name'        => sanitize_text_field( html_entity_decode( (string) ( $member['name'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
            'description' => wp_kses_post( $member['description'] ?? '' ),
            'parent'      => absint( $member['parent'] ?? 0 ),
            'parent_slug' => sanitize_title( $member['parent_slug'] ?? '' ),
            'link'        => '',
            'tconn_links'    => is_array( $member['tconn_links'] ?? null ) ? $member['tconn_links'] : array(),
        );

        $to_process[ $taxonomy ][ $remote_id ]   = $rt;
        $remote_by_id[ $taxonomy ][ $remote_id ] = $rt;
    }

    // Add parent stubs so tconn_sv_process_term can resolve parent slugs for non-member parents.
    foreach ( $to_process as $taxonomy => $members ) {
        foreach ( $members as $rt ) {
            $parent_id   = (int) ( $rt['parent'] ?? 0 );
            $parent_slug = $rt['parent_slug'] ?? '';
            if ( $parent_id && $parent_slug && ! isset( $remote_by_id[ $taxonomy ][ $parent_id ] ) ) {
                $remote_by_id[ $taxonomy ][ $parent_id ] = array(
                    'id'   => $parent_id,
                    'slug' => $parent_slug,
                    'name' => $parent_slug,
                );
            }
        }
    }

    // 4. Build delegation map (snapshot before processing for scope-exit detection).
    $delegations       = tconn_sv_build_delegation_map( $peer_site_slug );
    $prior_delegations = $delegations;

    // 5. Process each remote member term.
    $processed_local_ids = array();
    $source_sync_flags   = tconn_sv_get_sync_flags( $source );

    foreach ( $to_process as $taxonomy => $members ) {
        foreach ( $members as $remote_id => $rt ) {
            $r                  = tconn_sv_process_term(
                $rt,
                $peer_site_slug,
                $taxonomy,
                $origin,
                $delegations,
                $remote_by_id[ $taxonomy ],
                'flag',
                $sync_desc,
                $source_id,
                $source_sync_flags['name'],
                $source_sync_flags['description']
            );
            $result['synced']  += $r['synced'];
            $result['created'] += $r['created'];
            $result['renamed'] += $r['renamed'];
            if ( ! empty( $r['error'] ) ) {
                $result['errors'][] = $r['error'];
            }

            // Add synced/created term to local group.
            $local_term_id = $delegations[ $remote_id ] ?? 0;
            if ( $local_term_id && $local_group_id ) {
                $current_groups = htax_get_term_group_ids( $local_term_id );
                if ( ! in_array( $local_group_id, $current_groups, true ) ) {
                    htax_set_term_groups(
                        $local_term_id,
                        array_values( array_unique( array_merge( $current_groups, array( $local_group_id ) ) ) )
                    );
                }
                $processed_local_ids[] = $local_term_id;
            }
        }
    }

    // 6. Scope-exit: terms previously owned by this source no longer in the remote group.
    foreach ( $prior_delegations as $remote_id => $local_term_id ) {
        if ( in_array( $local_term_id, $processed_local_ids, true ) ) {
            continue;
        }
        $src = tconn_get_identity_source( $local_term_id );
        if ( ! $src || ( $src['sv_source_id'] ?? '' ) !== $source_id ) {
            continue;
        }

        if ( $local_group_id ) {
            $local_term = get_term( $local_term_id );
            if ( $local_term instanceof WP_Term ) {
                $current_groups = htax_get_term_group_ids( $local_term_id );
                $updated        = array_values( array_filter( $current_groups, fn( $id ) => $id !== $local_group_id ) );
                if ( count( $updated ) !== count( $current_groups ) ) {
                    htax_set_term_groups( $local_term_id, $updated );
                }
            }
        }

        tconn_remove_identity_source( $local_term_id );
        $result['scope_exit'] = ( $result['scope_exit'] ?? 0 ) + 1;
    }

    // 7. Update last_sync timestamp and cache local_group_id + remote metadata.
    tconn_sv_save_sync_result( (string) $source_id, $result, array(
        'local_group_id'    => $local_group_id,
        'remote_group_id'   => $remote_group_id,
        'remote_group_name' => $remote_group_name,
    ) );

    return $result;
}

/**
 * Remove all local group memberships for terms owned by a remote_group source.
 * Called when the source is deleted so terms are cleanly unlinked from the local group.
 *
 * @since 1.0.0
 * @param int    $local_group_id Local group term ID to remove members from.
 * @param string $sv_source_id   SV source ID whose owned terms should be removed.
 */
function tconn_sv_remove_remote_group_memberships( int $local_group_id, string $sv_source_id ): void {
    if ( ! $local_group_id || ! $sv_source_id ) {
        return;
    }
    if ( ! function_exists( 'htax_get_term_group_ids' ) || ! function_exists( 'htax_set_term_groups' ) ) {
        return;
    }

    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s",
        TCONN_META_IDENTITY_SOURCE
    ) );
    foreach ( $rows as $row ) {
        $src = maybe_unserialize( $row->meta_value );
        if ( ! is_array( $src ) || ( $src['sv_source_id'] ?? '' ) !== $sv_source_id ) {
            continue;
        }
        $term_id = (int) $row->term_id;
        $term    = get_term( $term_id );
        if ( ! $term instanceof WP_Term ) {
            continue;
        }
        $current = htax_get_term_group_ids( $term_id );
        $updated = array_values( array_filter( $current, fn( $id ) => $id !== $local_group_id ) );
        if ( count( $updated ) !== count( $current ) ) {
            htax_set_term_groups( $term_id, $updated );
        }
    }
}

// ==============================================================================
// LOCAL_GROUP SCOPE
// ==============================================================================

/**
 * Sync a local_group-scoped source: use a local HyperTaxonomy group as the term list,
 * then delegate each member to the remote peer by slug.
 *
 * @since 1.0.0
 *
 * @param array $source  Source config with scope='local_group'.
 * @param array $result  Partial result array (passed from tconn_sv_sync_source).
 * @return array Updated result array.
 */
function tconn_sv_sync_local_group_source( array $source, array $result ): array {
    if ( ! function_exists( 'htax_get_terms_in_groups' ) ) {
        $result['errors'][] = __( 'Group scope requires HyperTaxonomy to be active.', 'termconnect' );
        return $result;
    }

    $peer_site_slug = $source['peer_site_slug'];
    $group_id       = (int) ( $source['group_id'] ?? 0 );
    $sync_desc      = (bool) ( $source['sync_descendants'] ?? false );
    $enabled_taxa   = TConn_Settings::get_enabled_taxonomies();

    if ( ! $group_id ) {
        $result['errors'][] = __( 'Group scope: no group_id configured.', 'termconnect' );
        return $result;
    }

    // Build delegation map to identify previously-delegated terms for scope-exit detection.
    $existing_delegations = tconn_sv_build_delegation_map( $peer_site_slug );
    $source_id            = $source['id'] ?? '';
    $orphan_action        = $source['orphan_action'] ?? 'flag';

    $processed_local_ids = array();
    $source_sync_flags   = tconn_sv_get_sync_flags( $source );
    $delegations         = $existing_delegations;
    $failed_taxonomies   = array();

    foreach ( $enabled_taxa as $taxonomy ) {
        $members = htax_get_terms_in_groups( array( $group_id ), $taxonomy );
        if ( empty( $members ) ) {
            continue;
        }
        $member_roots = array();

        foreach ( $members as $local_term ) {
            $local_term_id = (int) $local_term->term_id;

            $existing_src = tconn_get_identity_source( $local_term_id );
            if ( $existing_src ) {
                // Owned by this source: same sv_source_id, or (for a manual, non-SV
                // delegation with no sv_source_id at all) the same peer — adopt it. Owned
                // by a *different* SV source, even one pointing at the same peer, means a
                // higher-priority source already claimed this term: skip, don't overwrite.
                $owned_by_this_source = empty( $existing_src['sv_source_id'] )
                    ? ( ( $existing_src['peer_site_slug'] ?? '' ) === $peer_site_slug )
                    : ( $existing_src['sv_source_id'] === $source_id );
                if ( $owned_by_this_source ) {
                    // Mark as visited before refresh so scope-exit block ignores this term
                    // regardless of whether the refresh succeeds or fails.
                    $processed_local_ids[] = $local_term_id;
                    $refresh               = tconn_refresh_identity_cache( $local_term_id );
                    if ( is_wp_error( $refresh ) ) {
                        if ( 'tconn_not_found' === $refresh->get_error_code() ) {
                            // Remote term gone while local term is still a group member.
                            ++$result['orphaned'];
                            tconn_sv_apply_orphan_action( $local_term_id, $taxonomy, $orphan_action );
                        } else {
                            // Any other error is transient: leave status, don't count as synced.
                            // This member's descendants weren't checked either, so keep them.
                            $result['errors'][]             = $local_term->slug . ': ' . $refresh->get_error_message();
                            $failed_taxonomies[ $taxonomy ] = true;
                        }
                        continue;
                    }
                    ++$result['synced'];
                    $member_roots[] = array( 'remote_term_id' => (int) ( $existing_src['remote_term_id'] ?? 0 ) );
                } else {
                    $result['skipped'] = ( $result['skipped'] ?? 0 ) + 1;
                }
                continue;
            }

            // Delegate by slug — remote must have a term with the same slug.
            $remote = tconn_fetch_remote_identity( $peer_site_slug, $taxonomy, $local_term->slug );
            if ( is_wp_error( $remote ) ) {
                if ( 'tconn_not_found' !== $remote->get_error_code() ) {
                    $result['errors'][] = $local_term->slug . ': ' . $remote->get_error_message();
                    // This member's descendants weren't checked, so keep them.
                    $failed_taxonomies[ $taxonomy ] = true;
                }
                continue;
            }

            tconn_set_identity_source( $local_term_id, $peer_site_slug, $local_term->slug, $remote, $sync_desc, $source_id, $source_sync_flags['name'], $source_sync_flags['description'] );
            ++$result['synced'];
            $processed_local_ids[] = $local_term_id;
            $member_roots[]        = array( 'remote_term_id' => (int) ( $remote['term_id'] ?? 0 ) );
        }

        // Descendants of hierarchical members, when the source tracks them.
        if ( $sync_desc && ! empty( $member_roots ) && is_taxonomy_hierarchical( $taxonomy ) ) {
            $origin       = tconn_peer_origin( (string) $peer_site_slug );
            $remote_terms = $origin ? tconn_sv_fetch_taxonomy( $origin, $taxonomy ) : new WP_Error( 'tconn_invalid_origin', __( 'Cannot resolve peer site URL.', 'termconnect' ) );
            if ( is_wp_error( $remote_terms ) ) {
                // Without the remote list, this taxonomy's descendants can't be told apart
                // from terms that left scope, so leave its delegations in place until the
                // next sync.
                $failed_taxonomies[ $taxonomy ] = true;
                $result['errors'][]             = $remote_terms->get_error_message();
                continue;
            }

            $remote_by_id = array();
            foreach ( $remote_terms as $rt ) {
                $remote_by_id[ (int) $rt['id'] ] = $rt;
            }
            $root_ids = array_column( $member_roots, 'remote_term_id' );
            foreach ( tconn_sv_subtree_ids( $member_roots, $remote_by_id ) as $remote_id ) {
                if ( in_array( $remote_id, $root_ids, true ) || ! isset( $remote_by_id[ $remote_id ] ) ) {
                    continue;
                }
                $r                    = tconn_sv_process_term( $remote_by_id[ $remote_id ], $peer_site_slug, $taxonomy, $origin, $delegations, $remote_by_id, $source['misplacement'] ?? 'flag', true, $source_id, $source_sync_flags['name'], $source_sync_flags['description'] );
                $result['synced']    += $r['synced'];
                $result['created']   += $r['created'];
                $result['renamed']   += $r['renamed'];
                $result['misplaced'] += $r['misplaced'];
                $result['skipped']   += $r['skipped'];
                if ( ! empty( $r['error'] ) ) {
                    $result['errors'][] = $r['error'];
                }
                if ( isset( $delegations[ $remote_id ] ) ) {
                    $processed_local_ids[] = (int) $delegations[ $remote_id ];
                }
            }
        }
    }

    // Scope-exit: terms previously delegated by this source that are no longer group members.
    // Group scope is dynamic — membership defines delegation. Terms that left the group
    // simply have their identity cleared; no remote fetch needed.
    foreach ( $existing_delegations as $local_term_id ) {
        if ( in_array( $local_term_id, $processed_local_ids, true ) ) {
            continue;
        }
        $delegated_term = get_term( $local_term_id );
        if ( $delegated_term instanceof WP_Term && isset( $failed_taxonomies[ $delegated_term->taxonomy ] ) ) {
            continue;
        }
        $src = tconn_get_identity_source( $local_term_id );
        if ( ! $src || ( $src['sv_source_id'] ?? '' ) !== $source_id ) {
            continue; // Not owned by this source.
        }
        tconn_remove_identity_source( $local_term_id );
        $result['scope_exit'] = ( $result['scope_exit'] ?? 0 ) + 1;
    }

    // Update last_sync timestamp and result summary.
    tconn_sv_save_sync_result( (string) ( $source['id'] ?? '' ), $result );

    return $result;
}

// ==============================================================================
// HELPERS
// ==============================================================================

/**
 * Save a sync's time and result summary on its vocabulary source, under the write lock.
 *
 * @since 1.0.0
 * @param string $source_id Vocabulary source ID.
 * @param array  $result    Sync result counters, as returned by the sync functions.
 * @param array  $extra     Other source fields to save with it (e.g. the resolved group IDs).
 * @return void
 */
function tconn_sv_save_sync_result( string $source_id, array $result, array $extra = array() ): void {
    if ( ! tconn_acquire_mysql_lock( 'tconn_sv_write_lock' ) ) {
        error_log( 'TermConnect: could not acquire write lock to save sync result for source ' . $source_id );
        return;
    }
    try {
        $sources = tconn_get_option_fresh( 'tconn_shared_vocabularies', array() );
        foreach ( $sources as &$s ) {
            if ( ( $s['id'] ?? '' ) === $source_id ) {
                $s = array_merge( $s, $extra, array(
                    'last_sync'        => time(),
                    'last_sync_result' => tconn_sv_format_sync_result( $result ),
                ) );
                break;
            }
        }
        unset( $s );
        update_option( 'tconn_shared_vocabularies', $sources );
    } finally {
        tconn_release_mysql_lock( 'tconn_sv_write_lock' );
    }
}

/**
 * Apply the configured action to a delegated term confirmed missing on its remote site.
 *
 * The caller is responsible for setting status='not_found' on the identity source
 * before calling this function. Returns true if the term was deleted.
 *
 * 'delete_clean' additionally refuses to delete (same as the usage checks) when the
 * term has a direct child that is itself a delegated mirror, since deleting would
 * reparent that child to the grandparent and detach it from its expected position.
 * 'delete' is intentionally unconditional (per its documented contract) and does not
 * check for this.
 *
 * @since 1.0.0
 *
 * @param int    $local_term_id Local term ID.
 * @param string $taxonomy      Term taxonomy slug.
 * @param string $action        'flag' | 'delete_clean' | 'delete'.
 * @return bool True if the term was deleted.
 */
function tconn_sv_apply_orphan_action( int $local_term_id, string $taxonomy, string $action ): bool {
    if ( 'flag' === $action ) {
        return false;
    }

    if ( 'delete_clean' === $action ) {
        global $wpdb;
        $tt_id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s",
            $local_term_id,
            $taxonomy
        ) );
        if ( ! $tt_id ) {
            return false;
        }
        $post_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d",
            $tt_id
        ) );
        if ( $post_count > 0 ) {
            return false;
        }
        if ( function_exists( 'htax_get_included_terms' ) ) {
            $ht_table  = $wpdb->prefix . 'htax_term_relationships';
            $rel_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$ht_table} WHERE source_term_id = %d OR target_term_id = %d",
                $local_term_id,
                $local_term_id
            ) );
            if ( $rel_count > 0 ) {
                return false;
            }
        }

        // Deleting a hierarchical term reparents its direct children to the
        // grandparent (wp_delete_term()'s own behavior). If a child is itself
        // a delegated mirror, that silently detaches it from its expected
        // position: the next sync recomputes its local_parent_id from the
        // delegation map, finds no entry for the now-deleted parent, falls
        // back to 0, and raises a spurious "misplaced" flag instead of the
        // structural change this actually is. Leave the orphan for manual
        // review (same as the usage checks above) rather than delete
        // underneath an active child delegation.
        $children = get_terms( array(
            'taxonomy'   => $taxonomy,
            'parent'     => $local_term_id,
            'hide_empty' => false,
            'fields'     => 'ids',
        ) );
        if ( ! is_wp_error( $children ) ) {
            foreach ( $children as $child_id ) {
                if ( tconn_get_identity_source( (int) $child_id ) ) {
                    return false;
                }
            }
        }
    }

    $deleted = wp_delete_term( $local_term_id, $taxonomy );
    return ! is_wp_error( $deleted ) && false !== $deleted;
}

/**
 * Fetch a remote group's members from a peer's tconn/v1/group-members endpoint.
 *
 * @since 1.0.0
 * @param string $origin     Peer origin.
 * @param string $group_slug Remote group slug.
 * @return array|WP_Error Response body ({ group_id, group_name, members: [{ id, slug, taxonomy, ... }] }).
 */
function tconn_sv_fetch_group_members( string $origin, string $group_slug ) {
    $url      = trailingslashit( $origin ) . 'wp-json/tconn/v1/group-members?' . http_build_query( array( 'group_slug' => $group_slug ) );
    $response = wp_remote_get( $url, tconn_external_request_args( 20, tconn_external_peer_headers() ) );
    if ( is_wp_error( $response ) ) {
        return $response;
    }
    $code = (int) wp_remote_retrieve_response_code( $response );
    if ( 200 !== $code ) {
        /* translators: HTTP status code */
        return new WP_Error( 'tconn_http', sprintf( __( 'Remote group endpoint returned HTTP %d.', 'termconnect' ), $code ) );
    }
    $body = tconn_external_json_decode( wp_remote_retrieve_body( $response ) );
    if ( ! is_array( $body ) || ! isset( $body['members'] ) ) {
        return new WP_Error( 'tconn_invalid', __( 'Invalid response from remote group endpoint.', 'termconnect' ) );
    }
    return $body;
}

/**
 * Fetch all terms for a taxonomy from the remote peer (paginated flat list).
 *
 * @since 1.0.0
 *
 * @param string $origin       Site origin (scheme, host and port).
 * @param string $taxonomy     Taxonomy slug.
 * @param array  $extra_fields Extra REST fields to request.
 * @return array[]|WP_Error
 */
function tconn_sv_fetch_taxonomy( string $origin, string $taxonomy, array $extra_fields = array() ) {
    $rest_base   = tconn_external_get_taxonomy_rest_base( $taxonomy );
    $terms       = array();
    $page        = 1;
    $base_fields = array( 'id', 'slug', 'name', 'parent', 'description', 'link', 'tconn_links', 'htax_redirect' );
    $fields      = implode( ',', array_unique( array_merge( $base_fields, $extra_fields ) ) );

    // HT's collection endpoint only includes htax_includes/htax_relationships (even when
    // requested via _fields) for requests that identify themselves as a peer via this
    // header — plain _fields filtering isn't enough on its own.
    $headers = tconn_external_peer_headers( ! empty( $extra_fields ) );

    $max_pages = 500;
    do {
        $url = trailingslashit( $origin ) . 'wp-json/wp/v2/' . $rest_base . '?' . http_build_query( array(
            'per_page' => 100,
            '_fields'  => $fields,
            'page'     => $page,
        ) );

        $response = wp_remote_get( $url, tconn_external_request_args( 15, $headers ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'tconn_unreachable', $response->get_error_message() );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) {
            if ( 400 === $code || 404 === $code ) {
                break; } // no more pages
            /* translators: %d: HTTP status code */
            return new WP_Error( 'tconn_remote_error', sprintf( __( 'Remote site returned HTTP %d.', 'termconnect' ), $code ) );
        }

        $body = tconn_external_json_decode( wp_remote_retrieve_body( $response ) );
        if ( ! is_array( $body ) || empty( $body ) ) {
            break;
        }

        foreach ( $body as $term ) {
            if ( ! empty( $term['id'] ) ) {
                $terms[] = $term;
            }
        }

        $total_pages = (int) wp_remote_retrieve_header( $response, 'x-wp-totalpages' );
        ++$page;
    } while ( $page <= $total_pages && $page <= $max_pages );

    return $terms;
}

/**
 * Build a remote_term_id → local_term_id map for all delegated terms pointing at $peer_site_slug.
 *
 * @since 1.0.0
 *
 * @param string $peer_site_slug Peer site slug.
 * @return array<int, int>
 */
function tconn_sv_build_delegation_map( string $peer_site_slug ): array {
    global $wpdb;
    $map  = array();
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s",
        TCONN_META_IDENTITY_SOURCE
    ) );
    foreach ( $rows as $row ) {
        $src = maybe_unserialize( $row->meta_value );
        if ( is_array( $src ) && ( $src['peer_site_slug'] ?? '' ) === $peer_site_slug && ! empty( $src['remote_term_id'] ) ) {
            $map[ (int) $src['remote_term_id'] ] = (int) $row->term_id;
        }
    }
    return $map;
}

/**
 * Return all remote term IDs that are in any root's subtree.
 *
 * @since 1.0.0
 *
 * @param array[] $roots        Source roots: [ ['remote_term_id' => int, 'remote_slug' => string], ... ].
 * @param array   $remote_by_id Full id => term_data map.
 * @return int[]
 */
function tconn_sv_subtree_ids( array $roots, array $remote_by_id ): array {
    // Build parent → children index.
    $children_of = array();
    foreach ( $remote_by_id as $id => $rt ) {
        $parent                   = (int) ( $rt['parent'] ?? 0 );
        $children_of[ $parent ][] = $id;
    }

    $ids = array();
    foreach ( $roots as $root ) {
        $root_id = (int) ( $root['remote_term_id'] ?? 0 );
        if ( ! $root_id || ! isset( $remote_by_id[ $root_id ] ) ) {
            continue;
        }
        tconn_sv_walk_subtree( $root_id, $children_of, $ids );
    }
    return array_unique( $ids );
}

/**
 * Recursively collect IDs for a subtree.
 *
 * @since 1.0.0
 * @param int   $id          Term ID at the root of the subtree.
 * @param array $children_of Child term IDs, keyed by parent term ID.
 * @param array $ids         Term IDs collected so far.
 * @param array $visited     IDs already visited (guards against cycles).
 */
function tconn_sv_walk_subtree( int $id, array &$children_of, array &$ids, array &$visited = array() ): void {
    if ( isset( $visited[ $id ] ) ) {
        return;
    }
    $visited[ $id ] = true;
    $ids[]          = $id;
    foreach ( ( $children_of[ $id ] ?? array() ) as $child_id ) {
        tconn_sv_walk_subtree( $child_id, $children_of, $ids, $visited );
    }
}

/**
 * Build the $remote payload array expected by tconn_set_identity_source from a raw REST term.
 *
 * @since 1.0.0
 * @param array  $rt     Relationship type definition.
 * @param string $origin Site origin (scheme, host and port).
 */
function tconn_sv_build_remote_payload( array $rt, string $origin ): array {
    $tconn_links     = $rt['tconn_links'] ?? array();
    $delegated_links = array();
    if ( is_array( $tconn_links ) ) {
        foreach ( $tconn_links as $entry ) {
            if ( ! empty( $entry['url'] ) ) {
                $delegated_links[] = array(
                    'url'        => esc_url_raw( (string) $entry['url'] ),
                    'platform'   => sanitize_key( (string) ( $entry['platform'] ?? '' ) ),
                    'label'      => sanitize_text_field( (string) ( $entry['label'] ?? '' ) ),
                    'type_label' => sanitize_text_field( (string) ( $entry['type_label'] ?? '' ) ),
                    'fetched_at' => (int) ( $entry['fetched_at'] ?? 0 ),
                );
            }
        }
    }
    return array(
        'term_id'         => (int) ( $rt['id'] ?? 0 ),
        'slug'            => sanitize_title( $rt['slug'] ?? '' ),
        'name'            => sanitize_text_field( html_entity_decode( $rt['name'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
        'description'     => wp_kses_post( $rt['description'] ?? '' ),
        'link'            => esc_url_raw( $rt['link'] ?? '' ),
        'delegated_links' => $delegated_links,
    );
}

/**
 * Detect merge proposals: orphaned terms that share a KB identifier with an
 * active delegation from the same peer, suggesting a concept rename.
 *
 * A remote term that replaces an orphan (e.g. renamed on the peer, same KB
 * identifier) only needs to be checked against already-active delegations, not
 * matched directly against the raw remote fetch: within a single sync pass, any
 * in-scope remote term gets created and added to $delegations (by reference) in
 * the "process remote terms" step that runs before orphan/merge detection, so by
 * the time this runs it's already an active delegation like any other.
 *
 * @since 1.0.0
 *
 * @param int[]  $orphaned_ids  Local term IDs just marked as orphaned in this run.
 * @param array  $delegations   remote_term_id => local_term_id map (full, including orphans).
 * @param array  $remote_by_id  Full remote id => term_data map from this sync.
 * @param string $peer_site_slug       Peer link type slug.
 * @return array Keyed by proposal ID (md5 hash). Each entry: orphan/candidate term data.
 */
function tconn_sv_detect_merge_proposals( array $orphaned_ids, array $delegations, array $remote_by_id, string $peer_site_slug ): array {
    // Collect local IDs of currently-active delegations (remote still present).
    $active_local_ids = array();
    foreach ( $delegations as $remote_id => $local_term_id ) {
        if ( isset( $remote_by_id[ $remote_id ] ) ) {
            $active_local_ids[] = $local_term_id;
        }
    }

    if ( empty( $active_local_ids ) ) {
        return array();
    }

    $proposals = array();

    foreach ( $orphaned_ids as $orphan_id ) {
        $orphan_uris = array_values( array_filter( (array) get_term_meta( $orphan_id, '_tconn_uris' ), 'is_string' ) );
        if ( empty( $orphan_uris ) ) {
            continue;
        }
        $orphan_term = get_term( $orphan_id );
        if ( ! $orphan_term || is_wp_error( $orphan_term ) ) {
            continue;
        }

        foreach ( $active_local_ids as $cand_id ) {
            $cand_uris = array_values( array_filter( (array) get_term_meta( $cand_id, '_tconn_uris' ), 'is_string' ) );
            if ( empty( $cand_uris ) ) {
                continue;
            }
            $common = array_intersect( $orphan_uris, $cand_uris );
            if ( empty( $common ) ) {
                continue;
            }
            $cand_term = get_term( $cand_id );
            if ( ! $cand_term || is_wp_error( $cand_term ) ) {
                continue;
            }
            $proposal_id               = md5( $orphan_id . '_' . $cand_id );
            $proposals[ $proposal_id ] = array(
                'orphan_term_id'    => $orphan_id,
                'orphan_name'       => $orphan_term->name,
                'orphan_slug'       => $orphan_term->slug,
                'candidate_term_id' => $cand_id,
                'candidate_name'    => $cand_term->name,
                'candidate_slug'    => $cand_term->slug,
                'taxonomy'          => $orphan_term->taxonomy,
                'detected_at'       => time(),
                'match_reason'      => reset( $common ),
                'peer_site_slug'    => $peer_site_slug,
            );
            break; // One proposal per orphan.
        }
    }

    return $proposals;
}

/**
 * Resolve a merge proposal: merge the orphan into its candidate via HyperTaxonomy.
 * Shared by the manual "Merge" AJAX action and the auto-merge path in
 * tconn_sv_sync_source(), so both go through the same call.
 *
 * The orphan's redirect stub keeps its old address; data that plugins keep on terms (its
 * external links, and other plugins' data that follows HyperTaxonomy's shared choice) moves
 * to the candidate, through the operation-wide 'move' preference. When the orphan is a Term
 * Hierarchies root or an Individual Terms entry, the candidate takes over its row
 * (tconn_sv_hand_over_row()), so the vocabulary keeps mirroring the concept.
 *
 * @since 1.0.0
 *
 * @param array $proposal One entry from the tconn_merge_proposals option.
 * @return array|WP_Error htax_merge_terms() result, or WP_Error on failure.
 */
function tconn_sv_resolve_merge_proposal( array $proposal ) {
    if ( ! function_exists( 'htax_merge_terms' ) ) {
        return new WP_Error( 'tconn_no_ht', __( 'HyperTaxonomy is required to merge terms.', 'termconnect' ) );
    }

    $orphan_id    = (int) $proposal['orphan_term_id'];
    $candidate_id = (int) $proposal['candidate_term_id'];
    $handed_over  = tconn_sv_hand_over_row( $orphan_id, $candidate_id );

    $result = htax_merge_terms(
        array( $orphan_id ),
        $candidate_id,
        sanitize_key( $proposal['taxonomy'] ),
        true,
        array( 'htax' => array( 'carry' => 'move' ) )
    );

    if ( is_wp_error( $result ) && $handed_over ) {
        // The orphan is still there: give its row back.
        tconn_sv_replace_root( $handed_over['source_id'], $handed_over['new_slug'], $handed_over['old_slug'], $handed_over['old_term_id'], $handed_over['old_name'] );
    }
    return $result;
}

/**
 * Give a merge proposal's candidate the orphan's row in its vocabulary source (a Term
 * Hierarchies root or an Individual Terms entry), in the same place, so the source mirrors
 * the renamed concept instead of dropping it. Nothing changes when the orphan has no row of
 * its own, the candidate isn't delegated to the same peer, or the source already covers the
 * candidate (it has a row for it, or delegated it); the merge then removes the orphan's row
 * as for any deleted term.
 *
 * @since 1.0.0
 * @param int $orphan_id    Orphaned term ID.
 * @param int $candidate_id Replacement term ID.
 * @return array|null { source_id, old_slug, old_term_id, old_name, new_slug } to undo it, or
 *                    null when nothing changed.
 */
function tconn_sv_hand_over_row( int $orphan_id, int $candidate_id ): ?array {
    $orphan    = tconn_get_identity_source( $orphan_id );
    $candidate = tconn_get_identity_source( $candidate_id );
    $source_id = (string) ( $orphan['sv_source_id'] ?? '' );
    if ( null === $orphan || null === $candidate || '' === $source_id
        || $candidate['peer_site_slug'] !== $orphan['peer_site_slug']
        || $source_id === (string) ( $candidate['sv_source_id'] ?? '' ) ) {
        return null;
    }

    $row = null;
    foreach ( (array) ( tconn_sv_get_source( $source_id )['roots'] ?? array() ) as $root ) {
        if ( ( $root['remote_slug'] ?? '' ) === $orphan['remote_slug'] ) {
            $row = $root;
        }
    }
    if ( null === $row ) {
        return null;
    }

    $remote_name = '';
    $term        = get_term( $candidate_id );
    if ( $term instanceof WP_Term ) {
        $remote_name = $term->name;
    }
    if ( ! tconn_sv_replace_root( $source_id, $orphan['remote_slug'], $candidate['remote_slug'], (int) $candidate['remote_term_id'], $remote_name ) ) {
        return null;
    }
    return array(
        'source_id'   => $source_id,
        'old_slug'    => (string) $orphan['remote_slug'],
        'old_term_id' => (int) ( $row['remote_term_id'] ?? 0 ),
        'old_name'    => (string) ( $row['remote_name'] ?? '' ),
        'new_slug'    => (string) $candidate['remote_slug'],
    );
}

/**
 * Store a term in the misplacement review queue (Site Health).
 *
 * @since 1.0.0
 * @param int $local_term_id Local term ID.
 */
function tconn_sv_flag_misplaced( int $local_term_id ): void {
    tconn_update_option_locked( 'tconn_sv_misplaced_queue', static function ( $queue ) use ( $local_term_id ): ?array {
        $queue = (array) $queue;
        $key   = (string) $local_term_id;
        if ( isset( $queue[ $key ] ) ) {
            return null;
        }
        $queue[ $key ] = array(
            'term_id' => $local_term_id,
            'detected_at' => time(),
        );
        return $queue;
    }, array(), false );
}

/**
 * Pre-sync conflict check: return local terms whose slugs match remote terms in scope
 * but have no existing _tconn_identity_source delegation to this peer_site_slug.
 *
 * @since 1.0.0
 *
 * @param array $source Shared vocabulary source configuration.
 * @return array[] [ ['local_term_id' => int, 'slug' => string, 'name' => string], ... ]
 */
function tconn_sv_conflict_check( array $source ): array {
    $peer_site_slug = $source['peer_site_slug'] ?? '';
    $taxonomy       = $source['taxonomy'] ?? '';
    $scope          = $source['scope'] ?? 'full';
    $roots          = $source['roots'] ?? array();

    $link_type = tconn_get_link_type( $peer_site_slug );
    if ( ! $link_type ) {
        return array();
    }

    $origin = tconn_external_get_site_origin( $link_type['uri_prefix'] ?? '' );
    if ( ! $origin ) {
        return array();
    }

    $remote_terms = tconn_sv_fetch_taxonomy( $origin, $taxonomy );
    if ( is_wp_error( $remote_terms ) ) {
        return array();
    }

    $remote_by_id = array();
    foreach ( $remote_terms as $rt ) {
        $remote_by_id[ (int) $rt['id'] ] = $rt; }

    if ( 'full' === $scope ) {
        $scope_terms = $remote_terms;
    } else {
        $scope_ids   = tconn_sv_subtree_ids( $roots, $remote_by_id );
        $scope_terms = array_filter( $remote_terms, function ( $rt ) use ( $scope_ids ) {
            return in_array( (int) $rt['id'], $scope_ids, true );
        } );
    }

    $delegations = tconn_sv_build_delegation_map( $peer_site_slug );
    $conflicts   = array();

    foreach ( $scope_terms as $rt ) {
        $remote_id = (int) $rt['id'];
        if ( isset( $delegations[ $remote_id ] ) ) {
            continue; } // Already linked.

        $local = get_term_by( 'slug', $rt['slug'], $taxonomy );
        if ( $local && ! is_wp_error( $local ) ) {
            $existing_src = tconn_get_identity_source( (int) $local->term_id );
            // Only flag if not already delegated to this peer at all.
            if ( ! $existing_src || $existing_src['peer_site_slug'] !== $peer_site_slug ) {
                $conflicts[] = array(
                    'local_term_id' => (int) $local->term_id,
                    'slug'          => $rt['slug'],
                    'name'          => $local->name,
                );
            }
        }
    }

    return $conflicts;
}

// ==============================================================================
// RELATIONSHIP DELEGATION HELPERS
// ==============================================================================

/**
 * Fetch and register storage-only custom relationship type definitions from a peer HyperTaxonomy site.
 *
 * Built-in types and inclusion-based types are skipped — the former are universal,
 * the latter travel via htax_includes. Locally-created types (no source_site) are
 * never overwritten.
 *
 * @since 1.0.0
 * @param string $origin Peer site base URL.
 * @return array { synced: int, created: int, errors: string[] }
 */
function tconn_sv_sync_relationship_types( string $origin ): array {
    $result = array(
        'synced' => 0,
        'created' => 0,
        'errors' => array(),
    );

    if ( ! function_exists( 'htax_set_custom_relationship_type' )
         || ! function_exists( 'htax_get_relationship_type' ) ) {
        $result['errors'][] = __( 'HyperTaxonomy not active — cannot register remote relationship types.', 'termconnect' );
        return $result;
    }

    $url      = trailingslashit( $origin ) . 'wp-json/htax/v1/relationship-types';
    $response = wp_remote_get( $url, tconn_external_request_args( 15, tconn_external_peer_headers() ) );

    if ( is_wp_error( $response ) ) {
        $result['errors'][] = $response->get_error_message();
        return $result;
    }
    $status = wp_remote_retrieve_response_code( $response );
    if ( 200 !== $status ) {
        $result['errors'][] = 404 === $status
            ? __( 'Peer site does not have HyperTaxonomy active.', 'termconnect' )
            : __( 'Relationship types endpoint returned an unexpected status.', 'termconnect' );
        return $result;
    }

    $types = tconn_external_json_decode( wp_remote_retrieve_body( $response ) );
    if ( ! is_array( $types ) ) {
        return $result;
    }

    foreach ( $types as $type ) {
        $slug = sanitize_key( $type['slug'] ?? '' );
        if ( ! $slug ) {
            continue;
        }
        // Built-in types are universal — skip.
        if ( 'https://hypertaxonomy.org' === ( $type['namespace'] ?? '' ) ) {
            continue;
        }
        // Inclusion-based types travel via htax_includes — skip.
        if ( 'includes' === ( $type['core_type'] ?? null ) ) {
            continue;
        }

        $existing = htax_get_relationship_type( $slug );
        $is_new   = ! $existing;

        // Never overwrite locally-owned types (no source_site set).
        if ( $existing && empty( $existing['source_site'] ) ) {
            continue;
        }

        $r = htax_set_custom_relationship_type( $slug, array(
            'label'             => sanitize_text_field( $type['label'] ?? $slug ),
            'inverse_label'     => sanitize_text_field( $type['inverse_label'] ?? '' ),
            'description'       => sanitize_textarea_field( $type['description'] ?? '' ),
            'core_type'         => null,
            'symmetric'         => (bool) ( $type['symmetric'] ?? false ),
            'show_in_ui'        => (bool) ( $type['show_in_ui'] ?? true ),
            'source_taxonomies' => array_map( 'sanitize_key', (array) ( $type['source_taxonomies'] ?? array() ) ),
            'target_taxonomies' => array_map( 'sanitize_key', (array) ( $type['target_taxonomies'] ?? array() ) ),
            'source_site'       => esc_url_raw( $origin ),
        ), $is_new );

        if ( is_wp_error( $r ) && 'slug_exists' !== $r->get_error_code() ) {
            $result['errors'][] = $slug . ': ' . $r->get_error_message();
        } elseif ( $is_new ) {
            ++$result['created'];
        } else {
            ++$result['synced'];
        }
    }

    return $result;
}

/**
 * Write local relationship rows from htax_includes and htax_relationships fields
 * bundled in the peer collection response.
 *
 * Inclusion data (htax_includes) is written as generic `includes` rows.
 * Storage-only custom type data (htax_relationships) is written using the specific
 * type slug. Cross-taxonomy targets are only processed when $cross_taxonomy is true,
 * and only when the local target term is already delegated to the same peer.
 *
 * @since 1.0.0
 * @param array[] $remote_terms  Raw flat fetch results (with htax_includes + htax_relationships).
 * @param array   $delegations   remote_term_id => local_term_id for this sync run.
 * @param string  $taxonomy      Local taxonomy slug.
 * @param bool    $cross_taxonomy Whether to process cross-taxonomy relationships.
 * @param string  $peer_site_slug Peer link type slug that cross-taxonomy targets must be delegated to.
 * @return array { rows_written: int, errors: string[] }
 */
function tconn_sv_sync_relationship_rows( array $remote_terms, array $delegations, string $taxonomy, bool $cross_taxonomy, string $peer_site_slug ): array {
    $result = array(
        'rows_written' => 0,
        'errors' => array(),
    );

    if ( ! function_exists( 'htax_add_term_relationship' )
         || ! function_exists( 'htax_get_relationship_type' ) ) {
        return $result;
    }

    $origin = rtrim( tconn_peer_origin( $peer_site_slug ), '/' );

    foreach ( $remote_terms as $rt ) {
        $remote_id = (int) ( $rt['id'] ?? 0 );
        $local_id  = $delegations[ $remote_id ] ?? 0;
        if ( ! $local_id ) {
            continue;
        }

        // htax_includes: write as generic `includes` rows (same-taxonomy only).
        foreach ( (array) ( $rt['htax_includes'] ?? array() ) as $stub ) {
            $target_slug = $stub['slug'] ?? '';
            $target_tax  = $stub['taxonomy'] ?? $taxonomy;
            if ( ! $target_slug || $target_tax !== $taxonomy ) {
                continue;
            }
            $target_id = tconn_sv_delegated_target_id( $target_slug, $target_tax, $peer_site_slug );
            if ( ! $target_id ) {
                continue;
            }
            $r = htax_add_term_relationship( $local_id, $target_id, 'includes' );
            if ( ! is_wp_error( $r ) ) {
                ++$result['rows_written'];
            }
        }

        // htax_relationships: write storage-only custom type rows.
        foreach ( (array) ( $rt['htax_relationships'] ?? array() ) as $rel ) {
            $type_slug   = sanitize_key( $rel['relationship_type'] ?? '' );
            $target_slug = $rel['target_slug'] ?? '';
            $target_tax  = sanitize_key( $rel['target_taxonomy'] ?? $taxonomy );
            if ( ! $type_slug || ! $target_slug ) {
                continue;
            }
            $type_def = htax_get_relationship_type( $type_slug );
            if ( ! $type_def ) {
                continue; // type not registered locally yet
            }
            // Only types this peer defines (synced from it): a peer can't add relationships
            // of a type owned by this site or by another peer.
            if ( '' === $origin || rtrim( (string) ( $type_def['source_site'] ?? '' ), '/' ) !== $origin ) {
                continue;
            }

            $is_cross = ( $target_tax !== $taxonomy );
            if ( $is_cross && ! $cross_taxonomy ) {
                continue;
            }

            $target_id = tconn_sv_delegated_target_id( $target_slug, $target_tax, $peer_site_slug );
            if ( ! $target_id ) {
                continue;
            }

            $r = htax_add_term_relationship( $local_id, $target_id, $type_slug );
            if ( ! is_wp_error( $r ) ) {
                ++$result['rows_written'];
            }
        }
    }

    return $result;
}

/**
 * The local term a peer's relationship points to: the term with the remote slug in the
 * taxonomy, only when it is delegated to that peer under that slug. A local-only term
 * with the same slug, or one another vocabulary source claimed, gets no rows from this peer.
 *
 * @since 1.0.0
 * @param string $remote_slug    The target's slug on the peer.
 * @param string $taxonomy       Local taxonomy of the target.
 * @param string $peer_site_slug Peer link type slug.
 * @return int Local term ID, or 0.
 */
function tconn_sv_delegated_target_id( string $remote_slug, string $taxonomy, string $peer_site_slug ): int {
    $target = get_term_by( 'slug', $remote_slug, $taxonomy );
    if ( ! $target instanceof WP_Term ) {
        return 0;
    }
    $source = tconn_get_identity_source( (int) $target->term_id );
    if ( ! $source
         || ( $source['peer_site_slug'] ?? '' ) !== $peer_site_slug
         || ( $source['remote_slug'] ?? '' ) !== $remote_slug ) {
        return 0;
    }
    return (int) $target->term_id;
}

/**
 * Detect local relationship rows (using origin-owned custom types) that no longer
 * appear in the remote htax_relationships data for this sync run, and record them
 * in _tconn_rel_sync_issues term meta.
 *
 * Meta is keyed by "{peer_site_slug}:{rel_type}:{target_term_id}". On each call all
 * entries for $peer_site_slug are replaced — resolved rows vanish automatically.
 * detected_at is preserved from prior entries; last_checked is updated each run.
 *
 * @since 1.0.0
 * @param array[] $remote_terms  Flat remote term list (with htax_relationships field).
 * @param array   $delegations   remote_term_id => local_term_id for this sync run.
 * @param string  $peer_site_slug       Peer link type slug.
 * @param string  $origin        Peer site base URL.
 * @param string  $taxonomy      Local taxonomy slug (default target taxonomy).
 * @return int Number of terms that have at least one stale row after this run.
 */
function tconn_sv_flag_stale_relationship_rows( array $remote_terms, array $delegations, string $peer_site_slug, string $origin, string $taxonomy ): int {
    if ( ! function_exists( 'htax_get_registered_relationship_types' ) || empty( $delegations ) ) {
        return 0;
    }

    // 1. Collect type slugs owned by the origin peer.
    $origin_type_slugs = array();
    foreach ( htax_get_registered_relationship_types() as $slug => $def ) {
        if ( isset( $def['source_site'] ) && rtrim( $def['source_site'], '/' ) === rtrim( $origin, '/' ) ) {
            $origin_type_slugs[] = $slug;
        }
    }
    if ( empty( $origin_type_slugs ) ) {
        return 0;
    }

    global $wpdb;
    $local_ids_list    = array_unique( array_values( $delegations ) );
    $id_placeholders   = implode( ',', array_fill( 0, count( $local_ids_list ), '%d' ) );
    $type_placeholders = implode( ',', array_fill( 0, count( $origin_type_slugs ), '%s' ) );
    $origin_type_index = array_flip( $origin_type_slugs );

    // 2. Build expected set: rows that *should* exist based on remote htax_relationships data.
    $expected = array(); // [ local_id ][ type_slug ][ target_local_id ] = true
    foreach ( $remote_terms as $rt ) {
        $remote_id = (int) ( $rt['id'] ?? 0 );
        $local_id  = $delegations[ $remote_id ] ?? 0;
        if ( ! $local_id ) {
            continue;
        }
        foreach ( (array) ( $rt['htax_relationships'] ?? array() ) as $rel ) {
            $type_slug   = sanitize_key( $rel['relationship_type'] ?? '' );
            $target_slug = $rel['target_slug'] ?? '';
            $target_tax  = sanitize_key( $rel['target_taxonomy'] ?? $taxonomy );
            if ( ! $type_slug || ! $target_slug || ! isset( $origin_type_index[ $type_slug ] ) ) {
                continue;
            }
            $target = get_term_by( 'slug', $target_slug, $target_tax );
            if ( ! $target || is_wp_error( $target ) ) {
                continue;
            }
            $expected[ $local_id ][ $type_slug ][ (int) $target->term_id ] = true;
        }
    }

    // 3. Query local rows for delegated terms using origin-owned types.
    $ht_table = $wpdb->prefix . 'htax_term_relationships';
    $rows     = $wpdb->get_results( $wpdb->prepare(
        "SELECT source_term_id, relationship_type, target_term_id
         FROM {$ht_table}
         WHERE source_term_id IN ({$id_placeholders})
           AND relationship_type IN ({$type_placeholders})",
        ...array_merge( $local_ids_list, $origin_type_slugs )
    ) );

    // 4. Find stale rows: exist locally but absent from expected set.
    $stale_by_term = array(); // local_term_id => [ ['type' => slug, 'target' => id], ... ]
    foreach ( $rows as $row ) {
        $lid  = (int) $row->source_term_id;
        $type = $row->relationship_type;
        $tid  = (int) $row->target_term_id;
        if ( ! isset( $expected[ $lid ][ $type ][ $tid ] ) ) {
            $stale_by_term[ $lid ][] = array(
                'type' => $type,
                'target' => $tid,
            );
        }
    }

    // 5. Load existing _tconn_rel_sync_issues for all delegated terms in one query.
    $existing_by_term = array();
    $meta_rows        = $wpdb->get_results( $wpdb->prepare(
        "SELECT term_id, meta_value FROM {$wpdb->termmeta}
         WHERE meta_key = %s AND term_id IN ({$id_placeholders})",
        ...array_merge( array( TCONN_META_REL_SYNC_ISSUES ), $local_ids_list )
    ) );
    foreach ( $meta_rows as $mr ) {
        $val = maybe_unserialize( $mr->meta_value );
        if ( is_array( $val ) ) {
            $existing_by_term[ (int) $mr->term_id ] = $val;
        }
    }

    // Determine which terms need updating: those with new stale rows or prior peer_site_slug entries.
    $peer_prefix             = $peer_site_slug . ':';
    $terms_with_prior_issues = array();
    foreach ( $existing_by_term as $lid => $issues ) {
        foreach ( array_keys( $issues ) as $k ) {
            if ( 0 === strpos( $k, $peer_prefix ) ) {
                $terms_with_prior_issues[ $lid ] = true;
                break;
            }
        }
    }
    $terms_to_update = array_unique( array_merge(
        array_keys( $stale_by_term ),
        array_keys( $terms_with_prior_issues )
    ) );

    // 6. Write updated meta for each affected term.
    $now            = time();
    $affected_count = 0;

    foreach ( $terms_to_update as $lid ) {
        $existing = $existing_by_term[ $lid ] ?? array();

        // Keep entries from other sources; replace all entries for this peer_site_slug.
        $new_issues = array();
        foreach ( $existing as $k => $v ) {
            if ( 0 !== strpos( $k, $peer_prefix ) ) {
                $new_issues[ $k ] = $v;
            }
        }

        foreach ( $stale_by_term[ $lid ] ?? array() as $stale ) {
            $key                = $peer_site_slug . ':' . $stale['type'] . ':' . $stale['target'];
            $new_issues[ $key ] = array(
                'peer_site_slug'           => $peer_site_slug,
                'relationship_type' => $stale['type'],
                'target_term_id'    => $stale['target'],
                'detected_at'       => $existing[ $key ]['detected_at'] ?? $now,
                'last_checked'      => $now,
            );
        }

        if ( empty( $new_issues ) ) {
            delete_term_meta( $lid, TCONN_META_REL_SYNC_ISSUES );
        } else {
            update_term_meta( $lid, TCONN_META_REL_SYNC_ISSUES, $new_issues );
            ++$affected_count;
        }
    }

    return $affected_count;
}

// ==============================================================================
// CRON — sync all sources on their configured schedule
// ==============================================================================

add_action( 'tconn_sync_shared_vocabularies', 'tconn_cron_sync_shared_vocabularies' );

/**
 * Cron callback: sync each active shared vocabulary source whose interval has passed.
 *
 * Bails out after TCONN_CRON_TIME_BUDGET wall-clock seconds rather than syncing every due
 * source in one tick: each sync is a series of synchronous HTTP requests, and several
 * sources coming due on the same tick could otherwise hit max_execution_time mid-run.
 * Sources not reached this tick are simply synced on the next tick — nothing here is a
 * queue that loses entries by being skipped.
 *
 * @since 1.0.0
 */
function tconn_cron_sync_shared_vocabularies(): void {
    $sources = tconn_sv_sort_sources( get_option( 'tconn_shared_vocabularies', array() ) );
    if ( empty( $sources ) ) {
        return;
    }

    $deadline = time() + TCONN_CRON_TIME_BUDGET;

    foreach ( $sources as $source ) {
        if ( time() >= $deadline ) {
            break;
        }

        if ( ( $source['status'] ?? 'active' ) !== 'active' ) {
            continue;
        }

        $interval     = $source['sync_interval'] ?? 'daily';
        $last_sync    = (int) ( $source['last_sync'] ?? 0 );
        $interval_sec = 'twicedaily' === $interval ? 43200 : ( 'weekly' === $interval ? 604800 : 86400 );

        if ( time() - $last_sync < $interval_sec ) {
            continue;
        }

        tconn_sv_sync_source( $source );
    }
}
