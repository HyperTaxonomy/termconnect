<?php
/**
 * Peer Site Health Tracking
 *
 * Tracks reachability of WordPress peer sites (platform=wordpress link types).
 * Failed fetches are counted per link-type slug; sustained failures back off
 * polling frequency. State is stored in a single WordPress option so it survives
 * object-cache flushes.
 *
 * Status tiers:
 *   ok          — zero to (DEGRADED_THRESHOLD - 1) consecutive failures; normal TTL.
 *   degraded    — DEGRADED_THRESHOLD+ failures; DEGRADED_MULTIPLIER × normal TTL backoff.
 *   unreachable — UNREACHABLE_THRESHOLD+ failures; UNREACHABLE_TTL fixed backoff.
 *
 * @package TermConnect
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Failure count at which backoff begins.
const TCONN_PEER_DEGRADED_THRESHOLD = 3;
// Failure count at which the site is considered unreachable.
const TCONN_PEER_UNREACHABLE_THRESHOLD = 10;
// TTL multiplier applied when degraded.
const TCONN_PEER_DEGRADED_MULTIPLIER = 4;
// Fixed backoff TTL (seconds) when unreachable.
const TCONN_PEER_UNREACHABLE_TTL = 86400;
// Minimum seconds between persisted option writes for failures that don't
// change status (see tconn_peer_site_health_record_failure()).
const TCONN_PEER_HEALTH_MIN_WRITE_INTERVAL = 60;

// ==============================================================================
// STATE ACCESSORS
// ==============================================================================

/**
 * Return the full health state map keyed by link-type slug.
 *
 * @since 1.0.0
 * @return array
 */
function tconn_peer_site_health_get_all(): array {
    return (array) get_option( 'tconn_peer_site_health', array() );
}

/**
 * Return the health state for a single peer site by link-type slug.
 *
 * @since 1.0.0
 * @param string $slug Link-type slug.
 * @return array { status, consecutive_failures, last_failure, last_success, last_error, next_allowed }
 */
function tconn_peer_site_health_get( string $slug ): array {
    $all = tconn_peer_site_health_get_all();
    return $all[ $slug ] ?? array(
        'status'               => 'ok',
        'consecutive_failures' => 0,
        'last_failure'         => 0,
        'last_success'         => 0,
        'last_error'           => '',
        'next_allowed'         => 0,
    );
}

/**
 * Persist updated health state for one peer site.
 *
 * @since 1.0.0
 * @param string $slug  Link-type slug.
 * @param array  $state Updated state array.
 */
function tconn_peer_site_health_save( string $slug, array $state ): void {
    // Requests to different peers record their health at the same time. Under the lock the
    // peer site delete uses; a short wait, since this runs while a page is served, and a
    // missed update only delays a health change until the next request to that peer.
    tconn_update_option_locked( 'tconn_peer_site_health', static function ( $all ) use ( $slug, $state ): array {
        $all          = (array) $all;
        $all[ $slug ] = $state;
        return $all;
    }, array(), false, 'tconn_peer_health_lock', 1 );
}

// ==============================================================================
// RECORDING
// ==============================================================================

/**
 * Atomically increment the lightweight per-slug failure tally.
 *
 * This single small row — not the full tconn_peer_site_health option, which holds
 * every peer site's state — is the true count of consecutive failures since
 * the last success. Incrementing it is a single indexed UPDATE, cheap enough to
 * do on every failure, so the throttling in tconn_peer_site_health_record_failure()
 * (which skips the much larger full-state write) never has to discard a count
 * to stay cheap.
 *
 * @since 1.0.0
 * @param string $slug Link-type slug.
 * @return int New tally value.
 */
function tconn_peer_health_tally_increment( string $slug ): int {
    global $wpdb;
    $name = 'tconn_ph_tally_' . $slug;
    $wpdb->query( $wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
         VALUES (%s, '1', 'no')
         ON DUPLICATE KEY UPDATE option_value = option_value + 1",
        $name
    ) );
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
        $name
    ) );
}

/**
 * Clear a per-slug failure tally.
 *
 * @since 1.0.0
 * @param string $slug Link-type slug.
 */
