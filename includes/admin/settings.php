<?php
/**
 * TermConnect Settings page — Settings → TermConnect.
 *
 * @package TermConnect
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TConn_Settings_Page {

    /** Registered on admin_init so wp_safe_redirect() fires before any page output. */
    public static function handle_save(): void {
        if ( ! isset( $_POST['tconn_settings_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['tconn_settings_nonce'] ) ), 'tconn_settings_save' ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'termconnect' ) );
        }

        self::save();

        $tab      = sanitize_key( wp_unslash( $_POST['tconn_current_tab'] ?? 'general' ) );
        $redirect = add_query_arg(
            array(
                'page' => 'termconnect-settings',
                'tab' => $tab,
                'tconn-settings-saved' => '1',
            ),
            admin_url( 'options-general.php' )
        );
        wp_safe_redirect( $redirect );
        exit;
    }

    // =========================================================================
    // RENDER
    // =========================================================================

    /**
     * Render the Settings → TermConnect page.
     *
     * @since 1.0.0
     */
    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'termconnect' ) );
        }

        $options = get_option( 'tconn_settings', array() );

        // Notices.
        if ( isset( $_GET['tconn-settings-saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'termconnect' ) . '</p></div>';
        }
        $import_result = sanitize_key( wp_unslash( $_GET['tconn-import'] ?? '' ) );
        if ( 'ok' === $import_result ) {
            $count = absint( wp_unslash( $_GET['tconn-import-count'] ?? 0 ) );
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                /* translators: %d: number of records */
                esc_html( sprintf( __( 'Import complete — %d records restored.', 'termconnect' ), $count ) )
            );
        } elseif ( 'no-vocabularies' === $import_result ) {
            $count = absint( wp_unslash( $_GET['tconn-import-count'] ?? 0 ) );
            printf(
                '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                /* translators: %d: number of records */
                esc_html( sprintf( __( 'Import partly complete — %d records restored, but the Shared Vocabularies were not imported because another update was in progress. Import the file again to add them.', 'termconnect' ), $count ) )
            );
        } elseif ( in_array( $import_result, array( 'invalid', 'no-file' ), true ) ) {
            $msg = 'no-file' === $import_result
                ? __( 'Import failed — no file was uploaded.', 'termconnect' )
                : __( 'Import failed — the file could not be parsed.', 'termconnect' );
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
        }

        $valid_tabs = array( 'general', 'peer-sites', 'shared-vocabularies', 'cache', 'export-import', 'advanced' );
        $requested  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
        $active_tab = in_array( $requested, $valid_tabs, true ) ? $requested : 'general';
        $base_url   = admin_url( 'options-general.php?page=termconnect-settings' );

        $tabs = array(
            'general'            => __( 'General', 'termconnect' ),
            'peer-sites'         => __( 'Peer Sites', 'termconnect' ),
            'shared-vocabularies' => __( 'Shared Vocabularies', 'termconnect' ),
            'cache'              => __( 'Cache', 'termconnect' ),
            'export-import'      => __( 'Export / Import', 'termconnect' ),
            'advanced'           => __( 'Advanced', 'termconnect' ),
        );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <nav class="nav-tab-wrapper">
                <?php foreach ( $tabs as $key => $label ) : ?>
                <a href="<?php echo esc_url( add_query_arg( 'tab', $key, $base_url ) ); ?>"
                   class="nav-tab <?php echo $active_tab === $key ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html( $label ); ?>
                </a>
                <?php endforeach; ?>
            </nav>

            <?php if ( 'export-import' !== $active_tab ) : ?>
                <?php tconn_enqueue_page_script( 'unsaved-guard', 'tconnUnsavedGuard', array() ); ?>
            <form method="post" data-tconn-unsaved-guard>
                <?php wp_nonce_field( 'tconn_settings_save', 'tconn_settings_nonce' ); ?>
                <input type="hidden" name="tconn_current_tab" value="<?php echo esc_attr( $active_tab ); ?>" />
                <?php // Marks which tab's fields this form carries: save() updates only that tab's settings. ?>
                <input type="hidden" name="tconn_settings[_<?php echo esc_attr( str_replace( '-', '_', $active_tab ) ); ?>_tab_present]" value="1" />
            <?php endif; ?>

                <?php
                switch ( $active_tab ) {
                    case 'general':
                        self::render_general_tab( $options );
                        break;
                    case 'shared-vocabularies':
                        self::render_shared_vocabularies_tab( $options );
                        break;
                    case 'peer-sites':
                        self::render_peer_sites_tab( $options );
                        break;
                    case 'cache':
                        self::render_cache_tab( $options );
                        break;
                    case 'export-import':
                        self::render_export_import_tab();
                        break;
                    case 'advanced':
                        self::render_advanced_tab( $options );
                        break;
                }
                ?>

            <?php if ( 'export-import' !== $active_tab ) : ?>
                <?php submit_button( __( 'Save Settings', 'termconnect' ) ); ?>
            </form>
            <?php endif; ?>
        </div>
        <?php
    }

    // =========================================================================
    // TABS
    // =========================================================================

    /**
     * Render the General tab: enabled taxonomies, See also, and link suggestions.
     *
     * @since 1.0.0
     * @param array $options Saved settings.
     */
    private static function render_general_tab( array $options ): void {
        $enabled  = TConn_Settings::get_enabled_taxonomies();
        $all_taxa = self::selectable_taxonomies();

        // Taxonomies forced on by a companion plugin via the tconn_enabled_taxonomies
        // filter (present in the effective list but not the stored option). Their
        // checkboxes are shown checked but disabled — toggling them here would have
        // no effect, since the filter re-adds them every request.
        $stored = (array) get_option( 'tconn_enabled_taxonomies', array() );
        $forced = array_diff( $enabled, $stored );

        $show_see_also                = (bool) ( $options['link_types_show_see_also'] ?? true );
        $see_also_format              = $options['see_also_format'] ?? 'inline';
        $see_also_label               = $options['see_also_label'] ?? __( 'See also:', 'termconnect' );
        $allow_suggestions            = (bool) ( $options['allow_suggested_links'] ?? false );
        $suggested_link_label         = $options['suggested_link_label'] ?? __( 'Suggest a related concept', 'termconnect' );
        $suggested_link_notifications = ! isset( $options['suggested_link_notifications'] ) || ! empty( $options['suggested_link_notifications'] );
        ?>
        <h2><?php esc_html_e( 'Enabled Taxonomies', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Taxonomies', 'termconnect' ); ?></th>
                <td>
                    <p class="description" style="margin-top:0;margin-bottom:8px;">
                        <?php esc_html_e( 'Enabling a taxonomy shows the Delegated Identity and External Links panels on its term edit screens, and turns on peer site term matching.', 'termconnect' ); ?>
                    </p>
                    <fieldset>
                        <?php foreach ( $all_taxa as $slug => $tax_obj ) : ?>
                            <?php $is_forced = in_array( $slug, $forced, true ); ?>
                        <label style="display:block;margin-bottom:4px;">
                            <input type="checkbox" name="tconn_enabled_taxonomies[]"
                                   value="<?php echo esc_attr( $slug ); ?>"
                                   <?php checked( in_array( $slug, $enabled, true ) ); ?>
                                   <?php disabled( $is_forced ); ?> />
                            <?php echo esc_html( $tax_obj->labels->name ); ?>
                            <small style="color:#757575;">(<?php echo esc_html( $slug ); ?>)</small>
                            <?php if ( $is_forced ) : ?>
                            <small style="color:#757575;">&mdash; <?php esc_html_e( 'enabled by a companion plugin', 'termconnect' ); ?></small>
                            <?php endif; ?>
                        </label>
                        <?php endforeach; ?>
                    </fieldset>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'See Also', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Enable', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="tconn_see_also_enable" name="tconn_settings[link_types_show_see_also]"
                               value="1" <?php checked( $show_see_also ); ?> />
                        <?php esc_html_e( 'Show "See also" section on term archive pages', 'termconnect' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Appends external links to term archive descriptions for enabled taxonomies.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
            <tr id="tconn_see_also_format_row"<?php echo $show_see_also ? '' : ' style="display:none"'; ?>>
                <th><?php esc_html_e( 'Format', 'termconnect' ); ?></th>
                <td>
                    <label style="display:block;margin-bottom:4px;">
                        <input type="radio" name="tconn_settings[see_also_format]" id="tconn_see_also_inline"
                               value="inline" <?php checked( $see_also_format, 'inline' ); ?> />
                        <?php esc_html_e( 'Inline — "See also: Wikidata · GeoNames"', 'termconnect' ); ?>
                    </label>
                    <label style="display:block;">
                        <input type="radio" name="tconn_settings[see_also_format]" id="tconn_see_also_list"
                               value="list" <?php checked( $see_also_format, 'list' ); ?> />
                        <?php esc_html_e( 'List — unordered list of links', 'termconnect' ); ?>
                    </label>
                    <div id="tconn_see_also_label_row" style="margin-top:8px;<?php echo 'inline' !== $see_also_format ? 'display:none;' : ''; ?>">
                        <label for="tconn_see_also_label"><?php esc_html_e( 'Inline label', 'termconnect' ); ?></label>
                        <input type="text" id="tconn_see_also_label" name="tconn_settings[see_also_label]"
                               value="<?php echo esc_attr( $see_also_label ); ?>" style="width:200px;margin-left:8px;" />
                        <p class="description"><?php esc_html_e( 'Text prepended to links in inline format.', 'termconnect' ); ?></p>
                    </div>
                    <?php ob_start(); ?>
                    ( function() {
                        var enableCb  = document.getElementById( 'tconn_see_also_enable' );
                        var formatRow = document.getElementById( 'tconn_see_also_format_row' );
                        var labelRow  = document.getElementById( 'tconn_see_also_label_row' );
                        var inl = document.getElementById( 'tconn_see_also_inline' );
                        var lst = document.getElementById( 'tconn_see_also_list' );
                        function syncLabel() { if (labelRow) labelRow.style.display = inl.checked ? '' : 'none'; }
                        function syncFormat() { if (formatRow) formatRow.style.display = enableCb.checked ? '' : 'none'; }
                        if ( inl ) inl.addEventListener( 'change', syncLabel );
                        if ( lst ) lst.addEventListener( 'change', syncLabel );
                        if ( enableCb ) enableCb.addEventListener( 'change', syncFormat );
                    } )();
                    <?php tconn_add_inline_script( 'settings', ob_get_clean() ); ?>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Identifier Suggestions', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Allow suggestions', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="tconn_allow_suggested_links" name="tconn_settings[allow_suggested_links]" value="1"
                               <?php checked( $allow_suggestions ); ?> />
                        <?php esc_html_e( 'Show a suggestion form on term archive pages (below "See also"). Skipped on terms with delegated identity.', 'termconnect' ); ?>
                    </label>
                    <div id="tconn_suggested_link_label_row" style="margin-top:8px;<?php echo $allow_suggestions ? '' : 'display:none;'; ?>">
                        <label for="tconn_suggested_link_label"><?php esc_html_e( 'Form label', 'termconnect' ); ?></label>
                        <input type="text" id="tconn_suggested_link_label" name="tconn_settings[suggested_link_label]"
                               value="<?php echo esc_attr( $suggested_link_label ); ?>" style="width:400px;margin-left:8px;" />
                    </div>
                    <?php ob_start(); ?>
                    ( function() {
                        var cb  = document.getElementById( 'tconn_allow_suggested_links' );
                        var row = document.getElementById( 'tconn_suggested_link_label_row' );
                        if ( cb && row ) {
                            cb.addEventListener( 'change', function() {
                                row.style.display = this.checked ? '' : 'none';
                            } );
                        }
                    } )();
                    <?php tconn_add_inline_script( 'settings', ob_get_clean() ); ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Notify admin', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="tconn_settings[suggested_link_notifications]" value="1"
                               <?php checked( $suggested_link_notifications ); ?> />
                        <?php esc_html_e( 'Send admin email when a suggestion is submitted.', 'termconnect' ); ?>
                    </label>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render the Peer Sites tab: friend-of-a-friend depth and blocked sites.
     *
     * @since 1.0.0
     * @param array $options Saved settings.
     */
    private static function render_peer_sites_tab( array $options ): void {
        $max_foaf  = (int) ( $options['max_foaf_depth'] ?? 1 );
        $blacklist = (array) ( $options['external_site_blacklist'] ?? array() );
        ?>
        <p class="description" style="margin-top:16px;">
            <?php
            printf(
                /* translators: %s: link to Peer Sites */
                esc_html__( 'Configure peer WordPress sites and RSS/Atom feeds in %s.', 'termconnect' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=tconn-peer-sites' ) ) . '">' . esc_html__( 'Terms → TermConnect Peer Sites', 'termconnect' ) . '</a>'
            );
            ?>
        </p>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="tconn_foaf_depth"><?php esc_html_e( 'Max FOAF Depth', 'termconnect' ); ?></label></th>
                <td>
                    <select id="tconn_foaf_depth" name="tconn_settings[max_foaf_depth]">
                        <?php foreach ( range( 0, 5 ) as $d ) : ?>
                        <option value="<?php echo esc_attr( $d ); ?>" <?php selected( $max_foaf, $d ); ?>>
                            <?php echo esc_html( $d ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e( 'Number of hops beyond directly configured peer sites. 0 = configured sites only. Individual shortcodes can request fewer hops but never more than this cap.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="tconn_blacklist"><?php esc_html_e( 'Blocked Sites', 'termconnect' ); ?></label></th>
                <td>
                    <textarea id="tconn_blacklist" name="tconn_settings[external_site_blacklist]"
                              rows="5" style="width:400px;"
                              placeholder="example.com"><?php echo esc_textarea( implode( "\n", $blacklist ) ); ?></textarea>
                    <p class="description"><?php esc_html_e( 'One domain per line. Blocks the site and all its subdomains.', 'termconnect' ); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render the Shared Vocabularies tab: redirect handling and identity chain depth.
     *
     * @since 1.0.0
     * @param array $options Saved settings.
     */
    private static function render_shared_vocabularies_tab( array $options ): void {
        $health_url          = admin_url( 'site-health.php' );
        $sv_url              = admin_url( 'admin.php?page=tconn-shared-vocabularies' );
        $auto_redirects      = (bool) ( $options['auto_accept_redirects'] ?? false );
        $auto_chain_redirect = (bool) ( $options['auto_accept_chain_redirects'] ?? false );
        $max_depth           = (int) ( $options['identity_chain_max_depth'] ?? 3 );
        $queue_count         = count( tconn_identity_redirect_queue_get() );
        $misplaced_count     = count( (array) get_option( 'tconn_sv_misplaced_queue', array() ) );

        // Count orphaned mirrored terms.
        global $wpdb;
        $orphaned_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->termmeta}
                 WHERE meta_key = %s
                   AND meta_value LIKE %s",
                TCONN_META_IDENTITY_SOURCE,
                '%"status";s:9:"not_found"%'
            )
        );
        $sv_issues      = $misplaced_count + $orphaned_count;
        ?>
        <?php if ( $queue_count > 0 ) : ?>
        <div class="notice notice-warning inline" style="margin:16px 0;">
            <p>
                <?php
                printf(
                    /* translators: %1$d: number of delegated identity sources */
                    esc_html( _n(
                        '%1$d delegated identity source has a pending redirect that needs review.',
                        '%1$d delegated identity sources have pending redirects that need review.',
                        $queue_count,
                        'termconnect'
                    ) ),
                    (int) $queue_count
                );
                ?>
                <a href="<?php echo esc_url( $health_url ); ?>"><?php esc_html_e( 'Review in Site Health →', 'termconnect' ); ?></a>
            </p>
        </div>
        <?php endif; ?>

        <?php if ( $sv_issues > 0 ) : ?>
        <div class="notice notice-warning inline" style="margin:16px 0;">
            <p>
                <?php
                printf(
                    wp_kses(
                        /* translators: 1: count, 2: shared vocabularies URL, 3: health check URL */
                        _n(
                            '%1$d shared vocabulary issue needs attention. <a href="%2$s">Open Shared Vocabularies</a> or <a href="%3$s">check Site Health</a>.',
                            '%1$d shared vocabulary issues need attention. <a href="%2$s">Open Shared Vocabularies</a> or <a href="%3$s">check Site Health</a>.',
                            $sv_issues,
                            'termconnect'
                        ),
                        array( 'a' => array( 'href' => array() ) )
                    ),
                    (int) $sv_issues,
                    esc_url( $sv_url ),
                    esc_url( $health_url )
                );
                ?>
            </p>
        </div>
        <?php endif; ?>

        <p class="description" style="margin-top:16px">
            <?php
            if ( function_exists( 'htax_get_included_terms' ) ) {
                esc_html_e( 'Terms can delegate their title, description, external links and/or relationships to an externally defined term on a peer WordPress site, matched by slug.', 'termconnect' );
            } else {
                esc_html_e( 'Terms can delegate their title and/or description to an externally defined term on a peer WordPress site, matched by slug.', 'termconnect' );
            }
            ?>
        </p>
        <p class="description">
            <?php
            printf(
                function_exists( 'htax_get_included_terms' )
                    /* translators: %s: link to Shared Vocabularies */
                    ? esc_html__( 'Mirror individual terms, groups, hierarchy branches or full taxonomies from peer sites in %s.', 'termconnect' )
                    /* translators: %s: link to Shared Vocabularies */
                    : esc_html__( 'Mirror individual terms, hierarchy branches or full taxonomies from peer sites in %s.', 'termconnect' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=tconn-shared-vocabularies' ) ) . '">' . esc_html__( 'Terms → Shared Vocabularies', 'termconnect' ) . '</a>'
            );
            ?>
        </p>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Redirect review queue', 'termconnect' ); ?></th>
                <td>
                    <p>
                        <?php
                        printf(
                            /* translators: %s: link to Site Health */
                            esc_html__( 'When a remote identity source becomes a redirect, it is added to a review queue. %s', 'termconnect' ),
                            '<a href="' . esc_url( $health_url ) . '">' . esc_html__( 'Review in Site Health', 'termconnect' ) . '</a>'
                        );
                        ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Auto-accept redirects', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="tconn_auto_accept_redirects" name="tconn_settings[auto_accept_redirects]"
                               value="1" <?php checked( $auto_redirects ); ?> />
                        <?php esc_html_e( 'Automatically update delegated identity when the remote term becomes a redirect (skips the review queue).', 'termconnect' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Only resolves one hop. If the redirect target is itself a redirect, enable Auto-follow chain redirects below.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Auto-follow chain redirects', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="tconn_auto_chain_redirects" name="tconn_settings[auto_accept_chain_redirects]"
                               value="1" 
                               <?php
                                checked( $auto_chain_redirect );
                                disabled( ! $auto_redirects );
                                ?>
                                />
                        <?php esc_html_e( 'When your direct identity source has itself been redirected (chain scenario), automatically update your delegation to point to the new ultimate target.', 'termconnect' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When the redirect target is itself a redirect on the same peer site, follow the chain up to the max depth. If any hop crosses to a different taxonomy or is unreachable, the chain stops and the redirect is queued for review.', 'termconnect' ); ?>
                    </p>
                    <?php ob_start(); ?>
                    ( function() {
                        var parent = document.getElementById( 'tconn_auto_accept_redirects' );
                        var child  = document.getElementById( 'tconn_auto_chain_redirects' );
                        if ( ! parent || ! child ) { return; }
                        parent.addEventListener( 'change', function() {
                            child.disabled = ! parent.checked;
                            if ( ! parent.checked ) { child.checked = false; }
                        } );
                    } )();
                    <?php tconn_add_inline_script( 'settings', ob_get_clean() ); ?>
                </td>
            </tr>
            <tr>
                <th><label for="tconn_chain_depth"><?php esc_html_e( 'Max chain depth', 'termconnect' ); ?></label></th>
                <td>
                    <select id="tconn_chain_depth" name="tconn_settings[identity_chain_max_depth]">
                        <?php foreach ( range( 1, 5 ) as $d ) : ?>
                        <option value="<?php echo esc_attr( $d ); ?>" <?php selected( $max_depth, $d ); ?>>
                            <?php echo esc_html( $d ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e( 'Maximum number of delegation hops to follow before stopping. Prevents infinite loops.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render the Cache tab: cache durations and the controls to clear them.
     *
     * @since 1.0.0
     * @param array $options Saved settings.
     */
    private static function render_cache_tab( array $options ): void {
        $posts_ttl    = (int) ( $options['external_posts_cache_ttl'] ?? 3600 );
        $status_ttl   = (int) ( $options['status_cache_ttl'] ?? 86400 );
        $identity_ttl = (int) ( $options['identity_cache_ttl'] ?? TCONN_IDENTITY_CACHE_TTL );
        ?>
        <p class="description" style="margin-top:16px;margin-bottom:.5em">
            <?php
            printf(
                wp_kses(
                    /* translators: %s: link to Peer Sites page */
                    __( 'Individual peer site and feed post caches are cleared per-entry from <a href="%s">Terms &rarr; TermConnect Peer Sites</a>.', 'termconnect' ),
                    array( 'a' => array( 'href' => array() ) )
                ),
                esc_url( admin_url( 'admin.php?page=tconn-peer-sites' ) )
            );
            ?>
        </p>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="tconn_status_ttl"><?php esc_html_e( 'Peer Site Status', 'termconnect' ); ?></label></th>
                <td>
                    <input type="number" id="tconn_status_ttl" name="tconn_settings[status_cache_ttl]"
                           value="<?php echo esc_attr( $status_ttl ); ?>" min="60" step="60" class="small-text" style="width:80px" />
                    <?php esc_html_e( 'seconds', 'termconnect' ); ?>
                    &nbsp;&nbsp;
                    <button type="button" class="button tconn-clear-all-peer-cache"
                            data-nonce="<?php echo esc_attr( wp_create_nonce( 'tconn_clear_all_peer_cache' ) ); ?>">
                        <?php esc_html_e( 'Clear All Peer Cache', 'termconnect' ); ?>
                    </button>
                    <span class="tconn-all-peer-clear-status" style="display:none;margin-left:6px;color:#46b450">&#10003;</span>
                    &nbsp;&nbsp;
                    <button type="button" class="button tconn-clear-foaf-cache"
                            data-nonce="<?php echo esc_attr( wp_create_nonce( 'tconn_clear_foaf_cache' ) ); ?>">
                        <?php esc_html_e( 'Clear FOAF Cache', 'termconnect' ); ?>
                    </button>
                    <span class="tconn-foaf-clear-status" style="display:none;margin-left:6px;color:#46b450">&#10003;</span>
                    <p class="description" style="margin-top:4px">
                        <?php esc_html_e( 'Whether each peer site has HyperTaxonomy active. Used for scored post fetching, FOAF discovery, proximity term matching, and relationship delegation.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="tconn_posts_ttl"><?php esc_html_e( 'External Post Lists', 'termconnect' ); ?></label></th>
                <td>
                    <input type="number" id="tconn_posts_ttl" name="tconn_settings[external_posts_cache_ttl]"
                           value="<?php echo esc_attr( $posts_ttl ); ?>" min="60" step="60" class="small-text" style="width:80px" />
                    <?php esc_html_e( 'seconds', 'termconnect' ); ?>
                    <p class="description" style="margin-top:4px">
                        <?php esc_html_e( 'Post lists fetched from peer sites for [tconn_peer_posts] and HyperTaxonomy related posts.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="tconn_identity_ttl"><?php esc_html_e( 'Shared Vocabularies', 'termconnect' ); ?></label></th>
                <td>
                    <input type="number" id="tconn_identity_ttl" name="tconn_settings[identity_cache_ttl]"
                           value="<?php echo esc_attr( $identity_ttl ); ?>" min="60" step="60" class="small-text" style="width:80px" />
                    <?php esc_html_e( 'seconds', 'termconnect' ); ?>
                    &nbsp;&nbsp;
                    <button type="button" class="button tconn-resync-delegated"
                            data-nonce="<?php echo esc_attr( wp_create_nonce( 'tconn_admin' ) ); ?>">
                        <?php esc_html_e( 'Re-sync All', 'termconnect' ); ?>
                    </button>
                    <span class="tconn-resync-status" style="margin-left:8px;"></span>
                    <p class="description" style="margin-top:6px">
                        <?php esc_html_e( 'How often delegated term data is refreshed from source sites. Terms are checked twice daily, so values under 12 hours have no further effect. Re-sync All ignores this setting and fetches immediately.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php ob_start(); ?>
        jQuery( function( $ ) {
            function tconnCacheBtn( btnSel, statusSel, action, nonceKey ) {
                $( btnSel ).on( 'click', function() {
                    var $btn = $( this ).prop( 'disabled', true );
                    var $st  = $( statusSel ).hide();
                    $.post( ajaxurl, { action: action, nonce: $( this ).data( nonceKey ) } )
                        .done( function( r ) {
                            if ( r.success ) { $st.show(); setTimeout( function() { $st.hide(); }, 3000 ); }
                        } )
                        .always( function() { $btn.prop( 'disabled', false ); } );
                } );
            }
            tconnCacheBtn( '.tconn-clear-all-peer-cache', '.tconn-all-peer-clear-status', 'tconn_clear_all_peer_cache', 'nonce' );
            tconnCacheBtn( '.tconn-clear-foaf-cache',     '.tconn-foaf-clear-status',     'tconn_clear_foaf_cache',     'nonce' );
            $( '.tconn-resync-delegated' ).on( 'click', function() {
                var $btn = $( this ).prop( 'disabled', true );
                var $st  = $( '.tconn-resync-status' ).text( '<?php echo esc_js( __( 'Syncing…', 'termconnect' ) ); ?>' );
                $.post( ajaxurl, { action: 'tconn_di_resync_all', nonce: $btn.data( 'nonce' ) } )
                    .done( function( r ) { $st.text( r.success ? ( r.data && r.data.message ) || '<?php echo esc_js( __( 'Done.', 'termconnect' ) ); ?>' : '<?php echo esc_js( __( 'Error.', 'termconnect' ) ); ?>' ); } )
                    .fail( function() { $st.text( '<?php echo esc_js( __( 'Request failed.', 'termconnect' ) ); ?>' ); } )
                    .always( function() { $btn.prop( 'disabled', false ); } );
            } );
        } );
        <?php tconn_add_inline_script( 'settings', ob_get_clean() ); ?>
        <?php
    }

    /**
     * Render the Export / Import tab.
     *
     * @since 1.0.0
     */
    private static function render_export_import_tab(): void {
        $export_url = wp_nonce_url( admin_url( 'admin-post.php?action=tconn_export_links' ), 'tconn_export_links' );
        ?>
        <h2><?php esc_html_e( 'Export', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Export data', 'termconnect' ); ?></th>
                <td>
                    <a href="<?php echo esc_url( $export_url ); ?>" class="button">
                        <?php esc_html_e( 'Export Link Data (JSON)', 'termconnect' ); ?>
                    </a>
                    <p class="description" style="margin-top:6px;">
                        <?php esc_html_e( 'Includes link type definitions, per-term external identifier values, delegated identity sources, and Shared Vocabularies source configurations.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
        </table>

        <h2><?php echo esc_html( _x( 'Import', 'settings section heading', 'termconnect' ) ); ?></h2>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
            <?php wp_nonce_field( 'tconn_import_links', 'tconn_import_nonce' ); ?>
            <input type="hidden" name="action" value="tconn_import_links" />
            <table class="form-table" role="presentation">
                <tr>
                    <th><label for="tconn_import_file"><?php esc_html_e( 'Import file', 'termconnect' ); ?></label></th>
                    <td>
                        <input type="file" id="tconn_import_file" name="tconn_import_file" accept=".json" required />
                        &nbsp;
                        <input type="submit" class="button" value="<?php echo esc_attr( _x( 'Import', 'submit button verb', 'termconnect' ) ); ?>" />
                    </td>
                </tr>
            </table>
        </form>
        <?php
    }

    /**
     * Render the Advanced tab: REST API sharing, the Terms menu position and uninstall cleanup.
     *
     * @since 1.0.0
     * @param array $options Saved settings.
     */
    private static function render_advanced_tab( array $options ): void {
        $expose_links        = (bool) ( $options['expose_links_api'] ?? true );
        $delete_on_uninstall = (bool) ( $options['delete_on_uninstall'] ?? false );
        $menu_below_posts    = (bool) ( $options['menu_below_posts'] ?? false );
        ?>
        <h2><?php esc_html_e( 'REST API', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Share external links', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="tconn_settings[expose_links_api]"
                               value="1" <?php checked( $expose_links ); ?> />
                        <?php esc_html_e( 'Enable', 'termconnect' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When enabled, each term\'s external identifiers and peer site links are included in REST responses for requests carrying an X-TermConnect header. Peer sites use this to inherit identifiers via delegated identity and vocabulary sync, and to discover further peer connections for FOAF traversal. Disable to stop exposing this data to all peer TermConnect sites.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Admin Menu', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Terms menu position', 'termconnect' ); ?></th>
                <td>
                    <?php if ( defined( 'HTAX_VERSION' ) ) : ?>
                        <?php // Disabled fields aren't submitted: keep the saved value for when HyperTaxonomy is off. ?>
                        <input type="hidden" name="tconn_settings[menu_below_posts]" value="<?php echo $menu_below_posts ? '1' : ''; ?>" />
                    <?php endif; ?>
                    <label>
                        <input type="checkbox" name="tconn_settings[menu_below_posts]"
                               value="1" <?php checked( $menu_below_posts ); ?> <?php disabled( defined( 'HTAX_VERSION' ) ); ?> />
                        <?php esc_html_e( 'Show the Terms menu directly below Posts', 'termconnect' ); ?>
                    </label>
                    <p class="description">
                        <?php
                        if ( defined( 'HTAX_VERSION' ) ) {
                            esc_html_e( 'HyperTaxonomy is active and adds the Terms menu, so its own Advanced setting decides where the menu appears.', 'termconnect' );
                        } else {
                            esc_html_e( 'By default the Terms menu appears after the core WordPress menus, with other plugins. This setting applies when TermConnect adds the menu, that is when HyperTaxonomy is not active.', 'termconnect' );
                        }
                        ?>
                    </p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Uninstall', 'termconnect' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><?php esc_html_e( 'Delete all data', 'termconnect' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="tconn_settings[delete_on_uninstall]"
                               value="1" <?php checked( $delete_on_uninstall ); ?> />
                        <?php esc_html_e( 'Delete all TermConnect data (link types, enabled taxonomies, shared vocabulary sources, per-term identifiers, delegated identity, link suggestions from visitors) when the plugin is deleted. Other settings are always removed.', 'termconnect' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Deactivating the plugin never deletes data. Deletion only occurs when you use WordPress "Delete" on the Plugins screen.', 'termconnect' ); ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    // =========================================================================
    // SAVE
    // =========================================================================

    /**
     * Save the submitted tab's settings.
     *
     * The form carries only the active tab's fields, marked by a _{tab}_tab_present field, so
     * only that tab's settings change: a checkbox missing from the form is unchecked only when
     * its tab was submitted. Merges into the stored settings, read fresh under a lock, so two
     * saves at once (two admins, or two tabs) don't undo one another.
     *
     * @since 1.0.0
     */
    /**
     * The taxonomies offered under Enabled Taxonomies: public ones with an admin UI, except
     * HyperTaxonomy's group taxonomy. Group terms hold no posts, and TermConnect's term
     * features (external links, delegated identity, shared vocabulary sync) skip them.
     *
     * @since 1.0.0
     * @return WP_Taxonomy[] Keyed by taxonomy name.
     */
    private static function selectable_taxonomies(): array {
        $taxonomies = get_taxonomies( array(
            'public'  => true,
            'show_ui' => true,
        ), 'objects' );
        unset( $taxonomies['htax_group'] );
        return $taxonomies;
    }

    /**
     * Save the submitted settings. Only the fields of the tab that was submitted change
     * (its _{tab}_tab_present marker), so the other tabs keep their saved values.
     *
     * @since 1.0.0
     */
    private static function save(): void {
        $input = wp_unslash( $_POST['tconn_settings'] ?? array() );
        if ( ! is_array( $input ) ) {
            return;
        }

        if ( ! empty( $input['_general_tab_present'] ) ) {
            $taxonomies = array_map( 'sanitize_key', (array) wp_unslash( $_POST['tconn_enabled_taxonomies'] ?? array() ) );
            update_option( 'tconn_enabled_taxonomies', array_values( array_intersect( $taxonomies, array_keys( self::selectable_taxonomies() ) ) ) );
        }

        tconn_update_option_locked(
            'tconn_settings',
            static function ( $existing ) use ( $input ): array {
                $existing = (array) $existing;

                if ( ! empty( $input['_general_tab_present'] ) ) {
                    $existing['allow_suggested_links']        = ! empty( $input['allow_suggested_links'] );
                    $existing['suggested_link_label']         = sanitize_text_field( $input['suggested_link_label'] ?? '' );
                    $existing['suggested_link_notifications'] = ! empty( $input['suggested_link_notifications'] );
                    $existing['link_types_show_see_also']     = ! empty( $input['link_types_show_see_also'] );
                    $existing['see_also_format']              = in_array( $input['see_also_format'] ?? 'inline', array( 'inline', 'list' ), true )
                        ? $input['see_also_format'] : 'inline';
                    $existing['see_also_label']               = sanitize_text_field( $input['see_also_label'] ?? '' );
                }

                if ( ! empty( $input['_peer_sites_tab_present'] ) ) {
                    $existing['max_foaf_depth']          = min( 5, max( 0, (int) ( $input['max_foaf_depth'] ?? 1 ) ) );
                    $raw_blacklist                       = sanitize_textarea_field( $input['external_site_blacklist'] ?? '' );
                    $existing['external_site_blacklist'] = array_values( array_filter(
                        array_map( 'trim', explode( "\n", $raw_blacklist ) )
                    ) );
                }

                if ( ! empty( $input['_shared_vocabularies_tab_present'] ) ) {
                    $existing['auto_accept_redirects']       = ! empty( $input['auto_accept_redirects'] );
                    $existing['auto_accept_chain_redirects'] = $existing['auto_accept_redirects'] && ! empty( $input['auto_accept_chain_redirects'] );
                    $existing['identity_chain_max_depth']    = min( 5, max( 1, (int) ( $input['identity_chain_max_depth'] ?? 3 ) ) );
                }

                if ( ! empty( $input['_cache_tab_present'] ) ) {
                    $existing['identity_cache_ttl']       = max( 60, (int) ( $input['identity_cache_ttl'] ?? TCONN_IDENTITY_CACHE_TTL ) );
                    $existing['external_posts_cache_ttl'] = max( 60, (int) ( $input['external_posts_cache_ttl'] ?? 3600 ) );
                    $existing['status_cache_ttl']         = max( 60, (int) ( $input['status_cache_ttl'] ?? 86400 ) );
                }

                if ( ! empty( $input['_advanced_tab_present'] ) ) {
                    $existing['expose_links_api']    = ! empty( $input['expose_links_api'] );
                    $existing['delete_on_uninstall'] = ! empty( $input['delete_on_uninstall'] );
                    $existing['menu_below_posts']    = ! empty( $input['menu_below_posts'] );
                }

                return $existing;
            },
            array(),
            null,
            'tconn_settings_write_lock'
        );
    }
}

// Process settings form submissions before any output.
add_action( 'admin_init', array( 'TConn_Settings_Page', 'handle_save' ) );
