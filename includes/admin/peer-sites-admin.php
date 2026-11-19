<?php
/**
 * Peer Sites Admin — Terms → TermConnect Peer Sites
 *
 * List table, add/edit form, and action handlers for managing link type
 * definitions (namespaces). Built-in types can be enabled/disabled but not
 * deleted; custom types can be added, edited, and deleted.
 *
 * @package TermConnect
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Render a group of taxonomy checkboxes for link type forms.
 *
 * @since 1.0.0
 *
 * @param string   $name     Input name (array, e.g. 'tconn_lt_taxonomies').
 * @param string[] $selected Currently selected taxonomy slugs.
 * @param string[] $options  Available taxonomies: slug → label.
 */
function tconn_render_taxonomy_checkboxes( string $name, array $selected, array $options ): void {
    foreach ( $options as $slug => $label ) {
        printf(
            '<label style="display:inline-block;margin-right:12px;">'
            . '<input type="checkbox" name="%s[]" value="%s"%s> %s'
            . '</label>',
            esc_attr( $name ),
            esc_attr( $slug ),
            in_array( $slug, $selected, true ) ? ' checked' : '',
            esc_html( $label )
        );
    }
}

// ==============================================================================
// MENU REGISTRATION
// ==============================================================================

// Menu registration is handled by TConn_Admin::register_menus() — no duplicate add_action here.
// parent_file / submenu_file / current_screen are handled automatically since the page is
// registered under the detected Terms parent menu slug.

// ==============================================================================
// AJAX HANDLERS
// ==============================================================================

/**
 * Count term meta rows that would be deleted if the given taxonomy restrictions are applied.
 *
 * Expects POST: tconn_peer_site_slug, tconn_lt_taxonomies[], nonce.
 * Returns JSON: { count: N }
 *
 * @since 1.0.0
 */
function tconn_ajax_peer_site_count_ineligible(): void {
    check_ajax_referer( 'tconn_peer_site_edit', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ), 403 );
    }

    global $wpdb;

    $slug = isset( $_POST['tconn_peer_site_slug'] ) ? sanitize_key( wp_unslash( $_POST['tconn_peer_site_slug'] ) ) : '';
    if ( ! $slug ) {
        wp_send_json_success( array( 'count' => 0 ) );
        return;
    }

    $new_taxonomies = isset( $_POST['tconn_lt_taxonomies'] ) && is_array( $_POST['tconn_lt_taxonomies'] )
        ? array_map( 'sanitize_key', wp_unslash( $_POST['tconn_lt_taxonomies'] ) )
        : array();

    if ( empty( $new_taxonomies ) ) {
        wp_send_json_success( array( 'count' => 0 ) );
        return;
    }

    $meta_key     = '_tconn_link_' . $slug;
    $placeholders = implode( ', ', array_fill( 0, count( $new_taxonomies ), '%s' ) );

    $count = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->termmeta} tm
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE tm.meta_key = %s
             AND tt.taxonomy NOT IN ($placeholders)",
            array_merge( array( $meta_key ), $new_taxonomies )
        )
    );

    wp_send_json_success( array(
        'count'   => $count,
        'message' => sprintf(
            /* translators: %d: number of existing link values that will be deleted */
            _n(
                '%d term in a now-excluded taxonomy has a saved identifier for this link type. It will be deleted. Proceed?',
                '%d terms in now-excluded taxonomies have a saved identifier for this link type. They will be deleted. Proceed?',
                $count,
                'termconnect'
            ),
            $count
        ),
    ) );
}
add_action( 'wp_ajax_tconn_peer_site_count_ineligible', 'tconn_ajax_peer_site_count_ineligible' );

/**
 * AJAX: clear the cached post list for a configured WordPress peer site.
 *
 * @since 1.0.0
 */
function tconn_ajax_clear_peer_cache(): void {
    check_ajax_referer( 'tconn_clear_peer_cache', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ) );
    }

    $peer_site_slug = sanitize_key( wp_unslash( $_POST['peer_site_slug'] ?? '' ) );
    if ( '' === $peer_site_slug ) {
        wp_send_json_error( array( 'message' => __( 'Missing link type slug.', 'termconnect' ) ) );
    }

    $type = tconn_get_link_type( $peer_site_slug );
    if ( null !== $type && ( $type['platform'] ?? '' ) === 'feed' ) {
        tconn_feed_clear_cache( $peer_site_slug );
    } else {
        tconn_external_clear_site_cache( $peer_site_slug );
    }

    wp_send_json_success();
}
add_action( 'wp_ajax_tconn_clear_peer_cache', 'tconn_ajax_clear_peer_cache' );

/**
 * AJAX: clear all external peer caches (post lists, FOAF data, term IDs, HyperTaxonomy status).
 *
 * Deletes every _transient_tconn_ext_* row and resets per-site fetch metadata so
 * the Peer Sites table shows 0 cached posts until the next fetch.
 *
 * @since 1.0.0
 */
function tconn_ajax_clear_all_peer_cache(): void {
    check_ajax_referer( 'tconn_clear_all_peer_cache', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ) );
    }

    global $wpdb;
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE '\_transient\_tconn\_ext\_%'
            OR option_name LIKE '\_transient\_timeout\_tconn\_ext\_%'"
    );
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE 'tconn\_ext\_ltfetch\_%'"
    );

    wp_send_json_success();
}
add_action( 'wp_ajax_tconn_clear_all_peer_cache', 'tconn_ajax_clear_all_peer_cache' );

/**
 * Whether the user may use the External Links field's lookups (identifier suggestions,
 * peer terms and authors, feed categories): anyone who can manage term links and edit the
 * terms of the taxonomy the field is on, or manage categories when no taxonomy is given.
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy of the term being edited, from the request ('' if none).
 * @return bool
 */
function tconn_can_use_link_suggestions( string $taxonomy ): bool {
    if ( ! current_user_can( 'manage_term_links' ) ) {
        return false;
    }
    $object = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : false;
    return $object ? current_user_can( $object->cap->edit_terms ) : current_user_can( 'manage_categories' );
}

/**
 * AJAX: Return the accumulated category vocabulary for a feed link type.
 *
 * POST params: peer_site_slug, nonce (tconn-link-suggest).
 * Optional POST param: force=1 to re-fetch even when cache exists.
 *
 * @since 1.0.0
 */
function tconn_ajax_feed_categories(): void {
    check_ajax_referer( 'tconn-link-suggest', 'nonce' );

    if ( ! tconn_can_use_link_suggestions( sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) ) ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ), 403 );
    }

    $peer_site_slug = sanitize_key( wp_unslash( $_POST['peer_site_slug'] ?? '' ) );
    if ( '' === $peer_site_slug ) {
        wp_send_json_error( array( 'message' => __( 'Missing peer_site_slug.', 'termconnect' ) ) );
    }

    $type = tconn_get_link_type( $peer_site_slug );
    if ( null === $type || ( $type['platform'] ?? '' ) !== 'feed' ) {
        wp_send_json_error( array( 'message' => __( 'Not a feed link type.', 'termconnect' ) ) );
    }

    $force = ! empty( $_POST['force'] );
    $cats  = tconn_feed_get_categories( $peer_site_slug );

    if ( $force || empty( $cats ) ) {
        $max = (int) ( $type['max_cached_posts'] ?? TCONN_FEED_MAX_POSTS_DEFAULT );
        tconn_feed_fetch_and_accumulate( $peer_site_slug, $type['uri_prefix'], $max );
        $cats = tconn_feed_get_categories( $peer_site_slug );
    }

    $output = array();
    foreach ( $cats as $slug => $label ) {
        $output[] = array(
            'slug'  => $slug,
            'label' => $label,
        );
    }
    usort( $output, static fn( $a, $b ) => strcmp( $a['label'], $b['label'] ) );
    wp_send_json_success( $output );
}
add_action( 'wp_ajax_tconn_feed_categories', 'tconn_ajax_feed_categories' );