function tconn_peer_health_tally_reset( string $slug ): void {
    global $wpdb;
    $wpdb->delete( $wpdb->options, array( 'option_name' => 'tconn_ph_tally_' . $slug ) );
}

/**
 * Record a successful fetch from a peer site.
 *
 * Resets consecutive failure count and removes backoff. The full-state write
 * is a no-op when the site is already healthy, to avoid unnecessary option
 * writes on every request, but the failure tally is always cleared regardless
 * — it can hold a nonzero count the full state was never written with, while
 * failures stayed throttled below the write threshold (see
 * tconn_peer_site_health_record_failure()).
 *
 * @since 1.0.0
 * @param string $slug Link-type slug.
 */
function tconn_peer_site_health_record_success( string $slug ): void {
    if ( '' === $slug ) {
        return;
    }
    tconn_peer_health_tally_reset( $slug );
    $state = tconn_peer_site_health_get( $slug );
    if ( 'ok' === $state['status'] && 0 === $state['consecutive_failures'] ) {
        return;
    }
    tconn_peer_site_health_save( $slug, array(
        'status'               => 'ok',
        'consecutive_failures' => 0,
        'last_failure'         => $state['last_failure'],
        'last_success'         => time(),
        'last_error'           => '',
        'next_allowed'         => 0,
    ) );
}

/**
 * Record a failed fetch from a peer site and apply backoff.
 *
 * Below DEGRADED_THRESHOLD the failure is tracked silently (status stays 'ok',
 * no backoff) so single transient errors do not disrupt fetching. At
 * DEGRADED_THRESHOLD the backoff window grows to DEGRADED_MULTIPLIER × normal_ttl.
 * At UNREACHABLE_THRESHOLD it switches to a fixed UNREACHABLE_TTL.
 *
 * The true consecutive-failure count comes from tconn_peer_health_tally_increment()
 * — a small row incremented atomically on every single failure — not from the
 * full tconn_peer_site_health option. That full-state write IS throttled while
 * status stays 'ok': nothing functionally depends on persisting every single
 * failure immediately in that case (no backoff change happens), so it's skipped
 * unless at least TCONN_PEER_HEALTH_MIN_WRITE_INTERVAL seconds have passed since
 * the last persisted failure — avoiding a DB write of the (potentially large,
 * multi-peer) full state on every failed request from a chronically flaky peer
 * under regular traffic. Because the tally is always current regardless of this
 * throttling, a DEGRADED/UNREACHABLE threshold crossing is detected on the exact
 * failure that causes it and always written immediately (status change is one
 * of the write triggers below) — the full state's consecutive_failures can lag
 * the true tally by up to the throttle window only while status stays 'ok'.
 *
 * @since 1.0.0
 * @param string $slug       Link-type slug.
 * @param string $error      Short error description (HTTP status or WP_Error message).
 * @param int    $normal_ttl Normal cache TTL in seconds, used to compute backoff window.
 */
function tconn_peer_site_health_record_failure( string $slug, string $error, int $normal_ttl = 3600 ): void {
    if ( '' === $slug ) {
        return;
    }
    $state             = tconn_peer_site_health_get( $slug );
    $prev_status       = $state['status'];
    $prev_last_failure = $state['last_failure'];

    $consecutive_failures = tconn_peer_health_tally_increment( $slug );

    $state['consecutive_failures'] = $consecutive_failures;
    $state['last_failure']         = time();
    $state['last_error']           = $error;

    if ( $consecutive_failures >= TCONN_PEER_UNREACHABLE_THRESHOLD ) {
        $state['status']       = 'unreachable';
        $state['next_allowed'] = time() + TCONN_PEER_UNREACHABLE_TTL;
    } elseif ( $consecutive_failures >= TCONN_PEER_DEGRADED_THRESHOLD ) {
        $state['status']       = 'degraded';
        $state['next_allowed'] = time() + ( $normal_ttl * TCONN_PEER_DEGRADED_MULTIPLIER );
    } else {
        // Transient failure — track count, no backoff yet.
        $state['status']       = 'ok';
        $state['next_allowed'] = 0;
    }

    $should_write = $state['status'] !== $prev_status
        || 'ok' !== $state['status']
        || ( time() - (int) $prev_last_failure ) >= TCONN_PEER_HEALTH_MIN_WRITE_INTERVAL;

    if ( $should_write ) {
        tconn_peer_site_health_save( $slug, $state );
    }
}

