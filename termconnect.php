<?php
/**
 * TermConnect
 *
 * @package TermConnect
 * @author  Eugene Weinstein
 * @license GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name: TermConnect
 * Plugin URI:  https://github.com/HyperTaxonomy/termconnect
 * Description: Peer site federation, RSS/Atom feed aggregation, and external knowledge-base linking for WordPress taxonomy terms.
 * Version:     1.0.0
 * Author:      Eugene Weinstein
 * Author URI:  https://hypertaxonomy.org
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: termconnect
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'TCONN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TCONN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TCONN_VERSION', '1.0.0' );
define( 'TCONN_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

register_activation_hook( __FILE__, 'tconn_plugin_activate' );
register_deactivation_hook( __FILE__, 'tconn_plugin_deactivate' );

// Load translations. Hooked on init (not plugins_loaded) per WordPress 6.7+ guidance.
add_action( 'init', static function () {
    load_plugin_textdomain( 'termconnect', false, dirname( TCONN_PLUGIN_BASENAME ) . '/languages' );
} );

/**
 * Activation: set up the current site, or every site of the network when network-activated.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being network-activated.
 */
function tconn_plugin_activate( $network_wide = false ): void {
    tconn_for_each_site( 'tconn_activate_site', $network_wide );
}

/**
 * Deactivation: clean up the current site, or every site of the network when
 * network-deactivated.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being network-deactivated.
 */
function tconn_plugin_deactivate( $network_wide = false ): void {
    tconn_for_each_site( 'tconn_deactivate_site', $network_wide );
}

/**
 * Run a per-site callback on the current site, or on every site of the current network.
 *
 * @since 1.0.0
 * @param callable $callback     Per-site callback.
 * @param bool     $network_wide Whether to run it on every site of the network.
 */
function tconn_for_each_site( callable $callback, $network_wide ): void {
    if ( ! is_multisite() || ! $network_wide ) {
        $callback();
        return;
    }
    // By default get_sites() returns only 100 sites; 'number' => 0 lifts the limit.
    $site_ids = get_sites( array(
        'number'     => 0,
        'fields'     => 'ids',
        'network_id' => get_current_network_id(),
    ) );
    foreach ( $site_ids as $site_id ) {
        switch_to_blog( (int) $site_id );
        $callback();
        restore_current_blog();
    }
}

/**
 * Set up a site created while TermConnect is network-active.
 *
 * Hook: wp_initialize_site.
 *
 * @since 1.0.0
 * @param WP_Site $site New site.
 */
function tconn_initialize_new_site( WP_Site $site ): void {
    if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    if ( ! is_plugin_active_for_network( TCONN_PLUGIN_BASENAME ) ) {
        return;
    }
    switch_to_blog( (int) $site->blog_id );
    tconn_activate_site();
    restore_current_blog();
}
add_action( 'wp_initialize_site', 'tconn_initialize_new_site', 20 );

/**
 * Grant the capabilities, schedule the cron events, add the term meta index, and mark
 * feeds for rescheduling, on the current site.
 *
 * @since 1.0.0
 */
function tconn_activate_site(): void {
    tconn_add_capabilities();
    if ( ! wp_next_scheduled( 'tconn_refresh_identity_caches' ) ) {
        wp_schedule_event( time(), 'twicedaily', 'tconn_refresh_identity_caches' );
    }
    if ( ! wp_next_scheduled( 'tconn_sync_shared_vocabularies' ) ) {
        wp_schedule_event( time(), 'hourly', 'tconn_sync_shared_vocabularies' );
    }
    tconn_activation_purge_stale_sv_queues();
    tconn_add_indexes();
    // Deactivation unschedules feed polling. The feed code and its cron schedules aren't
    // loaded during the activation request, so tconn_feed_reschedule_after_activation()
    // restores the events on the next load.
    update_option( 'tconn_feed_reschedule', 1, true );
}

/**
 * TermConnect's capabilities, each granted to administrators and editors. Combined with the
 * right to edit the term:
 * - manage_term_links: a term's external links, and moderating suggested links;
 * - manage_term_delegation: delegating a term's identity to a peer site, and changing or
 *   ending its delegation.
 * Peer sites, shared vocabularies, settings and site-wide delegation maintenance stay
 * with administrators (manage_options).
 *
 * @since 1.0.0
 * @return string[]
 */
function tconn_capabilities(): array {
    return array( 'manage_term_links', 'manage_term_delegation' );
}

/**
 * Grant TermConnect's capabilities to administrators and editors on the current site.
 *
 * @since 1.0.0
 */
function tconn_add_capabilities(): void {
    foreach ( array( 'administrator', 'editor' ) as $role_name ) {
        $role = get_role( $role_name );
        if ( ! $role ) {
            continue;
        }
        foreach ( tconn_capabilities() as $cap ) {
            $role->add_cap( $cap );
        }
    }
}

/**
 * Remove TermConnect's capabilities from administrators and editors on the current site.
 *
 * @since 1.0.0
 */
function tconn_remove_capabilities(): void {
    foreach ( array( 'administrator', 'editor' ) as $role_name ) {
        $role = get_role( $role_name );
        if ( ! $role ) {
            continue;
        }
        foreach ( tconn_capabilities() as $cap ) {
            $role->remove_cap( $cap );
        }
    }
}