/**
 * AJAX: Suggest identifiers for an external identifier type using its public API.
 *
 * Proxies the query to the pre-approved suggest endpoint for the given link type.
 * Only endpoints defined in tconn_get_suggest_config() are contacted.
 *
 * POST params: peer_site_slug, q (search query), nonce (tconn-link-suggest).
 *
 * @since 1.0.0
 */
function tconn_ajax_peer_site_identifier_suggest(): void {
    check_ajax_referer( 'tconn-link-suggest', 'nonce' );

    if ( ! tconn_can_use_link_suggestions( sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) ) ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ), 403 );
    }

    $peer_site_slug = sanitize_key( wp_unslash( $_POST['peer_site_slug'] ?? '' ) );
    $query          = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
    $taxonomy       = sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) );

    if ( '' === $peer_site_slug || mb_strlen( $query ) < 2 ) {
        wp_send_json_success( array() );
    }

    // Only link types the site owner has enabled (the field offers no others).
    $type = tconn_get_link_type( $peer_site_slug );
    if ( ! $type || empty( $type['enabled'] ) ) {
        wp_send_json_success( array() );
    }

    $config = tconn_get_suggest_config( $peer_site_slug, $taxonomy );
    if ( null === $config ) {
        wp_send_json_success( array() );
    }

    $url      = str_replace( '{query}', rawurlencode( $query ), $config['url'] );
    $response = wp_remote_get(
        $url,
        tconn_external_request_args( 5 )
    );

    if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
        wp_send_json_success( array() );
    }

    wp_send_json_success( tconn_parse_suggest_response( wp_remote_retrieve_body( $response ), $config['parser'] ) );
}
add_action( 'wp_ajax_tconn_peer_site_identifier_suggest', 'tconn_ajax_peer_site_identifier_suggest' );

/**
 * AJAX: Suggest remote term slugs for a WordPress peer link type.
 *
 * POST params: peer_site_slug, q (search query), taxonomy, nonce (tconn-link-suggest).
 *
 * @since 1.0.0
 */
function tconn_ajax_wp_peer_suggest(): void {
    check_ajax_referer( 'tconn-link-suggest', 'nonce' );

    if ( ! tconn_can_use_link_suggestions( sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) ) ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ), 403 );
    }

    $peer_site_slug = sanitize_key( wp_unslash( $_POST['peer_site_slug'] ?? '' ) );
    $query          = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
    $local_tx       = sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) );

    if ( '' === $peer_site_slug || mb_strlen( $query ) < 2 ) {
        wp_send_json_success( array() );
    }

    $type = tconn_get_link_type( $peer_site_slug );
    if ( null === $type || ( $type['platform'] ?? '' ) !== 'wordpress' ) {
        wp_send_json_success( array() );
    }

    $origin   = tconn_external_get_site_origin( $type['uri_prefix'] );
    $taxonomy = tconn_wp_peer_remote_taxonomy( $type, $local_tx );

    if ( '' === $origin || '' === $taxonomy ) {
        wp_send_json_success( array() );
    }

    $terms  = tconn_external_search_terms( $origin, $taxonomy, $query, 8 );
    $output = array();
    foreach ( $terms as $term ) {
        $name     = html_entity_decode( $term['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $output[] = array(
            'value' => $term['slug'],
            'label' => $name . ' (' . $term['slug'] . ')',
        );
    }
    wp_send_json_success( $output );
}
add_action( 'wp_ajax_tconn_wp_peer_suggest', 'tconn_ajax_wp_peer_suggest' );

/**
 * AJAX: Suggest authors on a WordPress peer link type (for "people" taxonomies).
 *
 * Used when the local taxonomy maps peer links to authors rather than terms
 * (tconn_taxonomy_peer_authors()). The stored value is the author's nicename; the
 * link resolves to the peer's /author/{nicename}/ archive. SSRF-safe: the peer is
 * identified by a configured WordPress link-type slug, never a raw URL.
 *
 * POST params: peer_site_slug, q (search query), nonce (tconn-link-suggest).
 *
 * @since 1.0.0
 */
function tconn_ajax_wp_peer_author_suggest(): void {
    check_ajax_referer( 'tconn-link-suggest', 'nonce' );

    if ( ! tconn_can_use_link_suggestions( sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) ) ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ), 403 );
    }

    $peer_site_slug = sanitize_key( wp_unslash( $_POST['peer_site_slug'] ?? '' ) );
    $query          = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );

    if ( '' === $peer_site_slug || mb_strlen( $query ) < 2 ) {
        wp_send_json_success( array() );
    }

    $type = tconn_get_link_type( $peer_site_slug );
    if ( null === $type || ( $type['platform'] ?? '' ) !== 'wordpress' ) {
        wp_send_json_success( array() );
    }

    $origin = tconn_external_get_site_origin( $type['uri_prefix'] );
    if ( '' === $origin ) {
        wp_send_json_success( array() );
    }

    // The "Local site" pseudo-peer points at this site's own origin. The peer-users
    // proxy skips self, so list local authors directly (gated by the same capability
    // that controls access to the user list).
    if ( tconn_is_self_origin( $origin ) ) {
        if ( ! current_user_can( 'list_users' ) ) {
            wp_send_json_success( array() );
        }
        $output = array();
        $users  = get_users( array(
            'search'         => '*' . $query . '*',
            'search_columns' => array( 'display_name', 'user_nicename', 'user_login' ),
            'number'         => 8,
            'orderby'        => 'display_name',
            'order'          => 'ASC',
        ) );
        foreach ( $users as $user ) {
            $output[] = array(
                'value' => $user->user_nicename,
                'label' => $user->display_name . ' (' . $user->user_nicename . ')',
            );
        }
        wp_send_json_success( $output );
    }

    $output = array();
    foreach ( tconn_external_search_users( $origin, $query, 8 ) as $user ) {
        $slug = (string) ( $user['slug'] ?? '' );
        if ( '' === $slug ) {
            continue;
        }
        $name     = html_entity_decode( (string) ( $user['name'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $output[] = array(
            'value' => $slug,
            'label' => '' !== $name ? $name . ' (' . $slug . ')' : $slug,
        );
    }
    wp_send_json_success( $output );
}
add_action( 'wp_ajax_tconn_wp_peer_author_suggest', 'tconn_ajax_wp_peer_author_suggest' );

/**
 * AJAX: Immediately poll a feed link type and return updated stats.
 *
 * POST params: peer_site_slug, nonce (tconn_clear_peer_cache).
 *
 * @since 1.0.0
 */
function tconn_ajax_poll_feed_now(): void {
    check_ajax_referer( 'tconn_clear_peer_cache', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ) );
    }

    $peer_site_slug = sanitize_key( wp_unslash( $_POST['peer_site_slug'] ?? '' ) );
    if ( '' === $peer_site_slug ) {
        wp_send_json_error( array( 'message' => __( 'Missing link type slug.', 'termconnect' ) ) );
    }

    $type = tconn_get_link_type( $peer_site_slug );
    if ( null === $type || ( $type['platform'] ?? '' ) !== 'feed' ) {
        wp_send_json_error( array( 'message' => __( 'Not a feed link type.', 'termconnect' ) ) );
    }

    tconn_feed_do_poll( $peer_site_slug );

    $stat = get_option( 'tconn_feed_poll_stat_' . $peer_site_slug, array() );
    wp_send_json_success(
        array(
            'post_count' => (int) ( $stat['post_count'] ?? 0 ),
            'cat_count'  => (int) ( $stat['cat_count'] ?? 0 ),
        )
    );
}
add_action( 'wp_ajax_tconn_poll_feed_now', 'tconn_ajax_poll_feed_now' );

/**
 * AJAX: clear all FOAF-discovered peer data (tpeer and tdata transients).
 *
 * Exposed on the Settings → TermConnect → Cache tab.
 *
 * @since 1.0.0
 */
