<?php
/**
 * Term edit screen — External Links field.
 *
 * Renders the External Links section on taxonomy term add/edit screens at
 * priority 20: outside HyperTaxonomy's collapsible div (which closes at priority 19)
 * and before ATCF's Locations section (priority 99).
 *
 * @package TermConnect
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================================
// ASSETS
// ============================================================================

/**
 * Enqueue the TermConnect term-edit stylesheet on taxonomy term add/edit screens for
 * TermConnect-enabled taxonomies. Works whether or not HyperTaxonomy is active.
 *
 * @since 1.0.0
 *
 * @param string $hook Current admin page hookname.
 */
function tconn_enqueue_term_edit_css( string $hook ): void {
    if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
        return;
    }
    $taxonomy = sanitize_key( wp_unslash( $_GET['taxonomy'] ?? '' ) );
    if ( $taxonomy && ! in_array( $taxonomy, TConn_Settings::get_enabled_taxonomies(), true ) ) {
        return;
    }
    wp_enqueue_style(
        'tconn-term-edit',
        TCONN_PLUGIN_URL . 'assets/css/tconn-term-edit.css',
        array(),
        TCONN_VERSION
    );
    wp_enqueue_script(
        'tconn-term-edit',
        TCONN_PLUGIN_URL . 'assets/js/tconn-term-edit.js',
        array( 'jquery' ),
        TCONN_VERSION,
        true
    );
    wp_localize_script( 'tconn-term-edit', 'tconnDiI18n', array(
        'loading'       => __( 'Looking up…', 'termconnect' ),
        'delegating'    => __( 'Delegating…', 'termconnect' ),
        'refreshing'    => __( 'Refreshing…', 'termconnect' ),
        'error'         => __( 'Request failed.', 'termconnect' ),
        'notFound'      => __( 'No term with this slug found on the selected peer site.', 'termconnect' ),
        /* translators: %1$s: "Yes" or "No" for the sync name, %2$s: "Yes" or "No" for the sync description */
        'svConflict'    => __( 'A Shared Vocabulary for this peer site already exists with: sync name: %1$s, sync description: %2$s.', 'termconnect' ),
        'joinExistingSv' => __( 'Add to existing Shared Vocabulary', 'termconnect' ),
        'createNewSv'   => __( 'Create new Shared Vocabulary', 'termconnect' ),
        'yes'           => __( 'yes', 'termconnect' ),
        'no'            => __( 'no', 'termconnect' ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'tconn_enqueue_term_edit_css' );

// Register Delegated Identity and External Links fields on term add/edit screens.
// Priority 9 fires before HyperTaxonomy's collapsible start (also priority 9) because
// TC's init:15 runs before HT's init:999 — same-priority hooks execute FIFO.
// This places both panels after Term Groups (HT priority 8) and before the collapsible.
add_action( 'init', static function () {
    foreach ( TConn_Settings::get_enabled_taxonomies() as $taxonomy ) {
        add_action( "{$taxonomy}_edit_form_fields", 'tconn_add_delegated_identity_field', 9 );
        add_action( "{$taxonomy}_add_form_fields", 'tconn_add_external_links_field', 9 );
        add_action( "{$taxonomy}_edit_form_fields", 'tconn_add_external_links_field', 9 );
    }
}, 15 );

/**
 * Output Quick Edit read-only behavior for delegated terms.
 *
 * Runs in admin_footer on the term list page (edit-tags.php). Queries the
 * delegation status of all terms visible in the current taxonomy and emits a
 * small JS snippet that locks slug/name/description in the Quick Edit form
 * when the edited term is delegated with the corresponding sync flag set.
 *
 * @since 1.0.0
 */
function tconn_quick_edit_delegation_script(): void {
    $taxonomy = sanitize_key( wp_unslash( $_GET['taxonomy'] ?? 'post_tag' ) );
    if ( ! in_array( $taxonomy, TConn_Settings::get_enabled_taxonomies(), true ) ) {
        return;
    }

    global $wpdb;
    // Join with wp_term_taxonomy to filter by taxonomy at the SQL level, avoiding
    // a per-row get_term() call for each delegated term across all taxonomies.
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT tm.term_id, tm.meta_value
         FROM {$wpdb->termmeta} tm
         INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
         WHERE tm.meta_key = %s AND tt.taxonomy = %s",
        TCONN_META_IDENTITY_SOURCE,
        $taxonomy
    ) );

    $data = array();
    foreach ( $rows as $row ) {
        $src = maybe_unserialize( $row->meta_value );
        if ( ! is_array( $src ) ) {
            continue;
        }
        $data[ (int) $row->term_id ] = array(
            'sync_name'        => ! isset( $src['sync_name'] ) || ! empty( $src['sync_name'] ),
            'sync_description' => ! isset( $src['sync_description'] ) || ! empty( $src['sync_description'] ),
        );
    }

    if ( empty( $data ) ) {
        return;
    }
    ?>
    <?php ob_start(); ?>
    (function(){
        var tconnDelegated = <?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
        // Use a delegated click handler + setTimeout(0) rather than patching
        // inlineEditTax.edit, because the first-click open triggers a focus() call
        // synchronously inside inlineEditTax.edit that can race with prop('readonly').
        // setTimeout(0) defers our lock until after the entire click-handler stack
        // (including focus events) settles, guaranteeing consistent first-click behavior.
        jQuery( document ).on( 'click', '.editinline', function () {
            if ( typeof inlineEditTax === 'undefined' ) { return; }
            var termId = parseInt( inlineEditTax.getId( this ), 10 );
            var info   = tconnDelegated[ termId ];
            if ( ! info ) { return; }
            setTimeout( function () {
                // Target the live clone (#edit-{id}), not the hidden template (#inline-edit).
                // WordPress clones the template and renames it before showing it, so locking
                // the template only takes effect on the *next* clone (explaining the one-click lag).
                var $form  = jQuery( '#edit-' + termId );
                var locked = { background: '#f0f0f1', cursor: 'not-allowed' };
                $form.find( '[name="slug"]' ).prop( 'readonly', true ).css( locked );
                if ( info.sync_name ) {
                    $form.find( '[name="name"]' ).prop( 'readonly', true ).css( locked );
                }
                if ( info.sync_description ) {
                    $form.find( '[name="description"]' ).prop( 'readonly', true ).css( locked );
                }
            }, 0 );
        } );
    })();
    <?php tconn_add_inline_script( 'quick-edit-delegation', ob_get_clean() ); ?>
    <?php
}
add_action( 'admin_footer-edit-tags.php', 'tconn_quick_edit_delegation_script' );