// ==============================================================================
// BACKOFF CHECK
// ==============================================================================

/**
 * Return true when the peer site is in a backoff window and should not be fetched.
 *
 * @since 1.0.0
 * @param string $slug Link-type slug.
 * @return bool
 */
function tconn_peer_site_health_is_blocked( string $slug ): bool {
    if ( '' === $slug ) {
        return false;
    }
    $state = tconn_peer_site_health_get( $slug );
    return $state['next_allowed'] > 0 && time() < $state['next_allowed'];
}

// ==============================================================================
// REPORTING
// ==============================================================================

/**
 * Return health state for all peer sites that are not fully healthy.
 *
 * Each entry is the state array augmented with a 'label' key from the link type
 * definition. Keyed by slug.
 *
 * @since 1.0.0
 * @return array
 */
function tconn_peer_site_health_get_unhealthy(): array {
    $unhealthy = array();
    foreach ( tconn_peer_site_health_get_all() as $slug => $state ) {
        if ( 'ok' !== ( $state['status'] ?? 'ok' ) ) {
            $type               = tconn_get_link_type( $slug );
            $state['label']     = $type ? ( $type['label'] ?? $slug ) : $slug;
            $unhealthy[ $slug ] = $state;
        }
    }
    return $unhealthy;
}

// ==============================================================================
// WORDPRESS SITE HEALTH INTEGRATION
// ==============================================================================

add_filter( 'site_status_tests', function ( array $tests ): array {
    $tests['direct']['tconn_peer_sites'] = array(
        'label' => __( 'TermConnect peer sites', 'termconnect' ),
        'test'  => 'tconn_peer_site_health_check',
    );
    return $tests;
} );

/**
 * WordPress Site Health test callback for peer site reachability.
 *
 * @since 1.0.0
 * @return array Site Health result array.
 */
function tconn_peer_site_health_check(): array {
    $unhealthy = tconn_peer_site_health_get_unhealthy();

    if ( empty( $unhealthy ) ) {
        return array(
            'label'       => __( 'All TermConnect peer sites are reachable', 'termconnect' ),
            'status'      => 'good',
            'badge'       => array(
                'label' => __( 'TermConnect', 'termconnect' ),
                'color' => 'blue',
            ),
            'description' => '',
            'test'        => 'tconn_peer_sites',
        );
    }

    $rows = array();
    foreach ( $unhealthy as $slug => $state ) {
        $since = $state['last_failure']
            /* translators: %s: time since the last failure, e.g. "5 mins" */
            ? sprintf( __( '%s ago', 'termconnect' ), human_time_diff( $state['last_failure'] ) )
            : __( 'unknown', 'termconnect' );
        $detail = sprintf(
            /* translators: 1: status, 2: time since the last failure, 3: last error message */
            __( '%1$s (%2$s, last error: %3$s)', 'termconnect' ),
            $state['status'],
            $since,
            $state['last_error'] ?: __( 'unknown', 'termconnect' )
        );
        $rows[] = '<li><strong>' . esc_html( $state['label'] ) . '</strong> — ' . esc_html( $detail ) . '</li>';
    }

    return array(
        'label'       => sprintf(
            /* translators: %d: number of peer sites */
            _n(
                '%d TermConnect peer site is unreachable or degraded',
                '%d TermConnect peer sites are unreachable or degraded',
                count( $unhealthy ),
                'termconnect'
            ),
            count( $unhealthy )
        ),
        'status'      => 'recommended',
        'badge'       => array(
            'label' => __( 'TermConnect', 'termconnect' ),
            'color' => 'orange',
        ),
        'description' => '<ul>' . implode( '', $rows ) . '</ul>',
        'test'        => 'tconn_peer_sites',
    );
}