function tconn_ajax_clear_foaf_cache(): void {
    check_ajax_referer( 'tconn_clear_foaf_cache', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'termconnect' ) ) );
    }

    global $wpdb;
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE '\_transient\_tconn\_ext\_tpeer\_%'
            OR option_name LIKE '\_transient\_timeout\_tconn\_ext\_tpeer\_%'
            OR option_name LIKE '\_transient\_tconn\_ext\_tdata\_%'
            OR option_name LIKE '\_transient\_timeout\_tconn\_ext\_tdata\_%'"
    );

    wp_send_json_success();
}
add_action( 'wp_ajax_tconn_clear_foaf_cache', 'tconn_ajax_clear_foaf_cache' );

// ==============================================================================
// ACTION HANDLERS
// ==============================================================================

/**
 * Handle all link type form submissions (add, edit, delete, toggle).
 *
 * @since 1.0.0
 */
function tconn_handle_peer_site_action(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to manage link types.', 'termconnect' ) );
    }

    $action = isset( $_POST['tconn_lt_action'] ) ? sanitize_key( wp_unslash( $_POST['tconn_lt_action'] ) ) : '';

    if ( ! check_admin_referer( 'tconn_peer_site_' . $action ) ) {
        wp_die( esc_html__( 'Security check failed.', 'termconnect' ) );
    }

    switch ( $action ) {
        case 'add':
            tconn_handle_peer_site_add();
            break;
        case 'edit':
            tconn_handle_peer_site_edit();
            break;
        case 'delete':
            tconn_handle_peer_site_delete();
            break;
        case 'toggle':
            tconn_handle_peer_site_toggle();
            break;
        case 'toggle_archives':
            tconn_handle_peer_site_toggle_archives();
            break;
    }

    wp_safe_redirect( admin_url( 'admin.php?page=tconn-peer-sites' ) );
    exit;
}
add_action( 'admin_post_tconn_peer_site_action', 'tconn_handle_peer_site_action' );

/**
 * Enqueue jQuery UI Sortable and the inline reorder script on the Peer Sites page.
 *
 * @since 1.0.0
 * @param string $hook Current admin page hook.
 */
function tconn_enqueue_peer_sites_assets( string $hook ): void {
    if ( false === strpos( $hook, 'tconn-peer-sites' ) ) {
        return;
    }
    wp_enqueue_script( 'jquery-ui-sortable' );
    $nonce = wp_create_nonce( 'tconn_peer_sites_reorder' );
    wp_add_inline_script(
        'jquery-ui-sortable',
        'jQuery(function($){
            var $tbody = $("#tconn-peer-sites-enabled tbody");
            if ( ! $tbody.length ) { return; }
            $tbody.sortable({
                handle: ".tconn-drag-handle",
                placeholder: "tconn-drag-placeholder",
                forcePlaceholderSize: true,
                stop: function() {
                    var slugs = [];
                    $tbody.find("tr").each(function(){
                        slugs.push($(this).data("slug"));
                    });
                    $.post(ajaxurl, {
                        action: "tconn_peer_sites_reorder",
                        slugs: slugs,
                        nonce: ' . wp_json_encode( $nonce ) . '
                    });
                }
            });
            $tbody.disableSelection();
        });'
    );
}
add_action( 'admin_enqueue_scripts', 'tconn_enqueue_peer_sites_assets' );

/**
 * AJAX handler: save the new link type order.
 *
 * Reads a slugs[] array in the new display order and re-saves tconn_link_types
 * with entries ordered accordingly.
 *
 * @since 1.0.0
 */
function tconn_ajax_peer_sites_reorder(): void {
    check_ajax_referer( 'tconn_peer_sites_reorder', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'termconnect' ), 403 );
    }

    $slugs = isset( $_POST['slugs'] ) && is_array( $_POST['slugs'] )
        ? array_map( 'sanitize_key', wp_unslash( $_POST['slugs'] ) )
        : array();

    if ( empty( $slugs ) ) {
        wp_send_json_error( __( 'No slugs provided.', 'termconnect' ), 400 );
    }

    // Another admin may change the link types at the same time: read and save them under a lock.
    tconn_hold_lock_for_request( 'tconn_link_types_lock', 'tconn_link_types' );
    $types    = tconn_get_all_link_types();
    $enabled  = array_filter( $types, static fn( $t ) => ! empty( $t['enabled'] ) );
    $disabled = array_filter( $types, static fn( $t ) => empty( $t['enabled'] ) );

    // Reorder enabled types according to the submitted slug list.
    $reordered = array();
    foreach ( $slugs as $slug ) {
        if ( isset( $enabled[ $slug ] ) ) {
            $reordered[ $slug ] = $enabled[ $slug ];
        }
    }
    // Preserve any enabled type not included in the submitted list.
    foreach ( $enabled as $slug => $type ) {
        if ( ! isset( $reordered[ $slug ] ) ) {
            $reordered[ $slug ] = $type;
        }
    }

    tconn_set_link_types( array_merge( $reordered, $disabled ) );
    wp_send_json_success();
}
add_action( 'wp_ajax_tconn_peer_sites_reorder', 'tconn_ajax_peer_sites_reorder' );

/**
 * Add a link type (peer site, feed or other namespace) from the Peer Sites form.
 *
 * @since 1.0.0
 */
function tconn_handle_peer_site_add(): void {
    $label       = sanitize_text_field( wp_unslash( $_POST['tconn_lt_label'] ?? '' ) );
    $uri_prefix  = esc_url_raw( wp_unslash( $_POST['tconn_lt_uri_prefix'] ?? '' ) );
    $description = sanitize_text_field( wp_unslash( $_POST['tconn_lt_description'] ?? '' ) );
    $platform    = sanitize_key( wp_unslash( $_POST['tconn_lt_platform'] ?? 'other' ) );
    if ( ! in_array( $platform, array( 'wordpress', 'feed', 'other', 'mediawiki' ), true ) ) {
        $platform = 'other';
    }

    if ( '' === $label || '' === $uri_prefix ) {
        return;
    }

    if ( ! tconn_validate_uri_prefix( $uri_prefix ) ) {
        set_transient(
            'tconn_lt_error_' . get_current_user_id(),
            __( 'Invalid URI prefix. Only http and https are allowed, and loopback or link-local addresses are not permitted.', 'termconnect' ),
            60
        );
        return;
    }

    // WordPress peer: store only the site origin — the path is derived at URI-construction time.
    if ( 'wordpress' === $platform ) {
        $origin = tconn_external_get_site_origin( $uri_prefix );
        if ( '' !== $origin ) {
            $uri_prefix = $origin;
        }
        if ( tconn_is_self_origin( $uri_prefix ) ) {
            set_transient(
                'tconn_lt_error_' . get_current_user_id(),
                __( 'Cannot add this site as a WordPress peer. Linking to yourself produces redundant HTTP self-requests and duplicate post results.', 'termconnect' ),
                60
            );
            return;
        }
    }

    $slug = sanitize_title( $label );
    if ( '' === $slug ) {
        return;
    }

    // Another admin may change the link types at the same time: read and save them under a lock.
    tconn_hold_lock_for_request( 'tconn_link_types_lock', 'tconn_link_types' );
    $types = tconn_get_all_link_types();

    // Slug must be unique.
    if ( isset( $types[ $slug ] ) ) {
        return;
    }

    $taxonomies       = isset( $_POST['tconn_lt_taxonomies'] ) && is_array( $_POST['tconn_lt_taxonomies'] )
        ? array_map( 'sanitize_key', wp_unslash( $_POST['tconn_lt_taxonomies'] ) )
        : array();
    $remote_taxonomy  = 'wordpress' === $platform
        ? sanitize_key( wp_unslash( $_POST['tconn_lt_remote_taxonomy'] ?? '' ) )
        : '';
    $poll_interval    = 'feed' === $platform
        ? max( 300, min( 86400, intval( wp_unslash( $_POST['tconn_lt_poll_interval'] ?? 3600 ) ) ) )
        : 0;
    $max_cached_posts = 'feed' === $platform
        ? max( 50, min( 5000, intval( wp_unslash( $_POST['tconn_lt_max_cached_posts'] ?? 500 ) ) ) )
        : 0;

    $new_type = array(
        'slug'             => $slug,
        'label'            => $label,
        'uri_prefix'       => $uri_prefix,
        'description'      => $description,
        'platform'         => $platform,
        'remote_taxonomy'  => $remote_taxonomy,
        'poll_interval'    => $poll_interval,
        'max_cached_posts' => $max_cached_posts,
        'enabled'          => true,
        'show_on_archives' => ! empty( $_POST['tconn_lt_show_on_archives'] ),
        'taxonomies'       => $taxonomies,
        'built_in'         => false,
    );

    // Insert at end of enabled group so it appears at the bottom of the enabled table.
    $enabled  = array_filter( $types, static fn( $t ) => ! empty( $t['enabled'] ) );
    $disabled = array_filter( $types, static fn( $t ) => empty( $t['enabled'] ) );
    $types    = array_merge( $enabled, array( $slug => $new_type ), $disabled );

    tconn_set_link_types( $types );

    if ( 'feed' === $platform ) {
        tconn_feed_schedule( $slug, $poll_interval );
    }
}