// ============================================================================

/**
 * Render the "External Links" section on HT-enabled term edit screens.
 *
 * Shows existing links as editable rows with a clear (×) button.
 * A dropdown-based "Add external link" row lets the user add types one at a time;
 * the ID field is required when a type is chosen, preventing blank saves.
 * The "Add" button is hidden when all enabled types already have values.
 *
 * @since 1.0.0
 * @param WP_Term|string $term Term object (edit form) or taxonomy slug (add form).
 */
function tconn_add_external_links_field( $term ): void {
    $taxonomy = is_object( $term ) ? $term->taxonomy : $term;
    // Saving the links needs manage_term_links (tconn_save_term_links()); the term screens
    // themselves already require the right to edit or add the term.
    if ( 'htax_group' === $taxonomy || ! current_user_can( 'manage_term_links' ) ) {
        return;
    }
    $enabled_types = tconn_get_enabled_link_types_for_taxonomy( $taxonomy );
    // Alphabetical by label, but link types flagged 'sort_last' (e.g. the "Local
    // site" pseudo-peer) are kept at the bottom of the list.
    uasort(
        $enabled_types,
        static function ( $a, $b ) {
            $a_last = ! empty( $a['sort_last'] );
            $b_last = ! empty( $b['sort_last'] );
            if ( $a_last !== $b_last ) {
                return $a_last ? 1 : -1;
            }
            return strcmp( $a['label'] ?? '', $b['label'] ?? '' );
        }
    );
    if ( empty( $enabled_types ) ) {
        // TermConnect is enabled for this taxonomy but no link types are active yet.
        // Show a prompt to admins so they know what to do; skip for non-admins.
        if ( current_user_can( 'manage_options' ) && is_object( $term ) ) {
            $url = admin_url( 'admin.php?page=tconn-peer-sites' );
            ?>
            <tr class="form-field">
                <th scope="row"><?php esc_html_e( 'External Links', 'termconnect' ); ?></th>
                <td>
                    <p class="description">
                        <?php esc_html_e( 'External Links connect this term to entries in external services (Wikidata, Wikipedia, etc.) and peer WordPress sites. These identifiers enable cross-site post discovery, synonym matching, and "See also" links on term archives.', 'termconnect' ); ?>
                    </p>
                    <p class="description" style="margin-top:4px;">
                        <?php
                        printf(
                            /* translators: %s: link to Peer Sites admin page */
                            esc_html__( 'No link types are enabled yet. %s to enable Wikidata, Wikipedia, or other external identifier types.', 'termconnect' ),
                            '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Configure Peer Sites', 'termconnect' ) . '</a>'
                        );
                        ?>
                    </p>
                </td>
            </tr>
            <?php
        }
        return;
    }

    $term_id       = is_object( $term ) ? $term->term_id : 0;
    $is_edit       = $term_id > 0;
    $existing_data = $is_edit ? tconn_get_term_links_data( $term_id ) : array();
    $delegated     = $is_edit && null !== tconn_get_identity_source( $term_id );

    // Collect delegated links for the read-only section and suppression check.
    $delegated_links_data = array();
    $suppressed_slugs     = array();
    if ( $delegated && $is_edit ) {
        $raw_delegated = get_term_meta( $term_id, TCONN_META_DELEGATED_LINKS_DATA, true );
        if ( is_array( $raw_delegated ) ) {
            $delegated_links_data = $raw_delegated;
        }
        // Determine which local links are suppressed: delegated entry on same site but different URL.
        foreach ( $existing_data as $slug => $meta ) {
            $type      = tconn_get_link_type( $slug );
            $prefix    = $type ? ( $type['uri_prefix'] ?? '' ) : '';
            $local_url = tconn_get_link_uri( $slug, $meta['id'], $taxonomy );
            if ( null === $local_url || '' === $prefix ) {
                continue;
            }
            foreach ( $delegated_links_data as $dentry ) {
                if ( empty( $dentry['url'] ) ) {
                    continue;
                }
                if ( 0 === strpos( $dentry['url'], $prefix ) && $dentry['url'] !== $local_url ) {
                    $suppressed_slugs[ $slug ] = true;
                    break;
                }
            }
        }
    }

    // Split into existing (have a value) and unused (no value yet).
    $set_types    = array_filter( $enabled_types, fn( $slug ) => ! empty( $existing_data[ $slug ] ), ARRAY_FILTER_USE_KEY );
    $unused_types = array_filter( $enabled_types, fn( $slug ) => empty( $existing_data[ $slug ] ), ARRAY_FILTER_USE_KEY );

    // Skip rendering if the add form has no enabled types.
    if ( ! $is_edit && empty( $enabled_types ) ) {
        return;
    }

    if ( $is_edit ) {
        ?>
        <tr id="tconn-external-links" class="form-field tconn-external-links-field">
            <th scope="row" valign="top">
                <label><?php esc_html_e( 'External Links', 'termconnect' ); ?></label>
            </th>
            <td>
        <?php
    } else {
        ?>
        <div id="tconn-external-links" class="form-field tconn-external-links-field">
            <label><?php esc_html_e( 'External Links', 'termconnect' ); ?></label>
        <?php
    }
    ?>
                <input type="hidden" name="tconn_links_present" value="1">
                <?php
                $tconn_links_dd_id = 'tconn-links-dd';
                ?>
                <div class="tconn-links-container">
                <?php
                // Build combined pill array (local + delegated-only), sorted alphabetically.
                $local_pill_urls = array();
                foreach ( $set_types as $slug => $type ) {
                    $meta = $existing_data[ $slug ] ?? array();
                    $u    = tconn_get_link_uri( $slug, $meta['id'] ?? '', $taxonomy );
                    if ( $u ) {
                        $local_pill_urls[ $u ] = true;
                    }
                }
                // URL set for exact-match overlap detection (local URL == delegated URL).
                $delegated_url_set = array();
                foreach ( $delegated_links_data as $dentry ) {
                    if ( ! empty( $dentry['url'] ) ) {
                        $delegated_url_set[ $dentry['url'] ] = true;
                    }
                }
                $all_pills = array();
                foreach ( $set_types as $slug => $type ) {
                    $meta            = $existing_data[ $slug ] ?? array();
                    $current_id      = $meta['id'] ?? '';
                    $current_label   = $meta['label'] ?? '';
                    $current_fetched = (int) ( $meta['fetched_at'] ?? 0 );
                    $is_feed         = ( $type['platform'] ?? '' ) === 'feed';
                    $display_id      = $is_feed ? tconn_feed_display_identifier( $current_id ) : $current_id;
                    $preview_url     = tconn_get_link_uri( $slug, $current_id, $taxonomy )
                        ?? ( $is_feed ? ( tconn_external_get_site_origin( $type['uri_prefix'] ?? '' ) ?: null ) : null );
                    $pill_prefix     = tconn_link_type_display_prefix( $type, $taxonomy );
                    $is_suppressed   = isset( $suppressed_slugs[ $slug ] );
                    $all_pills[]     = array(
                        'kind'                => 'local',
                        'sort_key'            => strtolower( $type['label'] ),
                        'slug'                => $slug,
                        'type'                => $type,
                        'current_id'          => $current_id,
                        'current_label'       => $current_label,
                        'current_fetched'     => $current_fetched,
                        'display_id'          => $display_id,
                        'preview_url'         => $preview_url,
                        'pill_prefix'         => $pill_prefix,
                        'is_suppressed'       => $is_suppressed,
                        'has_delegated_match' => $preview_url && isset( $delegated_url_set[ $preview_url ] ),
                    );
                }
                foreach ( $delegated_links_data as $dentry ) {
                    $durl   = (string) ( $dentry['url'] ?? '' );
                    $dlabel = (string) ( $dentry['label'] ?? '' );
                    $dtype  = (string) ( $dentry['type_label'] ?? '' );
                    if ( '' === $durl || isset( $local_pill_urls[ $durl ] ) ) {
                        continue;
                    }
                    $display_label = '' === $dlabel ? $durl : ( '' !== $dtype ? $dtype . ': ' . $dlabel : $dlabel );
                    $all_pills[]   = array(
                        'kind'          => 'delegated',
                        'sort_key'      => strtolower( $display_label ),
                        'durl'          => $durl,
                        'display_label' => $display_label,
                    );
                }
                usort( $all_pills, fn( $a, $b ) => strcmp( $a['sort_key'], $b['sort_key'] ) );
                foreach ( $all_pills as $pill_data ) :
                    if ( 'local' === $pill_data['kind'] ) :
                        $slug                = $pill_data['slug'];
                        $type                = $pill_data['type'];
                        $current_id          = $pill_data['current_id'];
                        $current_label       = $pill_data['current_label'];
                        $current_fetched     = $pill_data['current_fetched'];
                        $display_id          = $pill_data['display_id'];
                        $preview_url         = $pill_data['preview_url'];
                        $pill_prefix         = $pill_data['pill_prefix'];
                        $is_suppressed       = $pill_data['is_suppressed'];
                        $has_delegated_match = $pill_data['has_delegated_match'];
                        ?>
                <span class="tconn-link-pill tconn-link-pill-local<?php echo $is_suppressed ? ' tconn-link-pill-suppressed' : ''; ?>"
                      data-slug="<?php echo esc_attr( $slug ); ?>"
                      data-label="<?php echo esc_attr( $type['label'] ); ?>"
                      data-platform="<?php echo esc_attr( $type['platform'] ?? 'other' ); ?>"
                      data-prefix="<?php echo esc_attr( $pill_prefix ); ?>"
                        <?php echo $has_delegated_match ? 'data-has-delegated="1"' : ''; ?>
                        <?php echo $is_suppressed ? 'title="' . esc_attr( __( 'Overridden by delegated link', 'termconnect' ) ) . '"' : ''; ?>>
                        <?php if ( $preview_url ) : ?>
                    <a href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener noreferrer"
                       style="color:inherit;text-decoration:none" title="<?php echo esc_attr( $preview_url ); ?>">
                            <?php echo esc_html( $type['label'] ); ?>: <?php echo esc_html( $display_id ); ?>&nbsp;&#x2197;
                    </a>
                    <?php else : ?>
                        <?php echo esc_html( $type['label'] ); ?>: <?php echo esc_html( $display_id ); ?>&nbsp;&#x2197;
                    <?php endif; ?>
                    <button type="button" class="tconn-link-pill-remove"
                            aria-label="<?php /* translators: %s: link type label */ echo esc_attr( sprintf( __( 'Remove %s link', 'termconnect' ), $type['label'] ) ); ?>"
                            tabindex="-1">&times;</button>
                    <input type="hidden" name="tconn_links[<?php echo esc_attr( $slug ); ?>]"
                           value="<?php echo esc_attr( $current_id ); ?>">
                    <input type="hidden" name="tconn_link_labels[<?php echo esc_attr( $slug ); ?>]"
                           value="<?php echo esc_attr( $current_label ); ?>">
                    <input type="hidden" name="tconn_link_fetched[<?php echo esc_attr( $slug ); ?>]"
                           value="<?php echo esc_attr( (string) $current_fetched ); ?>">
                </span>
                        <?php
                    else :
                        $durl          = $pill_data['durl'];
                        $display_label = $pill_data['display_label'];
                        ?>
                <span class="tconn-link-pill tconn-link-pill-delegated"
                      title="<?php echo esc_attr( __( 'Delegated (read-only)', 'termconnect' ) . ' — ' . $durl ); ?>">
                    <a href="<?php echo esc_url( $durl ); ?>" target="_blank" rel="noopener noreferrer"
                       style="color:inherit;text-decoration:none">
                        <?php echo esc_html( $display_label ); ?>&nbsp;&#x2197;
                    </a>
                </span>
                        <?php
                    endif;
                endforeach;
                ?>
                <button type="button"
                        class="tconn-links-add-btn"
                        data-dropdown="<?php echo esc_attr( $tconn_links_dd_id ); ?>"
                        title="<?php esc_attr_e( 'Add external link', 'termconnect' ); ?>"
                        <?php echo empty( $unused_types ) ? 'style="display:none"' : ''; ?>>
                    <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php esc_html_e( 'Add external link', 'termconnect' ); ?></span>
                </button>
                </div><!-- /.tconn-links-container -->
                <p class="description" style="margin:4px 0 0;">
                <?php
                $msg = __( 'Link this term to external services (Wikidata, Wikipedia, etc.) and peer WordPress sites. These identifiers power cross-site post discovery, synonym matching, and "See also" links on term archives.', 'termconnect' );
                echo esc_html( $msg );
                ?>
                </p>
                <!-- Single-select dropdown: click a type, then enter its ID -->
                <div id="<?php echo esc_attr( $tconn_links_dd_id ); ?>" class="tconn-links-dropdown" style="display:none;min-width:280px">
                    <div class="tconn-links-dd-header" style="display:none;padding:3px 6px 3px;border-bottom:1px solid #f0f0f1">
                        <button type="button" class="button-link tconn-links-dd-back-btn" style="padding:3px 6px;font-size:12px">
                            &larr; <?php esc_html_e( 'Back', 'termconnect' ); ?>
                        </button>
                    </div>
                    <?php
                    foreach ( $enabled_types as $slug => $type ) :
                        $is_set         = isset( $set_types[ $slug ] );
                        $platform       = $type['platform'] ?? 'other';
                        $suggest_action = '';
                        $suggest_free   = false;
                        if ( 'wordpress' === $platform ) {
                            $suggest_action = tconn_taxonomy_peer_authors( $taxonomy )
                                ? 'tconn_wp_peer_author_suggest'
                                : 'tconn_wp_peer_suggest';
                        } elseif ( 'other' === $platform ) {
                            $suggest_cfg = tconn_get_suggest_config( $slug, $taxonomy );
                            if ( null !== $suggest_cfg ) {
                                $suggest_action = 'tconn_peer_site_identifier_suggest';
                                $suggest_free   = ! empty( $suggest_cfg['free_text'] );
                            }
                        }
                        ?>
                    <div class="tconn-links-dd-row"
                         data-slug="<?php echo esc_attr( $slug ); ?>"
                         data-label="<?php echo esc_attr( $type['label'] ); ?>"
                         data-platform="<?php echo esc_attr( $platform ); ?>"
                         data-prefix="<?php echo esc_attr( tconn_link_type_display_prefix( $type, $taxonomy ) ); ?>"
                         <?php
                            if ( 'feed' === $platform ) :
                                ?>
                                data-site-url="<?php echo esc_attr( tconn_external_get_site_origin( $type['uri_prefix'] ?? '' ) ); ?>"<?php endif; ?>
                         <?php echo $is_set ? 'style="display:none"' : ''; ?>>
                        <div class="tconn-links-dd-typerow-label" style="display:flex;align-items:center;padding:5px 10px;cursor:pointer">
                            <span style="flex:1;white-space:nowrap"><?php echo esc_html( $type['label'] ); ?></span>
                            <span style="color:#8c8f94;font-size:14px">&#x203A;</span>
                        </div>
                        <div class="tconn-links-dd-input-area" style="display:none;padding:4px 10px 8px">
                            <?php if ( 'feed' === $platform ) : ?>
                            <button type="button" class="tconn-feed-pick-btn button button-small"
                                    data-peer-site-slug="<?php echo esc_attr( $slug ); ?>">
                                <?php esc_html_e( 'Pick category…', 'termconnect' ); ?>
                            </button>
                            <span class="tconn-feed-selected-label" style="display:none;font-size:12px;color:#555;margin-left:6px"></span>
                            <input type="hidden" class="tconn-links-dd-input" name="" disabled>
                            <div class="tconn-feed-picker-panel" style="display:none;margin-top:6px">
                                <input type="search" class="tconn-feed-filter" placeholder="<?php esc_attr_e( 'Filter categories…', 'termconnect' ); ?>"
                                       style="width:100%;margin-bottom:4px">
                                <div class="tconn-feed-category-list" style="max-height:180px;overflow-y:auto;border:1px solid #ddd;background:#fff;padding:4px 0"></div>
                                <button type="button" class="tconn-feed-refresh button-link" data-peer-site-slug="<?php echo esc_attr( $slug ); ?>"
                                        style="margin-top:5px;font-size:11px">
                                    &#x21bb; <?php esc_html_e( 'Refresh from feed', 'termconnect' ); ?>
                                </button>
                            </div>
                            <?php else : ?>
                            <input type="text"
                                   class="tconn-links-dd-input"
                                   name=""
                                   placeholder="<?php esc_attr_e( 'ID', 'termconnect' ); ?>"
                                   data-suggest-action="<?php echo esc_attr( $suggest_action ); ?>"
                                   data-suggest-free="<?php echo $suggest_free ? '1' : '0'; ?>"
                                   data-peer-site-slug="<?php echo esc_attr( $slug ); ?>"
                                   style="width:100%;box-sizing:border-box"
                                   data-ac-selected="0"
                                   disabled>
                            <div class="tconn-links-dd-preview" style="font-size:11px;color:#666;margin-top:2px;display:none"></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php
                $tconn_tax = is_object( $term ) ? $term->taxonomy : ( is_string( $term ) ? $term : '' );
                tconn_enqueue_page_script( 'term-edit-links', 'tconnTermEditLinks', array(
                    'dropdownId'       => $tconn_links_dd_id,
                    'suggestNonce'     => wp_create_nonce( 'tconn-link-suggest' ),
                    'taxonomy'         => $tconn_tax,
                    'loading'          => esc_html__( 'Loading…', 'termconnect' ),
                    'noCategories'     => esc_html__( 'No categories found. Check the feed URL and try refreshing.', 'termconnect' ),
                    'categoriesFailed' => esc_html__( 'Failed to load categories.', 'termconnect' ),
                    'noMatches'        => esc_html__( 'No matches.', 'termconnect' ),
                ) );
                ?>
    <?php if ( $is_edit ) : ?>
            </td>
        </tr>
        <?php tconn_render_suggested_links_panel( $term ); ?>
    <?php else : ?>
        </div>
    <?php endif; ?>
    <?php
}