/**
 * Add TermConnect's term meta indexes, used for reverse identifier lookups.
 *
 * @since 1.0.0
 */
function tconn_add_indexes(): void {
    global $wpdb;
    // The index may exist already (reactivation): hide that error, then restore the
    // previous setting rather than turn error display on.
    $suppressed = $wpdb->suppress_errors();
    // Reverse lookup: find all terms linked to a given external identifier.
    $wpdb->query( "ALTER TABLE {$wpdb->termmeta} ADD INDEX tconn_link_reverse (meta_key(60), meta_value(64))" );
    $wpdb->suppress_errors( $suppressed );
}

/**
 * Remove stale entries from SV-related option queues on plugin activation.
 *
 * tconn_merge_proposals and tconn_sv_misplaced_queue store local term IDs. If terms
 * were deleted while TC was inactive, those queues can contain entries that no
 * longer correspond to real terms.
 *
 * tconn_shared_vocabularies 'terms' and 'roots' scope sources store a roots array
 * whose entries each represent one local mirror term. If a mirror term was
 * deleted while TC was inactive, its roots entry must be removed here so the
 * next sync does not recreate it. 'full' and 'group' scopes are dynamic and
 * require no cleanup.
 *
 * @since 1.0.0
 */
function tconn_activation_purge_stale_sv_queues(): void {
    global $wpdb;

    $proposals = get_option( 'tconn_merge_proposals', array() );
    if ( ! empty( $proposals ) ) {
        $filtered = array_filter(
            $proposals,
            static function ( $p ): bool {
                $orphan_id = (int) ( $p['orphan_term_id'] ?? 0 );
                $cand_id   = (int) ( $p['candidate_term_id'] ?? 0 );
                return ( $orphan_id > 0 && get_term( $orphan_id ) instanceof WP_Term )
                    && ( $cand_id > 0 && get_term( $cand_id ) instanceof WP_Term );
            }
        );
        if ( count( $filtered ) !== count( $proposals ) ) {
            update_option( 'tconn_merge_proposals', $filtered, false );
        }
    }

    $misplaced = get_option( 'tconn_sv_misplaced_queue', array() );
    if ( ! empty( $misplaced ) ) {
        $filtered = array_filter(
            $misplaced,
            static function ( $entry ): bool {
                $term_id = (int) ( $entry['term_id'] ?? 0 );
                return $term_id > 0 && get_term( $term_id ) instanceof WP_Term;
            }
        );
        if ( count( $filtered ) !== count( $misplaced ) ) {
            update_option( 'tconn_sv_misplaced_queue', $filtered, false );
        }
    }

    // Build an index of live delegations from term meta.
    // Uses the literal meta key (_tconn_identity_source = TCONN_META_IDENTITY_SOURCE)
    // because bootstrap.php is not loaded during activation.
    $all_meta   = $wpdb->get_results( $wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s",
        '_tconn_identity_source'
    ) );
    $live_index = array(); // [sv_source_id][remote_slug] => true
    foreach ( $all_meta as $row ) {
        $meta = maybe_unserialize( $row->meta_value );
        if ( is_array( $meta ) && ! empty( $meta['sv_source_id'] ) && ! empty( $meta['remote_slug'] ) ) {
            $live_index[ $meta['sv_source_id'] ][ $meta['remote_slug'] ] = true;
        }
    }

    $sources = get_option( 'tconn_shared_vocabularies', array() );
    if ( ! empty( $sources ) ) {
        $changed = false;
        foreach ( $sources as &$src ) {
            $scope = $src['scope'] ?? 'full';
            if ( ! in_array( $scope, array( 'terms', 'roots' ), true ) ) {
                continue;
            }
            $sv_id    = $src['id'] ?? '';
            $roots    = $src['roots'] ?? array();
            $filtered = array_values( array_filter(
                $roots,
                static fn( $r ) => isset( $live_index[ $sv_id ][ $r['remote_slug'] ?? '' ] )
            ) );
            if ( count( $filtered ) !== count( $roots ) ) {
                $src['roots'] = $filtered;
                $changed      = true;
            }
        }
        unset( $src );
        if ( $changed ) {
            // Remove 'terms' sources that have become empty.
            $sources = array_values( array_filter(
                $sources,
                static fn( $s ) => ! ( ( $s['scope'] ?? '' ) === 'terms' && empty( $s['roots'] ) )
            ) );
            update_option( 'tconn_shared_vocabularies', $sources );
        }
    }
}

/**
 * Remove TermConnect's capabilities and unschedule its cron events.
 *
 * @since 1.0.0
 */
function tconn_deactivate_site(): void {
    tconn_remove_capabilities();
    // wp_unschedule_hook() removes every event of a hook, whatever its arguments: the
    // feed polls are scheduled once per feed, with its slug as the argument.
    wp_unschedule_hook( 'tconn_refresh_identity_caches' );
    wp_unschedule_hook( 'tconn_sync_shared_vocabularies' );
    wp_unschedule_hook( 'tconn_feed_poll' );
}

add_action( 'plugins_loaded', static function () {
    require_once TCONN_PLUGIN_DIR . 'includes/bootstrap.php';
}, 20 );