/**
 * Save changes to a link type from the Peer Sites form.
 *
 * @since 1.0.0
 */
function tconn_handle_peer_site_edit(): void {
    $slug = sanitize_key( wp_unslash( $_POST['tconn_peer_site_slug'] ?? '' ) );
    if ( '' === $slug ) {
        return;
    }

    // Another admin may change the link types at the same time: read and save them under a lock.
    tconn_hold_lock_for_request( 'tconn_link_types_lock', 'tconn_link_types' );
    $types = tconn_get_all_link_types();
    if ( ! isset( $types[ $slug ] ) ) {
        return;
    }

    $type = $types[ $slug ];

    $is_built_in = ! empty( $type['built_in'] );

    if ( ! $is_built_in ) {
        // User-defined types: allow editing all fields.
        $label      = sanitize_text_field( wp_unslash( $_POST['tconn_lt_label'] ?? '' ) );
        $uri_prefix = esc_url_raw( wp_unslash( $_POST['tconn_lt_uri_prefix'] ?? '' ) );
        if ( '' !== $label ) {
            $type['label'] = $label;
        }
        if ( '' !== $uri_prefix ) {
            if ( ! tconn_validate_uri_prefix( $uri_prefix ) ) {
                set_transient(
                    'tconn_lt_error_' . get_current_user_id(),
                    __( 'Invalid URI prefix. Only http and https are allowed, and loopback or link-local addresses are not permitted.', 'termconnect' ),
                    60
                );
                return;
            }
            $type['uri_prefix'] = $uri_prefix;
        }

        $platform = sanitize_key( wp_unslash( $_POST['tconn_lt_platform'] ?? 'other' ) );
        if ( ! in_array( $platform, array( 'wordpress', 'feed', 'other', 'mediawiki' ), true ) ) {
            $platform = 'other';
        }

        // WordPress peer: store only the site origin.
        if ( 'wordpress' === $platform ) {
            $origin = tconn_external_get_site_origin( $type['uri_prefix'] );
            if ( '' !== $origin ) {
                $type['uri_prefix'] = $origin;
            }
            if ( tconn_is_self_origin( $type['uri_prefix'] ) ) {
                set_transient(
                    'tconn_lt_error_' . get_current_user_id(),
                    __( 'Cannot set this site as a WordPress peer. Linking to yourself produces redundant HTTP self-requests and duplicate post results.', 'termconnect' ),
                    60
                );
                return;
            }
        }

        $type['description']      = sanitize_text_field( wp_unslash( $_POST['tconn_lt_description'] ?? '' ) );
        $type['platform']         = $platform;
        $type['remote_taxonomy']  = 'wordpress' === $platform
            ? sanitize_key( wp_unslash( $_POST['tconn_lt_remote_taxonomy'] ?? '' ) )
            : '';
        $type['poll_interval']    = 'feed' === $platform
            ? max( 300, min( 86400, intval( wp_unslash( $_POST['tconn_lt_poll_interval'] ?? 3600 ) ) ) )
            : 0;
        $type['max_cached_posts'] = 'feed' === $platform
            ? max( 50, min( 5000, intval( wp_unslash( $_POST['tconn_lt_max_cached_posts'] ?? 500 ) ) ) )
            : 0;
    }

    // Both built-in and user-defined: allow configuring display and taxonomy restriction.
    $type['show_on_archives'] = ! empty( $_POST['tconn_lt_show_on_archives'] );
    $type['taxonomies']       = isset( $_POST['tconn_lt_taxonomies'] ) && is_array( $_POST['tconn_lt_taxonomies'] )
        ? array_map( 'sanitize_key', wp_unslash( $_POST['tconn_lt_taxonomies'] ) )
        : array();

    $types[ $slug ] = $type;
    tconn_set_link_types( $types );

    // Reschedule feed poll cron when feed settings change (idempotent).
    if ( ! $is_built_in && ( $type['platform'] ?? '' ) === 'feed' && ! empty( $type['enabled'] ) ) {
        tconn_feed_schedule( $slug, (int) ( $type['poll_interval'] ?? 3600 ) );
    }

    // Remove meta for terms whose taxonomy no longer matches the restriction.
    tconn_remove_invalid_term_links( $slug );
}

/**
 * Delete a link type and every term link stored for it.
 *
 * @since 1.0.0
 */
function tconn_handle_peer_site_delete(): void {
    global $wpdb;

    $slug = sanitize_key( wp_unslash( $_POST['tconn_peer_site_slug'] ?? '' ) );
    if ( '' === $slug ) {
        return;
    }

    // Another admin may change the link types at the same time: read and save them under a lock.
    tconn_hold_lock_for_request( 'tconn_link_types_lock', 'tconn_link_types' );
    $types = tconn_get_all_link_types();
    if ( ! isset( $types[ $slug ] ) || ! empty( $types[ $slug ]['built_in'] ) ) {
        return;
    }

    // Bulk-remove all term meta for this link type.
    $affected_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s",
        '_tconn_link_' . $slug
    ) );
    $wpdb->delete(
        $wpdb->termmeta,
        array( 'meta_key' => '_tconn_link_' . $slug ),
        array( '%s' )
    );
    foreach ( array_map( 'intval', $affected_ids ) as $tid ) {
        tconn_flush_term_link_cache( $tid );
        tconn_rebuild_uri_index( $tid );
    }

    if ( ( $types[ $slug ]['platform'] ?? '' ) === 'feed' ) {
        tconn_feed_unschedule( $slug );
        tconn_feed_clear_cache( $slug );
    }

    // Remove the peer site's reachability state so Site Health no longer reports it.
    // Health data loss is acceptable if the lock cannot be acquired; do not abort the delete.
    $health_lock_acquired = tconn_acquire_mysql_lock( 'tconn_peer_health_lock' );
    if ( $health_lock_acquired ) {
        try {
            $health = (array) tconn_get_option_fresh( 'tconn_peer_site_health', array() );
            if ( isset( $health[ $slug ] ) ) {
                unset( $health[ $slug ] );
                update_option( 'tconn_peer_site_health', $health, false );
            }
        } finally {
            tconn_release_mysql_lock( 'tconn_peer_health_lock' );
        }
    } else {
        error_log( 'TermConnect: could not acquire tconn_peer_health_lock to remove health entry for peer site "' . $slug . '".' );
    }
    // The failure tally lives outside the health option; clear it too, or a peer
    // re-added under the same slug would start from the old failure count.
    tconn_peer_health_tally_reset( $slug );

    unset( $types[ $slug ] );
    tconn_set_link_types( $types );
}