/**
 * Render the collapsible "Suggested identifiers" panel on the term edit screen.
 *
 * Shows pending tconn_suggested_link comments for this term and Accept/Dismiss actions.
 * Only shown to users who can manage the term's links, on existing terms that are in an
 * enabled taxonomy.
 *
 * @since 1.0.0
 * @param WP_Term $term Term object.
 */
function tconn_render_suggested_links_panel( WP_Term $term ): void {
    if ( ! current_user_can( 'manage_term_links' ) || ! current_user_can( 'edit_term', $term->term_id ) ) {
        return;
    }

    $suggestions = get_comments( array(
        'type'       => 'tconn_suggested_link',
        'meta_key'   => TCONN_META_SUGGESTION_TERM_ID,
        'meta_value' => (string) $term->term_id,
        'status'     => 'hold',
        'orderby' => 'comment_date',
        'order'   => 'DESC',
        'number'  => 20,
    ) );

    if ( empty( $suggestions ) ) {
        return;
    }
    ?>
    <tr class="form-field">
        <th scope="row"><?php esc_html_e( 'Suggested identifiers', 'termconnect' ); ?></th>
        <td>
            <details>
                <summary style="cursor:pointer;user-select:none">
                    <?php
                    printf(
                        /* translators: %d: number of pending suggestions */
                        esc_html( _n( '%d pending suggestion', '%d pending suggestions', count( $suggestions ), 'termconnect' ) ),
                        count( $suggestions )
                    );
                    ?>
                </summary>
                <ul style="margin:.5em 0 0;padding:0;list-style:none">
                    <?php
                    foreach ( $suggestions as $sug ) :
                        $url         = $sug->comment_author_url;
                        $match       = function_exists( 'tconn_suggested_link_match_url' ) ? tconn_suggested_link_match_url( $url ) : null;
                        $link_exists = $match && function_exists( 'tconn_suggested_link_exists' ) && tconn_suggested_link_exists( $term->term_id, $match['peer_site_slug'], $match['value'] );
                        ?>
                    <li style="margin:.4em 0;padding:.4em 0;border-bottom:1px solid #f0f0f1">
                        <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a>
                        <?php if ( $match ) : ?>
                            <span style="color:#2271b1;margin-left:6px"><?php echo esc_html( $match['label'] . ': ' . $match['value'] ); ?></span>
                        <?php endif; ?>
                        <?php if ( $sug->comment_content ) : ?>
                            <span style="color:#555;margin-left:6px;font-style:italic"><?php echo esc_html( $sug->comment_content ); ?></span>
                        <?php endif; ?>
                        &nbsp;
                        <?php
                        if ( ! $link_exists && $match ) :
                            $accept_url = tconn_suggested_link_accept_url( $term, $match );
                            ?>
                        <a href="<?php echo esc_url( $accept_url ); ?>" class="button button-small"><?php esc_html_e( 'Accept', 'termconnect' ); ?></a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'comment.php?action=trash&c=' . $sug->comment_ID ), "trash-comment_$sug->comment_ID" ) ); ?>"
                           class="button button-small" style="margin-left:4px"><?php esc_html_e( 'Dismiss', 'termconnect' ); ?></a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </td>
    </tr>
    <?php
}
