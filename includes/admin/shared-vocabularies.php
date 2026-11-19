<?php
/**
 * Shared Vocabularies — admin page (Terms → Shared Vocabularies).
 *
 * Sources are grouped into four fixed-priority scope tabs:
 *   Taxonomies → Term Groups (HT only) → Term Hierarchies → Individual Terms
 * Within each tab the order is user-controlled via drag-to-reorder and determines
 * first-wins priority when multiple sources could claim the same term.
 *
 * @package TermConnect
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Render the Shared Vocabularies admin page.
 *
 * @since 1.0.0
 */
function tconn_sv_render_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Permission denied.', 'termconnect' ) );
    }

    $sources   = tconn_sv_sort_sources( get_option( 'tconn_shared_vocabularies', array() ) );
    $nonce     = wp_create_nonce( 'tconn_sv_admin' );
    $ht_active = function_exists( 'htax_get_terms_in_groups' );

    $peer_sites = array_filter(
        tconn_get_enabled_link_types(),
        static fn( $peer_site ) => 'wordpress' === ( $peer_site['platform'] ?? '' )
    );

    $by_scope = array(
        'full' => array(),
        'remote_group' => array(),
        'local_group' => array(),
        'roots' => array(),
        'terms' => array(),
    );
    foreach ( $sources as $src ) {
        $scope = $src['scope'] ?? 'full';
        if ( isset( $by_scope[ $scope ] ) ) {
            $by_scope[ $scope ][] = $src;
        }
    }

    $scope_meta = array(
        'full'         => array(
            'label' => __( 'Taxonomies', 'termconnect' ),
            'desc'  => __( 'Mirror an entire taxonomy from a peer site. All terms are created or linked locally, matched by slug.', 'termconnect' ),
        ),
        'remote_group' => array(
            'label' => __( 'Remote Groups', 'termconnect' ),
            'desc'  => __( 'Mirror a remote HyperTaxonomy group from a peer site. Members are fetched and created locally, then assigned to a matching local group.', 'termconnect' ),
        ),
        'local_group'  => array(
            'label' => __( 'Local Groups', 'termconnect' ),
            'desc'  => __( 'Delegate all members of a local HyperTaxonomy group to a peer site, matched by slug.', 'termconnect' ),
        ),
        'roots'        => array(
            'label' => __( 'Term Hierarchies', 'termconnect' ),
            'desc'  => __( 'Mirror specific hierarchy branches — select one or more root terms; their full subtrees are synced.', 'termconnect' ),
        ),
        'terms'        => array(
            'label' => __( 'Individual Terms', 'termconnect' ),
            'desc'  => __( 'Mirror specific individual terms from a peer site, matched by slug. Descendants are not included.', 'termconnect' ),
        ),
    );

    $tab_scopes = $ht_active
        ? array( 'full', 'remote_group', 'local_group', 'roots', 'terms' )
        : array( 'full', 'roots', 'terms' );

    wp_enqueue_script( 'jquery-ui-sortable' );
    wp_enqueue_style( 'tconn-term-edit', TCONN_PLUGIN_URL . 'assets/css/tconn-term-edit.css', array(), TCONN_VERSION );

    $merge_proposals = get_option( 'tconn_merge_proposals', array() );
    ?>
    <?php ob_start(); ?>
        .tconn-sv-drag-handle { cursor:move; color:#bbb; padding:0 8px; font-size:18px; line-height:1; user-select:none; }
        .tconn-sv-drag-handle:hover { color:#555; }
        .tconn-sv-drag-placeholder td { background:#e7f3ff !important; }
        @keyframes tconn-spin { to { transform:rotate(360deg); } }
        .tconn-sv-syncing .dashicons { display:inline-block; animation:tconn-spin .8s linear infinite; }
        #tconn-sv-roots-list:has(input:disabled) { background:#f6f7f7; border-color:#dcdcde; }
        #tconn-sv-roots-list:has(input:disabled) input { color:#a7aaad; cursor:not-allowed; }
        #tconn-sv-roots-list:has(input.tconn-sv-term-searching)::after { content:''; display:inline-block; width:14px; height:14px; border:2px solid #c3c4c7; border-top-color:#2271b1; border-radius:50%; animation:tconn-spin .7s linear infinite; vertical-align:middle; margin-left:4px; flex-shrink:0; }
        #tconn-sv-term-search { height:22px !important; min-height:0 !important; }
        #tconn-sv-roots-list .tconn-link-pill.selected { background:#2271b1; color:#fff; border-color:#2271b1; }
        #tconn-sv-roots-list .tconn-link-pill.selected .tconn-link-pill-remove { color:#fff; }
        .tconn-sv-pill-warn { font-size:11px; margin-right:3px; color:#dba617; }
    <?php tconn_print_inline_style( 'tconn-shared-vocabularies', ob_get_clean() ); ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Shared Vocabularies', 'termconnect' ); ?></h1>
        <hr class="wp-header-end">

        <?php if ( empty( $peer_sites ) ) : ?>
        <div class="notice notice-warning inline">
            <p>
            <?php
            printf(
                /* translators: %s: Peer Sites admin URL */
                wp_kses( __( 'No WordPress peer sites configured. Add a WordPress peer in <a href="%s">Peer Sites</a> first.', 'termconnect' ), array( 'a' => array( 'href' => array() ) ) ),
                esc_url( admin_url( 'admin.php?page=tconn-peer-sites' ) )
               );
            ?>
            </p>
        </div>
        <?php endif; ?>

        <!-- Backdrop for floating form -->
        <div id="tconn-sv-form-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:160000"></div>

        <!-- Shared add/edit form (scope-driven by active tab) -->
        <div id="tconn-sv-form" style="display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;width:min(700px,90vw);max-height:90vh;overflow-y:auto;z-index:160001;box-shadow:0 8px 32px rgba(0,0,0,.18)">
            <h3 style="margin:0 0 16px" id="tconn-sv-form-title"><?php esc_html_e( 'Add Vocabulary Source', 'termconnect' ); ?></h3>
            <input type="hidden" id="tconn-sv-edit-id" value="">
            <input type="hidden" id="tconn-sv-active-scope" value="full">
            <table class="form-table" style="margin:0">
                <tr>
                    <th><label for="tconn-sv-name"><?php esc_html_e( 'Name', 'termconnect' ); ?></label></th>
                    <td>
                        <input type="text" id="tconn-sv-name" class="regular-text"
                               placeholder="<?php esc_attr_e( 'Optional — helps you distinguish this source', 'termconnect' ); ?>">
                    </td>
                </tr>
                <tr>
                    <th><label for="tconn-sv-description"><?php esc_html_e( 'Description', 'termconnect' ); ?></label></th>
                    <td>
                        <textarea id="tconn-sv-description" class="regular-text" rows="2"
                                  placeholder="<?php esc_attr_e( 'Optional', 'termconnect' ); ?>"></textarea>
                    </td>
                </tr>
                <tr id="tconn-sv-row-peer">
                    <th><label for="tconn-sv-peer"><?php esc_html_e( 'Peer site', 'termconnect' ); ?></label></th>
                    <td>
                        <select id="tconn-sv-peer" style="min-width:220px">
                            <option value="">&mdash; <?php esc_html_e( 'Select peer site', 'termconnect' ); ?> &mdash;</option>
                            <?php foreach ( $peer_sites as $peer_site_slug => $peer_site ) : ?>
                            <option value="<?php echo esc_attr( $peer_site_slug ); ?>"><?php echo esc_html( $peer_site['label'] ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr id="tconn-sv-row-taxonomy">
                    <th><label for="tconn-sv-taxonomy"><?php esc_html_e( 'Remote taxonomy', 'termconnect' ); ?></label></th>
                    <td>
                        <select id="tconn-sv-taxonomy" style="min-width:220px" disabled>
                            <option value="">&mdash; <?php esc_html_e( 'Select peer site first', 'termconnect' ); ?> &mdash;</option>
                        </select>
                        <span id="tconn-sv-taxonomy-loading" style="display:none;margin-left:8px;color:#888"><?php esc_html_e( 'Loading…', 'termconnect' ); ?></span>
                    </td>
                </tr>
                <tr id="tconn-sv-row-roots" style="display:none">
                    <th id="tconn-sv-roots-label"><?php esc_html_e( 'Root terms', 'termconnect' ); ?></th>
                    <td>
                        <div style="position:relative">
                            <div id="tconn-sv-roots-list" class="tconn-links-container" style="cursor:text;min-height:0">
                                <input type="text" id="tconn-sv-term-search"
                                       placeholder="<?php esc_attr_e( 'Search terms on peer…', 'termconnect' ); ?>"
                                       disabled autocomplete="off"
                                       style="border:none;outline:none;box-shadow:none;background:transparent;padding:2px 4px;flex:1 1 auto;min-width:120px;font-size:13px;height:22px;margin:0">
                            </div>
                            <ul id="tconn-sv-term-suggestions" style="display:none;position:absolute;top:100%;left:0;background:#fff;border:1px solid #ddd;border-top:none;z-index:9999;list-style:none;margin:-1px 0 0;padding:0;min-width:200px;max-height:200px;box-shadow:0 1px 2px rgba(0,0,0,.07)"></ul>
                        </div>
                        <p id="tconn-sv-coverage-warning" class="description" style="display:none;margin-top:6px;color:#996800"><?php esc_html_e( 'One or more terms are already covered by a higher-priority source and will be skipped during sync.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr id="tconn-sv-row-remote-group" style="display:none">
                    <th><label for="tconn-sv-remote-group"><?php esc_html_e( 'Remote group', 'termconnect' ); ?></label></th>
                    <td>
                        <select id="tconn-sv-remote-group" style="min-width:220px" disabled>
                            <option value="">&mdash; <?php esc_html_e( 'Select peer site first', 'termconnect' ); ?> &mdash;</option>
                        </select>
                        <span id="tconn-sv-remote-group-loading" style="display:none;margin-left:8px;color:#888"><?php esc_html_e( 'Loading…', 'termconnect' ); ?></span>
                        <p class="description" style="margin-top:6px"><?php esc_html_e( 'Members of the remote group will be fetched and mirrored locally, then assigned to a local group with the same slug (created if missing).', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr id="tconn-sv-row-group" style="display:none">
                    <th><label for="tconn-sv-group-id"><?php esc_html_e( 'Local group', 'termconnect' ); ?></label></th>
                    <td>
                        <select id="tconn-sv-group-id" style="min-width:220px">
                            <option value="">&mdash; <?php esc_html_e( 'Loading groups…', 'termconnect' ); ?> &mdash;</option>
                        </select>
                        <p class="description"><?php esc_html_e( 'All group members will be delegated to the remote peer by slug.', 'termconnect' ); ?></p>
                        <label style="display:block;margin-top:6px">
                            <input type="checkbox" id="tconn-sv-group-sync-desc" value="1">
                            <?php esc_html_e( 'Sync descendants of hierarchical group members', 'termconnect' ); ?>
                        </label>
                    </td>
                </tr>
                <tr id="tconn-sv-row-rel-delegation" style="display:none">
                    <th><?php esc_html_e( 'Relationship delegation', 'termconnect' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="tconn-sv-rel-delegation" value="1">
                            <?php esc_html_e( 'Sync relationship types and relationships from this peer', 'termconnect' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Fetches custom relationship type definitions and term relationships with each sync, and writes each relationship. This adds time on large taxonomies, so it is disabled by default.', 'termconnect' ); ?></p>
                        <div id="tconn-sv-cross-taxonomy-row" style="display:none;margin-top:8px">
                            <label>
                                <input type="checkbox" id="tconn-sv-cross-taxonomy" value="1">
                                <?php esc_html_e( 'Include cross-taxonomy relationships', 'termconnect' ); ?>
                            </label>
                            <p class="description"><?php esc_html_e( 'Write relationship rows whose target term is in a different taxonomy. Only attempted when the target is also fully delegated to this peer. Requires at least one prior full sync of each involved taxonomy.', 'termconnect' ); ?></p>
                        </div>
                    </td>
                </tr>
                <tr id="tconn-sv-row-orphan">
                    <th><?php esc_html_e( 'Missing terms', 'termconnect' ); ?></th>
                    <td>
                        <label style="display:block;margin-bottom:2px"><input type="radio" name="tconn-sv-orphan-action" value="flag" checked> <?php esc_html_e( 'Flag for review (default)', 'termconnect' ); ?></label>
                        <label style="display:block;margin-bottom:2px"><input type="radio" name="tconn-sv-orphan-action" value="delete_clean"> <?php esc_html_e( 'Delete if no local posts or relationships', 'termconnect' ); ?></label>
                        <label><input type="radio" name="tconn-sv-orphan-action" value="delete"> <?php esc_html_e( 'Delete unconditionally', 'termconnect' ); ?></label>
                        <p class="description"><?php esc_html_e( 'What to do when a delegated term is confirmed missing on this peer site (deleted, hidden, or moved to another taxonomy). Flagged terms appear in the Site Health issue count with status "not found".', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr id="tconn-sv-row-misplace">
                    <th><?php esc_html_e( 'Parent mismatch', 'termconnect' ); ?></th>
                    <td>
                        <label style="display:block;margin-bottom:2px"><input type="radio" name="tconn-sv-misplace" value="flag" checked> <?php esc_html_e( 'Flag for review (default)', 'termconnect' ); ?></label>
                        <label style="display:block;margin-bottom:2px"><input type="radio" name="tconn-sv-misplace" value="link-only"> <?php esc_html_e( 'Link only — keep local parent', 'termconnect' ); ?></label>
                        <label><input type="radio" name="tconn-sv-misplace" value="re-parent"> <?php esc_html_e( 'Re-parent to match remote hierarchy', 'termconnect' ); ?></label>
                        <p class="description"><?php esc_html_e( 'What to do when a synced term has a different parent locally than on the peer site. Applies to hierarchical taxonomies only.', 'termconnect' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="tconn-sv-interval"><?php esc_html_e( 'Sync interval', 'termconnect' ); ?></label></th>
                    <td>
                        <select id="tconn-sv-interval">
                            <option value="twicedaily"><?php esc_html_e( 'Twice daily', 'termconnect' ); ?></option>
                            <option value="daily" selected><?php esc_html_e( 'Daily', 'termconnect' ); ?></option>
                            <option value="weekly"><?php esc_html_e( 'Weekly', 'termconnect' ); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Sync fields', 'termconnect' ); ?></th>
                    <td>
                        <label style="display:block;margin-bottom:4px">
                            <input type="checkbox" id="tconn-sv-sync-name" value="1" checked>
                            <?php esc_html_e( 'Sync name from peer site', 'termconnect' ); ?>
                        </label>
                        <label style="display:block;margin-bottom:4px">
                            <input type="checkbox" id="tconn-sv-sync-description" value="1" checked>
                            <?php esc_html_e( 'Sync description from peer site', 'termconnect' ); ?>
                        </label>
                        <label id="tconn-sv-sync-links-label" style="display:none">
                            <input type="checkbox" checked disabled>
                            <?php esc_html_e( 'Sync external links from peer site', 'termconnect' ); ?>
                        </label>
                    </td>
                </tr>
            </table>
            <div id="tconn-sv-conflict-area" style="display:none;margin-top:12px;padding:10px 12px;background:#fff8e5;border:1px solid #d6a700;border-radius:3px">
                <strong><?php esc_html_e( 'Review before continuing:', 'termconnect' ); ?></strong>
                <p style="margin:6px 0 0"><?php esc_html_e( 'The selected terms will be linked to the remote peer. Depending on the Sync fields settings above, their local name and/or description will be replaced with the remote values — the originals are backed up and restored automatically if delegation ends. Inherited external links can optionally be kept as local links when that happens.', 'termconnect' ); ?></p>
                <label style="display:block;margin-top:8px">
                    <input type="checkbox" id="tconn-sv-conflict-confirm">
                    <?php esc_html_e( 'I understand and want to proceed.', 'termconnect' ); ?>
                </label>
            </div>
            <div style="margin-top:16px;display:flex;gap:8px;align-items:center">
                <button type="button" class="button button-primary tconn-sv-save-btn"><?php esc_html_e( 'Save source', 'termconnect' ); ?></button>
                <button type="button" class="button tconn-sv-cancel-btn"><?php esc_html_e( 'Cancel', 'termconnect' ); ?></button>
                <span class="tconn-sv-form-status description"></span>
            </div>
        </div>

        <!-- Merge proposals -->
        <?php if ( ! empty( $merge_proposals ) ) : ?>
        <div id="tconn-sv-merge-section" style="margin:16px 0 24px">
            <h2 style="font-size:1.1em;margin-bottom:6px"><?php esc_html_e( 'Merge Proposals', 'termconnect' ); ?></h2>
            <p class="description" style="margin-bottom:10px"><?php esc_html_e( 'These orphaned terms appear to be the same concept as a currently mirrored term, matched by a shared external identifier. Merging reassigns posts to the new term and creates an archive redirect from the old slug. Requires HyperTaxonomy.', 'termconnect' ); ?></p>
            <table class="wp-list-table widefat fixed striped" id="tconn-sv-merge-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Orphaned term', 'termconnect' ); ?></th>
                        <th><?php esc_html_e( 'Replace with', 'termconnect' ); ?></th>
                        <th><?php esc_html_e( 'Matched by', 'termconnect' ); ?></th>
                        <th><?php esc_html_e( 'Detected', 'termconnect' ); ?></th>
                        <th style="width:160px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php
                foreach ( $merge_proposals as $proposal_id => $proposal ) :
                    $orphan    = get_term( (int) $proposal['orphan_term_id'] );
                    $candidate = get_term( (int) $proposal['candidate_term_id'] );
                    if ( ! $orphan || is_wp_error( $orphan ) || ! $candidate || is_wp_error( $candidate ) ) {
                        continue;
                    }
                    ?>
                    <tr data-proposal-id="<?php echo esc_attr( $proposal_id ); ?>">
                        <td><strong><?php echo esc_html( $proposal['orphan_name'] ); ?></strong><br><code><?php echo esc_html( $proposal['orphan_slug'] ); ?></code></td>
                        <td><strong><?php echo esc_html( $proposal['candidate_name'] ); ?></strong><br><code><?php echo esc_html( $proposal['candidate_slug'] ); ?></code></td>
                        <td><code><?php echo esc_html( $proposal['match_reason'] ); ?></code></td>
                        <td><?php echo esc_html( human_time_diff( (int) $proposal['detected_at'] ) . ' ' . __( 'ago', 'termconnect' ) ); ?></td>
                        <td style="white-space:nowrap">
                            <button type="button" class="button button-small tconn-sv-merge-btn"
                                    data-proposal-id="<?php echo esc_attr( $proposal_id ); ?>"
                                    data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Merge', 'termconnect' ); ?></button>
                            <button type="button" class="button button-small tconn-sv-dismiss-merge"
                                    data-proposal-id="<?php echo esc_attr( $proposal_id ); ?>"
                                    data-nonce="<?php echo esc_attr( $nonce ); ?>"
                                    style="margin-left:4px"><?php esc_html_e( 'Dismiss', 'termconnect' ); ?></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <!-- Priority explanation -->
        <p class="description" style="margin:12px 0 4px">
            <?php
            $priority_note = __( 'Tabs are ordered by priority — if the same term is covered by rows in multiple tabs, the earlier (broader-scoped) tab wins. Within a tab, rows are checked top-to-bottom — the first matching row wins. Drag rows up or down to change their order.', 'termconnect' );
            if ( $ht_active ) {
                echo wp_kses(
                    sprintf(
                        /* translators: each %s is a bold tab name — 1: Taxonomies, 2: Remote Groups, 3: Local Groups, 4: Term Hierarchies, 5: Individual Terms */
                        __( 'Each row defines a remote site to mirror terms from. Rows in the %1$s tab mirror a full remote taxonomy; %2$s rows fetch a remote HyperTaxonomy group and mirror its members locally; %3$s rows delegate local group members to a peer site by slug; %4$s rows mirror selected terms and branches of their descendants; %5$s rows mirror just selected terms.', 'termconnect' ),
                        '<strong>' . esc_html__( 'Taxonomies', 'termconnect' ) . '</strong>',
                        '<strong>' . esc_html__( 'Remote Groups', 'termconnect' ) . '</strong>',
                        '<strong>' . esc_html__( 'Local Groups', 'termconnect' ) . '</strong>',
                        '<strong>' . esc_html__( 'Term Hierarchies', 'termconnect' ) . '</strong>',
                        '<strong>' . esc_html__( 'Individual Terms', 'termconnect' ) . '</strong>'
                    ),
                    array( 'strong' => array() )
                );
                echo ' ' . esc_html( $priority_note );
            } else {
                echo wp_kses(
                    sprintf(
                        /* translators: each %s is a bold tab name — 1: Taxonomies, 2: Term Hierarchies, 3: Individual Terms */
                        __( 'Each row defines a remote site and taxonomy to mirror terms from. Rows in the %1$s tab mirror a full remote taxonomy; %2$s rows mirror selected terms and branches of their descendants; %3$s rows mirror just selected terms.', 'termconnect' ),
                        '<strong>' . esc_html__( 'Taxonomies', 'termconnect' ) . '</strong>',
                        '<strong>' . esc_html__( 'Term Hierarchies', 'termconnect' ) . '</strong>',
                        '<strong>' . esc_html__( 'Individual Terms', 'termconnect' ) . '</strong>'
                    ),
                    array( 'strong' => array() )
                );
                echo ' ' . esc_html( $priority_note );
            }
            ?>
        </p>

        <!-- Scope tabs -->
        <nav class="nav-tab-wrapper" id="tconn-sv-tabs" style="margin-top:8px">
            <?php
            $first_tab = true;
            foreach ( $tab_scopes as $scope_key ) :
                $count = count( $by_scope[ $scope_key ] );
                ?>
            <a href="#" class="nav-tab<?php echo $first_tab ? ' nav-tab-active' : ''; ?>"
               data-scope="<?php echo esc_attr( $scope_key ); ?>">
                <?php echo esc_html( $scope_meta[ $scope_key ]['label'] ); ?>
                <?php if ( $count ) : ?>
                <span style="margin-left:4px;background:#72aee6;color:#fff;border-radius:10px;padding:1px 7px;font-size:11px"><?php echo esc_html( (string) $count ); ?></span>
                <?php endif; ?>
            </a>
                <?php
                $first_tab = false;
endforeach;
            ?>
        </nav>

        <!-- Scope panels -->
        <?php
        $first_panel = true;
        foreach ( $tab_scopes as $scope_key ) :
            $panel_sources = $by_scope[ $scope_key ];
            ?>
        <div id="tconn-sv-panel-<?php echo esc_attr( $scope_key ); ?>"
             class="tconn-sv-panel"
             style="background:transparent;border:1px solid #c3c4c7;border-top:none;border-radius:0 0 4px 4px;padding:16px;<?php echo $first_panel ? '' : 'display:none'; ?>">
            <p class="description" style="margin:0 0 12px"><?php echo esc_html( $scope_meta[ $scope_key ]['desc'] ); ?></p>
            <button type="button" class="button tconn-sv-add-btn"
                    data-scope="<?php echo esc_attr( $scope_key ); ?>"
                    style="margin-bottom:12px">
                <?php esc_html_e( '+ Add source', 'termconnect' ); ?>
            </button>
            <?php if ( ! empty( $panel_sources ) ) : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:26px"></th>
                        <th><?php esc_html_e( 'Source', 'termconnect' ); ?></th>
                        <th><?php esc_html_e( 'Detail', 'termconnect' ); ?></th>
                        <th><?php esc_html_e( 'Last synced', 'termconnect' ); ?></th>
                        <th style="width:220px"><?php esc_html_e( 'Actions', 'termconnect' ); ?></th>
                    </tr>
                </thead>
                <tbody id="tconn-sv-tbody-<?php echo esc_attr( $scope_key ); ?>">
                <?php
                foreach ( $panel_sources as $src ) :
                    $peer_site       = tconn_get_link_type( $src['peer_site_slug'] );
                    $peer_site_label = $peer_site ? $peer_site['label'] : $src['peer_site_slug'];
                    $last_sync       = $src['last_sync']
                        ? human_time_diff( (int) $src['last_sync'] ) . ' ' . __( 'ago', 'termconnect' )
                        : __( 'Never', 'termconnect' );

                    if ( 'remote_group' === $src['scope'] ) {
                        $detail = esc_html( $src['remote_group_name'] ?? ( $src['remote_group_slug'] ?? '' ) );
                    } elseif ( 'local_group' === $src['scope'] ) {
                        $detail = esc_html( $src['group_name'] ?? '' );
                    } elseif ( 'full' === $src['scope'] ) {
                        $detail = esc_html( $src['taxonomy'] );
                    } else {
                        $term_count = count( $src['roots'] ?? array() );
                        $detail     = esc_html( $src['taxonomy'] )
                            . ' <span class="description">('
                            /* translators: %d: number of terms */
                            . esc_html( sprintf( _n( '%d term', '%d terms', $term_count, 'termconnect' ), $term_count ) )
                            . ')</span>';
                    }
                    ?>
                <tr data-id="<?php echo esc_attr( $src['id'] ); ?>">
                    <td><span class="tconn-sv-drag-handle" title="<?php esc_attr_e( 'Drag to reorder', 'termconnect' ); ?>">&#8942;</span></td>
                    <td>
                        <?php if ( ! empty( $src['sv_name'] ) ) : ?>
                        <strong><?php echo esc_html( $src['sv_name'] ); ?></strong>
                        <div class="description" style="font-size:12px"><?php echo esc_html( $peer_site_label ); ?></div>
                        <?php else : ?>
                        <strong><?php echo esc_html( $peer_site_label ); ?></strong>
                        <?php endif; ?>
                    </td>
                    <td><?php echo wp_kses( $detail, array( 'span' => array( 'class' => array() ) ) ); ?></td>
                    <td class="description" style="font-size:12px"><?php echo esc_html( $last_sync ); ?></td>
                    <td style="white-space:nowrap">
                        <button type="button" class="button button-small tconn-sv-sync-now"
                                data-id="<?php echo esc_attr( $src['id'] ); ?>"
                                data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Sync now', 'termconnect' ); ?></button>
                        <button type="button" class="button button-small tconn-sv-edit-btn"
                                data-source="<?php echo esc_attr( wp_json_encode( $src ) ); ?>"><?php esc_html_e( 'Edit', 'termconnect' ); ?></button>
                        <button type="button" class="button button-small tconn-sv-delete-btn"
                                data-id="<?php echo esc_attr( $src['id'] ); ?>"
                                data-nonce="<?php echo esc_attr( $nonce ); ?>"
                                style="color:#d63638"><?php esc_html_e( 'Remove', 'termconnect' ); ?></button>
                        <?php if ( ! empty( $src['last_sync_result'] ) ) : ?>
                        <div class="tconn-sv-sync-result description" style="white-space:normal;font-size:11px;margin-top:3px">&#10003; <?php echo esc_html( $src['last_sync_result'] ); ?></div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else : ?>
            <p class="description"><?php esc_html_e( 'No sources configured for this scope yet.', 'termconnect' ); ?></p>
            <?php endif; ?>
        </div>
            <?php
            $first_panel = false;
endforeach;
        ?>
    </div>

    <?php
    tconn_enqueue_page_script( 'shared-vocabularies', 'tconnSharedVocab', array(
        'nonce' => $nonce,
        'sources' => array_values( $sources ),
        'peerSites' => $peer_sites,
        'thisTermIsAlreadyCovered' => /* translators: Keep %scope% and %peer% as they are: they are replaced with the source type and the peer site name */ __( 'This term is already covered by a broader %scope% source from %peer%, so it will be skipped during sync.', 'termconnect' ),
        'thisTermIsAlreadyIn' => /* translators: Keep %scope% and %peer% as they are: they are replaced with the source type and the peer site name */ __( 'This term is already in another %scope% source from %peer%, so it will be skipped during sync.', 'termconnect' ),
        'scopeLabels' => array(
            'full' => __( 'Taxonomies', 'termconnect' ),
            'remote_group' => __( 'Remote Groups', 'termconnect' ),
            'local_group' => __( 'Local Groups', 'termconnect' ),
            'roots' => __( 'Term Hierarchies', 'termconnect' ),
            'terms' => __( 'Individual Terms', 'termconnect' ),
        ),
        'hierarchicalTaxonomies' => array_values( get_taxonomies( array( 'hierarchical' => true ) ) ),
        'tabScopes' => array_values( $tab_scopes ),
        'individualTerms' => __( 'Individual terms', 'termconnect' ),
        'rootTerms' => __( 'Root terms', 'termconnect' ),
        'addVocabularySource' => __( 'Add Vocabulary Source', 'termconnect' ),
        'selectPeerSiteFirst' => __( 'Select peer site first', 'termconnect' ),
        'youHaveUnsavedChangesLeave' => __( 'You have unsaved changes. Leave without saving?', 'termconnect' ),
        'selectHierarchicalTaxonomy' => __( '— Select hierarchical taxonomy —', 'termconnect' ),
        'selectTaxonomy' => __( '— Select taxonomy —', 'termconnect' ),
        'couldNotLoadTaxonomies' => __( 'Could not load taxonomies', 'termconnect' ),
        'selectGroup' => __( '— Select group —', 'termconnect' ),
        'selectPeerSiteFirst2' => __( '— Select peer site first —', 'termconnect' ),
        'couldNotLoadGroups' => __( 'Could not load groups', 'termconnect' ),
        'addAtLeastOneTerm' => __( 'Add at least one term.', 'termconnect' ),
        'selectAHypertaxonomyGroup' => __( 'Select a HyperTaxonomy group.', 'termconnect' ),
        'selectARemoteGroup' => __( 'Select a remote group.', 'termconnect' ),
        'selectAPeerSite' => __( 'Select a peer site.', 'termconnect' ),
        'enterATaxonomy' => __( 'Enter a taxonomy.', 'termconnect' ),
        'saving' => __( 'Saving…', 'termconnect' ),
        'continuePrompt' => __( 'Continue?', 'termconnect' ),
        'reviewConflictsAboveThenSave' => __( 'Review conflicts above, then save again.', 'termconnect' ),
        'error' => __( 'Error.', 'termconnect' ),
        'requestFailed' => __( 'Request failed.', 'termconnect' ),
        'syncing' => __( 'Syncing…', 'termconnect' ),
        'editVocabularySource' => __( 'Edit Vocabulary Source', 'termconnect' ),
        'removeThisSourceAllDelegation' => __( 'Remove this source? All delegation to terms from this source will end, regardless of scope.', 'termconnect' ),
        'syncTimedOutTheRemote' => __( 'Sync timed out — the remote site may be slow or unreachable.', 'termconnect' ),
        'mergeThisOrphanedTermInto' => __( 'Merge this orphaned term into the active term? Posts will be reassigned and an archive redirect created. This cannot be undone.', 'termconnect' ),
    ), array( 'jquery', 'jquery-ui-sortable' ) );
    ?>
    <?php
}

