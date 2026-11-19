/* TermConnect — term list screen: Links/Sync filter dropdowns
 *
 * Enqueued on the term list screen by includes/admin/term-list.php.
 */
// Wrap in ready() so this runs after HyperTaxonomy's $(document).ready() handler has
// registered its atcf:termFilterInserted listener.
jQuery( document ).ready( function ( $ ) {
    var $searchForm = $( '#col-right .search-form' ).first();
    if ( ! $searchForm.length ) {
        $searchForm = $( '.wrap .search-form' ).first();
    }
    if ( ! $searchForm.length ) { return; }

    var $tableHead = $( '.wp-list-table thead' );

    function tconnMakeObserver( syncFn ) {
        if ( ! $tableHead.length || ! window.MutationObserver ) { return; }
        var obs = new MutationObserver( function ( mutations ) {
            var needsSync = false;
            mutations.forEach( function ( m ) {
                if ( m.type === 'attributes' && m.attributeName === 'class' ) { needsSync = true; }
            } );
            if ( needsSync ) { syncFn(); }
        } );
        $tableHead.find( 'th' ).each( function () { obs.observe( this, { attributes: true } ); } );
    }

    function tconnInjectFilter( $container ) {
        $searchForm.prepend( $container );
        $( document ).trigger( 'atcf:termFilterInserted', [ $container ] );
        // Fallback positioning when HyperTaxonomy is not active.
        setTimeout( function () {
            if ( ! $.contains( document, $container[0] ) ) { return; }
            var $bulkActions = $( '.tablenav.top .bulkactions' ).first();
            if ( $bulkActions.length ) {
                var leftOffset = $bulkActions.offset().left - $searchForm.offset().left;
                $container.css( {
                    display:    'inline-block',
                    float:      'left',
                    position:   'relative',
                    left:       leftOffset + 'px',
                    margin:     '0 10px 0 0',
                    paddingTop: '11px',
                    lineHeight: '28px',
                } );
            }
        }, 100 );
    }

    // Show a filter only while its column is shown (Screen Options can hide the column).
    function tconnFollowColumn( column, filter ) {
        function sync() {
            var $col = $( '.wp-list-table th.column-' + column );
            var isHidden = $col.length && ( $col.hasClass( 'hidden' ) || $col.css( 'display' ) === 'none' );
            $( filter )[ isHidden ? 'hide' : 'show' ]();
        }
        sync();
        tconnMakeObserver( sync );
    }

    // --- External Links filter — injected first so it appears first (leftmost) ---
    var cfg = window.tconnExtLinksFilter;
    if ( cfg ) {
        var $sel = $( '<select id="tconn_ext_links_filter" name="tconn_ext_links_filter"></select>' );
        $sel.css( 'max-width', '150px' );

        $sel.append( $( '<option>' ).val( '' ).text( cfg.all ) );
        $sel.append( $( '<option>' ).val( 'yes' ).text( cfg.yes ).prop( 'selected', cfg.current === 'yes' ) );
        $sel.append( $( '<option>' ).val( 'no' ).text( cfg.no ).prop( 'selected', cfg.current === 'no' ) );

        if ( cfg.linkTypes && cfg.linkTypes.length ) {
            var $grp = $( '<optgroup>' ).attr( 'label', cfg.byType );
            $.each( cfg.linkTypes, function ( i, lt ) {
                var $o = $( '<option>' ).val( 'lt:' + lt.slug ).text( lt.label );
                if ( cfg.current === 'lt:' + lt.slug ) { $o.prop( 'selected', true ); }
                $grp.append( $o );
            } );
            $sel.append( $grp );
        }

        // Use atcf-term-filters as a second class so HyperTaxonomy's proactive setTimeout(0)
        // absorption also finds this container, regardless of event timing.
        var $container = $( '<div class="tconn-ext-links-filter atcf-term-filters"></div>' ).append( $sel );
        tconnInjectFilter( $container );

        tconnFollowColumn( 'tconn_ext_links', '#tconn_ext_links_filter' );
    }

    // --- Sync Status (di issues) filter — inserted AFTER External Links filter ---
    var diCfg = window.tconnDiIssuesFilter;
    if ( diCfg ) {
        var $diSel = $( '<select id="tconn_di_issues_filter" name="tconn_di_issues_filter"></select>' );
        $diSel.css( 'max-width', '150px' );
        $diSel.append( $( '<option>' ).val( '' ).text( diCfg.all ) );
        $diSel.append( $( '<option>' ).val( 'not_delegated' ).text( diCfg.not_delegated ).prop( 'selected', diCfg.current === 'not_delegated' ) );
        $diSel.append( $( '<option>' ).val( 'synced' ).text( diCfg.synced ).prop( 'selected', diCfg.current === 'synced' ) );
        $diSel.append( $( '<option>' ).val( 'stale' ).text( diCfg.stale ).prop( 'selected', diCfg.current === 'stale' ) );

        var $diContainer = $( '<div class="tconn-di-issues-filter atcf-term-filters"></div>' ).append( $diSel );
        // Insert immediately after External Links container when present so order is
        // [Ext Links] [Sync Status]; fall back to tconnInjectFilter if Ext Links is absent.
        if ( cfg && $container && $container.length ) {
            $container.after( $diContainer );
            $( document ).trigger( 'atcf:termFilterInserted', [ $diContainer ] );
        } else {
            tconnInjectFilter( $diContainer );
        }

        tconnFollowColumn( 'tconn_di_issues', '#tconn_di_issues_filter' );
    }

} );
( function ( $ ) {
    // Navigate on change (resets to page 1), same as ATCF's location filter. The select's
    // id is also its query parameter.
    $( document ).on( 'change', '#tconn_ext_links_filter, #tconn_di_issues_filter', function () {
        var url = new URL( window.location.href );
        var val = $( this ).val();
        if ( val ) {
            url.searchParams.set( this.id, val );
        } else {
            url.searchParams.delete( this.id );
        }
        url.searchParams.delete( 'paged' );
        window.location.href = url.toString();
    } );
} )( jQuery );