/**
 * Enable or disable a link type.
 *
 * @since 1.0.0
 */
function tconn_handle_peer_site_toggle(): void {
    $slug = sanitize_key( wp_unslash( $_POST['tconn_peer_site_slug'] ?? '' ) );
    if ( '' === $slug ) {
        return;
    }

    // Another admin may change the link types at the same time: read and save them under a lock.
    tconn_hold_lock_for_request( 'tconn_link_types_lock', 'tconn_link_types' );
    $types = tconn_get_all_link_types();
    if ( ! isset( $types[ $slug ] ) ) {
        return;
    }

    $enabling                  = empty( $types[ $slug ]['enabled'] );
    $types[ $slug ]['enabled'] = $enabling;

    if ( $enabling ) {
        // Move newly-enabled type to the end of the enabled group so it surfaces at the top of the page.
        $type_def = $types[ $slug ];
        unset( $types[ $slug ] );
        $enabled  = array_filter( $types, static fn( $t ) => ! empty( $t['enabled'] ) );
        $disabled = array_filter( $types, static fn( $t ) => empty( $t['enabled'] ) );
        $types    = array_merge( $enabled, array( $slug => $type_def ), $disabled );
    }

    tconn_set_link_types( $types );

    if ( ( $types[ $slug ]['platform'] ?? '' ) === 'feed' ) {
        if ( $types[ $slug ]['enabled'] ) {
            tconn_feed_schedule( $slug, (int) ( $types[ $slug ]['poll_interval'] ?? 3600 ) );
        } else {
            tconn_feed_unschedule( $slug );
        }
    }
}

/**
 * Turn a link type's "See also" display on term archives on or off.
 *
 * @since 1.0.0
 */
function tconn_handle_peer_site_toggle_archives(): void {
    $slug = sanitize_key( wp_unslash( $_POST['tconn_peer_site_slug'] ?? '' ) );
    if ( '' === $slug ) {
        return;
    }

    // Another admin may change the link types at the same time: read and save them under a lock.
    tconn_hold_lock_for_request( 'tconn_link_types_lock', 'tconn_link_types' );
    $types = tconn_get_all_link_types();
    if ( ! isset( $types[ $slug ] ) || empty( $types[ $slug ]['enabled'] ) ) {
        return;
    }

    $types[ $slug ]['show_on_archives'] = empty( $types[ $slug ]['show_on_archives'] );
    tconn_set_link_types( $types );
}

// ==============================================================================
// PAGE RENDERER
// ==============================================================================

/**
 * The data the peer site edit form is filled from, carried on each row's Edit button.
 *
 * @since 1.0.0
 * @param string $slug Peer site slug.
 * @param array  $type Peer site (link type) settings.
 * @return array
 */
function tconn_peer_site_edit_data( string $slug, array $type ): array {
    return array(
        'slug'             => $slug,
        'label'            => $type['label'],
        'uri_prefix'       => $type['uri_prefix'],
        'description'      => $type['description'] ?? '',
        'platform'         => $type['platform'] ?? 'other',
        'remote_taxonomy'  => $type['remote_taxonomy'] ?? '',
        'poll_interval'    => (int) ( $type['poll_interval'] ?? 3600 ),
        'max_cached_posts' => (int) ( $type['max_cached_posts'] ?? 500 ),
        'show_on_archives' => ! empty( $type['show_on_archives'] ),
        'taxonomies'       => $type['taxonomies'] ?? array(),
        'built_in'         => ! empty( $type['built_in'] ),
    );
}

/**
 * Render the Terms → TermConnect Peer Sites admin page.
 *
 * @since 1.0.0
 */
function tconn_render_peer_sites_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Exclude plugin-managed (provider) link types — they are configured in their
    // own plugin's settings, not here. They remain active for term editing/REST/matching.
    $types      = tconn_get_manageable_link_types();
    $action_url = admin_url( 'admin-post.php' );

    // Build taxonomy options: all enabled taxonomies except HyperTaxonomy's Term Groups (htax_group).
    $taxonomy_options = array();
    foreach ( TConn_Settings::get_enabled_taxonomies() as $tax_slug ) {
        if ( 'htax_group' === $tax_slug ) {
            continue;
        }
        $tax_obj                       = get_taxonomy( $tax_slug );
        $taxonomy_options[ $tax_slug ] = $tax_obj ? $tax_obj->label : $tax_slug;
    }
    ?>
    <?php ob_start(); ?>
        .tconn-drag-handle { cursor: move; color: #bbb; padding: 0 6px; font-size: 18px; line-height: 1; user-select: none; }
        .tconn-drag-handle:hover { color: #555; }
        .tconn-drag-placeholder td { background: #e7f3ff !important; }
    <?php tconn_print_inline_style( 'tconn-peer-sites', ob_get_clean() ); ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Peer Sites', 'termconnect' ); ?></h1>
        <p>
        <?php
            esc_html_e( 'Manage external sites, feeds and services where your terms can have identifiers. Enable the namespaces relevant to your content; once enabled, you can add identifiers to individual terms from their edit screens.', 'termconnect' );
            echo ' ';
            esc_html_e( 'When a local term shares an identifier with a term on a peer WordPress site, TermConnect can delegate its identity to the peer — keeping the name, description, and external links in sync automatically.', 'termconnect' );
            echo ' ';
            printf(
                /* translators: %s: link to Shared Vocabularies page */
                esc_html__( 'A collection of terms whose identity is delegated to a peer site is called a %s.', 'termconnect' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=tconn-shared-vocabularies' ) ) . '">' . esc_html__( 'Shared Vocabulary', 'termconnect' ) . '</a>'
            );
        ?>
        </p>

        <?php
        $error_key = 'tconn_lt_error_' . get_current_user_id();
        $error_msg = get_transient( $error_key );
        if ( false !== $error_msg ) {
            delete_transient( $error_key );
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error_msg ) . '</p></div>';
        }
        ?>

        <?php
        $enabled_types  = array_filter( $types, static fn( $t ) => ! empty( $t['enabled'] ) );
        $disabled_types = array_filter( $types, static fn( $t ) => empty( $t['enabled'] ) );
        ?>
        <!-- ====== ENABLED TABLE ====== -->
        <h2 style="margin:1em 0 .5em"><?php esc_html_e( 'Enabled', 'termconnect' ); ?></h2>
        <?php if ( ! empty( $enabled_types ) ) : ?>
        <p class="description" style="margin-bottom:.5em"><?php esc_html_e( 'Drag rows up or down to change their display order. Links to the identifiers from enabled namespaces will appear in this order in the "See also" section on term archive pages — if that feature is enabled in Settings and the namespace has "Show on archives" checked.', 'termconnect' ); ?></p>
            <?php
            $cache_op_nonce = wp_create_nonce( 'tconn_clear_peer_cache' );

            // Pre-load mapped term counts for WP peer and feed types in one query.
            global $wpdb;
            $active_slugs  = array_keys( array_filter( $enabled_types, static function ( $t ) {
                $plat = $t['platform'] ?? 'other';
                return 'wordpress' === $plat || 'feed' === $plat;
            } ) );
            $mapped_counts = array();
            if ( ! empty( $active_slugs ) ) {
                $meta_keys    = array_map( static fn( $s ) => '_tconn_link_' . $s, $active_slugs );
                $placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
                $rows         = $wpdb->get_results( $wpdb->prepare(
                "SELECT meta_key, COUNT(*) AS cnt FROM {$wpdb->termmeta}
                 WHERE meta_key IN ($placeholders) AND meta_value != ''
                 GROUP BY meta_key",
                ...$meta_keys
                ) );
                foreach ( $rows as $row ) {
                    $mapped_counts[ substr( $row->meta_key, strlen( '_tconn_link_' ) ) ] = (int) $row->cnt;
                }
                foreach ( $active_slugs as $as ) {
                    $mapped_counts[ $as ] = $mapped_counts[ $as ] ?? 0;
                }
            }
            ?>
        <table id="tconn-peer-sites-enabled" class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th scope="col" style="width:30px"></th>
                    <th scope="col" style="width:120px"><?php esc_html_e( 'Label', 'termconnect' ); ?></th>
                    <th scope="col" style="width:240px"><?php esc_html_e( 'URI Prefix', 'termconnect' ); ?></th>
                    <th scope="col" style="width:85px"><?php esc_html_e( 'Platform', 'termconnect' ); ?></th>
                    <th scope="col" style="width:95px"><?php esc_html_e( 'Taxonomies', 'termconnect' ); ?></th>
                    <th scope="col" style="width:70px"><?php esc_html_e( 'Archives', 'termconnect' ); ?></th>
                    <th scope="col" style="width:155px"><?php esc_html_e( 'Status', 'termconnect' ); ?></th>
                    <th scope="col" style="width:205px"><?php esc_html_e( 'Actions', 'termconnect' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php
            foreach ( $enabled_types as $slug => $type ) :
                $plat = $type['platform'] ?? 'other';
                ?>
                <tr data-slug="<?php echo esc_attr( $slug ); ?>">
                    <td><span class="tconn-drag-handle" title="<?php esc_attr_e( 'Drag to reorder', 'termconnect' ); ?>">&#8942;</span></td>
                    <td><strong><?php echo esc_html( $type['label'] ); ?></strong>
                        <span style="color:#888;font-size:11px;display:block"><?php echo esc_html( '(' . $slug . ')' ); ?>
                        <?php if ( ! empty( $type['built_in'] ) ) : ?>
                            &middot; <?php esc_html_e( 'Built-in', 'termconnect' ); ?>
                        <?php endif; ?></span>
                    </td>
                    <td style="word-break:break-all;font-size:12px"><?php echo esc_html( $type['uri_prefix'] ); ?></td>
                    <td style="font-size:12px">
                        <?php
                        if ( 'wordpress' === $plat ) {
                            esc_html_e( 'WordPress', 'termconnect' );
                        } elseif ( 'feed' === $plat ) {
                            esc_html_e( 'Feed', 'termconnect' );
                        } else {
                            echo '&#8212;';
                        }
                        ?>
                    </td>
                    <td style="font-size:12px">
                        <?php
                        $type_taxes = $type['taxonomies'] ?? array();
                        if ( empty( $type_taxes ) ) {
                            echo '&#8212;';
                        } else {
                            $tax_labels = array();
                            foreach ( $type_taxes as $ts ) {
                                $tax_obj      = get_taxonomy( $ts );
                                $tax_labels[] = $tax_obj ? $tax_obj->label : $ts;
                            }
                            echo esc_html( implode( ', ', $tax_labels ) );
                        }
                        ?>
                    </td>
                    <td>
                        <form method="post" action="<?php echo esc_url( $action_url ); ?>" style="margin:0">
                            <?php wp_nonce_field( 'tconn_peer_site_toggle_archives' ); ?>
                            <input type="hidden" name="action" value="tconn_peer_site_action">
                            <input type="hidden" name="tconn_lt_action" value="toggle_archives">
                            <input type="hidden" name="tconn_peer_site_slug" value="<?php echo esc_attr( $slug ); ?>">
                            <input type="checkbox" onchange="this.form.submit()"
                                   <?php checked( ! empty( $type['show_on_archives'] ) ); ?>>
                        </form>
                    </td>
                    <td style="font-size:12px" class="tconn-peer-site-status-cell" data-peer-site-slug="<?php echo esc_attr( $slug ); ?>">
                    <?php
                    if ( 'wordpress' === $plat ) :
                        $health = tconn_peer_site_health_get( $slug );
                        $stats  = get_option( 'tconn_ext_ltfetch_' . $slug, array() );
                        $count  = (int) ( $stats['count'] ?? 0 );
                        $time   = (int) ( $stats['time'] ?? 0 );
                        switch ( $health['status'] ) {
                            case 'degraded':
                                $dot_color = '#dba617';
                                $hlabel    = __( 'Degraded', 'termconnect' );
                                $hdetail   = sprintf(
                                    /* translators: %d: number of consecutive failures */
                                    esc_html( _n( '%d failure', '%d failures', (int) $health['consecutive_failures'], 'termconnect' ) ),
                                    (int) $health['consecutive_failures']
                                );
                                if ( $health['last_error'] ) {
                                    $hdetail .= ' &middot; ' . esc_html( $health['last_error'] );
                                }
                                break;
                            default:
                                $dot_color = '#46b450';
                                $hlabel    = __( 'OK', 'termconnect' );
                                $hdetail   = '';
                        }
                        ?>
                        <span style="color:<?php echo esc_attr( $dot_color ); ?>" aria-hidden="true">&#9679;</span> <?php echo esc_html( $hlabel ); ?>
                        <?php
                        if ( $hdetail ) :
                            ?>
                            <br><small style="color:#888"><?php echo wp_kses_post( $hdetail ); ?></small><?php endif; ?>
                        <span class="tconn-peer-stats-counts" style="display:block;margin-top:2px">
                            <?php $mc = $mapped_counts[ $slug ] ?? 0; ?>
                            <small style="color:#888"><?php /* translators: %d: number of terms */ echo esc_html( sprintf( _n( '%d term mapped', '%d terms mapped', $mc, 'termconnect' ), $mc ) ); ?></small>
                            <br><small class="tconn-peer-stats-count" style="color:#aaa"><?php /* translators: %d: number of posts */ echo esc_html( sprintf( _n( '%d post cached', '%d posts cached', $count, 'termconnect' ), $count ) ); ?></small>
                            <?php if ( $time > 0 ) : ?>
                                <br><small class="tconn-peer-stats-time" style="color:#aaa"><?php /* translators: %s: time span, such as "5 mins" */ echo esc_html( sprintf( __( 'Fetched %s ago', 'termconnect' ), human_time_diff( $time ) ) ); ?></small>
                            <?php endif; ?>
                        </span>
                        <?php
                    elseif ( 'feed' === $plat ) :
                        $stat       = get_option( 'tconn_feed_poll_stat_' . $slug, array() );
                        $post_count = (int) ( $stat['post_count'] ?? 0 );
                        $cat_count  = (int) ( $stat['cat_count'] ?? 0 );
                        $last_time  = (int) ( $stat['time'] ?? 0 );
                        $next_ts    = wp_next_scheduled( 'tconn_feed_poll', array( $slug ) );
                        ?>
                        <?php $mc = $mapped_counts[ $slug ] ?? 0; ?>
                        <small style="color:#888"><?php /* translators: %d: number of terms */ echo esc_html( sprintf( _n( '%d term mapped', '%d terms mapped', $mc, 'termconnect' ), $mc ) ); ?></small>
                        <br><span class="tconn-feed-stat-posts">
                            <small style="color:#aaa">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: 1: post count 2: category count */
                                _n( '%1$d post, %2$d categories', '%1$d posts, %2$d categories', $post_count, 'termconnect' ),
                                $post_count,
                                $cat_count
                            ) );
                            ?>
                            </small>
                        </span>
                        <?php if ( $last_time > 0 ) : ?>
                            <br><small class="tconn-feed-stat-time" style="color:#aaa"><?php /* translators: %s: time span, such as "5 mins" */ echo esc_html( sprintf( __( 'Last poll performed %s ago', 'termconnect' ), human_time_diff( $last_time ) ) ); ?></small>
                        <?php endif; ?>
                        <?php if ( $next_ts ) : ?>
                            <br><small style="color:#aaa"><?php /* translators: %s: time span, such as "5 mins" */ echo esc_html( sprintf( __( 'Next poll in %s', 'termconnect' ), human_time_diff( time(), $next_ts ) ) ); ?></small>
                        <?php else : ?>
                            <br><small style="color:#d63638"><?php esc_html_e( 'Not scheduled', 'termconnect' ); ?></small>
                        <?php endif; ?>
                        <div style="margin-top:4px">
                            <button type="button" class="button button-small tconn-poll-feed-now"
                                    data-nonce="<?php echo esc_attr( $cache_op_nonce ); ?>"
                                    data-peer-site-slug="<?php echo esc_attr( $slug ); ?>">
                                <?php esc_html_e( 'Poll Now', 'termconnect' ); ?>
                            </button>
                        </div>
                    <?php else : ?>
                        &#8212;
                    <?php endif; ?>
                    </td>
                    <td style="white-space:nowrap">
                        <button type="button" class="button button-small tconn-lt-edit-btn"
                                data-type="<?php echo esc_attr( wp_json_encode( tconn_peer_site_edit_data( $slug, $type ) ) ); ?>">
                            <?php echo ! empty( $type['built_in'] ) ? esc_html__( 'Restrict', 'termconnect' ) : esc_html__( 'Edit', 'termconnect' ); ?>
                        </button>
                        &nbsp;
                        <?php if ( 'wordpress' === $plat ) : ?>
                        <button type="button" class="button button-small tconn-clear-peer-cache"
                                data-nonce="<?php echo esc_attr( $cache_op_nonce ); ?>"
                                data-peer-site-slug="<?php echo esc_attr( $slug ); ?>">
                            <?php esc_html_e( 'Clear Cache', 'termconnect' ); ?>
                        </button>
                        <span class="tconn-clear-status" style="display:none;margin-left:2px;color:#46b450">&#10003;</span>
                        &nbsp;
                        <?php elseif ( 'feed' === $plat ) : ?>
                        <button type="button" class="button button-small tconn-clear-feed-cache"
                                data-nonce="<?php echo esc_attr( $cache_op_nonce ); ?>"
                                data-peer-site-slug="<?php echo esc_attr( $slug ); ?>">
                            <?php esc_html_e( 'Clear Cache', 'termconnect' ); ?>
                        </button>
                        <span class="tconn-clear-status" style="display:none;margin-left:2px;color:#46b450">&#10003;</span>
                        &nbsp;
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline">
                            <?php wp_nonce_field( 'tconn_peer_site_toggle' ); ?>
                            <input type="hidden" name="action" value="tconn_peer_site_action">
                            <input type="hidden" name="tconn_lt_action" value="toggle">
                            <input type="hidden" name="tconn_peer_site_slug" value="<?php echo esc_attr( $slug ); ?>">
                            <button type="submit" class="button button-small"><?php esc_html_e( 'Disable', 'termconnect' ); ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
            <?php
            tconn_enqueue_page_script( 'peer-sites-poll', 'tconnPeerSitesPoll', array(
                'zeroPostsCached' => /* translators: %d: number of cached posts */ sprintf( _n( '%d post cached', '%d posts cached', 0, 'termconnect' ), 0 ),
                'posts' => __( 'posts', 'termconnect' ),
                'categories' => __( 'categories', 'termconnect' ),
                'polling' => __( 'Polling…', 'termconnect' ),
                'pollNow' => __( 'Poll Now', 'termconnect' ),
                'lastPollPerformedJustNow' => __( 'Last poll performed just now', 'termconnect' ),
            ) );
            ?>
        <?php else : ?>
        <p style="color:#888"><?php esc_html_e( 'No peer sites enabled yet. Enable peer sites from the list below.', 'termconnect' ); ?></p>
        <?php endif; ?>

        <p style="margin-top:1em">
            <button type="button" id="tconn-lt-add-btn" class="button button-primary"><?php esc_html_e( '+ Add peer site', 'termconnect' ); ?></button>
        </p>

        <!-- ====== AVAILABLE TABLE (previously Disabled) ====== -->
        <h2 style="margin:2em 0 .5em"><?php esc_html_e( 'Available', 'termconnect' ); ?></h2>
        <?php if ( ! empty( $disabled_types ) ) : ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th scope="col" style="width:160px"><?php esc_html_e( 'Label', 'termconnect' ); ?></th>
                    <th scope="col" style="width:120px"><?php esc_html_e( 'Slug', 'termconnect' ); ?></th>
                    <th scope="col" style="width:150px"><?php esc_html_e( 'Description', 'termconnect' ); ?></th>
                    <th scope="col" style="width:100px"><?php esc_html_e( 'Platform', 'termconnect' ); ?></th>
                    <th scope="col" style="width:210px"><?php esc_html_e( 'Actions', 'termconnect' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $disabled_types as $slug => $type ) : ?>
                <tr>
                    <td><strong><?php echo esc_html( $type['label'] ); ?></strong>
                        <?php if ( ! empty( $type['built_in'] ) ) : ?>
                            <span style="color:#888;font-size:11px;display:block"><?php esc_html_e( 'Built-in', 'termconnect' ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td><code><?php echo esc_html( $slug ); ?></code></td>
                    <td style="font-size:12px"><?php echo esc_html( $type['description'] ); ?></td>
                    <td style="font-size:12px">
                        <?php
                        $plat = $type['platform'] ?? 'other';
                        if ( 'wordpress' === $plat ) {
                            esc_html_e( 'WordPress', 'termconnect' );
                        } elseif ( 'feed' === $plat ) {
                            esc_html_e( 'Feed', 'termconnect' );
                        } else {
                            echo '&#8212;';
                        }
                        ?>
                    </td>
                    <td>
                        <form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline">
                            <?php wp_nonce_field( 'tconn_peer_site_toggle' ); ?>
                            <input type="hidden" name="action" value="tconn_peer_site_action">
                            <input type="hidden" name="tconn_lt_action" value="toggle">
                            <input type="hidden" name="tconn_peer_site_slug" value="<?php echo esc_attr( $slug ); ?>">
                            <button type="submit" class="button button-small"><?php esc_html_e( 'Enable', 'termconnect' ); ?></button>
                        </form>
                        <?php if ( empty( $type['built_in'] ) ) : ?>
                        &nbsp;
                        <button type="button" class="button button-small tconn-lt-edit-btn"
                                data-type="<?php echo esc_attr( wp_json_encode( tconn_peer_site_edit_data( $slug, $type ) ) ); ?>">
                            <?php esc_html_e( 'Edit', 'termconnect' ); ?>
                        </button>
                        &nbsp;
                        <form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline"
                              onsubmit="return confirm('<?php esc_attr_e( 'Delete this peer site and remove all its term meta values?', 'termconnect' ); ?>')">
                            <?php wp_nonce_field( 'tconn_peer_site_delete' ); ?>
                            <input type="hidden" name="action" value="tconn_peer_site_action">
                            <input type="hidden" name="tconn_lt_action" value="delete">
                            <input type="hidden" name="tconn_peer_site_slug" value="<?php echo esc_attr( $slug ); ?>">
                            <button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'termconnect' ); ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <!-- ====== ADD / EDIT PANE (floating) ====== -->
        <?php ob_start(); ?>
        var tconnLtPaneNonces = {
            add:  <?php echo wp_json_encode( wp_create_nonce( 'tconn_peer_site_add' ) ); ?>,
            edit: <?php echo wp_json_encode( wp_create_nonce( 'tconn_peer_site_edit' ) ); ?>
        };
        <?php tconn_add_inline_script( 'peer-sites', ob_get_clean() ); ?>
        <div id="tconn-lt-pane-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:160000"></div>
        <div id="tconn-lt-pane" style="display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;width:min(680px,90vw);max-height:90vh;overflow-y:auto;z-index:160001;box-shadow:0 8px 32px rgba(0,0,0,.18)">
        <h2 id="tconn-lt-pane-title" style="margin:0 0 16px"><?php esc_html_e( 'Add Peer Site', 'termconnect' ); ?></h2>
        <form id="tconn-lt-pane-form" method="post" action="<?php echo esc_url( $action_url ); ?>">
            <input type="hidden" name="action" value="tconn_peer_site_action">
            <input type="hidden" name="tconn_lt_action" id="tconn-lt-pane-action" value="add">
            <input type="hidden" name="_wpnonce" id="tconn-lt-pane-nonce" value="">
            <input type="hidden" name="tconn_peer_site_slug" id="tconn-lt-pane-slug-val" value="">

            <table class="form-table" role="presentation">
                <tr id="tconn-lt-pane-slug-row" style="display:none">
                    <th scope="row"><?php esc_html_e( 'Slug', 'termconnect' ); ?></th>
                    <td><code id="tconn-lt-pane-slug-display"></code></td>
                </tr>
                <tr>
                    <th scope="row"><label for="tconn-lt-pane-label"><?php esc_html_e( 'Label', 'termconnect' ); ?> <span class="required">*</span></label></th>
                    <td>
                        <input type="text" id="tconn-lt-pane-label" name="tconn_lt_label" class="regular-text" required>
                        <p class="description" id="tconn-lt-pane-label-desc"><?php esc_html_e( 'Display name. Slug is auto-derived and cannot be changed later.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="tconn-lt-pane-uri" id="tconn-lt-pane-uri-label"><?php esc_html_e( 'URI Prefix', 'termconnect' ); ?> <span class="required">*</span></label></th>
                    <td>
                        <input type="url" id="tconn-lt-pane-uri" name="tconn_lt_uri_prefix" class="regular-text" required
                               placeholder="https://example.com/concepts/">
                        <p class="description" id="tconn-lt-pane-uri-desc"><?php esc_html_e( 'URL prefix prepended to the identifier to form the full URI.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="tconn-lt-pane-description"><?php esc_html_e( 'Description', 'termconnect' ); ?></label></th>
                    <td>
                        <input type="text" id="tconn-lt-pane-description" name="tconn_lt_description" class="regular-text">
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Show on Archives', 'termconnect' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="tconn_lt_show_on_archives" id="tconn-lt-pane-show-on-archives" value="1" checked>
                            <?php esc_html_e( 'Include in "See also" section on term archive pages', 'termconnect' ); ?>
                        </label>
                    </td>
                </tr>
                <?php if ( ! empty( $taxonomy_options ) ) : ?>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Restrict to taxonomies', 'termconnect' ); ?></th>
                    <td>
                        <div id="tconn-lt-pane-taxonomies">
                        <?php tconn_render_taxonomy_checkboxes( 'tconn_lt_taxonomies', array(), $taxonomy_options ); ?>
                        </div>
                        <p class="description"><?php esc_html_e( 'Leave all unchecked to allow any taxonomy.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Platform', 'termconnect' ); ?> <span class="required">*</span></th>
                    <td>
                        <label style="margin-right:1.5em">
                            <input type="radio" name="tconn_lt_platform" value="wordpress" id="tconn-lt-pane-platform-wp" checked>
                            <?php esc_html_e( 'WordPress peer (REST API)', 'termconnect' ); ?>
                        </label>
                        <label style="margin-right:1.5em">
                            <input type="radio" name="tconn_lt_platform" value="feed" id="tconn-lt-pane-platform-feed">
                            <?php esc_html_e( 'RSS / Atom feed', 'termconnect' ); ?>
                        </label>
                        <label style="margin-right:1.5em">
                            <input type="radio" name="tconn_lt_platform" value="mediawiki" id="tconn-lt-pane-platform-mediawiki">
                            <?php esc_html_e( 'MediaWiki (identifier + autocomplete)', 'termconnect' ); ?>
                        </label>
                        <label>
                            <input type="radio" name="tconn_lt_platform" value="other" id="tconn-lt-pane-platform-other">
                            <?php esc_html_e( 'Custom identifier', 'termconnect' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'WordPress peers fetch related posts via REST API. Feed types poll an RSS/Atom feed URL. MediaWiki sites provide autocomplete via OpenSearch. Custom identifier stores external identifiers only.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr id="tconn-lt-pane-remote-tax-row" style="display:none">
                    <th scope="row"><label for="tconn-lt-pane-remote-tax"><?php esc_html_e( 'Remote taxonomy REST base', 'termconnect' ); ?></label></th>
                    <td>
                        <input type="text" id="tconn-lt-pane-remote-tax" name="tconn_lt_remote_taxonomy" class="regular-text"
                               placeholder="<?php esc_attr_e( 'e.g. topics (leave blank to use remote taxonomies with same slug as local ones)', 'termconnect' ); ?>">
                        <p class="description"><?php esc_html_e( 'REST base of the taxonomy on the peer site. Leave blank when the peer uses the same taxonomy slug as your site.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr id="tconn-lt-pane-poll-row" style="display:none">
                    <th scope="row"><label for="tconn-lt-pane-poll-interval"><?php esc_html_e( 'Poll interval (seconds)', 'termconnect' ); ?></label></th>
                    <td>
                        <input type="number" id="tconn-lt-pane-poll-interval" name="tconn_lt_poll_interval" class="small-text" min="300" max="86400" step="1" value="3600" disabled>
                        <p class="description"><?php esc_html_e( 'How often to poll the feed. Minimum 300 seconds, maximum 86400 (24 hours).', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr id="tconn-lt-pane-maxposts-row" style="display:none">
                    <th scope="row"><label for="tconn-lt-pane-max-posts"><?php esc_html_e( 'Max cached posts', 'termconnect' ); ?></label></th>
                    <td>
                        <input type="number" id="tconn-lt-pane-max-posts" name="tconn_lt_max_cached_posts" class="small-text" min="50" max="5000" step="1" value="500" disabled>
                        <p class="description"><?php esc_html_e( 'Maximum posts to accumulate across polls. Oldest are pruned when exceeded.', 'termconnect' ); ?></p>
                    </td>
                </tr>
            </table>

            <div style="display:flex;gap:8px;align-items:center;margin-top:8px">
                <button type="submit" id="tconn-lt-pane-submit" class="button button-primary"><?php esc_html_e( 'Add Peer Site', 'termconnect' ); ?></button>
                <button type="button" id="tconn-lt-pane-cancel" class="button"><?php esc_html_e( 'Cancel', 'termconnect' ); ?></button>
            </div>
        </form>
        </div><!-- #tconn-lt-pane -->
        <?php
        tconn_enqueue_page_script( 'peer-sites-pane', 'tconnPeerSitesPane', array(
            'peerSiteUrl' => __( 'Peer site URL', 'termconnect' ),
            'feedUrl' => __( 'Feed URL', 'termconnect' ),
            'wikiUrl' => __( 'Wiki URL', 'termconnect' ),
            'uriPrefix' => __( 'URI Prefix', 'termconnect' ),
            'uriDescWordpress' => __( 'The peer site root URL. No path needed — the taxonomy archive path is derived automatically from the Remote taxonomy REST base.', 'termconnect' ),
            'uriDescFeed' => __( 'The full RSS or Atom feed URL.', 'termconnect' ),
            'uriDescMediawiki' => __( 'The wiki article URL prefix (e.g. https://wiki.example.com/wiki/). Autocomplete is provided automatically via the OpenSearch API.', 'termconnect' ),
            'uriDescOther' => __( 'URL prefix prepended to the identifier to form the full URI.', 'termconnect' ),
            'addPeerSite' => __( 'Add Peer Site', 'termconnect' ),
            'restrictToTaxonomies' => __( 'Restrict to Taxonomies', 'termconnect' ),
            'editPeerSiteSettings' => __( 'Edit Peer Site Settings', 'termconnect' ),
            'saveChanges' => __( 'Save Changes', 'termconnect' ),
        ) );
        ?>
    </div>
    <?php
}
